<?php

namespace App\Models\Messaging;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A bulk marketing send: who it goes to, and whether it has gone. */
class Campaign extends Model
{
    use BelongsToBranch, SoftDeletes;

    protected $fillable = [
        'branch_id', 'name', 'body', 'audience_type', 'audience_filter', 'status',
        'scheduled_at', 'sent_at', 'recipient_count', 'estimated_cost', 'sms_batch_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'audience_filter' => 'array',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'estimated_cost' => 'decimal:2',
            'recipient_count' => 'integer',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(SmsBatch::class, 'sms_batch_id');
    }

    /** Only a campaign that has not gone out can still be edited or sent. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled'], true);
    }
}
