<?php

namespace App\Support\Auth;

use App\Models\Portal\PortalUser;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Resolving one typed credential against two populations, in one place.
 *
 * Staff live in `users` and sign in with an email address; students and guardians live in
 * `portal_users` and sign in with a username (email optional, and usually absent). The cookie
 * login and the mobile token endpoint must agree on that order exactly, or one becomes a way to
 * probe accounts the other rejects — so neither implements it itself.
 *
 * Staff are tried first. The tables are disjoint populations, so the order only decides which
 * lookup runs first, never which account wins.
 */
class Credentials
{
    /**
     * Cookie-session login. Returns the guard that accepted the credential, or null.
     */
    public static function attempt(string $identifier, string $password, bool $remember = false): ?string
    {
        $account = self::match($identifier, $password);

        if ($account === null) {
            return null;
        }

        $guard = $account instanceof PortalUser ? 'portal' : 'web';

        Auth::guard($guard)->login($account, $remember);

        return $guard;
    }

    /**
     * The account this credential belongs to, or null. Shared by both transports so the cookie
     * login and the token endpoint cannot drift apart; the caller applies its own rate limiting and
     * status check, and so reports failure identically either way.
     */
    public static function match(string $identifier, string $password): ?Authenticatable
    {
        $matching = array_values(array_filter(
            self::candidates($identifier),
            fn ($account) => Hash::check($password, $account->password),
        ));

        // A disabled account must not shadow a working one that shares the identifier — exactly
        // what a guardian migrated out of `users` has, since their deactivated staff row keeps the
        // email they still sign in with. The disabled one is still returned when it is the only
        // match, so the caller can say "this account is disabled" rather than "wrong password".
        foreach ($matching as $account) {
            if ($account->status) {
                return $account;
            }
        }

        return $matching[0] ?? null;
    }

    /** @return array<int, User|PortalUser> */
    private static function candidates(string $identifier): array
    {
        $accounts = [];

        if ($staff = User::where('email', $identifier)->first()) {
            $accounts[] = $staff;
        }

        $portal = PortalUser::where('username', $identifier)
            ->when(self::looksLikeEmail($identifier), fn ($q) => $q->orWhere('email', $identifier))
            ->first();

        if ($portal) {
            $accounts[] = $portal;
        }

        return $accounts;
    }

    private static function looksLikeEmail(string $identifier): bool
    {
        return (bool) filter_var($identifier, FILTER_VALIDATE_EMAIL);
    }
}
