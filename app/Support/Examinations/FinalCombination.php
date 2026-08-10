<?php

namespace App\Support\Examinations;

use App\Models\Academic\ClassConfig;

/**
 * How the exams feeding a combined exam are folded into one per-subject result.
 *
 * Two implementations, chosen by whether contribution groups are configured — see
 * {@see ResultProcessor::final()}. Both write through {@see SubjectResultWriter} rather than
 * returning rows, so grading and the chunked upsert stay in one place.
 */
interface FinalCombination
{
    public function combine(ClassConfig $classConfig, int $examId, ?int $groupId, SubjectResultWriter $writer): void;
}
