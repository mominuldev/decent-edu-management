<?php

namespace App\Http\Controllers\Api\Payroll;

use App\Events\PayrollApproved;
use App\Http\Controllers\Controller;
use App\Models\Payroll\PayrollAdjustment;
use App\Models\Payroll\PayrollItem;
use App\Models\Payroll\PayrollRun;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Payroll\PayrollGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Monthly salary runs: generate → review → approve (posts to the GL) → mark paid. */
class PayrollRunController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PayrollRun::query()->withCount('items');

        if ($request->filled('year')) {
            $query->where('year', (int) $request->query('year'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $page = $query->orderByDesc('year')->orderByDesc('month')
            ->paginate(min((int) $request->query('per_page', 25), 200));

        return ApiResponse::success(
            collect($page->items())->map(fn (PayrollRun $r) => $this->summary($r)),
            'Payroll runs retrieved.',
            ['pagination' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ]],
        );
    }

    /**
     * Generate (or top up) the run for a month. Safe to call repeatedly: employees already
     * on the run keep their existing figures, and only newcomers are added.
     */
    public function generate(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $result = (new PayrollGenerator($branchId))->generate($data['year'], $data['month'], auth()->id());

        return ApiResponse::success(
            $this->summary($result['run']) + ['added' => $result['added'], 'skipped' => $result['skipped']],
            $result['added'] === 0
                ? 'No new employees to add — this run is already up to date.'
                : "{$result['added']} employee(s) added to {$result['run']->periodLabel()}.",
        );
    }

    public function show(int $id): JsonResponse
    {
        $run = PayrollRun::with(['items.employee.designation', 'voucher'])->findOrFail($id);

        return ApiResponse::success([
            ...$this->summary($run),
            'voucher_no' => $run->voucher?->voucher_no,
            'items' => $run->items->map(fn (PayrollItem $i) => [
                'id' => $i->id,
                'employee_id' => $i->employee_id,
                'employee_name' => $i->employee?->name,
                'employee_uid' => $i->employee?->employee_uid,
                'employee_type' => $i->employee?->employee_type,
                'designation' => $i->employee?->designation?->name,
                'basic_salary' => (float) $i->basic_salary,
                'allowance_total' => (float) $i->allowance_total,
                'deduction_total' => (float) $i->deduction_total,
                'gross_salary' => (float) $i->gross_salary,
                'net_salary' => (float) $i->net_salary,
                'allowances' => $i->allowances ?? [],
                'deductions' => $i->deductions ?? [],
            ])->values(),
        ], 'Payroll run retrieved.');
    }

    /** Approve: locks the run and posts its payment voucher to the ledger. */
    public function approve(int $id): JsonResponse
    {
        $run = PayrollRun::with('items')->findOrFail($id);

        abort_unless($run->status === 'draft', 422, "This run is already {$run->status}.");
        abort_if($run->items()->count() === 0, 422, 'There is nothing to approve — this run has no employees.');

        $run->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        PayrollApproved::dispatch($run->fresh('items'));

        return ApiResponse::success($this->summary($run->fresh('voucher')), 'Payroll approved and posted to the ledger.');
    }

    /** Mark an approved run as paid out. */
    public function markPaid(int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        abort_unless($run->status === 'approved', 422, 'Only an approved run can be marked paid.');

        $run->update(['status' => 'paid', 'paid_at' => now()]);

        return ApiResponse::success($this->summary($run), 'Payroll marked as paid.');
    }

    /** Discard a draft. Approved runs are ledger-posted and must not disappear. */
    public function destroy(int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        abort_unless($run->isEditable(), 422, 'An approved run cannot be deleted — it is posted to the ledger.');

        // Release its adjustments so they are picked up by the next run for that month.
        PayrollAdjustment::where('applied_run_id', $run->id)->update(['applied_run_id' => null]);
        $run->items()->delete();

        // Hard delete, not soft: the (branch, year, month) unique index does not exclude
        // soft-deleted rows, so a tombstone would permanently block regenerating that month.
        // A draft carries no ledger posting, so there is nothing here worth keeping.
        $run->forceDelete();

        return ApiResponse::success(null, 'Draft payroll run deleted.');
    }

    private function summary(PayrollRun $run): array
    {
        return [
            'id' => $run->id,
            'year' => $run->year,
            'month' => $run->month,
            'period_label' => $run->periodLabel(),
            'status' => $run->status,
            'employee_count' => $run->employee_count,
            'total_gross' => (float) $run->total_gross,
            'total_deductions' => (float) $run->total_deductions,
            'total_net' => (float) $run->total_net,
            'approved_at' => $run->approved_at?->toIso8601String(),
            'paid_at' => $run->paid_at?->toIso8601String(),
            'created_at' => $run->created_at?->toIso8601String(),
        ];
    }
}
