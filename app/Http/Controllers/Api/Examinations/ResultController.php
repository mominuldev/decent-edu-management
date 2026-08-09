<?php

namespace App\Http\Controllers\Api\Examinations;

use App\Http\Controllers\Controller;
use App\Models\Academic\ClassConfig;
use App\Models\AuditLog;
use App\Models\Examinations\ExamConfig;
use App\Models\Examinations\ExamContributionGroup;
use App\Models\Examinations\Grade;
use App\Models\Examinations\Mark;
use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\StudentExamResult;
use App\Models\Examinations\StudentExamSummary;
use App\Models\Examinations\StudentFourthSubject;
use App\Models\Students\Enrollment;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Reporting\Definitions\FailListReport;
use App\Support\Reporting\Definitions\MarksheetReport;
use App\Support\Reporting\Definitions\MeritListReport;
use App\Support\Reporting\Definitions\TabulationSheetReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Result processing pipeline:
 *  1. General process  — sums each subject's mark_config components into a per-subject
 *     grade for one exam (from raw `marks`).
 *  2. Final process    — combines the exams listed in the class's ExamConfig (equal
 *     weight average of %) into a per-subject grade for a combined exam (e.g. Grand Final).
 *     [inferred: legacy weighting between component exams was not confirmed — equal
 *     weight is the documented default, see docs/10 open question #7]
 *  3. Merit process     — rolls per-subject results into a per-student GPA (with the
 *     Bangladesh-board 4th-subject bonus: max(0, gp-2)) and class/section positions.
 */
class ResultController extends Controller
{
    public function generalProcess(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
            'group_id' => ['nullable', 'integer'],
        ]);

        $classConfig = ClassConfig::findOrFail($data['class_config_id']);
        $students = Enrollment::where('class_config_id', $data['class_config_id'])
            ->when(! empty($data['group_id']), fn ($q) => $q->where('group_id', $data['group_id']))
            ->current()->pluck('student_id');

        $configs = MarkConfig::where('class_config_id', $data['class_config_id'])
            ->where('exam_id', $data['exam_id'])
            ->where('group_id', $data['group_id'] ?? null)
            ->where('status', true)
            ->get()
            ->groupBy('subject_id');

        abort_if($configs->isEmpty(), 422, 'No mark configuration found for this exam/class.');

        $processed = 0;
        DB::transaction(function () use ($configs, $students, $data, $classConfig, &$processed) {
            foreach ($students as $studentId) {
                foreach ($configs as $subjectId => $subjectConfigs) {
                    $marks = Mark::where('student_id', $studentId)
                        ->whereIn('mark_config_id', $subjectConfigs->pluck('id'))
                        ->get();

                    if ($marks->isEmpty()) {
                        continue; // not yet entered
                    }

                    $this->upsertSubjectResult(
                        studentId: $studentId,
                        examId: $data['exam_id'],
                        subjectId: $subjectId,
                        classConfigId: $data['class_config_id'],
                        classId: $classConfig->class_id,
                        totalMarks: (float) $subjectConfigs->sum('total_marks'),
                        totalPassMark: (float) $subjectConfigs->sum('pass_mark'),
                        isAbsent: $marks->contains('is_absent', true),
                        obtainedMarks: (float) $marks->sum('obtained'),
                    );
                    $processed++;
                }
            }
        });

        $this->logResultAction($branchId, 'general_process', $data + ['subject_results_processed' => $processed]);

        return ApiResponse::success(['subject_results_processed' => $processed], 'General process completed.');
    }

    public function finalProcess(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)], // the target combined exam
            'group_id' => ['nullable', 'integer'],
        ]);

        $classConfig = ClassConfig::findOrFail($data['class_config_id']);

        $groups = ExamContributionGroup::with('exams:id')->where('exam_id', $data['exam_id'])->get();

        $processed = $groups->isEmpty()
            ? $this->finalProcessEqualWeight($data, $classConfig)
            : $this->finalProcessWeighted($data, $classConfig, $groups);

        $this->logResultAction($branchId, 'final_process', $data + ['subject_results_processed' => $processed]);

        return ApiResponse::success(['subject_results_processed' => $processed], 'Final process completed.');
    }

    /**
     * Legacy behaviour, kept as the default when no contribution is configured: an
     * equal-weight average of the exams listed in the class's ExamConfig.
     */
    private function finalProcessEqualWeight(array $data, ClassConfig $classConfig): int
    {
        $examConfig = ExamConfig::where('class_id', $classConfig->class_id)->with('exams')->first();
        abort_if(! $examConfig, 422, 'No exam config found for this class — configure which exams to combine first.');

        $componentExamIds = $examConfig->exams->pluck('id');
        abort_if($componentExamIds->isEmpty(), 422, 'The class exam config has no component exams selected.');

        $rows = StudentExamResult::where('class_config_id', $data['class_config_id'])
            ->whereIn('exam_id', $componentExamIds)
            ->get()
            ->groupBy(fn (StudentExamResult $r) => $r->student_id.':'.$r->subject_id);

        $processed = 0;
        DB::transaction(function () use ($rows, $data, $classConfig, &$processed) {
            foreach ($rows as $key => $group) {
                [$studentId, $subjectId] = explode(':', $key);
                $anyAbsent = $group->contains('is_absent', true);

                // Equal-weight average of each component exam's percentage.
                $avgPercent = $group->avg(fn (StudentExamResult $r) => $r->total_marks > 0 ? ($r->obtained_marks / $r->total_marks) * 100 : 0);
                $totalMarks = (float) $group->avg('total_marks');
                $passPercent = $group->avg(fn (StudentExamResult $r) => $r->total_marks > 0 ? ($this->subjectPassMark($r) / $r->total_marks) * 100 : 0);

                $this->upsertSubjectResult(
                    studentId: (int) $studentId,
                    examId: $data['exam_id'],
                    subjectId: (int) $subjectId,
                    classConfigId: $data['class_config_id'],
                    classId: $classConfig->class_id,
                    totalMarks: $totalMarks,
                    totalPassMark: ($passPercent / 100) * $totalMarks,
                    isAbsent: $anyAbsent,
                    obtainedMarks: ($avgPercent / 100) * $totalMarks,
                );
                $processed++;
            }
        });

        return $processed;
    }

    /**
     * Weighted combination. Each contribution group pools its exams — total obtained over
     * total marks — and claims its share of the subject percentage; whatever the groups do
     * not claim is carried by this exam's own papers.
     *
     * Own-paper marks are read from `marks` directly rather than from this exam's
     * StudentExamResult row, because that row is what this method overwrites — deriving it
     * from raw marks keeps re-running idempotent.
     *
     * @param  Collection<int, ExamContributionGroup>  $groups
     */
    private function finalProcessWeighted(array $data, ClassConfig $classConfig, $groups): int
    {
        $claimed = round((float) $groups->sum('weight_percent'), 2);
        $ownWeight = round(100 - $claimed, 2);

        $contributingExamIds = $groups->flatMap(fn (ExamContributionGroup $g) => $g->exams->pluck('id'))->unique();

        $contributed = StudentExamResult::where('class_config_id', $data['class_config_id'])
            ->whereIn('exam_id', $contributingExamIds)
            ->get()
            ->groupBy(fn (StudentExamResult $r) => $r->student_id.':'.$r->subject_id);

        $own = $this->ownPaperTotals($data['class_config_id'], $data['exam_id'], $data['group_id'] ?? null);

        // Every student/subject seen in either source needs a combined row.
        $keys = $contributed->keys()->merge($own->keys())->unique();

        $processed = 0;
        DB::transaction(function () use ($keys, $contributed, $own, $groups, $ownWeight, $data, $classConfig, &$processed) {
            foreach ($keys as $key) {
                [$studentId, $subjectId] = explode(':', $key);
                $rows = $contributed->get($key, collect());
                $ownRow = $own->get($key);

                $percent = 0.0;
                $anyAbsent = $rows->contains('is_absent', true);

                foreach ($groups as $group) {
                    $ids = $group->exams->pluck('id');
                    $inGroup = $rows->whereIn('exam_id', $ids);

                    // A group with nothing recorded yet contributes zero rather than
                    // silently redistributing its weight to the other groups.
                    $totalMarks = (float) $inGroup->sum('total_marks');
                    $groupPercent = $totalMarks > 0 ? ($inGroup->sum('obtained_marks') / $totalMarks) * 100 : 0.0;

                    $percent += $groupPercent * ((float) $group->weight_percent / 100);
                }

                if ($ownWeight > 0 && $ownRow !== null) {
                    $ownPercent = $ownRow['total'] > 0 ? ($ownRow['obtained'] / $ownRow['total']) * 100 : 0.0;
                    $percent += $ownPercent * ($ownWeight / 100);
                    $anyAbsent = $anyAbsent || $ownRow['is_absent'];
                }

                // The combined subject is reported on the target exam's own paper scale
                // where it has one, otherwise on the average scale of its contributors.
                $scale = $ownRow['total'] ?? (float) $rows->avg('total_marks');
                $passScale = $ownRow['pass'] ?? (float) $rows->avg(fn (StudentExamResult $r) => $this->subjectPassMark($r));

                if ($scale <= 0) {
                    continue;
                }

                $this->upsertSubjectResult(
                    studentId: (int) $studentId,
                    examId: $data['exam_id'],
                    subjectId: (int) $subjectId,
                    classConfigId: $data['class_config_id'],
                    classId: $classConfig->class_id,
                    totalMarks: $scale,
                    totalPassMark: $passScale,
                    isAbsent: $anyAbsent,
                    obtainedMarks: ($percent / 100) * $scale,
                );
                $processed++;
            }
        });

        return $processed;
    }

    /**
     * Per student+subject totals for the target exam's own components, straight from marks.
     *
     * @return Collection<string, array{total: float, pass: float, obtained: float, is_absent: bool}>
     */
    private function ownPaperTotals(int $classConfigId, int $examId, ?int $groupId)
    {
        $configs = MarkConfig::where('class_config_id', $classConfigId)
            ->where('exam_id', $examId)
            ->where('group_id', $groupId)
            ->where('status', true)
            ->get()
            ->groupBy('subject_id');

        if ($configs->isEmpty()) {
            return collect();
        }

        $marks = Mark::whereIn('mark_config_id', $configs->flatten()->pluck('id'))->get();
        $configById = $configs->flatten()->keyBy('id');

        return $marks
            ->groupBy(fn (Mark $m) => $m->student_id.':'.$configById[$m->mark_config_id]->subject_id)
            ->map(function ($group, string $key) use ($configs) {
                $subjectId = (int) explode(':', $key)[1];
                $subjectConfigs = $configs->get($subjectId, collect());

                return [
                    'total' => (float) $subjectConfigs->sum('total_marks'),
                    'pass' => (float) $subjectConfigs->sum('pass_mark'),
                    'obtained' => (float) $group->sum('obtained'),
                    'is_absent' => $group->contains('is_absent', true),
                ];
            });
    }

    public function meritProcess(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
        ]);

        $examConfig = ExamConfig::where('class_id', $data['class_id'])->first();
        $meritBasis = $examConfig->merit_basis ?? 'total_mark';
        $sequential = $examConfig->merit_sequential ?? true;

        $classConfigIds = ClassConfig::where('class_id', $data['class_id'])->pluck('id');

        $results = StudentExamResult::whereIn('class_config_id', $classConfigIds)
            ->where('exam_id', $data['exam_id'])
            ->get()
            ->groupBy('student_id');

        $fourthSubjects = StudentFourthSubject::whereIn('student_id', $results->keys())->get()->keyBy('student_id');

        $summaries = collect();
        DB::transaction(function () use ($results, $data, $fourthSubjects, &$summaries) {
            foreach ($results as $studentId => $subjects) {
                $classConfigId = $subjects->first()->class_config_id;
                $totalMarks = (float) $subjects->sum('total_marks');
                $totalObtained = (float) $subjects->sum('obtained_marks');
                $failedCount = $subjects->where('is_pass', false)->count() + $subjects->where('is_absent', true)->count();
                $isPass = $failedCount === 0;

                $fourthSubjectId = $fourthSubjects->get($studentId)?->subject_id;
                $compulsory = $subjects->reject(fn (StudentExamResult $r) => $r->subject_id === $fourthSubjectId);
                $fourth = $subjects->first(fn (StudentExamResult $r) => $r->subject_id === $fourthSubjectId);

                $gpa = null;
                if ($compulsory->isNotEmpty()) {
                    $base = (float) $compulsory->sum('grade_point');
                    $bonus = $fourth ? max(0, (float) $fourth->grade_point - 2.0) : 0;
                    $gpa = round(($base + $bonus) / $compulsory->count(), 2);
                }

                $summary = StudentExamSummary::updateOrCreate(
                    ['student_id' => $studentId, 'exam_id' => $data['exam_id']],
                    [
                        'class_config_id' => $classConfigId,
                        'total_marks' => $totalMarks,
                        'total_obtained' => $totalObtained,
                        'gpa' => $gpa,
                        'is_pass' => $isPass,
                        'failed_subjects_count' => $failedCount,
                        'processed_at' => now(),
                    ],
                );
                $summaries->push($summary);
            }
        });

        $this->assignPositions($summaries, $meritBasis, $sequential);
        $this->logResultAction($branchId, 'merit_process', $data + ['students_processed' => $summaries->count()]);

        return ApiResponse::success(['students_processed' => $summaries->count()], 'Merit process completed.');
    }

    /** One summary row per batch action, not one per StudentExamResult (doc 08 K5: hundreds of rows/run). */
    private function logResultAction(int $branchId, string $action, array $context): void
    {
        AuditLog::create([
            'branch_id' => $branchId,
            'user_id' => auth()->id(),
            'auditable_type' => StudentExamResult::class,
            'auditable_id' => 0,
            'action' => $action,
            'changes' => $context,
        ]);
    }

    /** Rank within the whole class (class_position) and within each section/class_config (section_position). */
    private function assignPositions($summaries, string $meritBasis, bool $sequential): void
    {
        $metric = fn (StudentExamSummary $s) => $meritBasis === 'grade_point' ? (float) ($s->gpa ?? 0) : (float) $s->total_obtained;

        $rank = function ($ordered) use ($metric, $sequential) {
            $positions = [];
            $rank = 0;
            $prevMetric = null;
            foreach ($ordered->values() as $i => $s) {
                if ($sequential || $prevMetric === null || $metric($s) !== $prevMetric) {
                    $rank = $i + 1;
                }
                $positions[$s->id] = $rank;
                $prevMetric = $metric($s);
            }

            return $positions;
        };

        $classOrdered = $summaries->filter(fn (StudentExamSummary $s) => $s->is_pass)->sortByDesc($metric);
        $classPositions = $rank($classOrdered);

        foreach ($summaries->groupBy('class_config_id') as $sectionSummaries) {
            $sectionOrdered = $sectionSummaries->filter(fn (StudentExamSummary $s) => $s->is_pass)->sortByDesc($metric);
            $sectionPositions = $rank($sectionOrdered);

            foreach ($sectionSummaries as $s) {
                $s->update([
                    'class_position' => $classPositions[$s->id] ?? null,
                    'section_position' => $sectionPositions[$s->id] ?? null,
                ]);
            }
        }
    }

    private function subjectPassMark(StudentExamResult $r): float
    {
        return (float) MarkConfig::where('subject_id', $r->subject_id)
            ->where('exam_id', $r->exam_id)
            ->where('class_config_id', $r->class_config_id)
            ->sum('pass_mark');
    }

    private function upsertSubjectResult(
        int $studentId, int $examId, int $subjectId, int $classConfigId, int $classId,
        float $totalMarks, float $totalPassMark, bool $isAbsent, float $obtainedMarks,
    ): void {
        $percentage = $totalMarks > 0 ? ($obtainedMarks / $totalMarks) * 100 : 0;
        $grade = Grade::forPercentage($classId, $percentage);
        $isPass = ! $isAbsent && $obtainedMarks >= $totalPassMark;

        StudentExamResult::updateOrCreate(
            ['student_id' => $studentId, 'exam_id' => $examId, 'subject_id' => $subjectId],
            [
                'class_config_id' => $classConfigId,
                'total_marks' => $totalMarks,
                'obtained_marks' => $isAbsent ? 0 : $obtainedMarks,
                'grade_id' => $grade?->id,
                'grade_point' => $isAbsent ? 0 : $grade?->grade_point,
                'is_pass' => $isPass,
                'is_absent' => $isAbsent,
                'processed_at' => now(),
            ],
        );
    }

    /** Per-student, per-subject breakdown for one class_config x exam — the printable marksheet. */
    public function marksheet(Request $request): JsonResponse
    {
        $definition = app(MarksheetReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success($data['rows'], 'Marksheet retrieved.');
    }

    /** Subject x student matrix for one class_config x exam. */
    public function tabulationSheet(Request $request): JsonResponse
    {
        $definition = app(TabulationSheetReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success(['subjects' => $data['subjects'], 'rows' => $data['rows']], 'Tabulation sheet retrieved.');
    }

    public function meritList(Request $request): JsonResponse
    {
        $definition = app(MeritListReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success($data['rows'], 'Merit list retrieved.');
    }

    public function failList(Request $request): JsonResponse
    {
        $definition = app(FailListReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success($data['rows'], 'Fail list retrieved.');
    }
}
