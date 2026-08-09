<?php

namespace App\Models\Payroll;

use App\Models\Accounting\Voucher;
use App\Models\Concerns\BelongsToBranch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One branch-month of payroll. */
class PayrollRun extends Model
{
    use BelongsToBranch, SoftDeletes;

    protected $fillable = [
        'branch_id', 'year', 'month', 'status', 'total_gross', 'total_deductions',
        'total_net', 'employee_count', 'note', 'voucher_id', 'generated_by',
        'approved_by', 'approved_at', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'employee_count' => 'integer',
            'total_gross' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'total_net' => 'decimal:2',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Only a draft can be regenerated or edited; approval posts to the ledger and locks it. */
    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function periodLabel(): string
    {
        return Carbon::create($this->year, $this->month, 1)->format('F Y');
    }

    /** Recompute the header totals from the items actually attached. */
    public function refreshTotals(): void
    {
        $items = $this->items()->get();

        $this->update([
            'employee_count' => $items->count(),
            'total_gross' => round($items->sum(fn (PayrollItem $i) => (float) $i->gross_salary), 2),
            'total_deductions' => round($items->sum(fn (PayrollItem $i) => (float) $i->deduction_total), 2),
            'total_net' => round($items->sum(fn (PayrollItem $i) => (float) $i->net_salary), 2),
        ]);
    }
}
