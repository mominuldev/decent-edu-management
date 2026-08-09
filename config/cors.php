<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Covers the API (including the anonymous public-site endpoints under
    | /api/v1/site/*) and the Sanctum CSRF cookie. Origins are pinned to the
    | in-app SPA (FRONTEND_URL) and the public marketing site (PUBLIC_SITE_URL);
    | credentials are supported so the Sanctum cookie session keeps working, which
    | forbids a wildcard origin — hence the explicit list.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter([
        env('FRONTEND_URL'),
        env('PUBLIC_SITE_URL'),
    ])),

    // Outside production, allow localhost on any port. Dev servers pick their
    // own — Vite, and Expo especially, move to the next free port whenever one
    // is taken — and a mismatch is genuinely hard to diagnose: the browser
    // blocks the request before any response, which every HTTP client reports
    // as "cannot reach the server" rather than as a CORS problem.
    //
    // Deliberately env-gated. In production the explicit list above is the
    // whole allowlist; a localhost pattern there would let anything served
    // from a developer's own machine talk to the live API with credentials.
    'allowed_origins_patterns' => env('APP_ENV') === 'production' ? [] : [
        '#^http://(localhost|127\.0\.0\.1)(:\d+)?$#',
    ],

    // x-branch-id lets a token client pick its branch without a session (see
    // EnsureBranchContext). It has to be listed here or a browser rejects the
    // request at preflight before it ever reaches the application — which is
    // invisible from a native client, where there is no preflight at all.
    'allowed_headers' => [
        'content-type', 'accept', 'x-requested-with', 'authorization', 'x-xsrf-token', 'x-branch-id',
    ],

    // Conditional GETs are useless to a browser client that cannot read the tag
    // it is meant to send back.
    'exposed_headers' => ['etag'],

    'max_age' => 0,

    'supports_credentials' => true,

];
