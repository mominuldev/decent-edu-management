<?php

namespace App\Support\Examinations;

use App\Models\Academic\ClassConfig;
use App\Models\Examinations\ExamConfig;
use App\Models\Examinations\ExamContributionGroup;
use App\Models\Examinations\Mark;
use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\StudentExamResult;
use App\Models\Examinations\StudentExamSummary;
use App\Models\Examinations\StudentFourthSubject;
use App\Models\Students\Enrollment;
use App\Support\BranchContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The result pipeline, lifted out of ResultController.
 *
 *  1. {@see general()}  — sums each subject's mark_config components into a per-subject grade for
 *     one exam, from raw `marks`.
 *  2. {@see final()}    — combines the exams feeding a target exam into a per-subject grade,
 *     either at equal weight or by configured contribution. See the two strategy classes.
 *  3. {@see merit()}    — rolls per-subject results into a per-student GPA (with the
 *     Bangladesh-board 4th-subject bonus: max(0, gp-2)) and class/section positions.
 *
 * This is the highest-consequence logic in the product — it decides GPAs and class positions — and
 * it was the least isolated, sitting in a 461-line controller that could only be exercised over
 * HTTP. The arithmetic is unchanged: every number the old code produced, this produces.
 *
 * What changed is the query count. The old path asked the database for one student's marks at a
 * time, then for a grade band per row, then for a pass-mark sum per row, then wrote each row with
 * its own `updateOrCreate` — roughly 5,000 queries for a class of 200 across 12 subjects, all
 * inside one long write transaction. Everything is now read in bulk up front and written in
 * chunked upserts.
 */
