<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Portal\PortalUser;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Auth\Credentials;
use App\Support\AuthPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Sanctum SPA cookie login, for staff and for families alike.
     *
     * One form, one endpoint, one rate limiter: which of the two tables the credential belongs to
     * decides which guard ends up holding the session, and nothing else about the request changes.
     * Failure is reported identically either way, so this cannot be used to learn whether a given
     * identifier is a member of staff, a parent, or nobody at all.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = $request->identifier();
        $field = $request->identifierField();
        $key = 'login:'.strtolower($identifier).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                $field => ['Too many attempts. Try again in '.RateLimiter::availableIn($key).'s.'],
            ]);
        }

        $guard = Credentials::attempt($identifier, $request->string('password')->value(), $request->boolean('remember'));

        if ($guard === null) {
            // Exponential backoff: 30s, 60s, 120s, 240s, 480s, capped at 15 minutes.
            $decay = min(30 * 2 ** RateLimiter::attempts($key), 900);
            RateLimiter::hit($key, $decay);
            throw ValidationException::withMessages([
                $field => ['These credentials do not match our records.'],
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        $user = Auth::guard($guard)->user();
        if (! $user->status) {
            Auth::guard($guard)->logout();
            throw ValidationException::withMessages([$field => ['This account is disabled.']]);
        }

        // Default the active branch to the user's pinned/first branch — for a portal login, the
        // single branch its row names.
        $default = $user->defaultBranch();
        if ($default) {
            $request->session()->put('active_branch_id', $default->id);
        }

        if ($user instanceof PortalUser) {
            $user->forceFill(['last_login_at' => now()])->saveQuietly();
        }

        return ApiResponse::success(AuthPayload::for($user, $request), 'Signed in successfully.');
    }

    /** Hydrate the SPA on load. */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(AuthPayload::for($request->user(), $request), 'OK');
    }

    public function logout(Request $request): JsonResponse
    {
        // Whichever guard is holding this session — the session is invalidated below either way,
        // but leaving a guard's remember-me cookie behind would quietly sign the user back in.
        Auth::guard('web')->logout();
        Auth::guard('portal')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ApiResponse::success(null, 'Signed out.');
    }

    /** Self-service password change (also clears a pending forced-reset flag). */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $request->user()->update([
            'password' => Hash::make($request->validated('password')),
            'must_reset_password' => false,
        ]);

        return ApiResponse::success(null, 'Password updated.');
    }

    /** Uniform response regardless of whether the email exists — avoids account enumeration. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        return ApiResponse::success(null, 'If that email is registered, a reset link has been sent.');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->update(['password' => Hash::make($password), 'must_reset_password' => false]);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return ApiResponse::success(null, 'Password reset. You can now sign in.');
    }

    /** Active sessions for the current user (SESSION_DRIVER=database backs this). */
    public function sessions(Request $request): JsonResponse
    {
        $rows = DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        return ApiResponse::success($rows->map(fn ($s) => [
            'id' => $s->id,
            'ip_address' => $s->ip_address,
            'user_agent' => $s->user_agent,
            'last_active' => date('Y-m-d H:i', $s->last_activity),
            'is_current' => $s->id === $request->session()->getId(),
        ])->values(), 'Sessions retrieved.');
    }

    public function revokeSession(Request $request, string $id): JsonResponse
    {
        $currentId = $request->session()->getId();
        $clientSessionId = $request->header('X-Session-Id') ?? $request->cookie(config('session.cookie'));

        if ($id === $currentId || ($clientSessionId && $id === $clientSessionId)) {
            return ApiResponse::error('Use logout to end the current session.', 'CANNOT_REVOKE_CURRENT', 422);
        }

        DB::table('sessions')->where('id', $id)->where('user_id', $request->user()->id)->delete();

        return ApiResponse::success(null, 'Session revoked.');
    }
}
