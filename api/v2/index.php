<?php
require_once __DIR__ . '/bootstrap.php';

use Slim\Factory\AppFactory;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Middleware\AuthMiddleware;
use OpenEclass\Api\Middleware\MaintenanceMiddleware;
use OpenEclass\Api\Middleware\RequireScopes;
use OpenEclass\Api\Middleware\CorsMiddleware;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Routing\RouteLoader;

// Directories scanned for OpenAPI attributes. They feed both the route table and
// the published spec, so an endpoint cannot appear in one and be missing from the
// other.
const API_V2_SOURCES = [
    __DIR__ . '/src/Controllers',
    __DIR__ . '/src/Models',
];

// Matches the url on the OA\Server annotation in SystemController: annotated paths
// are relative to it.
const API_V2_BASE_PATH = '/api/v2';

// Create Slim app
$app = AppFactory::create();

// Add error middleware
$errorMiddleware = $app->addErrorMiddleware(true, true, true);

// Add CORS middleware
$app->add(new CorsMiddleware());


// Add routing middleware
$app->addRoutingMiddleware();

// Add body parsing middleware
$app->addBodyParsingMiddleware();

// Documentation routes - no authentication required. These serve the spec rather
// than being part of it, so they stay hand-written.
$app->get(API_V2_BASE_PATH . '/docs[/]', function (Request $request, Response $response) {
    $html = file_get_contents(__DIR__ . '/docs/index.html');
    $response->getBody()->write($html);
    return $response->withHeader('Content-Type', 'text/html');
});

$app->get(API_V2_BASE_PATH . '/docs/openapi.json', function (Request $request, Response $response) {
    try {
        $openapi = \OpenApi\Generator::scan(API_V2_SOURCES);
        RouteLoader::describeScopes($openapi);

        $response->getBody()->write($openapi->toJson());
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Exception $e) {
        return ErrorResponse::internalErrorResponse($response, 'Failed to generate OpenAPI specification');
    }
});

// Every endpoint is registered from the #[OA\...] attribute above its controller
// method. Routes that declare `security` go behind the middleware below; the rest
// (health, jwks, system/info, oauth/token) stay public. See RouteLoader.
//
// Middleware order mirrors the previous $group->add() chain: Slim runs the
// last-added first, so AuthMiddleware wraps MaintenanceMiddleware and the caller's
// role is known by the time maintenance mode is checked.
//
// RequireScopes goes innermost on each secured route, holding the scopes its
// attribute lists; it refuses service-account tokens that lack one.
$routes = new RouteLoader(
    API_V2_SOURCES,
    API_V2_BASE_PATH,
    dirname(__DIR__, 2) . '/storage/api/routes.php'
);

$routes->register(
    $app,
    [new MaintenanceMiddleware(), new AuthMiddleware()],
    static fn (array $scopes) => new RequireScopes($scopes)
);

// Handle 404 for API routes
$app->map(['GET', 'POST', 'PUT', 'DELETE', 'PATCH'], '/{routes:.+}', function (Request $request, Response $response) {
    return ErrorResponse::notFoundResponse($response, 'The requested endpoint does not exist', [
        'method' => $request->getMethod(),
        'path' => $request->getUri()->getPath(),
        'available_endpoints' => [
            'GET /api/v2/health',
            'GET /api/v2/system/info',
            'POST /api/v2/oauth/token',
            'GET /api/v2/courses',
            'GET /api/v2/users'
        ]
    ]);
});

$app->run();
