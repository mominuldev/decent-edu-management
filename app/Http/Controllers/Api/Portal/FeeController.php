<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\FeeCollectionItem;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use App\Services\Payment\GatewayException;
use App\Services\Payment\PaymentGatewayManager;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Fees\StudentDues;
use App\Support\Payments\PaymentInitiator;
use App\Support\PortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Dues, receipts and paying online — the only place in the portal that writes anything, and even
 * then only a payment intent for the scoped student. The student id comes from PortalContext, so
 * no request can direct a payment at someone else's dues.
 */
class FeeController extends Controller
{
    public function __construct(
        private readonly PaymentInitiator $initiator,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function dues(): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();
        $branchId = app(BranchContext::class)->idOrFail();

        $dues = StudentDues::forStudent($studentId);

        return ApiResponse::success([
            'dues' => $dues,
            'total_due' => round($dues->sum('due_amount'), 2),
            'providers' => $this->gateways->enabled($branchId)
                ->map(fn (PaymentGatewayConfig $c) => ['provider' => $c->provider, 'simulated' => $c->isSimulated()])
                ->values(),
        ], 'Dues retrieved.');
    }

    /** Receipts, whether taken at the counter or paid online. */
    public function collections(): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $collections = FeeCollection::with(['items.studentFee.feeSubHead'])
            ->where('student_id', $studentId)
            ->orderByDesc('collected_at')
            ->limit(100)
            ->get();

        return ApiResponse::success(
            $collections->map(fn (FeeCollection $c) => [
                'id' => $c->id,
                'receipt_no' => $c->receipt_no,
                'collected_at' => $c->collected_at?->toIso8601String(),
                'total_amount' => (float) $c->total_amount,
                'payment_method' => $c->payment_method,
                'items' => $c->items->map(fn (FeeCollectionItem $i) => [
                    'fee_sub_head_name' => $i->studentFee?->feeSubHead?->name,
                    'amount' => (float) $i->amount,
                    'fine_paid' => (float) $i->fine_paid,
                ])->values(),
            ])->values(),
            'Receipts retrieved.',
        );
    }

    public function pay(Request $request): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'provider' => ['required', Rule::in(PaymentGatewayConfig::PROVIDERS)],
            'items' => ['required', 'array', 'min:1'],
            'items.*.student_fee_id' => ['required', 'integer'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $result = $this->initiator->start(
                branchId: $branchId,
                studentId: $studentId,
                items: $data['items'],
                provider: $data['provider'],
                userId: auth()->id(),
                callbackUrl: route('payments.callback', ['provider' => $data['provider']]),
            );
        } catch (GatewayException $e) {
            return ApiResponse::error($e->getMessage(), 'PAYMENT_INITIATION_FAILED', 422);
        }

        return ApiResponse::success([
            'reference' => $result['intent']->reference,
            'amount' => (float) $result['intent']->amount,
            'redirect_url' => $result['redirect_url'],
        ], 'Payment started.', status: 201);
    }

    /** This student's own online payment attempts, so a failed one is visible rather than silent. */
    public function payments(): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        return ApiResponse::success(
            PaymentIntent::with('feeCollection:id,receipt_no')
                ->where('student_id', $studentId)
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (PaymentIntent $i) => [
                    'reference' => $i->reference,
                    'provider' => $i->provider,
                    'amount' => (float) $i->amount,
                    'status' => $i->status,
                    'receipt_no' => $i->feeCollection?->receipt_no,
                    'created_at' => $i->created_at?->toIso8601String(),
                ])->values(),
            'Payments retrieved.',
        );
    }
}
