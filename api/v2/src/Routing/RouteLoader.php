<?php

/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2024, Greek Universities Network - GUnet
 *  *
 *  * Open eClass is an open platform distributed in the hope that it will
 *  * be useful (without any warranty), under the terms of the GNU (General
 *  * Public License) as published by the Free Software Foundation.
 *  * The full license can be read in "/info/license/license_gpl.txt".
 *  *
 *  * Contact address: GUnet Asynchronous eLearning Group
 *  *                  e-mail: info@openeclass.org
 *  * ========================================================================
 *
 */

namespace OpenEclass\Api\Routing;

use OpenApi\Annotations\OpenApi;
use OpenApi\Annotations\PathItem;
use OpenApi\Generator;
use OpenEclass\Api\Services\ServiceAccounts;
use Slim\Interfaces\RouteCollectorProxyInterface;

/**
 * @file RouteLoader.php
 * @brief Derives the Slim route table from the OpenAPI attributes on the controllers.
 *
 * index.php used to carry a hand-written list of $app->get()/post()/... calls that
 * duplicated, in a second place and a second syntax, what the #[OA\Get(path: ...)]
 * attributes above the controller methods already said. The two drifted: seven
 * routes were wired up with no annotation, so they existed but were undocumented.
 *
 * Here the attributes are the single source of truth. Adding an endpoint means
 * adding an annotated public method to a class under src/Controllers -- nothing
 * else is edited.
 *
 * Three things are read off each operation:
 *
 *   path     #[OA\Get(path: "/courses/{id}")] -- OpenAPI and Slim spell path
 *            parameters the same way, so the pattern is used verbatim under the
 *            /api/v2 base path (which is what the OA\Server url declares).
 *   handler  the class and method the attribute sits on, from the annotation's
 *            parse context.
 *   auth     `security: [["bearerAuth" => []]]` means the route goes behind the
 *            auth middleware; no security key (or an empty one, OpenAPI's way of
 *            saying "public") leaves it open. This already matched the hand-written
 *            grouping exactly for all 15 annotated routes.
 *   scopes   the list inside that requirement, `[["bearerAuth" => ["users:create"]]]`.
 *            A service-account token must carry every one of them (RequireScopes);
 *            an empty list closes the route to service accounts.
 *
 * Route order matters to FastRoute: it refuses a static route that an already
 * registered variable route would shadow ("/users/me" after "/users/{id}"). The
 * table is therefore sorted static-first, which also makes it deterministic.
 *
 * Scanning costs a file walk plus reflection over every controller, so the result
 * is cached as a plain PHP array keyed by the mtimes of the scanned files. Touching
 * a controller invalidates it; nothing has to be cleared by hand after a deploy.
 * An unwritable cache directory degrades to scanning per request, not to failing.
 *
 * Adding an endpoint is therefore one edit -- an annotated public method on a class
 * under src/Controllers, carrying `security` if it needs a token:
 *
 *   #[OA\Get(
 *       path: "/courses/{id}/units",       // Slim pattern too: same {param} syntax
 *       operationId: "listCourseUnits",    // becomes the Slim route name
 *       tags: ["Courses"],
 *       responses: [new OA\Response(response: 200, description: "Units")],
 *       security: [["bearerAuth" => []]]   // omit to leave the endpoint public
 *   )]
 *   public function units(Request $request, Response $response, array $args): Response
 *
 * A new controller class under src/Controllers is picked up the same way.
 * `php api/v2/bin/routes.php` prints the resulting table and exits non-zero when an
 * attribute could not be turned into a route, so it works as a deploy gate. At
 * runtime such a route is skipped and logged instead of taking the whole API down.
 */
final class RouteLoader
{
    /**
     * PathItem's operation properties, i.e. every verb an annotation can declare.
     */
    private const VERBS = ['get', 'post', 'put', 'patch', 'delete', 'options', 'head'];

    /** @var list<string> */
    private array $scanDirs;

    private string $basePath;

    private ?string $cacheFile;

    /** @var list<array{method:string,pattern:string,handler:array{0:string,1:string},name:?string,secured:bool,scopes:list<string>,source:string}>|null */
    private ?array $routes = null;

    /** @var list<string> */
    private array $problems = [];

