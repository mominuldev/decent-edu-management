<?php

namespace App\Support\Examinations;

use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\StudentExamResult;

/**
 * Total pass marks per (subject, exam, class_config), read once.
 *
 * `subjectPassMark()` used to run a `MarkConfig::sum()` query for every StudentExamResult it
 * looked at — and it was called from inside two `avg()` callbacks, so the query count scaled with
 * students × subjects × component exams.
 *
 * A missing combination sums to 0, exactly as `SUM()` over no rows did.
 */
class PassMarkTable
{
    /** @param  array<string, float>  $totals */
    private function __construct(private readonly array $totals) {}

    /**
     * @param  iterable<int>  $examIds  every exam whose pass marks this run will ask about
     */
    public static function forExams(int $classConfigId, iterable $examIds): self
    {
        $rows = MarkConfig::whereIn('exam_id', collect($examIds)->unique()->values())
            ->where('class_config_id', $classConfigId)
            ->selectRaw('subject_id, exam_id, class_config_id, SUM(pass_mark) as total')
            ->groupBy('subject_id', 'exam_id', 'class_config_id')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $totals[self::key((int) $row->subject_id, (int) $row->exam_id, (int) $row->class_config_id)] = (float) $row->total;
        }

        return new self($totals);
    }

    public function for(StudentExamResult $result): float
    {
        return $this->totals[self::key($result->subject_id, $result->exam_id, $result->class_config_id)] ?? 0.0;
    }

    private static function key(int $subjectId, int $examId, int $classConfigId): string
    {
        return $subjectId.':'.$examId.':'.$classConfigId;
    }
}
