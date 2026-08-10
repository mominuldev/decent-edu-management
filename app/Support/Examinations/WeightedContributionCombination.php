<?php

namespace App\Support\Examinations;

use App\Models\Academic\ClassConfig;
use App\Models\Examinations\ExamContributionGroup;
use App\Models\Examinations\StudentExamResult;
use Illuminate\Support\Collection;

/**
 * Weighted combination (docs/10 open question #7).
 *
 * Each contribution group pools its exams — total obtained over total marks — and claims its share
 * of the subject percentage; whatever the groups do not claim is carried by this exam's own papers.
 *
 * Own-paper marks are read from `marks` directly rather than from this exam's StudentExamResult
 * row, because that row is what the run overwrites — deriving it from raw marks keeps re-running
 * idempotent.
 */
class WeightedContributionCombination implements FinalCombination
{
    /** @param  Collection<int, ExamContributionGroup>  $groups */
    public function __construct(private readonly Collection $groups) {}

    public function combine(ClassConfig $classConfig, int $examId, ?int $groupId, SubjectResultWriter $writer): void
    {
        $claimed = round((float) $this->groups->sum('weight_percent'), 2);
        $ownWeight = round(100 - $claimed, 2);

        $contributingExamIds = $this->groups->flatMap(fn (ExamContributionGroup $g) => $g->exams->pluck('id'))->unique();

        $contributed = StudentExamResult::where('class_config_id', $classConfig->id)
            ->whereIn('exam_id', $contributingExamIds)
            ->get()
            ->groupBy(fn (StudentExamResult $r) => $r->student_id.':'.$r->subject_id);

        $own = $this->ownPaperTotals($classConfig->id, $examId, $groupId);
        $passMarks = PassMarkTable::forExams($classConfig->id, $contributingExamIds);

        // Every student/subject seen in either source needs a combined row.
        foreach ($contributed->keys()->merge($own->keys())->unique() as $key) {
            [$studentId, $subjectId] = explode(':', $key);
            $rows = $contributed->get($key, collect());
            $ownRow = $own->get($key);

            $percent = 0.0;
            $anyAbsent = $rows->contains('is_absent', true);

            foreach ($this->groups as $group) {
                $inGroup = $rows->whereIn('exam_id', $group->exams->pluck('id'));

                // Pooled, not averaged: a group's exams are summed and divided once, so a longer
                // paper inside the group counts for more than a shorter one.
                $totalMarks = (float) $inGroup->sum('total_marks');

                // A group with nothing recorded yet contributes zero rather than silently
                // redistributing its weight to the other groups.
                $groupPercent = $totalMarks > 0 ? ($inGroup->sum('obtained_marks') / $totalMarks) * 100 : 0.0;

                $percent += $groupPercent * ((float) $group->weight_percent / 100);
            }

            if ($ownWeight > 0 && $ownRow !== null) {
                $ownPercent = $ownRow['total'] > 0 ? ($ownRow['obtained'] / $ownRow['total']) * 100 : 0.0;
                $percent += $ownPercent * ($ownWeight / 100);
                $anyAbsent = $anyAbsent || $ownRow['is_absent'];
            }

            // Reported on the target exam's own paper scale where it has one, otherwise on the
            // average scale of its contributors.
            $scale = $ownRow['total'] ?? (float) $rows->avg('total_marks');
            $passScale = $ownRow['pass'] ?? (float) $rows->avg(fn (StudentExamResult $r) => $passMarks->for($r));

            if ($scale <= 0) {
                continue;
            }

            $writer->add(
                studentId: (int) $studentId,
                subjectId: (int) $subjectId,
                totalMarks: $scale,
                totalPassMark: $passScale,
                isAbsent: $anyAbsent,
                obtainedMarks: ($percent / 100) * $scale,
            );
        }
    }

    /**
     * Per student+subject totals for the target exam's own components, straight from marks.
     *
     * @return Collection<string, array{total: float, pass: float, obtained: float, is_absent: bool}>
     */
    private function ownPaperTotals(int $classConfigId, int $examId, ?int $groupId): Collection
    {
        $processor = app(ResultProcessor::class);
        $configs = $processor->markConfigs($classConfigId, $examId, $groupId);

        if ($configs->isEmpty()) {
            return collect();
        }

        return $processor->marksByStudentAndSubject($configs)
            ->map(function (Collection $group, string $key) use ($configs) {
                $subjectConfigs = $configs->get((int) explode(':', $key)[1], collect());

                return [
                    'total' => (float) $subjectConfigs->sum('total_marks'),
                    'pass' => (float) $subjectConfigs->sum('pass_mark'),
                    'obtained' => (float) $group->sum('obtained'),
                    'is_absent' => $group->contains('is_absent', true),
                ];
            });
    }
}
