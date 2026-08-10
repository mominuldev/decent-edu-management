<?php

namespace App\Support\Examinations;

use App\Models\Examinations\StudentExamResult;
use App\Support\BranchContext;

/**
 * Collects per-subject results and writes them in chunks.
 *
 * Each row used to be its own `updateOrCreate` — a SELECT and an INSERT/UPDATE per student per
 * subject, inside one long transaction. Grading happens here too, against a preloaded
 * {@see GradeBook} rather than a query per row.
 *
 * The computed values are deliberately identical to the ones the old per-row path produced,
 * including the two rules that look like rounding but are not: an absent student's obtained marks
 * are stored as 0 whatever was submitted, and absence forces a fail regardless of the pass mark.
 */
class SubjectResultWriter
{
    /** @var list<array<string, mixed>> */
    private array $rows = [];

    private int $count = 0;

    public function __construct(
        private readonly GradeBook $grades,
        private readonly int $branchId,
        private readonly int $classConfigId,
        private readonly int $examId,
    ) {}

    public function add(
        int $studentId,
        int $subjectId,
        float $totalMarks,
        float $totalPassMark,
        bool $isAbsent,
        float $obtainedMarks,
    ): void {
        $percentage = $totalMarks > 0 ? ($obtainedMarks / $totalMarks) * 100 : 0;
        $grade = $this->grades->forPercentage($percentage);

        $this->rows[] = [
            'branch_id' => $this->branchId,
            'student_id' => $studentId,
            'exam_id' => $this->examId,
            'subject_id' => $subjectId,
            'class_config_id' => $this->classConfigId,
            'total_marks' => $totalMarks,
            'obtained_marks' => $isAbsent ? 0 : $obtainedMarks,
            'grade_id' => $grade?->id,
            'grade_point' => $isAbsent ? 0 : $grade?->grade_point,
            'is_pass' => ! $isAbsent && $obtainedMarks >= $totalPassMark,
            'is_absent' => $isAbsent,
            'processed_at' => now(),
        ];
        $this->count++;
    }

    /** @return int rows written */
    public function flush(): int
    {
        // Chunked so a large class does not build one oversized statement. The unique key
        // (student_id, exam_id, subject_id) is what makes re-running a process idempotent.
        foreach (array_chunk($this->rows, 500) as $chunk) {
            StudentExamResult::upsert(
                $chunk,
                ['student_id', 'exam_id', 'subject_id'],
                [
                    'class_config_id', 'total_marks', 'obtained_marks', 'grade_id',
                    'grade_point', 'is_pass', 'is_absent', 'processed_at',
                ],
            );
        }

        $this->rows = [];

        return $this->count;
    }

    public static function for(int $classConfigId, int $examId, int $classId): self
    {
        return new self(
            GradeBook::forClass($classId),
            app(BranchContext::class)->idOrFail(),
            $classConfigId,
            $examId,
        );
    }
}
