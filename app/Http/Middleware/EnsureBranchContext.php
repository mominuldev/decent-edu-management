<?php

namespace App\Http\Middleware;

use App\Contracts\HasBranchAccess;
use App\Support\BranchContext;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active branch for an authenticated request, verifies membership,
 * and publishes it to BranchContext + the spatie team id so all downstream
 * queries and permission checks are scoped to that branch.
 *
 * Resolution order: an explicit X-Branch-Id header (how a bearer-token client,
 * which has no session, chooses a branch), then the session, then the user's
 * default. Every path checks membership — the header is a request for a branch,
 * not a grant of one.
 */
class EnsureBranchContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // A bearer-token client has no session to keep the active branch in, so it
        // names the branch per request instead. Checked first, and always against
        // membership — an id the user has no claim to is ignored, never trusted.
        $branchId = $this->requestedBranch($request, $user);
        $session = $this->session($request);

        if ($branchId !== null) {
            // An explicit choice wins, but a cookie client that sends the header
            // should still find it there on the next request.
            $session?->put('active_branch_id', $branchId);

            return $this->publish($branchId, $next, $request);
        }

        if ($session) {
            $branchId = $session->get('active_branch_id');

            // Drop a stale, foreign or now-disabled branch id.
            if ($branchId && ! $user->canAccessBranch((int) $branchId)) {
                $branchId = null;
                $session->forget('active_branch_id');
            }

            if (! $branchId && $default = $user->defaultBranch()) {
                $branchId = $default->id;
                $session->put('active_branch_id', $branchId);
            }
        }

        // No session at all — a bearer-token client, or the console.
        if (! $branchId && $default = $user->defaultBranch()) {
            $branchId = $default->id;
        }

        return $this->publish($branchId === null ? null : (int) $branchId, $next, $request);
    }

    /**
     * Publish the resolved branch to the two places that read it, then continue.
     *
     * A null branch is published as null deliberately: BelongsToBranch fails closed
     * on it, and any write reaches BranchContext::idOrFail() and 409s. Both are
     * better than the request proceeding as if a branch had been chosen.
     */
    private function publish(?int $branchId, Closure $next, Request $request): Response
    {
        app(BranchContext::class)->set($branchId);
        app(PermissionRegistrar::class)->setPermissionsTeamId($branchId);

        return $next($request);
    }

    /**
     * The started session, or null where there genuinely isn't one — a bearer-token
     * request or the console. Narrowly caught: this middleware no longer swallows
     * exceptions wholesale, because doing so turned a failed branch resolution into
     * an unscoped request rather than an error anyone would notice.
     */
    private function session(Request $request): ?Session
    {
        try {
            $session = $request->hasSession() ? $request->session() : null;
        } catch (\RuntimeException) {
            return null;
        }

        return $session?->isStarted() ? $session : null;
    }

    /**
     * The branch named by the X-Branch-Id header, if the user actually belongs
     * to it and it is active. Returns null otherwise — a bad or foreign id falls
     * through to the normal resolution rather than erroring, so a stale value on
     * a client cannot lock someone out of the application.
     */
    private function requestedBranch(Request $request, HasBranchAccess $user): ?int
    {
        $requested = $request->header('X-Branch-Id');

        if (! is_numeric($requested)) {
            return null;
        }

        return $user->canAccessBranch((int) $requested) ? (int) $requested : null;
    }
}
