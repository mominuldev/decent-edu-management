<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps guardian/student logins off the staff surface.
 *
 * A handful of authenticated endpoints — the dashboard, the user and role lists,
 * branch settings — deliberately carry no `permission:` gate, because when they
 * were written every authenticated user was a member of staff and the SPA needs
 * them to render its own navigation. Phase 7 broke that assumption by
 * introducing logins that belong to parents, and those endpoints happily served
 * them: branch-wide fee totals, and the name and email of every colleague.
 *
 * A portal-only account is one holding `portal.access` and nothing else. The
 * "and nothing else" matters: a teacher whose child attends the school is both,
 * and must keep their staff access.
 */
class EnsureStaffAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $permissions = $user->getAllPermissions()->pluck('name');

            abort_if(
                $permissions->contains('portal.access') && $permissions->count() === 1,
                403,
                'This account can only use the guardian portal.',
            );
        }

        return $next($request);
    }
}
