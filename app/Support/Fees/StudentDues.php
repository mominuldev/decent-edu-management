<?php

namespace App\Support\Fees;

use App\Models\Fees\FeeTimeConfig;
use App\Models\Fees\StudentFee;
use Illuminate\Support\Collection;

/**
 * One student's outstanding fees, including the fine they will be charged if they pay today.
 *
 * Shared by the counter screen and the guardian portal: the figure a parent sees at home has to
 * be the figure the office quotes, down to the projected fine.
 */
class StudentDues
{
    /** @return Collection<int, array<string, mixed>> */
    public static function forStudent(int $studentId): Collection
    {
        return StudentFee::with(['feeSubHead.feeHead'])
            ->where('student_id', $studentId)
            ->where('status', '!=', 'paid')
            ->get()
            ->map(function (StudentFee $sf) {
                $overdue = $sf->due_date && now()->startOfDay()->gt($sf->due_date);
                $timeConfig = $overdue && $sf->fine_amount == 0
                    ? FeeTimeConfig::where('fee_sub_head_id', $sf->fee_sub_head_id)
                        ->where('academic_year_id', $sf->academic_year_id)->first()
                    : null;
                $projectedFine = $sf->fine_amount > 0 ? (float) $sf->fine_amount : (float) ($timeConfig?->fine_amount ?? 0);

                return [
                    'student_fee_id' => $sf->id,
                    'fee_head_name' => $sf->feeSubHead->feeHead?->name,
                    'fee_sub_head_name' => $sf->feeSubHead->name,
                    'payable_amount' => $sf->payable_amount,
                    'waiver_amount' => $sf->waiver_amount,
                    'fine_amount' => $sf->fine_amount,
                    'paid_amount' => $sf->paid_amount,
                    'due_date' => $sf->due_date?->toDateString(),
                    'is_overdue' => $overdue,
                    'projected_fine' => $projectedFine,
                    'due_amount' => round($sf->dueAmount() + ($sf->fine_amount == 0 ? $projectedFine : 0), 2),
                    'status' => $sf->status,
                ];
            });
    }
}
