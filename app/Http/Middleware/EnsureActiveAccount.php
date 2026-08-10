<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A disabled account stops working now, not at its next login.
 *
 * `AuthController::login()` checks `status`, and that used to be the only place it was checked —
 * so deactivating someone blocked a login they had no reason to perform. Their open session kept
 * full access, and so did any bearer token they had issued to a phone. For the one control an
 * administrator reaches for when a member of staff leaves, "takes effect whenever they next sign
 * in" is the wrong semantics.
 *
 * This runs on the whole authenticated `v1` group rather than inside `EnsureStaffAccess`, which
 * guards only seven routes — `students`, `fees` and `examinations` carry a `permission:` gate and
 * no `staff` gate, so a check placed there would have left the larger half of the API open.
 *
 * Both populations are covered: `User` and `PortalUser` each have a boolean `status`.
 * `EnsurePortalScope` still makes the same check for portal requests, which is redundant and worth
 * keeping — it is the release gate the portal isolation suite asserts against.
 *
 * 403, not 401: the credential is valid, the account is not permitted. A 401 would invite the SPA
 * to retry the login it is going to be refused anyway.
 */
class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // `status` is a boolean cast on both User and PortalUser. Guard with property_exists
        // rather than assuming, so a future authenticatable without one fails open to the
        // permission layer instead of fatally.
        if ($user !== null && isset($user->status) && ! $user->status) {
            abort(403, 'This account is disabled.');
        }

        return $next($request);
    }
}
