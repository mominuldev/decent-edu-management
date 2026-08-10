<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Portal\PortalAccount;
use App\Models\Portal\PortalUser;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;

/**
 * Assembles the session payload the SPA needs after login / on /me:
 * the user, their accessible branches, the active branch, role and permissions.
 *
 * The same envelope covers both populations, so the SPA has one shape to parse. A portal login
 * fills in the `portal` key and leaves roles and permissions empty — what it may read is decided
 * by its portal_accounts rows, not by a permission list.
 */
class AuthPayload
{
    public static function for(Authenticatable $user, Request $request): array
    {
        return $user instanceof PortalUser
            ? self::forPortalUser($user)
            : self::forStaff($user, $request);
    }

    private static function forStaff(User $user, Request $request): array
    {
        $branches = $user->branches()->where('branches.status', true)->get();
        $activeId = $request->session()->get('active_branch_id');
        $active = $branches->firstWhere('id', $activeId) ?? $branches->first();

        // Roles/permissions are branch-scoped (spatie teams: team_id = branch id).
        app(PermissionRegistrar::class)->setPermissionsTeamId($active?->id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $roleName = $user->getRoleNames()->first();
        $isSuper = $roleName === 'Super Admin';
        $permissions = $user->getAllPermissions()->pluck('name');

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => null,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_path' => $user->avatar_path,
                'type' => 'staff',
                'role' => $roleName,
                'is_super_admin' => $isSuper,
                'must_reset_password' => $user->must_reset_password,
            ],
            'organization' => $user->organization
                ? ['id' => $user->organization->id, 'name' => $user->organization->name]
                : null,
            'active_branch' => $active ? self::branch($active) : null,
            'branches' => $branches->map(fn (Branch $b) => self::branch($b))->values(),
            'permissions' => $isSuper ? ['*'] : $permissions->values(),
            'portal' => null,
        ];
    }

    /**
     * A portal login reaches exactly one branch and holds no permissions at all. The presence of
     * the `portal` key is what sends the SPA to /portal instead of the admin dashboard — the same
     * session mechanism either way.
     */
    private static function forPortalUser(PortalUser $user): array
    {
        $branch = $user->branch;

        $accounts = PortalAccount::with('student:id,name,student_uid,photo_path')
            ->withoutBranchScope()
            ->where('branch_id', $user->branch_id)
            ->where('portal_user_id', $user->id)
            ->where('status', true)
            ->orderBy('id')
            ->get();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_path' => $user->avatar_path,
                'type' => $user->type,
                'role' => null,
                'is_super_admin' => false,
                'must_reset_password' => $user->must_reset_password,
            ],
            'organization' => $user->organization
                ? ['id' => $user->organization->id, 'name' => $user->organization->name]
                : null,
            'active_branch' => $branch ? self::branch($branch, true) : null,
            'branches' => $branch ? [self::branch($branch, true)] : [],
            'permissions' => [],
            'portal' => [
                'students' => $accounts->map(fn (PortalAccount $a) => [
                    'student_id' => $a->student_id,
                    'name' => $a->student?->name,
                    'student_uid' => $a->student?->student_uid,
                    'photo_path' => $a->student?->photo_path,
                    'relation' => $a->relation,
                ])->values()->all(),
            ],
        ];
    }

    private static function branch(Branch $b, bool $isDefault = false): array
    {
        return [
            'id' => $b->id,
            'name' => $b->name,
            'name_bn' => $b->name_bn,
            'code' => $b->code,
            'is_default' => $isDefault || (bool) ($b->pivot->is_default ?? false),
        ];
    }
}
