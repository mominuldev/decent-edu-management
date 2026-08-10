<?php

namespace App\Support\Fees;

use App\Events\FeeCollected;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\FeeCollectionItem;
use App\Models\Fees\FeeTimeConfig;
use App\Models\Fees\StudentFee;
use App\Support\BranchSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The one place a fee collection is created.
 *
 * Extracted from FeeCollectionController when online payment arrived: a gateway settlement must
 * produce a receipt indistinguishable from one keyed at the counter — same fine handling, same
 * receipt numbering, same FeeCollected event and therefore the same ledger posting. Duplicating
 * any of that in the webhook would have meant two ways for a payment to be wrong.
 */
class FeeCollector
{
    /**
     * @param  array<int, array{student_fee_id: int|string, amount: float|int|string}>  $items
     *
     * @throws FeeCollectionException
     */
    public function collect(
        int $branchId,
        int $studentId,
        array $items,
        string $paymentMethod,
        ?Carbon $paidAt = null,
        ?string $note = null,
        ?int $collectedBy = null,
    ): FeeCollection {
        $paidAt ??= now();

        $collection = DB::transaction(function () use ($items, $branchId, $studentId, $paidAt, $paymentMethod, $note, $collectedBy) {
            $totalAmount = 0;
            $itemRows = [];

            foreach ($items as $item) {
                $studentFee = StudentFee::where('id', $item['student_fee_id'])
                    ->where('student_id', $studentId)
                    ->lockForUpdate()
                    ->first();

                if (! $studentFee) {
                    throw new FeeCollectionException('One of the fees does not belong to this student.');
                }

                // Flat fine, charged once, the first time a payment is made after due_date.
                if ($studentFee->due_date && $paidAt->gt($studentFee->due_date) && (float) $studentFee->fine_amount === 0.0) {
                    $timeConfig = FeeTimeConfig::where('fee_sub_head_id', $studentFee->fee_sub_head_id)
                        ->where('academic_year_id', $studentFee->academic_year_id)->first();
                    if ($timeConfig) {
                        $studentFee->fine_amount = $timeConfig->fine_amount;
                    }
                }

                $amount = (float) $item['amount'];
                $due = $studentFee->dueAmount();
                if ($amount > $due + 0.01) {
                    throw new FeeCollectionException("Amount exceeds the due balance for {$studentFee->feeSubHead?->name}.");
                }

                $finePaidSoFar = (float) FeeCollectionItem::where('student_fee_id', $studentFee->id)->sum('fine_paid');
                $fineOwed = max(0, (float) $studentFee->fine_amount - $finePaidSoFar);
                $finePaidThisItem = min($amount, $fineOwed);

                $studentFee->paid_amount = (float) $studentFee->paid_amount + $amount;
                $studentFee->status = $studentFee->dueAmount() <= 0.01 ? 'paid' : ($studentFee->paid_amount > 0 ? 'partial' : 'due');
                $studentFee->save();

                $itemRows[] = ['student_fee_id' => $studentFee->id, 'amount' => $amount, 'fine_paid' => $finePaidThisItem];
                $totalAmount += $amount;
            }

            $collection = FeeCollection::create([
                'branch_id' => $branchId,
                'student_id' => $studentId,
                'receipt_no' => $this->nextReceiptNo($branchId),
                'collected_at' => $paidAt,
                'total_amount' => round($totalAmount, 2),
                'payment_method' => $paymentMethod,
                'note' => $note,
                'collected_by' => $collectedBy,
            ]);

            foreach ($itemRows as $row) {
                $collection->items()->create($row);
            }

            return $collection;
        });

        event(new FeeCollected($collection));

        return $collection;
    }

    /**
     * Claimed from a locked per-branch counter, not derived from `count() + 1`.
     *
     * Counting took no lock, so two collections committing at the same moment produced the same
     * number; the unique index on (branch_id, receipt_no) then failed the second one with a 500.
     * Called from inside collect()'s transaction, so the lock is held until that commits.
     */
    private function nextReceiptNo(int $branchId): string
    {
        $next = BranchSequence::next(
            $branchId,
            'receipt',
            fn () => BranchSequence::highestExisting(
                FeeCollection::withoutBranchScope()->where('branch_id', $branchId),
                'receipt_no',
            ),
        );

        return sprintf('RCPT-%06d', $next);
    }
}
