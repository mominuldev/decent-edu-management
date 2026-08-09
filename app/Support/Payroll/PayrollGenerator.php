<?php

namespace App\Support\Payroll;

use App\Models\Hr\Employee;
use App\Models\Payroll\PayrollAdjustment;
use App\Models\Payroll\PayrollItem;
use App\Models\Payroll\PayrollRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds a branch-month of payroll from the employee roster plus that month's adjustments.
 *
 * Re-running a month is safe and expected: employees already on the run are left alone, so
 * a run generated before three new hires arrived can be topped up without double-paying
 * anyone. Only a draft run may be generated into — once approved it is posted to the ledger
 * and frozen.
 */
class PayrollGenerator
{
    public function __construct(private readonly int $branchId) {}

    /**
     * @return array{run: PayrollRun, added: int, skipped: int}
     */
    public function generate(int $year, int $month, ?int $userId = null): array
    {
        $run = PayrollRun::firstOrCreate(
            ['branch_id' => $this->branchId, 'year' => $year, 'month' => $month],
            ['status' => 'draft', 'generated_by' => $userId],
        );

        abort_unless(
            $run->isEditable(),
            422,
            "Payroll for {$run->periodLabel()} has already been approved and can no longer be regenerated.",
        );

        // Anyone employed during the month: excludes people who had already left before it
        // started, and people not yet hired when it ended.
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $employees = Employee::query()
            ->where('status', 'active')
            ->whereDate('joining_date', '<=', $periodEnd)
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhereDate('leaving_date', '>=', $periodStart))
            ->orderBy('name')
            ->get();

        $existing = $run->items()->pluck('employee_id')->flip();

        $adjustments = PayrollAdjustment::query()
            ->forPeriod($year, $month)
            ->unapplied()
            ->get()
            ->groupBy('employee_id');

        $added = 0;
        $skipped = 0;

        DB::transaction(function () use ($employees, $existing, $adjustments, $run, &$added, &$skipped) {
            foreach ($employees as $employee) {
                if ($existing->has($employee->id)) {
                    $skipped++;

                    continue;
                }

                $this->createItem($run, $employee, $adjustments->get($employee->id, collect()));
                $added++;
            }

            $run->refreshTotals();
        });

        return ['run' => $run->fresh('items'), 'added' => $added, 'skipped' => $skipped];
    }

    /** @param  Collection<int, PayrollAdjustment>  $adjustments */
    private function createItem(PayrollRun $run, Employee $employee, $adjustments): void
    {
        $basic = round((float) ($employee->monthly_salary ?? 0), 2);

        $allowances = [];
        $deductions = [];

        foreach ($adjustments as $adjustment) {
            $line = [
                'label' => $adjustment->label,
                'amount' => round((float) $adjustment->amount, 2),
                'type' => $adjustment->type,
                'adjustment_id' => $adjustment->id,
            ];

            if ($adjustment->isCredit()) {
                $allowances[] = $line;
            } else {
                $deductions[] = $line;
            }
        }

        $allowanceTotal = round(array_sum(array_column($allowances, 'amount')), 2);
        $deductionTotal = round(array_sum(array_column($deductions, 'amount')), 2);
        $gross = round($basic + $allowanceTotal, 2);

        PayrollItem::create([
            'branch_id' => $run->branch_id,
            'payroll_run_id' => $run->id,
            'employee_id' => $employee->id,
            'basic_salary' => $basic,
            'allowance_total' => $allowanceTotal,
            'deduction_total' => $deductionTotal,
            'gross_salary' => $gross,
            // Net can legitimately go negative when an advance exceeds the month's pay;
            // that is a real recoverable balance, not a data error, so it is not clamped.
            'net_salary' => round($gross - $deductionTotal, 2),
            'allowances' => $allowances,
            'deductions' => $deductions,
        ]);

        // Stamp the adjustments so a later regeneration can't apply them a second time.
        PayrollAdjustment::whereIn('id', array_column(array_merge($allowances, $deductions), 'adjustment_id'))
            ->update(['applied_run_id' => $run->id]);
    }
}
