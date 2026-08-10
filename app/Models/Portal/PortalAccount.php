<?php

namespace App\Models\Portal;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The whole authorisation model for the guardian/student portal: a link between a portal login and
 * one student. No row, no access — EnsurePortalScope resolves the student from here and nowhere
 * else.
 *
 * A guardian with two children has two rows against one PortalUser; a student's own login has a
 * single row with relation `self`.
 */
class PortalAccount extends Model
{
    use BelongsToBranch, HasFactory;

    public const RELATIONS = ['self', 'father', 'mother', 'guardian'];

    protected $fillable = ['branch_id', 'portal_user_id', 'student_id', 'relation', 'status', 'last_login_at', 'created_by'];

    protected function casts(): array
    {
        return ['status' => 'boolean', 'last_login_at' => 'datetime'];
    }

    public function portalUser(): BelongsTo
    {
        return $this->belongsTo(PortalUser::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** The member of staff who issued the link — a `users` row, not a portal one. */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
