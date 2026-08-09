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

    'allowed_origins_patterns' => [],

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
