<?php

namespace App\Models\Accounting;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $date
 */
class Voucher extends Model
{
    use Auditable, BelongsToBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'type', 'voucher_no', 'date', 'note', 'total', 'created_by',
        'kind', 'title', 'payment_method', 'contributor',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'total' => 'decimal:2'];
    }

    /**
     * @return HasMany<VoucherEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(VoucherEntry::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Next sequential voucher number for a branch+type, e.g. "RV-000001". */
    public static function nextNumber(int $branchId, string $type): string
    {
        $prefix = ['receive' => 'RV', 'payment' => 'PV', 'contra' => 'CV', 'journal' => 'JV'][$type];
        $count = static::withoutBranchScope()->where('branch_id', $branchId)->where('type', $type)->count();

        return sprintf('%s-%06d', $prefix, $count + 1);
    }
}
