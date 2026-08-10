<?php

namespace App\Models\Imports;

use App\Models\Concerns\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One queued bulk import. See the migration for why these do not run in the request.
 */
class ImportBatch extends Model
{
    use BelongsToBranch;

    public const TYPES = ['students', 'teachers', 'staff'];

    /** Rows above this are rejected outright rather than queued — a sanity bound, not a page size. */
    public const MAX_ROWS = 5000;

    protected $fillable = [
        'branch_id', 'type', 'status', 'total_rows', 'processed_rows',
        'created_count', 'failed_count', 'rows', 'context', 'errors',
        'error_message', 'requested_by', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'rows' => 'array',
            'context' => 'array',
            'errors' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['completed', 'failed'], true);
    }

    /**
     * The client-facing shape.
     *
     * `summary` and `failed` are kept at the top level because that is what the synchronous
     * endpoints returned before this became a queued operation — a client that only ever imports
     * small batches on a `sync` queue sees no difference at all. The `rows` payload is never
     * echoed back: it can be thousands of records, and the caller just sent it.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'total_rows' => $this->total_rows,
            'processed_rows' => $this->processed_rows,
            'error_message' => $this->error_message,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'summary' => [
                'total' => $this->total_rows,
                'created_count' => $this->created_count,
                'failed_count' => $this->failed_count,
            ],
            'failed' => $this->errors ?? [],
        ];
    }
}
