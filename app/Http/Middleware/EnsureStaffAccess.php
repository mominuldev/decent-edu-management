<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps student/guardian logins off the staff surface.
 *
 * A handful of authenticated endpoints — the dashboard, the user and role lists, branch settings —
 * deliberately carry no `permission:` gate, because when they were written every authenticated
 * user was a member of staff and the SPA needs them to render its own navigation. Phase 7 broke
 * that assumption by introducing logins that belong to parents, and those endpoints happily served
 * them: branch-wide fee totals, and the name and email of every colleague.
 *
 * The test used to be "holds portal.access and nothing else", which needed a portal login to be
 * carefully un-permissioned to stay harmless. Now that families live in their own table behind
 * their own guard, the question is simply which table this request authenticated against — a fact
 * no amount of role editing can get wrong.
 *
 * Whether the account is still *enabled* is a different question, asked of every authenticated
 * request by EnsureActiveAccount rather than only of the seven routes this one guards.
 */
class EnsureStaffAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user !== null && ! $user instanceof User, 403, 'This account can only use the student portal.');

        return $next($request);
    }
}
