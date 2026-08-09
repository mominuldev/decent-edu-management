<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Hr\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A one-off bonus, allowance, deduction or advance for one employee in one month.
 * Folded into that month's payroll item when the run is generated.
 */
class PayrollAdjustment extends Model
{
    use BelongsToBranch, SoftDeletes;

    /** Types that increase pay; everything else reduces it. */
    public const CREDIT_TYPES = ['bonus', 'allowance'];

    protected $fillable = [
        'branch_id', 'employee_id', 'year', 'month', 'type', 'label',
        'amount', 'note', 'applied_run_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCredit(): bool
    {
        return in_array($this->type, self::CREDIT_TYPES, true);
    }

    /** Not yet consumed by a generated run. */
    public function scopeUnapplied(Builder $query): Builder
    {
        return $query->whereNull('applied_run_id');
    }

    public function scopeForPeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->where('year', $year)->where('month', $month);
    }
}
