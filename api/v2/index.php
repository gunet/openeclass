<?php
require_once __DIR__ . '/bootstrap.php';

use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;
use Slim\Middleware\ErrorMiddleware;
use Slim\Exception\HttpNotFoundException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Middleware\AuthMiddleware;
use OpenEclass\Api\Middleware\MaintenanceMiddleware;
use OpenEclass\Api\Middleware\CorsMiddleware;
use OpenEclass\Api\Controllers\AuthController;
use OpenEclass\Api\Controllers\CourseController;
use OpenEclass\Api\Controllers\UserController;
use OpenEclass\Api\Controllers\EnrollmentController;
use OpenEclass\Api\Controllers\SystemController;
use OpenEclass\Api\Controllers\AiController;
use OpenEclass\Api\Models\ErrorResponse;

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

// Documentation routes - no authentication required
$app->get('/api/v2/docs[/]', function (Request $request, Response $response) {
    $html = file_get_contents(__DIR__ . '/docs/index.html');
    $response->getBody()->write($html);
    return $response->withHeader('Content-Type', 'text/html');
});

// Handle both possible paths for OpenAPI spec
$generateOpenApi = function (Request $request, Response $response) {
    try {
        $openapi = \OpenApi\Generator::scan([
            __DIR__ . '/src/Controllers',
            __DIR__ . '/src/Models'
        ]);
        
        $response->getBody()->write($openapi->toJson());
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Exception $e) {
        return ErrorResponse::internalErrorResponse($response, 'Failed to generate OpenAPI specification');
    }
};

$app->get('/api/v2/docs/openapi.json', $generateOpenApi);

// Health check endpoint - no authentication required
$app->get('/api/v2/health', [SystemController::class, 'health']);

// System info endpoint - no authentication required
$app->get('/api/v2/system/info', [SystemController::class, 'info']);

// JWKS endpoint - no authentication required (public keys for JWT verification)
$app->get('/api/v2/jwks', [SystemController::class, 'jwks']);

// OAuth2 token endpoint - no authentication required
$app->post('/api/v2/oauth/token', [AuthController::class, 'token']);

// API routes with authentication
$app->group('/api/v2', function (RouteCollectorProxy $group) {
    // Courses
    $group->get('/courses', [CourseController::class, 'list']);
    $group->get('/courses/{id}', [CourseController::class, 'get']);
    $group->get('/courses/{id}/export', [CourseController::class, 'export']);
    $group->post('/courses', [CourseController::class, 'create']);
    $group->put('/courses/{id}', [CourseController::class, 'update']);
    $group->delete('/courses/{id}', [CourseController::class, 'delete']);
    
    // Users (specific routes first, then parameterized)
    $group->get('/users', [UserController::class, 'list']);
    $group->get('/users/me', [UserController::class, 'me']);
    $group->get('/users/me/enrollments', [EnrollmentController::class, 'myEnrollments']);
    $group->get('/users/{id}', [UserController::class, 'get']);
    $group->get('/users/{user_id}/enrollments', [EnrollmentController::class, 'listUserEnrollments']);
    $group->post('/users', [UserController::class, 'create']);
    $group->put('/users/{id}', [UserController::class, 'update']);
    
    // Enrollments
    $group->get('/courses/{course_id}/enrollments', [EnrollmentController::class, 'listCourseEnrollments']);
    $group->post('/courses/{course_id}/enrollments', [EnrollmentController::class, 'enroll']);
    $group->delete('/courses/{course_id}/enrollments/{user_id}', [EnrollmentController::class, 'unenroll']);
    
    // System stats (admin only)
    $group->get('/system/stats', [SystemController::class, 'stats']);

    // AI provider config assigned to the calling service token
    $group->get('/ai/providers', [AiController::class, 'providers']);

})->add(new MaintenanceMiddleware())->add(new AuthMiddleware());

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