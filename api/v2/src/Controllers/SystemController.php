<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Info(
    title: "OpenEclass API v2",
    version: "2.0.0",
    contact: new OA\Contact(
        email: "info@openeclass.org",
        name: "OpenEclass Development Team"
    ),
    license: new OA\License(
        name: "GPL v2",
        url: "https://www.gnu.org/licenses/old-licenses/gpl-2.0.html"
    )
)]
#[OA\Server(
    url: "/api/v2",
    description: "OpenEclass API v2 Server"
)]
#[OA\SecurityScheme(
    securityScheme: "bearerAuth",
    type: "http",
    scheme: "bearer",
    bearerFormat: "JWT"
)]
class SystemController
{
    #[OA\Get(
        path: "/health",
        summary: "Health check endpoint",
        description: "Check if the API is healthy and operational",
        operationId: "healthCheck",
        tags: ["System"],
        responses: [
            new OA\Response(
                response: 200,
                description: "API is healthy",
                content: new OA\JsonContent(
                    type: "object",
                    properties: [
                        new OA\Property(property: "status", type: "string", example: "healthy"),
                        new OA\Property(property: "timestamp", type: "string", format: "date-time", example: "2024-01-21T12:00:00Z"),
                        new OA\Property(property: "version", type: "string", example: "2.0.0"),
                        new OA\Property(
                            property: "checks",
                            type: "object",
                            properties: [
                                new OA\Property(property: "database", type: "string", example: "ok")
                            ]
                        )
                    ]
                )
            )
        ]
    )]
    public function health(Request $request, Response $response): Response
    {
        $checks = [
            'database' => $this->checkDatabase()
        ];
        
        $allHealthy = !in_array('error', $checks);
        
        $healthData = [
            'status' => $allHealthy ? 'healthy' : 'unhealthy',
            'timestamp' => date('c'),
            'version' => '2.0.0',
            'checks' => $checks
        ];
        
        $response->getBody()->write(json_encode($healthData));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($allHealthy ? 200 : 503);
    }
    
    #[OA\Get(
        path: "/system/info",
        summary: "Get system information",
        description: "Retrieve basic system information and API details",
        operationId: "getSystemInfo",
        tags: ["System"],
        responses: [
            new OA\Response(
                response: 200,
                description: "System information retrieved successfully",
                content: new OA\JsonContent(
                    type: "object",
                    properties: [
                        new OA\Property(property: "api_version", type: "string", example: "2.0.0"),
                        new OA\Property(property: "openeclass_version", type: "string", example: "4.1"),
                        new OA\Property(property: "php_version", type: "string", example: "8.1.0"),
                        new OA\Property(property: "supported_auth", type: "array", items: new OA\Items(type: "string"), example: ["Bearer JWT"]),
                        new OA\Property(property: "documentation_url", type: "string", example: "/api/v2/docs")
                    ]
                )
            )
        ]
    )]
    public function info(Request $request, Response $response): Response
    {
        global $siteName;
        
        $info = [
            'api_version' => '2.0.0',
            'openeclass_version' => '4.1',
            'php_version' => PHP_VERSION,
            'site_name' => $siteName ?? 'OpenEclass',
            'supported_auth' => ['Bearer JWT'],
            'documentation_url' => '/api/v2/docs',
            'endpoints' => [
                'health' => '/health',
                'documentation' => '/docs',
                'openapi_spec' => '/docs/openapi.json'
            ]
        ];
        
        $response->getBody()->write(json_encode($info));
        return $response->withHeader('Content-Type', 'application/json');
    }
    
    #[OA\Get(
        path: "/system/stats",
        summary: "Get system statistics",
        description: "Retrieve system usage statistics (Admin only)",
        operationId: "getSystemStats",
        tags: ["System"],
        security: [["bearerAuth" => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: "System statistics retrieved successfully",
                content: new OA\JsonContent(
                    type: "object",
                    properties: [
                        new OA\Property(property: "total_users", type: "integer", example: 1250),
                        new OA\Property(property: "active_users", type: "integer", example: 1100),
                        new OA\Property(property: "total_courses", type: "integer", example: 150),
                        new OA\Property(property: "active_courses", type: "integer", example: 120),
                        new OA\Property(property: "total_enrollments", type: "integer", example: 8500),
                        new OA\Property(
                            property: "api_usage",
                            type: "object",
                            properties: [
                                new OA\Property(property: "requests_today", type: "integer", example: 2340),
                                new OA\Property(property: "requests_this_month", type: "integer", example: 45600)
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: "Unauthorized - authentication required",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 403,
                description: "Forbidden - admin access required",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ]
    )]
    public function stats(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        
        // Check if user is admin
        if (!$user || $user['role'] !== 'admin') {
            $error = ErrorResponse::forbidden('Admin access required');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }
        
        try {
            $stats = [
                'total_users' => $this->getTotalUsers(),
                'active_users' => $this->getActiveUsers(),
                'total_courses' => $this->getTotalCourses(),
                'active_courses' => $this->getActiveCourses(),
                'total_enrollments' => $this->getTotalEnrollments(),
                'api_usage' => [
                    'requests_today' => $this->getApiRequestsToday(),
                    'requests_this_month' => $this->getApiRequestsThisMonth()
                ],
                'generated_at' => date('c')
            ];
            
            $response->getBody()->write(json_encode($stats));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve statistics');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    private function checkDatabase(): string
    {
        try {
            \Database::get()->query("SELECT 1");
            return 'ok';
        } catch (\Exception $e) {
            return 'error';
        }
    }
    
    
    private function getTotalUsers(): int
    {
        return \Database::get()->querySingle("SELECT COUNT(*) as count FROM user")->count;
    }
    
    private function getActiveUsers(): int
    {
        return \Database::get()->querySingle("SELECT COUNT(*) as count FROM user WHERE password != ''")->count;
    }
    
    private function getTotalCourses(): int
    {
        return \Database::get()->querySingle("SELECT COUNT(*) as count FROM course")->count;
    }
    
    private function getActiveCourses(): int
    {
        return \Database::get()->querySingle("SELECT COUNT(*) as count FROM course WHERE visible != ?d", COURSE_INACTIVE)->count;
    }
    
    private function getTotalEnrollments(): int
    {
        return \Database::get()->querySingle("SELECT COUNT(*) as count FROM course_user")->count;
    }
    
    private function getApiRequestsToday(): int
    {
        // TODO: Implement API usage tracking
        return 0;
    }
    
    private function getApiRequestsThisMonth(): int
    {
        // TODO: Implement API usage tracking
        return 0;
    }
}