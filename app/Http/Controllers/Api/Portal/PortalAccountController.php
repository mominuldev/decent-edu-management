<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Portal\PortalAccount;
use App\Models\Portal\PortalUser;
use App\Models\Students\Student;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Office side of the portal: issuing and revoking student and guardian logins.
 *
 * A portal login is a `portal_users` row — not a `users` one — plus a portal_accounts row per
 * student it may see. Both kinds of family login live in that one table and differ only in `type`;
 * a student's own login is the one whose relation is `self`.
 *
 * Credentials are issued here by branch staff. There is no self-registration and no password-reset
 * email: most of these accounts have no email address, so a forgotten password is handled at the
 * office counter through `resetPassword` below.
 */
class PortalAccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        app(BranchContext::class)->idOrFail();

        $accounts = PortalAccount::with(['portalUser', 'student:id,name,student_uid'])
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('type'), fn ($q) => $q->whereHas(
                'portalUser', fn ($u) => $u->where('type', $request->query('type'))
            ))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->query('q').'%';
                $q->where(fn ($w) => $w
                    ->whereHas('portalUser', fn ($u) => $u
                        ->where('name', 'like', $term)
                        ->orWhere('username', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term))
                    ->orWhereHas('student', fn ($s) => $s
                        ->where('name', 'like', $term)
                        ->orWhere('student_uid', 'like', $term)));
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
        // The branch is the authority on which organisation this login belongs to; the issuing
        // administrator may be a Super Admin who sits above every one of them.
        $orgId = Branch::find($branchId)?->organization_id ?? $request->user()->organization_id;

        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:120'],
            // Optional: derived from the student's UID or the guardian's phone when left out.
            'username' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._@-]+$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:20'],
            'relation' => ['required', Rule::in(PortalAccount::RELATIONS)],
        ]);

        $student = Student::findOrFail($data['student_id']);
        $type = $data['relation'] === 'self' ? 'student' : 'guardian';
        $username = $data['username'] ?? $this->deriveUsername($type, $student, $data['phone'] ?? null, $data['email'] ?? null);

        // A guardian with two children gets one login, not two — issuing against a username or
        // email that already exists links the second child rather than creating a second account.
        $existing = PortalUser::where('organization_id', $orgId)
            ->where(fn ($q) => $q
                ->where('username', $username)
                ->when(filled($data['email'] ?? null), fn ($w) => $w->orWhere('email', $data['email'])))
            ->first();

        if ($existing && $existing->branch_id !== $branchId) {
            return ApiResponse::error('That login belongs to another branch.', 'LOGIN_TAKEN', 422);
        }

        $temporaryPassword = $existing ? null : Str::password(12);

        $account = DB::transaction(function () use ($data, $branchId, $orgId, $type, $username, $temporaryPassword, $existing, $request) {
            $user = $existing ?? PortalUser::create([
                'organization_id' => $orgId,
                'branch_id' => $branchId,
                'type' => $type,
                'username' => $this->unique($orgId, $username),
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'password' => $temporaryPassword,
                'status' => true,
                'must_reset_password' => true,
                'created_by' => $request->user()->id,
            ]);

            // Re-linking a child to a login that was deactivated when its last one was revoked
            // should bring the login back, not leave a row nobody can sign in to.
            if ($existing && ! $existing->status) {
                $existing->update(['status' => true]);
            }

            return PortalAccount::firstOrCreate(
                ['portal_user_id' => $user->id, 'student_id' => $data['student_id']],
                [
                    'branch_id' => $branchId,
                    'relation' => $data['relation'],
                    'status' => true,
                    'created_by' => $request->user()->id,
                ],
            );
        });

        $fresh = $account->fresh(['portalUser', 'student:id,name,student_uid']);
        $payload = $this->transform($fresh);
        $payload['temporary_password'] = $temporaryPassword;

        return ApiResponse::success(
            $payload,
            $temporaryPassword
                ? 'Portal login created. Username '.$fresh->portalUser?->username.', temporary password: '
                    .$temporaryPassword.' — it will not be shown again.'
                : 'Existing login linked to this student.',
            status: 201,
        );
    }

    /**
     * Give an existing login sight of another child, so a guardian with three children signs in
     * once rather than three times.
     */
    public function link(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'portal_user_id' => ['required', 'integer', Rule::exists('portal_users', 'id')->where('branch_id', $branchId)],
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('branch_id', $branchId)],
            'relation' => ['required', Rule::in(PortalAccount::RELATIONS)],
        ]);

        $account = PortalAccount::firstOrCreate(
            ['portal_user_id' => $data['portal_user_id'], 'student_id' => $data['student_id']],
            ['branch_id' => $branchId, 'relation' => $data['relation'], 'status' => true, 'created_by' => $request->user()->id],
        );

        return ApiResponse::success(
            $this->transform($account->fresh(['portalUser', 'student:id,name,student_uid'])),
            $account->wasRecentlyCreated ? 'Student linked to this login.' : 'This login already has that student.',
            status: $account->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $account = PortalAccount::with('portalUser')->findOrFail($id);
        $orgId = $account->portalUser?->organization_id;

        $data = $request->validate([
            'relation' => ['sometimes', Rule::in(PortalAccount::RELATIONS)],
            'status' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => [
                'sometimes', 'nullable', 'email', 'max:190',
                Rule::unique('portal_users', 'email')->where('organization_id', $orgId)->ignore($account->portal_user_id),
            ],
        ]);

        DB::transaction(function () use ($account, $data) {
            $account->update(array_intersect_key($data, array_flip(['relation', 'status'])));

            $person = array_intersect_key($data, array_flip(['name', 'phone', 'email']));
            if ($person !== [] && $account->portalUser) {
                $account->portalUser->update($person);
            }
        });

        return ApiResponse::success(
            $this->transform($account->fresh(['portalUser', 'student:id,name,student_uid'])),
            'Portal account updated.',
        );
    }

    public function resetPassword(int $id): JsonResponse
    {
        $account = PortalAccount::with('portalUser')->findOrFail($id);

        abort_unless($account->portalUser, 404, 'No login on this account.');

        $password = Str::password(12);

        $account->portalUser->update(['password' => $password, 'must_reset_password' => true]);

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
        $account = PortalAccount::with('portalUser')->findOrFail($id);
        $user = $account->portalUser;

        DB::transaction(function () use ($account, $user) {
            $account->delete();

            if (! $user) {
                return;
            }

            $remaining = PortalAccount::withoutBranchScope()->where('portal_user_id', $user->id)->count();
            if ($remaining === 0) {
                $user->update(['status' => false]);
                // A revoked login should not keep a phone signed in for the life of its token.
                $user->tokens()->delete();
            }
        });

        return ApiResponse::success(null, 'Portal access revoked.');
    }

    /**
     * A username someone can actually be told over a counter: the student's own UID for their
     * login, the guardian's phone number for theirs.
     */
    private function deriveUsername(string $type, Student $student, ?string $phone, ?string $email): string
    {
        $base = $type === 'student'
            ? $student->student_uid
            : ($phone ?: $email ?: $student->student_uid.'-g');

        return Str::of($base)->replaceMatches('/[^A-Za-z0-9._@-]/', '')->limit(50, '')->value();
    }

    /**
     * Only reached when we have decided to create rather than link, so a collision here is two
     * different people who happen to derive the same handle — the father and mother of one child
     * with no phone number between them, say. Suffix rather than fail.
     */
    private function unique(?int $orgId, string $username): string
    {
        $candidate = $username;

        for ($i = 2; PortalUser::where('organization_id', $orgId)->where('username', $candidate)->exists(); $i++) {
            $candidate = $username.'-'.$i;
        }

        return $candidate;
    }

    private function transform(PortalAccount $a): array
    {
        $user = $a->portalUser;

        return [
            'id' => $a->id,
            'student_id' => $a->student_id,
            'student_name' => $a->student?->name,
            'student_uid' => $a->student?->student_uid,
            'portal_user_id' => $a->portal_user_id,
            'type' => $user?->type,
            'name' => $user?->name,
            'username' => $user?->username,
            'email' => $user?->email,
            'phone' => $user?->phone,
            'relation' => $a->relation,
            'status' => $a->status && (bool) $user?->status,
            'last_login_at' => $user?->last_login_at?->toIso8601String(),
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
