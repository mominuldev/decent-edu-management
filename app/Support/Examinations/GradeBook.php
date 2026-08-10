<?php

namespace App\Support\Examinations;

use App\Models\Examinations\Grade;
use Illuminate\Support\Collection;

/**
 * The grading scale for one class, held in memory.
 *
 * `Grade::forPercentage()` is a query, and result processing calls it once per student per subject
 * — a class of 200 across 12 subjects asked the database for the same handful of bands 2,400
 * times. The scale is small and fixed for the duration of a run, so it is read once.
 *
 * The band selection is deliberately identical to the query it replaces: active bands only,
 * `mark_from <= percentage <= mark_to`, highest `mark_from` first. Overlapping bands are rejected
 * at creation time, so the ordering only matters for boundary values shared by two bands.
 */
class GradeBook
{
    /** @param  Collection<int, Grade>  $bands */
    private function __construct(private readonly Collection $bands) {}

    public static function forClass(int $classId): self
    {
        return new self(
            Grade::where('class_id', $classId)
                ->where('status', true)
                ->orderByDesc('mark_from')
                ->get()
        );
    }

    public function forPercentage(float $percentage): ?Grade
    {
        return $this->bands->first(
            fn (Grade $g) => (float) $g->mark_from <= $percentage && (float) $g->mark_to >= $percentage
        );
    }
}
