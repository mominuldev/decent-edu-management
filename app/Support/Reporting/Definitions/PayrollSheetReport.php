<?php

namespace App\Support\Reporting\Definitions;

use App\Models\Payroll\PayrollItem;
use App\Models\Payroll\PayrollRun;
use App\Support\BranchContext;
use App\Support\Reporting\ReportDefinition;
use Illuminate\Validation\Rule;

/** The salary sheet for one payroll run: one row per employee, with branch totals. */
class PayrollSheetReport extends ReportDefinition
{
    public function key(): string
    {
        return 'payroll-sheet';
    }

    public function title(): string
    {
        return 'Payroll Sheet';
    }

    public function rules(): array
    {
        $branchId = app(BranchContext::class)->idOrFail();

        return [
            'payroll_run_id' => ['required', 'integer', Rule::exists('payroll_runs', 'id')->where('branch_id', $branchId)],
        ];
    }

    public function data(array $params): array
    {
        $run = PayrollRun::with(['items.employee.designation'])->findOrFail($params['payroll_run_id']);

        $rows = $run->items
            ->sortBy(fn (PayrollItem $i) => $i->employee?->name)
            ->map(fn (PayrollItem $i) => [
                'employee_uid' => $i->employee?->employee_uid,
                'name' => $i->employee?->name,
                'designation' => $i->employee?->designation?->name,
                'basic_salary' => (float) $i->basic_salary,
                'allowance_total' => (float) $i->allowance_total,
                'gross_salary' => (float) $i->gross_salary,
                'deduction_total' => (float) $i->deduction_total,
                'net_salary' => (float) $i->net_salary,
            ])
            ->values();

        return [
            'run' => [
                'period_label' => $run->periodLabel(),
                'status' => $run->status,
                'employee_count' => $run->employee_count,
                'total_gross' => (float) $run->total_gross,
                'total_deductions' => (float) $run->total_deductions,
                'total_net' => (float) $run->total_net,
            ],
            'rows' => $rows,
            'branch' => $this->branch(),
        ];
    }

    public function pdfView(): ?string
    {
        return 'reports.payroll.sheet';
    }

    public function excelHeadings(): ?array
    {
        return ['Employee ID', 'Name', 'Designation', 'Basic', 'Allowances', 'Gross', 'Deductions', 'Net'];
    }

    public function excelRows(array $data): array
    {
        return $data['rows']->map(fn (array $r) => [
            $r['employee_uid'], $r['name'], $r['designation'],
            $r['basic_salary'], $r['allowance_total'], $r['gross_salary'],
            $r['deduction_total'], $r['net_salary'],
        ])->all();
    }
}
