<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Portal\PortalAccount;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\PermissionRegistrar;

/**
 * Office side of the portal: issuing and revoking guardian/student logins.
 *
 * A portal login is an ordinary user carrying the "Guardian" role — whose only permission is
 * portal.access — plus a portal_accounts row per student they may see. Credentials are issued
 * here by branch staff; the sign-in flow itself is untouched (improvement plan A2).
 */
class PortalAccountController extends Controller
{
    public const ROLE = 'Guardian';

    public function index(Request $request): JsonResponse
    {
        app(BranchContext::class)->idOrFail();

        $accounts = PortalAccount::with(['user:id,name,email,phone,status', 'student:id,name,student_uid'])
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->query('q').'%';
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term))
                    ->orWhereHas('student', fn ($s) => $s->where('name', 'like', $term)->orWhere('student_uid', 'like', $term));
            })
            ->orderByDesc('id')
            ->get();

        return ApiResponse::success($accounts->map(fn (PortalAccount $a) => $this->transform($a)), 'Portal accounts retrieved.');
    }

    /**
     * Create the login (or link an existing one) and grant it this student. Returns the temporary
     * password once — the same contract as UserController::store.
     */
    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:20'],
            'relation' => ['required', Rule::in(PortalAccount::RELATIONS)],
        ]);

        $orgId = auth()->user()->organization_id;
        $existing = User::where('email', $data['email'])->first();

        // A guardian with two children reuses one login rather than getting a second account.
        if ($existing && $existing->organization_id !== $orgId) {
            return ApiResponse::error('That email already belongs to another organisation.', 'EMAIL_TAKEN', 422);
        }

        $temporaryPassword = $existing ? null : Str::password(12);

        $account = DB::transaction(function () use ($data, $branchId, $orgId, $existing, $temporaryPassword) {
            $user = $existing ?? User::create([
                'organization_id' => $orgId,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($temporaryPassword),
                'status' => true,
                'must_reset_password' => true,
            ]);

            // Portal users belong to exactly one branch and hold exactly one role.
            $user->branches()->syncWithoutDetaching([$branchId => ['is_default' => true]]);
            app(PermissionRegistrar::class)->setPermissionsTeamId($branchId);
            $user->unsetRelation('roles');
            $user->syncRoles([self::ROLE]);

            return PortalAccount::firstOrCreate(
                ['user_id' => $user->id, 'student_id' => $data['student_id']],
                ['branch_id' => $branchId, 'relation' => $data['relation'], 'status' => true, 'created_by' => auth()->id()],
            );
        });

        $payload = $this->transform($account->fresh(['user:id,name,email,phone,status', 'student:id,name,student_uid']));
        $payload['temporary_password'] = $temporaryPassword;

        return ApiResponse::success(
            $payload,
            $temporaryPassword
                ? 'Portal login created. Temporary password: '.$temporaryPassword.' — it will not be shown again.'
                : 'Existing login linked to this student.',
            status: 201,
        );
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $account = PortalAccount::findOrFail($id);

        $data = $request->validate([
            'relation' => ['sometimes', Rule::in(PortalAccount::RELATIONS)],
            'status' => ['sometimes', 'boolean'],
        ]);

        $account->update($data);

        return ApiResponse::success(
            $this->transform($account->fresh(['user:id,name,email,phone,status', 'student:id,name,student_uid'])),
            'Portal account updated.',
        );
    }

    public function resetPassword(int $id): JsonResponse
    {
        $account = PortalAccount::with('user')->findOrFail($id);
        $password = Str::password(12);

        $account->user->update(['password' => Hash::make($password), 'must_reset_password' => true]);

        return ApiResponse::success(
            ['temporary_password' => $password],
            'New password: '.$password.' — it will not be shown again.',
        );
    }

    /**
     * Revoke access to this student. The login itself survives, because it may still be linked to
     * a sibling; it is deactivated only once nothing is left for it to see.
     */
    public function destroy(int $id): JsonResponse
    {
        $account = PortalAccount::with('user')->findOrFail($id);
        $user = $account->user;

        DB::transaction(function () use ($account, $user) {
            $account->delete();

            $remaining = PortalAccount::withoutBranchScope()->where('user_id', $user->id)->count();
            if ($remaining === 0) {
                $user->update(['status' => false]);
            }
        });

        return ApiResponse::success(null, 'Portal access revoked.');
    }

    private function transform(PortalAccount $a): array
    {
        return [
            'id' => $a->id,
            'student_id' => $a->student_id,
            'student_name' => $a->student?->name,
            'student_uid' => $a->student?->student_uid,
            'user_id' => $a->user_id,
            'name' => $a->user?->name,
            'email' => $a->user?->email,
            'phone' => $a->user?->phone,
            'relation' => $a->relation,
            'status' => $a->status && (bool) $a->user?->status,
            'last_login_at' => $a->last_login_at?->toIso8601String(),
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