class ResultProcessor
{
    /** Sum this exam's own components into a per-subject result for every enrolled student. */
    public function general(ClassConfig $classConfig, int $examId, ?int $groupId): int
    {
        $configs = $this->markConfigs($classConfig->id, $examId, $groupId);

        abort_if($configs->isEmpty(), 422, 'No mark configuration found for this exam/class.');

        $studentIds = Enrollment::where('class_config_id', $classConfig->id)
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))
            ->current()
            ->pluck('student_id');

        // One read for every mark this run will consider, instead of one per student per subject.
        $marks = $this->marksByStudentAndSubject($configs, $studentIds);

        $writer = SubjectResultWriter::for($classConfig->id, $examId, $classConfig->class_id);

        foreach ($studentIds as $studentId) {
            foreach ($configs as $subjectId => $subjectConfigs) {
                $entered = $marks->get($studentId.':'.$subjectId);

                // Nothing entered yet — leave the subject alone rather than recording a zero.
                if ($entered === null) {
                    continue;
                }

                $writer->add(
                    studentId: (int) $studentId,
                    subjectId: (int) $subjectId,
                    totalMarks: (float) $subjectConfigs->sum('total_marks'),
                    totalPassMark: (float) $subjectConfigs->sum('pass_mark'),
                    isAbsent: $entered->contains('is_absent', true),
                    obtainedMarks: (float) $entered->sum('obtained'),
                );
            }
        }

        return DB::transaction(fn () => $writer->flush());
    }

    /**
     * Combine the exams feeding a target exam into a per-subject result.
     *
     * Which strategy applies is a data question, not a flag: configured contribution groups mean
     * weighted, their absence means the legacy equal-weight average.
     */
    public function final(ClassConfig $classConfig, int $examId, ?int $groupId): int
    {
        $groups = ExamContributionGroup::with('exams:id')->where('exam_id', $examId)->get();

        $strategy = $groups->isEmpty()
            ? new EqualWeightCombination
            : new WeightedContributionCombination($groups);

        $writer = SubjectResultWriter::for($classConfig->id, $examId, $classConfig->class_id);

        $strategy->combine($classConfig, $examId, $groupId, $writer);

        return DB::transaction(fn () => $writer->flush());
    }

    /**
     * Roll per-subject results into a per-student summary, then rank.
     *
     * @return int students processed
     */
    public function merit(int $classId, int $examId): int
    {
        $examConfig = ExamConfig::where('class_id', $classId)->first();
        $meritBasis = $examConfig->merit_basis ?? 'total_mark';
        $sequential = $examConfig->merit_sequential ?? true;

        $classConfigIds = ClassConfig::where('class_id', $classId)->pluck('id');

        $results = StudentExamResult::whereIn('class_config_id', $classConfigIds)
            ->where('exam_id', $examId)
            ->get()
            ->groupBy('student_id');

        if ($results->isEmpty()) {
            return 0;
        }

        $fourthSubjects = StudentFourthSubject::whereIn('student_id', $results->keys())->get()->keyBy('student_id');
        $branchId = app(BranchContext::class)->idOrFail();

        $rows = [];
        foreach ($results as $studentId => $subjects) {
            $rows[] = $this->summaryRow($branchId, (int) $studentId, $examId, $subjects, $fourthSubjects->get($studentId)?->subject_id);
        }

        // Ranked before writing, not after. Positions used to be a second pass of one UPDATE per
        // student against rows just read back from the database; everything needed to rank is
        // already in hand, so the whole thing is one upsert.
        $rows = $this->withPositions($rows, $meritBasis, $sequential);

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                StudentExamSummary::upsert(
                    $chunk,
                    ['student_id', 'exam_id'],
                    [
                        'class_config_id', 'total_marks', 'total_obtained', 'gpa',
                        'is_pass', 'failed_subjects_count', 'class_position', 'section_position', 'processed_at',
                    ],
                );
            }
        });

        return count($rows);
    }

    /**
     * @param  Collection<int, StudentExamResult>  $subjects
     * @return array<string, mixed>
     */
    private function summaryRow(int $branchId, int $studentId, int $examId, Collection $subjects, ?int $fourthSubjectId): array
    {
        // An absent subject is counted twice — once as not-passed and once as absent. Preserved
        // deliberately; `failed_subjects_count` is a severity signal here, not a tally of subjects,
        // and ExaminationResultsTest pins the behaviour.
        $failedCount = $subjects->where('is_pass', false)->count() + $subjects->where('is_absent', true)->count();

        $compulsory = $subjects->reject(fn (StudentExamResult $r) => $r->subject_id === $fourthSubjectId);
        $fourth = $subjects->first(fn (StudentExamResult $r) => $r->subject_id === $fourthSubjectId);

        $gpa = null;
        if ($compulsory->isNotEmpty()) {
            // Bangladesh board rule: the optional subject contributes only what it earns above a
            // grade point of 2, and never divides the average.
            $bonus = $fourth ? max(0, (float) $fourth->grade_point - 2.0) : 0;
            $gpa = round(((float) $compulsory->sum('grade_point') + $bonus) / $compulsory->count(), 2);
        }

        return [
            'branch_id' => $branchId,
            'student_id' => $studentId,
            'exam_id' => $examId,
            'class_config_id' => $subjects->first()->class_config_id,
            'total_marks' => (float) $subjects->sum('total_marks'),
            'total_obtained' => (float) $subjects->sum('obtained_marks'),
            'gpa' => $gpa,
            'is_pass' => $failedCount === 0,
            'failed_subjects_count' => $failedCount,
            'processed_at' => now(),
        ];
    }

    /**
     * Stamp each row with its rank in the whole class (class_position) and within its own section
     * (section_position).
     *
     * Only passing students are ranked; a failing student keeps a null position rather than being
     * placed last. `sequential` decides whether equal scores share a rank (dense) or are broken
     * arbitrarily by sort order — both behaviours are pinned by ExaminationResultsTest.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withPositions(array $rows, string $meritBasis, bool $sequential): array
    {
        $metric = fn (array $r) => $meritBasis === 'grade_point' ? (float) ($r['gpa'] ?? 0) : (float) $r['total_obtained'];

        // Keyed by student_id, which is unique within one exam — the rows have no id yet.
        $rank = function (array $subset) use ($metric, $sequential) {
            usort($subset, fn (array $a, array $b) => $metric($b) <=> $metric($a));

            $positions = [];
            $rank = 0;
            $prevMetric = null;
            foreach (array_values($subset) as $i => $r) {
                if ($sequential || $prevMetric === null || $metric($r) !== $prevMetric) {
                    $rank = $i + 1;
                }
                $positions[$r['student_id']] = $rank;
                $prevMetric = $metric($r);
            }

            return $positions;
        };

        $passing = array_values(array_filter($rows, fn (array $r) => $r['is_pass']));
        $classPositions = $rank($passing);

        $sectionPositions = [];
        foreach (collect($passing)->groupBy('class_config_id') as $section) {
            $sectionPositions += $rank($section->all());
        }

        return array_map(fn (array $r) => $r + [
            'class_position' => $classPositions[$r['student_id']] ?? null,
            'section_position' => $sectionPositions[$r['student_id']] ?? null,
        ], $rows);
    }

    /**
     * Active mark configs for one exam, keyed by subject.
     *
     * @return Collection<int, Collection<int, MarkConfig>>
     */
    public function markConfigs(int $classConfigId, int $examId, ?int $groupId): Collection
    {
        return MarkConfig::where('class_config_id', $classConfigId)
            ->where('exam_id', $examId)
            ->where('group_id', $groupId)
            ->where('status', true)
            ->get()
            ->groupBy('subject_id');
    }

    /**
     * Every mark for the given configs, grouped `studentId:subjectId`.
     *
     * @param  Collection<int, Collection<int, MarkConfig>>  $configs
     * @return Collection<string, Collection<int, Mark>>
     */
    public function marksByStudentAndSubject(Collection $configs, ?Collection $studentIds = null): Collection
    {
        $flat = $configs->flatten();
        $subjectByConfigId = $flat->pluck('subject_id', 'id');

        return Mark::whereIn('mark_config_id', $flat->pluck('id'))
            ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->get()
            ->groupBy(fn (Mark $m) => $m->student_id.':'.$subjectByConfigId[$m->mark_config_id]);
    }
}
