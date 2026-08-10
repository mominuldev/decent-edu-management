<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Portal\PortalUser;
use App\Support\ApiResponse;
use App\Support\Auth\Credentials;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A second transport for the credentials that already exist — not a second way
 * to sign in. Same email and password, same account checks, same lockout; the
 * only difference is that the caller gets a bearer token instead of a cookie,
 * because a mobile client has no cookie jar to speak of.
 *
 * The improvement plan rules out changing the login method (A2). This does not:
 * no OTP, no phone identity, no new guard.
 */
class TokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Staff type an email; a student or guardian types their username. Same field, same
            // resolution order as the cookie login — see App\Support\Auth\Credentials.
            'login' => ['required_without:email', 'string', 'max:190'],
            'email' => ['required_without:login', 'string', 'max:190'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);

        $identifier = trim((string) ($data['login'] ?? $data['email']));
        $field = isset($data['login']) ? 'login' : 'email';

        // Same key shape and backoff as the cookie login, so a token endpoint
        // can't be used to sidestep the lockout on the web one.
        $key = 'login:'.strtolower($identifier).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                $field => ['Too many attempts. Try again in '.RateLimiter::availableIn($key).'s.'],
            ]);
        }

        $user = Credentials::match($identifier, $data['password']);

        if (! $user) {
            $decay = min(30 * 2 ** RateLimiter::attempts($key), 900);
            RateLimiter::hit($key, $decay);

            throw ValidationException::withMessages([$field => ['These credentials do not match our records.']]);
        }

        RateLimiter::clear($key);

        if (! $user->status) {
            throw ValidationException::withMessages([$field => ['This account is disabled.']]);
        }

        if ($user instanceof PortalUser) {
            $user->forceFill(['last_login_at' => now()])->saveQuietly();
        }

        // One token per device name: signing in again on the same handset
        // replaces its token rather than leaving the old one valid forever.
        $user->tokens()->where('name', $data['device_name'])->delete();
        $token = $user->createToken($data['device_name']);

        return ApiResponse::success([
            'token' => $token->plainTextToken,
            'token_id' => $token->accessToken->getKey(),
            'device_name' => $data['device_name'],
        ], 'Token issued.', status: 201);
    }

    /** Sign this device out. Other devices keep working. */
    public function destroy(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        // A cookie session has no personal access token to revoke.
        abort_if(! $token || ! method_exists($token, 'delete'), 400, 'This request is not authenticated with a token.');

        $token->delete();

        return ApiResponse::success(null, 'Token revoked.');
    }

    /** Every device currently signed in, so a lost phone can be found and cut off. */
    public function index(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();

        return ApiResponse::success(
            $request->user()->tokens()->latest('last_used_at')->get()->map(fn ($token) => [
                'id' => $token->getKey(),
                'device_name' => $token->name,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
                'current' => $current && $token->getKey() === $current->getKey(),
            ]),
            'Tokens retrieved.',
        );
    }

    /** Revoke one device by id — the "sign out my old phone" action. */
    public function revoke(Request $request, int $id): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($id)->delete();

        abort_if($deleted === 0, 404, 'No such token.');

        return ApiResponse::success(null, 'Token revoked.');
    }
}
