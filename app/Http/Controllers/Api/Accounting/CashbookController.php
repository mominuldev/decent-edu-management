<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Accounting\LedgerAccount;
use App\Models\Accounting\Voucher;
use App\Models\Accounting\VoucherEntry;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Day-to-day money in and out, for people who are not accountants.
 *
 * Every entry here is a perfectly ordinary voucher — the ledger, trial balance and income
 * statement see them exactly as if an accountant had keyed them. What this adds is a form with
 * five fields instead of a debit/credit grid: recording a ৳400 stationery bill should not
 * require knowing which accounts to touch.
 *
 * Both resources share this controller because they are the same shape mirrored:
 *   expense — Debit the expense account, Credit cash/bank
 *   fund    — Debit cash/bank,           Credit the fund income account
 */
class CashbookController extends Controller
{
    /** GET /accounting/{kind} where kind is expense|fund. */
    public function index(Request $request, string $kind): JsonResponse
    {
        $this->assertKind($kind);

        $query = Voucher::with('createdBy:id,name')
            ->where('kind', $kind)
            ->when($request->boolean('show_removed'), fn ($q) => $q->withTrashed());

        if ($request->filled('from')) {
            $query->whereDate('date', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('date', '<=', $request->query('to'));
        }

        $page = $query->orderByDesc('date')->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 25), 200));

        return ApiResponse::success(
            collect($page->items())->map(fn (Voucher $v) => $this->transform($v)),
            ucfirst($kind).'s retrieved.',
            [
                'pagination' => [
                    'total' => $page->total(),
                    'per_page' => $page->perPage(),
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                ],
                'total_amount' => round((float) (clone $query)->sum('total'), 2),
            ],
        );
    }

    public function store(Request $request, string $kind): JsonResponse
    {
        $this->assertKind($kind);
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(['cash', 'bank'])],
            'note' => ['nullable', 'string', 'max:1000'],
            'contributor' => [$kind === 'fund' ? 'nullable' : 'prohibited', 'string', 'max:255'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $type = $kind === 'expense' ? 'payment' : 'receive';

        $cash = $data['payment_method'] === 'cash'
            ? LedgerAccount::systemAccount($branchId, 'CASH', 'Cash in Hand', 'asset')
            : LedgerAccount::systemAccount($branchId, 'BANK', 'Bank Account', 'asset');

        $counterpart = $kind === 'expense'
            ? LedgerAccount::systemAccount($branchId, 'GEN-EXP', 'General Expenses', 'expense')
            : LedgerAccount::systemAccount($branchId, 'FUND-INC', 'Funds & Grants', 'income');

        $voucher = DB::transaction(function () use ($branchId, $type, $kind, $data, $amount, $cash, $counterpart) {
            $voucher = Voucher::create([
                'branch_id' => $branchId,
                'type' => $type,
                'kind' => $kind,
                'voucher_no' => Voucher::nextNumber($branchId, $type),
                'date' => $data['date'],
                'title' => $data['title'],
                'payment_method' => $data['payment_method'],
                'contributor' => $data['contributor'] ?? null,
                'note' => $data['note'] ?? null,
                'total' => $amount,
                'created_by' => auth()->id(),
            ]);

            // An expense leaves the cash account; a fund arrives in it.
            $debit = $kind === 'expense' ? $counterpart : $cash;
            $credit = $kind === 'expense' ? $cash : $counterpart;

            VoucherEntry::create(['voucher_id' => $voucher->id, 'ledger_account_id' => $debit->id, 'debit' => $amount, 'credit' => 0]);
            VoucherEntry::create(['voucher_id' => $voucher->id, 'ledger_account_id' => $credit->id, 'debit' => 0, 'credit' => $amount]);

            return $voucher;
        });

        return ApiResponse::success($this->transform($voucher), ucfirst($kind).' recorded.', status: 201);
    }

    /**
     * Soft delete. The voucher and its entries stay in the ledger history; the screen simply
     * stops listing it unless "show removed" is on. Reversing it in the accounts is a
     * deliberate accounting act and belongs in a journal voucher, not here.
     */
    public function destroy(string $kind, int $id): JsonResponse
    {
        $this->assertKind($kind);

        Voucher::where('kind', $kind)->findOrFail($id)->delete();

        return ApiResponse::success(null, ucfirst($kind).' removed.');
    }

    public function restore(string $kind, int $id): JsonResponse
    {
        $this->assertKind($kind);

        Voucher::withTrashed()->where('kind', $kind)->findOrFail($id)->restore();

        return ApiResponse::success(null, ucfirst($kind).' restored.');
    }

    private function assertKind(string $kind): void
    {
        abort_unless(in_array($kind, ['expense', 'fund'], true), 404, 'Unknown cashbook type.');
    }

    private function transform(Voucher $v): array
    {
        return [
            'id' => $v->id,
            'voucher_no' => $v->voucher_no,
            'title' => $v->title,
            'amount' => (float) $v->total,
            'date' => $v->date?->toDateString(),
            'payment_method' => $v->payment_method,
            'contributor' => $v->contributor,
            'note' => $v->note,
            'removed' => $v->trashed(),
            'created_by' => $v->createdBy?->name,
            'created_at' => $v->created_at?->toIso8601String(),
        ];
    }
}
