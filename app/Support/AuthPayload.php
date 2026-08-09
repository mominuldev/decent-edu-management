<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Portal\PortalAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;

/**
 * Assembles the session payload the SPA needs after login / on /me:
 * the user, their accessible branches, the active branch, role and permissions.
 */
class AuthPayload
{
    public static function for(User $user, Request $request): array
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
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_path' => $user->avatar_path,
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
            // Present only for guardian/student logins. Its presence is what sends the SPA to
            // /portal instead of the admin dashboard — the same session mechanism either way.
            'portal' => self::portal($user, $active?->id, $permissions->contains('portal.access')),
        ];
    }

    /** @return array{students: array<int, array<string, mixed>>}|null */
    private static function portal(User $user, ?int $branchId, bool $hasAccess): ?array
    {
        if ($branchId === null || ! $hasAccess) {
            return null;
        }

        $accounts = PortalAccount::with('student:id,name,student_uid,photo_path')
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('user_id', $user->id)
            ->where('status', true)
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            return null;
        }

        return [
            'students' => $accounts->map(fn (PortalAccount $a) => [
                'student_id' => $a->student_id,
                'name' => $a->student?->name,
                'student_uid' => $a->student?->student_uid,
                'photo_path' => $a->student?->photo_path,
                'relation' => $a->relation,
            ])->values()->all(),
        ];
    }

    private static function branch(Branch $b): array
    {
        return [
            'id' => $b->id,
            'name' => $b->name,
            'name_bn' => $b->name_bn,
            'code' => $b->code,
            'is_default' => (bool) ($b->pivot->is_default ?? false),
        ];
    }
}
