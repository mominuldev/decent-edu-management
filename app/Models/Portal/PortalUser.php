<?php

namespace App\Models\Portal;

use App\Contracts\HasBranchAccess;
use App\Models\Branch;
use App\Models\Concerns\Auditable;
use App\Models\Organization;
use App\Models\User;
use Database\Factories\Portal\PortalUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A login belonging to a family: a student, or a guardian of one.
 *
 * Deliberately *not* a `User`. Staff and families are separate populations authenticated through
 * separate guards, so an endpoint that forgets its permission gate serves a portal login nothing —
 * `$request->user()` there is a PortalUser, and every staff route rejects one on sight. Under the
 * old model that same forgetfulness leaked branch fee totals and staff contact details to parents.
 *
 * No roles and no permissions: what this account may read is decided entirely by its
 * portal_accounts rows, which is one mechanism to reason about instead of two.
 *
 * No BelongsToBranch trait either — the branch scope is resolved *from* this row at login, so it
 * cannot itself be branch-scoped without a chicken-and-egg problem.
 */
class PortalUser extends Authenticatable implements HasBranchAccess
{
    /** @use HasFactory<PortalUserFactory> */
    use Auditable, HasApiTokens, HasFactory, Notifiable;

    public const TYPES = ['student', 'guardian'];

    protected $table = 'portal_users';

    protected $fillable = [
        'organization_id', 'branch_id', 'type', 'username', 'name', 'email', 'phone',
        'password', 'avatar_path', 'status', 'must_reset_password', 'last_login_at', 'created_by',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Never write raw password hashes into the audit trail. */
    protected array $auditExcept = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => 'boolean',
            'must_reset_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The students this login may read. No row, no access. */
    public function accounts(): HasMany
    {
        return $this->hasMany(PortalAccount::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isStudent(): bool
    {
        return $this->type === 'student';
    }

    public function defaultBranch(): ?Branch
    {
        return $this->branch;
    }

    public function canAccessBranch(int $branchId): bool
    {
        return $this->branch_id === $branchId && (bool) $this->branch?->status;
    }
}
