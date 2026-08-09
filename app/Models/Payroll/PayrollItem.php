<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Hr\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One employee's payslip line within a run. */
class PayrollItem extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id', 'payroll_run_id', 'employee_id', 'basic_salary', 'allowance_total',
        'deduction_total', 'gross_salary', 'net_salary', 'allowances', 'deductions', 'note',
    ];

    protected function casts(): array
    {
        return [
            'basic_salary' => 'decimal:2',
            'allowance_total' => 'decimal:2',
            'deduction_total' => 'decimal:2',
            'gross_salary' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'allowances' => 'array',
            'deductions' => 'array',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
