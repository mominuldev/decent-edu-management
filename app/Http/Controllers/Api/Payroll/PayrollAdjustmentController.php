<?php

namespace App\Http\Controllers\Api\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Payroll\PayrollAdjustment;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Per-employee, per-month bonuses, allowances, deductions and advances. */
class PayrollAdjustmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PayrollAdjustment::with('employee');

        foreach (['employee_id', 'year', 'month', 'type'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }

        if ($request->query('applied') === 'false') {
            $query->unapplied();
        }

        $page = $query->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 25), 200));

        return ApiResponse::success(
            collect($page->items())->map(fn (PayrollAdjustment $a) => $this->transform($a)),
            'Adjustments retrieved.',
            ['pagination' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ]],
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate($this->rules($branchId));

        $adjustment = PayrollAdjustment::create($data + [
            'branch_id' => $branchId,
            'created_by' => auth()->id(),
        ]);

        return ApiResponse::success(
            $this->transform($adjustment->fresh('employee')),
            'Adjustment added.',
            status: 201,
        );
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $adjustment = PayrollAdjustment::findOrFail($id);

        $this->assertUnapplied($adjustment);

        $adjustment->update($request->validate($this->rules($branchId, partial: true)));

        return ApiResponse::success($this->transform($adjustment->fresh('employee')), 'Adjustment updated.');
    }

    public function destroy(int $id): JsonResponse
    {
        $adjustment = PayrollAdjustment::findOrFail($id);

        $this->assertUnapplied($adjustment);
        $adjustment->delete();

        return ApiResponse::success(null, 'Adjustment removed.');
    }

    /**
     * Once an adjustment has been folded into a generated run, editing it would silently
     * disagree with the payslip already produced. Delete the draft run first.
     */
    private function assertUnapplied(PayrollAdjustment $adjustment): void
    {
        abort_unless(
            $adjustment->applied_run_id === null,
            422,
            'This adjustment has already been applied to a payroll run. Delete that draft run first, then edit it.',
        );
    }

    private function rules(int $branchId, bool $partial = false): array
    {
        $required = $partial ? 'sometimes|required' : 'required';

        return [
            'employee_id' => [$partial ? 'sometimes' : 'required', 'integer', Rule::exists('employees', 'id')->where('branch_id', $branchId)],
            'year' => [$required, 'integer', 'min:2000', 'max:2100'],
            'month' => [$required, 'integer', 'min:1', 'max:12'],
            'type' => [$required, Rule::in(['bonus', 'allowance', 'deduction', 'advance'])],
            'label' => [$required, 'string', 'max:150'],
            'amount' => [$required, 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    private function transform(PayrollAdjustment $a): array
    {
        return [
            'id' => $a->id,
            'employee_id' => $a->employee_id,
            'employee_name' => $a->employee?->name,
            'employee_uid' => $a->employee?->employee_uid,
            'year' => $a->year,
            'month' => $a->month,
            'type' => $a->type,
            'label' => $a->label,
            'amount' => (float) $a->amount,
            'is_credit' => $a->isCredit(),
            'note' => $a->note,
            'applied_run_id' => $a->applied_run_id,
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
