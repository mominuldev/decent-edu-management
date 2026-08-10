<?php

namespace App\Models\Students;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Portal\PortalUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A family's request for a student to be away, and the decision on it.
 *
 * Approving one writes `leave` into attendance for the days it covers — the status the attendance
 * table has always had and nothing ever set deliberately.
 */
class StudentLeaveRequest extends Model
{
    use Auditable, BelongsToBranch;

    protected $fillable = [
        'branch_id', 'student_id', 'portal_user_id', 'from_date', 'to_date',
        'reason', 'status', 'decision_note', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(PortalUser::class, 'portal_user_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Every date the request covers, inclusive. */
    public function dates(): Collection
    {
        return collect($this->from_date->toPeriod($this->to_date)->toArray());
    }
}