    /**
     * @param list<string> $scanDirs  directories holding annotated classes
     * @param string $basePath        prefix every annotated path is mounted under
     * @param string|null $cacheFile  where to memoise the table; null disables caching
     */
    public function __construct(array $scanDirs, string $basePath = '/api/v2', ?string $cacheFile = null)
    {
        $this->scanDirs = array_values($scanDirs);
        $this->basePath = rtrim($basePath, '/');
        $this->cacheFile = $cacheFile;
    }

    /**
     * Register every discovered route on $app.
     *
     * Middleware is attached per route rather than through $app->group() so that
     * public and authenticated routes can be registered in one pass and keep the
     * single static-before-variable ordering FastRoute requires. Slim runs
     * per-route and per-group middleware at the same point -- after routing.
     *
     * @param list<\Psr\Http\Server\MiddlewareInterface> $authMiddleware
     *        applied to routes that declare `security`. Slim invokes middleware
     *        last-added-first, so the last entry is the outermost: pass
     *        [MaintenanceMiddleware, AuthMiddleware] to have auth run first.
     * @param (callable(list<string>): \Psr\Http\Server\MiddlewareInterface)|null $scopeMiddleware
     *        builds the per-route scope check from the route's scopes. It is added
     *        before $authMiddleware, so it runs innermost, once the caller is known.
     */
    public function register(RouteCollectorProxyInterface $app, array $authMiddleware = [], ?callable $scopeMiddleware = null): void
    {
        foreach ($this->routes() as $route) {
            $slimRoute = $app->map([$route['method']], $this->basePath . $route['pattern'], $route['handler']);

            if ($route['name'] !== null) {
                $slimRoute->setName($route['name']);
            }

            if ($route['secured']) {
                if ($scopeMiddleware !== null) {
                    // `?? []`: a table cached before scopes existed fails closed.
                    $slimRoute->add($scopeMiddleware($route['scopes'] ?? []));
                }

                foreach ($authMiddleware as $middleware) {
                    $slimRoute->add($middleware);
                }
            }
        }

        foreach ($this->problems as $problem) {
            error_log('API v2 route discovery: ' . $problem);
        }
    }

    /**
     * The route table, from cache when it is still current.
     *
     * @return list<array{method:string,pattern:string,handler:array{0:string,1:string},name:?string,secured:bool,scopes:list<string>,source:string}>
     */
    public function routes(): array
    {
        if ($this->routes !== null) {
            return $this->routes;
        }

        $fingerprint = $this->fingerprint();
        $cached = $this->readCache($fingerprint);

        if ($cached !== null) {
            $this->problems = $cached['problems'];

            return $this->routes = $cached['routes'];
        }

        $routes = $this->discover();
        $this->writeCache($fingerprint, $routes, $this->problems);

        return $this->routes = $routes;
    }

    /**
     * Scan the sources, ignoring any cache, and make the result this instance's
     * table.
     *
     * @return list<array{method:string,pattern:string,handler:array{0:string,1:string},name:?string,secured:bool,scopes:list<string>,source:string}>
     */
    public function discover(): array
    {
        $this->problems = [];

        $logger = new CollectingLogger();

        // validate => false: this pass only needs path/method/security, and a spec
        // that is incomplete for documentation purposes should still route.
        $openapi = Generator::scan($this->scanDirs, ['validate' => false, 'logger' => $logger]);

        $this->problems = $logger->messages;

        $routes = [];

        if ($openapi === null || Generator::isDefault($openapi->paths) || !is_array($openapi->paths)) {
            return $routes;
        }

        foreach ($openapi->paths as $pathItem) {
            if (!$pathItem instanceof PathItem) {
                continue;
            }

            foreach (self::VERBS as $verb) {
                $operation = $pathItem->{$verb};

                if ($operation === null || Generator::isDefault($operation)) {
                    continue;
                }

                $route = $this->toRoute($verb, $operation);

                if ($route !== null) {
                    $routes[] = $route;
                }
            }
        }

        usort($routes, [$this, 'compareRoutes']);

        // Memoised so a following problems() call reports this scan rather than
        // falling back through routes() to whatever the cache holds.
        return $this->routes = $routes;
    }

    /**
     * Diagnostics from the scan behind the current table. Loads the table first
     * if nothing has been discovered or read from cache yet.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        if ($this->routes === null) {
            $this->routes();
        }

        return $this->problems;
    }

    /**
     * Drop the cached table. Only needed when something outside the scanned
     * directories changes the outcome, e.g. a swagger-php upgrade.
     */
    public function clearCache(): bool
    {
        if ($this->cacheFile === null || !is_file($this->cacheFile)) {
            return false;
        }

        $removed = @unlink($this->cacheFile);

        if ($removed && function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->cacheFile, true);
        }

