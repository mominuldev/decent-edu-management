<?php

namespace App\Support\Payments;

use App\Models\Fees\StudentFee;
use App\Models\Payments\PaymentIntent;
use App\Models\Students\Student;
use App\Services\Payment\GatewayException;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentSettlement;
use App\Support\Fees\StudentDues;

/**
 * Starts an online payment: validates what is being paid, records the intent, then asks the
 * provider where to send the payer.
 *
 * Shared by the staff screen and the guardian portal so both produce the same intent — the portal
 * never gets a shortcut that skips a check the office screen makes.
 */
class PaymentInitiator
{
    public function __construct(private readonly PaymentGatewayManager $gateways) {}

    /**
     * @param  array<int, array{student_fee_id: int|string, amount: float|int|string}>  $items
     * @return array{intent: PaymentIntent, redirect_url: string}
     */
    public function start(int $branchId, int $studentId, array $items, string $provider, ?int $userId, string $callbackUrl): array
    {
        $config = $this->gateways->configFor($branchId, $provider);

        Student::withoutBranchScope()->where('branch_id', $branchId)->findOrFail($studentId);

        $normalised = $this->normaliseItems($branchId, $studentId, $items);
        $total = round(array_sum(array_column($normalised, 'amount')), 2);

        if ($total <= 0) {
            throw new GatewayException('There is nothing outstanding to pay.');
        }

        $intent = PaymentIntent::create([
            'branch_id' => $branchId,
            'student_id' => $studentId,
            'provider' => $provider,
            'reference' => PaymentIntent::newReference($branchId),
            'amount' => $total,
            'status' => 'pending',
            'items' => $normalised,
            'initiated_by' => $userId,
        ]);

        $intent->setRelation('student', Student::withoutBranchScope()->find($studentId));

        try {
            $initiation = $this->gateways->driver($config)->initiate($intent, $config, $callbackUrl);
        } catch (\Throwable $e) {
            // Nothing has been charged — record why and leave the intent visible rather than
            // deleting the only evidence that someone tried to pay.
            $intent->update(['status' => 'failed', 'failure_reason' => $e->getMessage()]);

            throw $e instanceof GatewayException ? $e : new GatewayException($e->getMessage(), previous: $e);
        }

        $intent->update([
            'status' => 'processing',
            'provider_ref' => $initiation->providerRef,
            'payload' => $initiation->raw,
        ]);

        return ['intent' => $intent->refresh(), 'redirect_url' => $initiation->redirectUrl];
    }

    /**
     * Clamp every line to what is genuinely outstanding right now. An amount above the balance is
     * an error rather than a silent overpayment, since a receipt for more than the due is not
     * something the ledger can post cleanly.
     *
     * The ceiling comes from StudentDues — the same projection the payer was quoted — rather than
     * from StudentFee::dueAmount(). They differ: a fee past its due date carries a fine that is
     * only written to the row when a payment is actually taken, so dueAmount() is short by exactly
     * that fine and would refuse the figure shown on screen. Quoting and accepting from one source
     * makes that mismatch impossible rather than merely fixed.
     *
     * @param  array<int, array{student_fee_id: int|string, amount: float|int|string}>  $items
     * @return array<int, array{student_fee_id: int, amount: float}>
     */
    private function normaliseItems(int $branchId, int $studentId, array $items): array
    {
        $payable = StudentDues::forStudent($studentId)->keyBy('student_fee_id');

        $names = StudentFee::withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('student_id', $studentId)
            ->whereIn('id', array_map(fn ($i) => (int) $i['student_fee_id'], $items))
            ->with('feeSubHead:id,name')
            ->get()
            ->keyBy('id');

        $normalised = [];

        foreach ($items as $item) {
            $id = (int) $item['student_fee_id'];
            $quoted = $payable->get($id);

            if (! $quoted || ! $names->has($id)) {
                throw new GatewayException('One of the selected fees is not payable for this student.');
            }

            $label = $names->get($id)->feeSubHead?->name ?? 'this fee';
            $amount = round((float) $item['amount'], 2);
            $ceiling = (float) $quoted['due_amount'];

            if ($amount <= 0) {
                throw new GatewayException("Enter an amount for {$label}.");
            }

            if ($amount > $ceiling + 0.01) {
                throw new GatewayException("{$label} only has ".number_format($ceiling, 2).' outstanding.');
            }

            $normalised[] = ['student_fee_id' => $id, 'amount' => $amount];
        }

        return $normalised;
    }

    /** Rebuild the receipt for a payment that arrived but could not be posted at the time. */
    public function retrySettlement(PaymentIntent $intent, PaymentSettlement $settlement): PaymentIntent
    {
        abort_unless($intent->status === 'succeeded' && $intent->fee_collection_id === null, 422,
            'Only a paid-but-unreceipted payment can be settled again.');

        return $settlement->settle($intent, new GatewayResult(
            reference: $intent->reference,
            status: GatewayResult::SUCCEEDED,
            providerRef: $intent->provider_ref,
            raw: $intent->payload ?? [],
        ));
    }
}
