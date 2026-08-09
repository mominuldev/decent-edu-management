<?php

namespace App\Http\Controllers\Api\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use App\Services\Payment\GatewayException;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentSettlement;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Payments\PaymentInitiator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Office-side view of online payments, and the reconciliation screen the plan calls for: the
 * `unreconciled` filter lists intents where money moved but no receipt exists, which is the only
 * state that needs a person.
 */
class PaymentIntentController extends Controller
{
    public function __construct(
        private readonly PaymentInitiator $initiator,
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentSettlement $settlement,
    ) {}

    public function index(Request $request): JsonResponse
    {
        app(BranchContext::class)->idOrFail();

        $query = PaymentIntent::with(['student:id,name,student_uid', 'feeCollection:id,receipt_no'])
            ->when($request->boolean('unreconciled'), fn ($q) => $q->unreconciled())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('provider'), fn ($q) => $q->where('provider', $request->query('provider')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('to')))
            ->orderByDesc('id');

        $page = $query->paginate(min((int) $request->query('per_page', 25), 200));

        return ApiResponse::success(
            collect($page->items())->map(fn (PaymentIntent $i) => $this->transform($i)),
            'Payments retrieved.',
            [
                'pagination' => [
                    'total' => $page->total(),
                    'per_page' => $page->perPage(),
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                ],
                'unreconciled_count' => PaymentIntent::query()->unreconciled()->count(),
            ],
        );
    }

    public function show(int $id): JsonResponse
    {
        $intent = PaymentIntent::with(['student:id,name,student_uid', 'feeCollection:id,receipt_no', 'initiatedBy:id,name'])
            ->findOrFail($id);

        return ApiResponse::success($this->transform($intent) + [
            'items' => $intent->items,
            'payload' => $intent->payload,
        ], 'Payment retrieved.');
    }

    /** Which providers this branch can actually charge through right now. */
    public function providers(): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        return ApiResponse::success(
            $this->gateways->enabled($branchId)->map(fn ($c) => [
                'provider' => $c->provider,
                'mode' => $c->mode,
                'simulated' => $c->isSimulated(),
            ])->values(),
            'Providers retrieved.',
        );
    }

    /** Start a payment on a payer's behalf — the office hands over the returned link. */
    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('branch_id', $branchId)],
            'provider' => ['required', Rule::in(PaymentGatewayConfig::PROVIDERS)],
            'items' => ['required', 'array', 'min:1'],
            'items.*.student_fee_id' => ['required', 'integer'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $result = $this->initiator->start(
                branchId: $branchId,
                studentId: $data['student_id'],
                items: $data['items'],
                provider: $data['provider'],
                userId: auth()->id(),
                callbackUrl: route('payments.callback', ['provider' => $data['provider']]),
            );
        } catch (GatewayException $e) {
            return ApiResponse::error($e->getMessage(), 'PAYMENT_INITIATION_FAILED', 422);
        }

        return ApiResponse::success([
            ...$this->transform($result['intent']),
            'redirect_url' => $result['redirect_url'],
        ], 'Payment started.', status: 201);
    }

    /**
     * Try again to turn a paid-but-unreceipted payment into a receipt — after, say, the counter
     * collection that blocked it has been reversed.
     */
    public function resettle(int $id): JsonResponse
    {
        $intent = PaymentIntent::findOrFail($id);

        $intent = $this->initiator->retrySettlement($intent, $this->settlement);

        return ApiResponse::success(
            $this->transform($intent->fresh(['student:id,name,student_uid', 'feeCollection:id,receipt_no'])),
            $intent->fee_collection_id ? 'Receipt created.' : 'Still unreconciled: '.$intent->failure_reason,
        );
    }

    private function transform(PaymentIntent $i): array
    {
        return [
            'id' => $i->id,
            'reference' => $i->reference,
            'provider' => $i->provider,
            'provider_ref' => $i->provider_ref,
            'student_id' => $i->student_id,
            'student_name' => $i->relationLoaded('student') ? $i->student?->name : null,
            'student_uid' => $i->relationLoaded('student') ? $i->student?->student_uid : null,
            'amount' => (float) $i->amount,
            'status' => $i->status,
            'failure_reason' => $i->failure_reason,
            'receipt_no' => $i->relationLoaded('feeCollection') ? $i->feeCollection?->receipt_no : null,
            'fee_collection_id' => $i->fee_collection_id,
            'reconciled' => $i->fee_collection_id !== null,
            'paid_at' => $i->paid_at?->toIso8601String(),
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
