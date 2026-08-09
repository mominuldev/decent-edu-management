<?php

namespace App\Models\Payments;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Fees\FeeCollection;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PaymentIntent extends Model
{
    use BelongsToBranch, HasFactory;

    /** Statuses past which a webhook must not move the intent again. */
    public const TERMINAL = ['succeeded', 'failed', 'cancelled'];

    protected $fillable = [
        'branch_id', 'student_id', 'provider', 'reference', 'provider_ref', 'amount', 'status',
        'items', 'payload', 'failure_reason', 'fee_collection_id', 'initiated_by', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'items' => 'array',
            'payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feeCollection(): BelongsTo
    {
        return $this->belongsTo(FeeCollection::class);
    }

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL, true);
    }

    /**
     * Money left the payer but no receipt exists on our side — the only rows that need a human.
     * Also catches an intent stuck in `processing`, which means the provider acknowledged the
     * payment and we never heard how it ended.
     */
    public function scopeUnreconciled(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(fn (Builder $s) => $s->where('status', 'succeeded')->whereNull('fee_collection_id'))
                ->orWhere('status', 'processing');
        });
    }

    /** Merchant-side id echoed back by the provider. Globally unique — the webhook has no branch. */
    public static function newReference(int $branchId): string
    {
        return sprintf('PI-%d-%s', $branchId, strtoupper(Str::random(12)));
    }
}
