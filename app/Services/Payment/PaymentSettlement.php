<?php

namespace App\Services\Payment;

use App\Models\Payments\PaymentIntent;
use App\Support\BranchContext;
use App\Support\Fees\FeeCollectionException;
use App\Support\Fees\FeeCollector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turns a provider's verdict into a receipt — exactly once.
 *
 * Providers retry notifications, and a payer's browser hits the return URL at roughly the same
 * moment the server-to-server callback lands, so this runs concurrently with itself as a matter
 * of course. Two defences: the intent row is locked for the duration, and an intent that already
 * carries a fee_collection_id is left alone. The unique (provider, provider_ref) index is the
 * backstop if both somehow get past that.
 *
 * A payment that succeeded but could not be turned into a receipt is NOT rolled back or hidden —
 * the intent stays `succeeded` with a failure_reason and no collection, which is precisely the
 * "money arrived, receipt missing" case the reconciliation screen exists to surface.
 */
class PaymentSettlement
{
    public function __construct(private readonly FeeCollector $collector) {}

    public function settle(PaymentIntent $intent, GatewayResult $result): PaymentIntent
    {
        // The webhook is unauthenticated and carries no branch, so publish the intent's branch
        // for the scoped queries underneath (receipt numbering, ledger accounts).
        app(BranchContext::class)->set($intent->branch_id);

        return DB::transaction(function () use ($intent, $result) {
            $intent = PaymentIntent::withoutBranchScope()->whereKey($intent->id)->lockForUpdate()->firstOrFail();

            // Replay of an already-settled payment: nothing to do, and nothing to report as an
            // error either — the provider is entitled to send it again.
            if ($intent->fee_collection_id !== null) {
                return $intent;
            }

            if ($intent->isTerminal() && ! $result->succeeded()) {
                return $intent;
            }

            $intent->payload = $result->raw;

            if (! $result->succeeded()) {
                $intent->status = $result->status === GatewayResult::CANCELLED ? 'cancelled' : $result->status;
                $intent->failure_reason = $result->failureReason;
                $intent->provider_ref = $intent->provider_ref ?: $result->providerRef;
                $intent->save();

                return $intent;
            }

            // Money moved. From here the intent is `succeeded` whatever happens to the receipt.
            $intent->status = 'succeeded';
            $intent->provider_ref = $result->providerRef ?: $intent->provider_ref;
            $intent->paid_at = $intent->paid_at ?? now();

            // The provider is the authority on how much was actually charged. If it disagrees
            // with what we asked for, a human decides — we do not guess which figure to bill.
            if ($result->amount !== null && abs($result->amount - (float) $intent->amount) > 0.01) {
                $intent->failure_reason = sprintf(
                    'Paid %s but the intent was for %s — reconcile manually.',
                    number_format($result->amount, 2),
                    number_format((float) $intent->amount, 2),
                );
                $intent->save();

                Log::warning('payment.amount_mismatch', ['intent' => $intent->id, 'paid' => $result->amount]);

                return $intent;
            }

            try {
                $collection = $this->collector->collect(
                    branchId: $intent->branch_id,
                    studentId: $intent->student_id,
                    items: $intent->items,
                    paymentMethod: 'mobile_banking',
                    paidAt: $intent->paid_at,
                    note: ucfirst($intent->provider).' online payment '.$intent->reference,
                    collectedBy: $intent->initiated_by,
                );

                $intent->fee_collection_id = $collection->id;
                $intent->failure_reason = null;
            } catch (FeeCollectionException $e) {
                // Typically: the dues were settled at the counter while the payer was on the
                // gateway, so the amounts no longer fit. Real money, no receipt — surface it.
                $intent->failure_reason = $e->getMessage();

                Log::warning('payment.settlement_failed', ['intent' => $intent->id, 'reason' => $e->getMessage()]);
            } catch (\Throwable $e) {
                // Anything else the receipt side can throw — a deadlock, a constraint, a bug.
                //
                // This used to catch only FeeCollectionException, so an unexpected throwable
                // escaped the surrounding transaction and rolled back `status = 'succeeded'` with
                // it. The payer had been charged and the intent was left looking unpaid, which is
                // precisely the state the reconciliation screen exists to show and the only one it
                // could not see. Money that arrived is recorded as arrived, whatever the receipt
                // side did.
                $intent->failure_reason = 'The payment was taken but the receipt could not be created. Reconcile manually.';

                Log::error('payment.settlement_errored', [
                    'intent' => $intent->id,
                    'exception' => $e::class,
                    'reason' => $e->getMessage(),
                ]);
            }

            $intent->save();

            return $intent;
        });
    }
}
