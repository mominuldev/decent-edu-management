<?php

namespace App\Http\Controllers\Api\Fees;

use App\Http\Controllers\Controller;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\FeeCollectionItem;
use App\Models\Students\Student;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Fees\FeeCollectionException;
use App\Support\Fees\FeeCollector;
use App\Support\Fees\StudentDues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class FeeCollectionController extends Controller
{
    public function __construct(private readonly FeeCollector $collector) {}

    /** Outstanding student_fees for one student — the dues list a collection is built from. */
    public function dues(int $studentId): JsonResponse
    {
        app(BranchContext::class)->idOrFail();
        Student::findOrFail($studentId);

        return ApiResponse::success(StudentDues::forStudent($studentId), 'Dues retrieved.');
    }

    public function index(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $query = FeeCollection::with('student')->orderByDesc('collected_at');

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->integer('student_id'));
        }
        if ($request->filled('from')) {
            $query->whereDate('collected_at', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('collected_at', '<=', $request->date('to'));
        }

        $perPage = min((int) $request->query('per_page', 25), 200);
        $page = $query->paginate($perPage);

        return ApiResponse::success(
            collect($page->items())->map(fn (FeeCollection $c) => $this->transform($c)),
            'Collections retrieved.',
            ['pagination' => ['total' => $page->total(), 'per_page' => $page->perPage(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]],
        );
    }

    public function show(int $id): JsonResponse
    {
        $collection = FeeCollection::with(['student', 'items.studentFee.feeSubHead.feeHead', 'voucher'])->findOrFail($id);

        return ApiResponse::success([
            ...$this->transform($collection),
            'items' => $collection->items->map(fn (FeeCollectionItem $i) => [
                'fee_head_name' => $i->studentFee->feeSubHead->feeHead?->name,
                'fee_sub_head_name' => $i->studentFee->feeSubHead->name,
                'amount' => $i->amount,
                'fine_paid' => $i->fine_paid,
            ]),
            'voucher_no' => $collection->voucher?->voucher_no,
        ], 'Receipt retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('branch_id', $branchId)],
            'paid_at' => ['nullable', 'date'],
            'payment_method' => ['required', Rule::in(['cash', 'bank', 'mobile_banking', 'cheque'])],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.student_fee_id' => ['required', 'integer', Rule::exists('student_fees', 'id')->where('branch_id', $branchId)],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $paidAt = $data['paid_at'] ?? now();
        $paidAt = $paidAt instanceof Carbon ? $paidAt : Carbon::parse($paidAt);

        // Building the receipt lives in FeeCollector, shared with online payment settlement, so
        // a gateway payment and a counter payment cannot drift apart.
        try {
            $collection = $this->collector->collect(
                branchId: $branchId,
                studentId: $data['student_id'],
                items: $data['items'],
                paymentMethod: $data['payment_method'],
                paidAt: $paidAt,
                note: $data['note'] ?? null,
                collectedBy: auth()->id(),
            );
        } catch (FeeCollectionException $e) {
            abort(422, $e->getMessage());
        }

        return ApiResponse::success($this->transform($collection->fresh('voucher')), 'Fee collected.', status: 201);
    }

    private function transform(FeeCollection $c): array
    {
        return [
            'id' => $c->id,
            'student_id' => $c->student_id,
            'student_name' => $c->student?->name,
            'receipt_no' => $c->receipt_no,
            'collected_at' => $c->collected_at?->toISOString(),
            'total_amount' => $c->total_amount,
            'payment_method' => $c->payment_method,
            'note' => $c->note,
            'voucher_id' => $c->voucher_id,
        ];
    }
}
