<?php

namespace App\Http\Middleware;

use App\Models\Portal\PortalAccount;
use App\Models\Portal\PortalUser;
use App\Support\PortalContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The portal's release gate, in one place.
 *
 * Resolves which student the authenticated user may read from portal_accounts — the only source
 * of truth — and publishes it to PortalContext. A `student_id` parameter is accepted so a
 * guardian can switch between their children, but it is matched against that user's own rows and
 * rejected otherwise; it never reaches a query directly.
 *
 * The account must be a PortalUser: staff have no rows here, and letting an administrator through
 * this door would hand them a surface with no branch or permission checks on it.
 *
 * Runs after `branch`, so the account rows are already branch-scoped: a link in another branch is
 * invisible here even if the same person has one.
 */
class EnsurePortalScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user, 401, 'Unauthenticated.');
        abort_unless($user instanceof PortalUser, 403, 'This is not a student portal login.');
        abort_unless($user->status, 403, 'This account is disabled.');

        $accounts = PortalAccount::with(['student:id,name,student_uid,photo_path'])
            ->where('portal_user_id', $user->id)
            ->where('status', true)
            ->orderBy('id')
            ->get();

        abort_if($accounts->isEmpty(), 403, 'This account is not linked to any student.');

        $requested = $request->input('student_id');

        $account = filled($requested)
            ? $accounts->firstWhere('student_id', (int) $requested)
            : $accounts->first();

        // An id the user has no link to is a 403, not a silent fallback to their own child —
        // failing loudly is what makes the isolation suite able to prove anything.
        abort_if(! $account, 403, 'You do not have access to that student.');

        app(PortalContext::class)->set($account, $accounts);

        return $next($request);
    }
}
