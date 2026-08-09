<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\BranchContext;
use Closure;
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
        try {
            $user = $request->user();

            if ($user) {
                // A bearer-token client has no session to keep the active branch
                // in, so it names the branch per request instead. Checked first,
                // and always against membership — an id the user has no claim to
                // is ignored, never trusted.
                $branchId = $this->requestedBranch($request, $user);

                try {
                    $session = $request->hasSession() ? $request->session() : null;
                } catch (\Exception $e) {
                    $session = null;
                }

                if ($branchId !== null) {
                    // An explicit choice wins, but a cookie client that sends the
                    // header should still find it there on the next request.
                    if ($session && $session->isStarted()) {
                        $session->put('active_branch_id', $branchId);
                    }

                    app(BranchContext::class)->set($branchId);
                    app(PermissionRegistrar::class)->setPermissionsTeamId($branchId);

                    return $next($request);
                }

                // Only try to access session if it's available and started
                if ($session && $session->isStarted()) {
                    try {
                        $branchId = $session->get('active_branch_id');

                        // Drop a stale/foreign branch id.
                        if ($branchId && ! $user->branches()->where('branches.id', $branchId)->where('branches.status', true)->exists()) {
                            $branchId = null;
                            $session->forget('active_branch_id');
                        }

                        // Fall back to the pinned/first branch.
                        if (! $branchId) {
                            $default = $user->defaultBranch();
                            if ($default) {
                                $branchId = $default->id;
                                $session->put('active_branch_id', $branchId);
                            }
                        }
                    } catch (\Exception $e) {
                        // Fall through to use default branch
                    }
                }

                // In testing/CLI without session or on errors, use default branch
                if (! $branchId) {
                    $default = $user->defaultBranch();
                    if ($default) {
                        $branchId = $default->id;
                    }
                }

                app(BranchContext::class)->set($branchId);
                app(PermissionRegistrar::class)->setPermissionsTeamId($branchId);
            }
        } catch (\Exception $e) {
            // Log but don't block the request
            if (config('app.debug')) {
                logger()->error('EnsureBranchContext error: '.$e->getMessage());
            }
        }

        return $next($request);
    }

    /**
     * The branch named by the X-Branch-Id header, if the user actually belongs
     * to it and it is active. Returns null otherwise — a bad or foreign id falls
     * through to the normal resolution rather than erroring, so a stale value on
     * a client cannot lock someone out of the application.
     */
    private function requestedBranch(Request $request, User $user): ?int
    {
        $requested = $request->header('X-Branch-Id');

        if (! is_numeric($requested)) {
            return null;
        }

        $belongs = $user->branches()
            ->where('branches.id', (int) $requested)
            ->where('branches.status', true)
            ->exists();

        return $belongs ? (int) $requested : null;
    }
}
