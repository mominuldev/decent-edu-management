<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Conditional GETs for read-heavy endpoints.
 *
 * A phone on a slow connection re-opens the same list constantly. Hashing the
 * body and answering an unchanged one with a bare 304 costs a hash and saves the
 * whole payload — the query still runs, so this is bandwidth relief, not a cache.
 *
 * Only complete JSON GET responses are eligible: streams (SSE, report downloads)
 * and file responses are passed through untouched, since hashing them would mean
 * buffering the thing streaming exists to avoid.
 */
class ETagResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodCacheable() || ! $response instanceof JsonResponse || $response->getStatusCode() !== 200) {
            return $response;
        }

        $etag = '"'.md5((string) $response->getContent()).'"';
        $response->headers->set('ETag', $etag);

        // Any of the client's tags matching is a hit — a client may hold several.
        $known = array_map(
            fn (string $tag) => trim($tag),
            explode(',', (string) $request->headers->get('If-None-Match', '')),
        );

        if (in_array($etag, $known, true) || in_array('W/'.$etag, $known, true)) {
            $response->setNotModified();     // strips the body, keeps the ETag
        }

        return $response;
    }
}
