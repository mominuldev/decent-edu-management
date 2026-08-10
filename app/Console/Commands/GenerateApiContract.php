<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Writes one authoritative API contract from the routes themselves, so the
 * mobile team is never reading a hand-maintained list that has drifted.
 *
 * What is derived is what the routes actually know: paths, methods, path
 * parameters, which permission gates each group, and whether a route is public.
 * Request bodies are NOT inferred — validation lives inside controller methods
 * and guessing at it would produce a confident, wrong contract. Instead, example
 * bodies already curated in the Postman collection are carried across, so
 * regenerating never destroys them.
 */
class GenerateApiContract extends Command
{
    protected $signature = 'api:contract
        {--openapi=docs/openapi.json : Where to write the OpenAPI document}
        {--postman=decentedu.postman_collection.json : Collection to rewrite, preserving its example bodies}';

    protected $description = 'Generate the OpenAPI spec and Postman collection from the registered routes';

    public function handle(): int
    {
        $routes = $this->routes();

        if ($routes === []) {
            $this->error('No api/v1 routes found.');

            return self::FAILURE;
        }

        $openapiPath = base_path((string) $this->option('openapi'));
        $postmanPath = base_path((string) $this->option('postman'));

        @mkdir(dirname($openapiPath), 0755, true);
        file_put_contents($openapiPath, json_encode($this->openapi($routes), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $preserved = $this->existingBodies($postmanPath);
        file_put_contents($postmanPath, json_encode($this->postman($routes, $preserved), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $this->info(sprintf(
            '%d endpoints written. OpenAPI: %s. Postman: %s (%d example bodies carried over).',
            count($routes),
            $this->option('openapi'),
            $this->option('postman'),
            count($preserved),
        ));

        return self::SUCCESS;
    }

    /** @return list<array<string, mixed>> */
    private function routes(): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            /** @var RoutingRoute $route */
            if (! str_starts_with($route->uri(), 'api/v1')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $middleware = $route->gatherMiddleware();

                $routes[] = [
                    'method' => $method,
                    'uri' => $route->uri(),
                    'path' => '/'.$route->uri(),
                    'action' => $route->getActionName(),
                    'tag' => $this->tag($route->uri()),
                    'name' => $this->title($route, $method),
                    'permission' => $this->permission($middleware),
                    'authenticated' => in_array('auth:sanctum', $middleware, true),
                    'parameters' => $this->pathParameters($route),
                ];
            }
        }

        usort($routes, fn ($a, $b) => [$a['tag'], $a['path'], $a['method']] <=> [$b['tag'], $b['path'], $b['method']]);

        return $routes;
    }

    /** Group by the first meaningful segment: students, portal, ai, payments… */
    private function tag(string $uri): string
    {
        $segments = explode('/', $uri);          // api / v1 / <group> / …
        $group = $segments[2] ?? 'general';

        return Str::of($group)->replace('-', ' ')->headline()->value();
    }

    private function title(RoutingRoute $route, string $method): string
    {
        $action = $route->getActionMethod();
        $resource = Str::of($route->uri())->after('api/v1/')->before('/{')->replace(['/', '-'], ' ')->headline();

        return trim(Str::headline($action).' — '.$resource, ' —');
    }

    /** @param  list<string>  $middleware */
    private function permission(array $middleware): ?string
    {
        foreach ($middleware as $entry) {
            if (str_starts_with($entry, 'permission:')) {
                return Str::after($entry, 'permission:');
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function pathParameters(RoutingRoute $route): array
    {
        preg_match_all('/\{(\w+)\??\}/', $route->uri(), $matches);

        return collect($matches[1])->map(fn (string $name) => [
            'name' => $name,
            'in' => 'path',
            'required' => true,
            'schema' => ['type' => str_contains($name, 'id') || $name === 'id' ? 'integer' : 'string'],
        ])->all();
    }

    /** @param  list<array<string, mixed>>  $routes */
    private function openapi(array $routes): array
    {
        $paths = [];

        foreach ($routes as $route) {
            $operation = [
                'tags' => [$route['tag']],
                'summary' => $route['name'],
                'operationId' => Str::camel(str_replace(['/', '{', '}', '-'], ' ', strtolower($route['method']).' '.$route['uri'])),
                'responses' => [
                    '200' => ['description' => 'Success envelope', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Success']]]],
                    '422' => ['description' => 'Validation failed', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]],
                ],
            ];

            if ($route['parameters'] !== []) {
                $operation['parameters'] = $route['parameters'];
            }

            if ($route['authenticated']) {
                $operation['security'] = [['bearerAuth' => []], ['cookieAuth' => []]];
                $operation['responses']['401'] = ['description' => 'Unauthenticated'];
            } else {
                $operation['security'] = [];
            }

            if ($route['permission']) {
                $operation['description'] = 'Requires the `'.$route['permission'].'` permission.';
                $operation['responses']['403'] = ['description' => 'Missing permission'];
            }

            $paths[$route['path']][strtolower($route['method'])] = $operation;
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'DecentEdu API',
                'version' => 'v1',
                'description' => "Generated from the registered routes by `php artisan api:contract`.\n\n"
                    ."Every response uses the standard envelope. Authentication is either a Sanctum\n"
                    ."cookie session (the web SPA) or a bearer personal access token (mobile clients,\n"
                    ."issued by `POST /api/v1/auth/token`).\n\n"
                    .'Request bodies are not represented: validation lives in the controllers, and an '
                    .'inferred body schema would be confidently wrong. See the Postman collection for '
                    .'worked examples.',
            ],
            'servers' => [['url' => rtrim((string) config('app.url'), '/')]],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Sanctum personal access token.'],
                    'cookieAuth' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session'],
                ],
                'schemas' => [
                    'Success' => [
                        'type' => 'object',
                        'required' => ['success', 'message'],
                        'properties' => [
                            'success' => ['type' => 'boolean', 'const' => true],
                            'message' => ['type' => 'string'],
                            'data' => ['description' => 'Endpoint-specific payload.'],
                            'meta' => ['type' => 'object', 'description' => 'Pagination and other envelope metadata.'],
                        ],
                    ],
                    'Error' => [
                        'type' => 'object',
                        'required' => ['success', 'message'],
                        'properties' => [
                            'success' => ['type' => 'boolean', 'const' => false],
                            'message' => ['type' => 'string'],
                            'error_code' => ['type' => 'string'],
                            'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                        ],
                    ],
                ],
            ],
            'paths' => $paths,
        ];
    }

    /**
     * Existing example bodies, keyed by "METHOD /api/v1/...", so a regeneration
     * keeps the request bodies someone wrote by hand.
     *
     * @return array<string, array<string, mixed>>
     */
    private function existingBodies(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $collection = json_decode((string) file_get_contents($path), true);
        $bodies = [];

        $walk = function (array $items) use (&$walk, &$bodies): void {
            foreach ($items as $item) {
                if (isset($item['item'])) {
                    $walk($item['item']);

                    continue;
                }

                $request = $item['request'] ?? null;
                $raw = $request['body']['raw'] ?? null;

                if ($request && filled($raw)) {
                    $url = Str::of($request['url']['raw'] ?? '')->after('}}')->before('?')->value();
                    $bodies[self::bodyKey($request['method'] ?? 'GET', $url)] = $request['body'];
                }
            }
        };

        $walk($collection['item'] ?? []);

        return $bodies;
    }

    /**
     * Match an old collection entry to a route regardless of how its path
     * parameters were written — `{{student_id}}` in the hand-written collection
     * and `{id}` in the route are the same endpoint, and keying on the literal
     * text loses every parameterised request's example body.
     */
    private static function bodyKey(string $method, string $path): string
    {
        return strtoupper($method).' '.preg_replace('/\{\{?\w+\??\}?\}/', '{}', $path);
    }

    /**
     * The one request the route list cannot supply. Sanctum registers
     * `sanctum/csrf-cookie` outside `api/v1`, so it is filtered out with Horizon
     * and the SPA catch-all — but a cookie-session client must call it before
     * `auth/login` or the login POST comes back 419 with nothing explaining why.
     * Bearer-token clients (`auth/token`) can skip it.
     */
    private function csrfCookieRequest(): array
    {
        return [
            'name' => 'CSRF Cookie — call before auth/login',
            'request' => [
                'method' => 'GET',
                'header' => [['key' => 'Accept', 'value' => 'application/json']],
                'description' => 'Primes the XSRF-TOKEN cookie for Sanctum SPA cookie sessions. '
                    ."Required before `POST /api/v1/auth/login`; not needed for `POST /api/v1/auth/token`.\n\n"
                    .'Not derived from the route list — see `php artisan api:contract`.',
                'url' => [
                    'raw' => '{{base_url}}/sanctum/csrf-cookie',
                    'host' => ['{{base_url}}'],
                    'path' => ['sanctum', 'csrf-cookie'],
                ],
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $routes
     * @param  array<string, array<string, mixed>>  $preserved
     */
    private function postman(array $routes, array $preserved): array
    {
        $folders = [];

        foreach ($routes as $route) {
            // Postman path variables read better as {{id}} than {id}.
            $url = '{{base_url}}/'.preg_replace('/\{(\w+)\??\}/', '{{$1}}', $route['uri']);
            $key = self::bodyKey($route['method'], '/'.$route['uri']);

            $request = [
                'method' => $route['method'],
                'header' => [
                    ['key' => 'Accept', 'value' => 'application/json'],
                    ...(in_array($route['method'], ['POST', 'PUT', 'PATCH'], true)
                        ? [['key' => 'Content-Type', 'value' => 'application/json']]
                        : []),
                ],
                'url' => [
                    'raw' => $url,
                    'host' => ['{{base_url}}'],
                    'path' => array_values(array_filter(explode('/', preg_replace('/\{(\w+)\??\}/', '{{$1}}', $route['uri'])))),
                ],
            ];

            if (isset($preserved[$key])) {
                $request['body'] = $preserved[$key];
            }

            if ($route['permission']) {
                $request['description'] = 'Requires the `'.$route['permission'].'` permission.';
            }

            $folders[$route['tag']][] = ['name' => $route['name'], 'request' => $request];
        }

        $folders['Auth'] ??= [];
        array_unshift($folders['Auth'], $this->csrfCookieRequest());

        ksort($folders);

        return [
            'info' => [
                'name' => 'DecentEdu API (v1)',
                'description' => 'Generated by `php artisan api:contract`. Example request bodies are preserved across regenerations.',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]],
            'variable' => [
                ['key' => 'base_url', 'value' => rtrim((string) config('app.url'), '/')],
                ['key' => 'token', 'value' => ''],
                ['key' => 'email', 'value' => 'demo@decentedu.test'],
                ['key' => 'password', 'value' => 'password'],
                ['key' => 'id', 'value' => '1'],
            ],
            'item' => collect($folders)->map(fn (array $items, string $name) => [
                'name' => $name,
                'item' => $items,
            ])->values()->all(),
        ];
    }
}