        return $removed;
    }

    /**
     * Turn one annotated operation into a route table entry, or record why not.
     *
     * @param \OpenApi\Annotations\Operation $operation
     *
     * @return array{method:string,pattern:string,handler:array{0:string,1:string},name:?string,secured:bool,scopes:list<string>,source:string}|null
     */
    private function toRoute(string $verb, $operation): ?array
    {
        $context = $operation->_context;
        $source = $context !== null ? $context->getDebugLocation() : 'unknown location';

        $path = Generator::isDefault($operation->path) ? '' : (string) $operation->path;

        if ($path === '' || $path[0] !== '/') {
            $this->problems[] = sprintf('%s: %s has no usable path, skipped', $source, strtoupper($verb));

            return null;
        }

        // The attribute sits on a method, so its context carries the method name and
        // -- through the parent class context -- the class and namespace.
        $class = $context !== null ? $context->class : null;
        $method = $context !== null ? $context->method : null;

        if (!is_string($class) || $class === '' || !is_string($method) || $method === '') {
            $this->problems[] = sprintf(
                '%s: %s %s is not attached to a controller method, skipped',
                $source, strtoupper($verb), $path
            );

            return null;
        }

        $namespace = $context->namespace;
        $fqcn = is_string($namespace) && $namespace !== '' ? $namespace . '\\' . $class : $class;

        if (!method_exists($fqcn, $method)) {
            $this->problems[] = sprintf(
                '%s: %s %s points at %s::%s(), which does not exist, skipped',
                $source, strtoupper($verb), $path, $fqcn, $method
            );

            return null;
        }

        return [
            'method' => strtoupper($verb),
            'pattern' => $path,
            'handler' => [$fqcn, $method],
            'name' => Generator::isDefault($operation->operationId) ? null : (string) $operation->operationId,
            'secured' => $this->isSecured($operation),
            'scopes' => $this->requiredScopes($operation, $source),
            'source' => $source,
        ];
    }

    /**
     * The scopes a security requirement lists, e.g. ["users:create"] from
     * `security: [["bearerAuth" => ["users:create"]]]`.
     *
     * OpenAPI reads several requirement objects as alternatives (any one will do).
     * v2 has a single scheme, so that never arises; were it to, every listed scope
     * is required rather than any -- the stricter reading -- and it is reported.
     *
     * @param \OpenApi\Annotations\Operation $operation
     * @return list<string>
     */
    private function requiredScopes($operation, string $source): array
    {
        if (!$this->isSecured($operation)) {
            return [];
        }

        if (count($operation->security) > 1) {
            $this->problems[] = sprintf(
                '%s: %s %s lists alternative security requirements; all their scopes are required',
                $source, strtoupper((string) $operation->method), (string) $operation->path
            );
        }

        $scopes = self::listedScopes($operation);

        // A misspelt scope would close the route to every service account without
        // a word; report it, so bin/routes.php fails on it.
        foreach ($scopes as $scope) {
            if (!isset(ServiceAccounts::SCOPES[$scope])) {
                $this->problems[] = sprintf(
                    '%s: %s %s requires unknown scope "%s"; see ServiceAccounts::SCOPES',
                    $source, strtoupper((string) $operation->method), (string) $operation->path, $scope
                );
            }
        }

        return $scopes;
    }

    /**
     * Every scope the operation's security requirements list, once each.
     *
     * @param \OpenApi\Annotations\Operation $operation
     * @return list<string>
     */
    private static function listedScopes($operation): array
    {
        $scopes = [];
        foreach ((array) $operation->security as $requirement) {
            foreach ((array) $requirement as $schemeScopes) {
                foreach ((array) $schemeScopes as $scope) {
                    if (is_string($scope) && $scope !== '') {
                        $scopes[$scope] = true;
                    }
                }
            }
        }

        return array_keys($scopes);
    }

    /**
     * Put each secured operation's scope requirement at the top of its
     * description, for the published spec.
     *
     * Swagger UI shows scopes only for oauth2 and openIdConnect schemes; for an
     * http bearer scheme it draws the padlock and nothing else, although the
     * scopes are in the document. Writing them into the description, from the
     * same attribute RequireScopes enforces, makes them visible without
     * misdescribing how tokens are obtained.
     */
    public static function describeScopes(OpenApi $openapi): void
    {
        if (Generator::isDefault($openapi->paths) || !is_array($openapi->paths)) {
            return;
        }

        foreach ($openapi->paths as $pathItem) {
            if (!$pathItem instanceof PathItem) {
                continue;
            }

            foreach (self::VERBS as $verb) {
                $operation = $pathItem->{$verb};
                $security = $operation === null || Generator::isDefault($operation) ? null : $operation->security;

                if (Generator::isDefault($security) || !is_array($security) || $security === []) {
                    continue;
                }

                $scopes = self::listedScopes($operation);
                $line = $scopes
                    ? '**Service accounts:** requires the `' . implode('`, `', $scopes) . '` scope'
                        . (count($scopes) > 1 ? 's.' : '.')
                    : '**Service accounts:** not available.';

                $operation->description = Generator::isDefault($operation->description)
                    ? $line
                    : $line . "\n\n" . $operation->description;
            }
        }
    }

    /**
     * An operation is authenticated when it declares a non-empty security list.
     * `security: []` is OpenAPI's way of marking an endpoint public, and an absent
     * key means the same here because v2 declares no global security requirement.
     *
     * @param \OpenApi\Annotations\Operation $operation
     */
    private function isSecured($operation): bool
    {
        $security = $operation->security;

        return !Generator::isDefault($security) && is_array($security) && $security !== [];
    }

    /**
     * Static patterns before parameterised ones, then alphabetical.
     *
     * FastRoute throws BadRouteException when a static route is registered after a
     * variable route that would match it, which is why "/users/me" has to reach the
     * collector before "/users/{id}". Sorting removes the need to think about it.
     *
     * @param array{method:string,pattern:string} $a
     * @param array{method:string,pattern:string} $b
     */
    private function compareRoutes(array $a, array $b): int
    {
        $aVariable = (int) (strpos($a['pattern'], '{') !== false);
        $bVariable = (int) (strpos($b['pattern'], '{') !== false);

        return [$aVariable, $a['pattern'], $a['method']] <=> [$bVariable, $b['pattern'], $b['method']];
    }

    /**
     * Identifies the state of the sources: the file list plus their mtimes.
     */
    private function fingerprint(): string
    {
        $parts = [$this->basePath];

        foreach ($this->sourceFiles() as $file) {
            $parts[] = $file . ':' . (string) (@filemtime($file) ?: 0);
        }

        return md5(implode('|', $parts));
    }

    /**
     * @return list<string> every .php file under the scanned directories, sorted
     */
    private function sourceFiles(): array
    {
        $files = [];

        foreach ($this->scanDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            $entries = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($entries as $entry) {
                if ($entry->isFile() && strtolower($entry->getExtension()) === 'php') {
                    $files[] = $entry->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @return array{routes:list<array>,problems:list<string>}|null null on a miss
     */
    private function readCache(string $fingerprint): ?array
    {
        if ($this->cacheFile === null || !is_file($this->cacheFile)) {
            return null;
        }

        $cached = @include $this->cacheFile;

        if (!is_array($cached)
            || ($cached['fingerprint'] ?? null) !== $fingerprint
            || !is_array($cached['routes'] ?? null)
            || !is_array($cached['problems'] ?? null)
        ) {
            return null;
        }

        return ['routes' => $cached['routes'], 'problems' => $cached['problems']];
    }

    /**
     * @param list<array> $routes
     * @param list<string> $problems
     */
    private function writeCache(string $fingerprint, array $routes, array $problems): void
    {
        if ($this->cacheFile === null) {
            return;
        }

        $dir = dirname($this->cacheFile);

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }

        $payload = "<?php\n\n"
            . "// Generated by OpenEclass\\Api\\Routing\\RouteLoader. Do not edit; it is\n"
            . "// rewritten whenever a file under api/v2/src/Controllers changes.\n\n"
            . 'return ' . var_export([
                'fingerprint' => $fingerprint,
                'routes' => $routes,
                'problems' => $problems,
            ], true) . ";\n";

        // Written aside and renamed so a concurrent request never includes a
        // half-written file.
        $temporary = $this->cacheFile . '.' . getmypid() . '.tmp';

        if (@file_put_contents($temporary, $payload, LOCK_EX) === false) {
            return;
        }

        if (!@rename($temporary, $this->cacheFile)) {
            @unlink($temporary);

            return;
        }

        // Required when opcache runs with validate_timestamps off.
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->cacheFile, true);
        }
    }
}
