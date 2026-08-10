<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Contracts\HasBranchAccess;
use App\Models\Concerns\Auditable;
use App\Models\Hr\Employee;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['organization_id', 'name', 'email', 'phone', 'password', 'avatar_path', 'status', 'must_reset_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasBranchAccess
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable;

    /** Never write raw password hashes into the audit trail. */
    protected array $auditExcept = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => 'boolean',
            'must_reset_password' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withPivot('is_default')->withTimestamps();
    }

    /**
     * The employment record this login belongs to, within the active branch.
     *
     * `employees` is branch-scoped and `users` is not — one person can hold a login that reaches
     * several branches while being employed by one of them. So this is resolved through the scope
     * rather than declared as a plain hasOne: asking "which employee is this" is only meaningful
     * once you have said "in which branch".
     *
     * Returns null for anyone with no employment record — an owner, a bookkeeper, a system
     * account. Callers must handle that rather than assuming every login is a member of staff.
     */
    public function currentEmployee(): ?Employee
    {
        return Employee::where('user_id', $this->id)->first();
    }

    /**
     * The branches this user may actually act in.
     *
     * Both questions below are asked of this one query so they cannot disagree. They used to:
     * `canAccessBranch()` required an enabled branch while `defaultBranch()` did not, so disabling
     * a campus left anyone pinned to it still working inside it — invisibly, because AuthPayload
     * filters by status and the SPA therefore showed no branch selected at all.
     */
    public function accessibleBranches(): BelongsToMany
    {
        return $this->branches()->where('branches.status', true);
    }

    /** The branch this user lands on by default (pinned, else first). */
    public function defaultBranch(): ?Branch
    {
        return $this->accessibleBranches()->orderByDesc('branch_user.is_default')->first();
    }

    public function canAccessBranch(int $branchId): bool
    {
        return $this->accessibleBranches()->where('branches.id', $branchId)->exists();
    }
}
