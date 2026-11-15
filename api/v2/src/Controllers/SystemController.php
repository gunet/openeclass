<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

#[OA\OpenApi(openapi: "3.1.0")]
#[OA\Info(
    title: "OpenEclass API v2",
    version: "2.0.0",
    contact: new OA\Contact(
        email: "info@openeclass.org",
        name: "OpenEclass Development Team"
    ),
    license: new OA\License(
        name: "GPL-2.0-or-later",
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
    description: "A user's token from POST /oauth/token, or a service-account token issued by "
        . "an administrator under External Tools. A user's access follows their role. A "
        . "service account may call only operations whose security requirement lists scopes, "
        . "and only when its token carries every one of them; it is refused with 403 "
        . "INSUFFICIENT_SCOPE otherwise. A service account may be limited to some courses: it then "
        . "reaches only those courses and the users enrolled in them, and cannot use the "
        . "platform-wide scopes users:create, courses:create and system:read.",
    scheme: "bearer",
    bearerFormat: "JWT"
)]
class SystemController
{
    #[OA\Get(
        path: "/jwks",
        summary: "JSON Web Key Set",
        description: "Returns the public keys used to sign JWTs (RS256). Used by external services to verify auth_tokens issued by this installation.",
        operationId: "getJwks",
        tags: ["System"],
        responses: [
            new OA\Response(
                response: 200,
                description: "JWKS containing the RSA public key(s)",
                content: new OA\JsonContent(
                    type: "object",
                    properties: [
                        new OA\Property(
                            property: "keys",
                            type: "array",
                            items: new OA\Items(
                                type: "object",
                                properties: [
                                    new OA\Property(property: "kty", type: "string", example: "RSA"),
                                    new OA\Property(property: "alg", type: "string", example: "RS256"),
                                    new OA\Property(property: "kid", type: "string"),
                                    new OA\Property(property: "e", type: "string"),
                                    new OA\Property(property: "n", type: "string"),
                                    new OA\Property(property: "use", type: "string", example: "sig")
                                ]
                            )
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 500,
                description: "Failed to generate JWKS (OpenSSL misconfiguration)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ]
    )]
    public function jwks(Request $request, Response $response): Response
    {
        try {
            require_once 'modules/lti/classes/JwksHelper.php';
            \JwksHelper::verifyPrivateKeyExists();
            $jwks = \JwksHelper::getJwks();

            $response->getBody()->write(json_encode($jwks, JSON_UNESCAPED_SLASHES));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Cache-Control', 'public, max-age=3600');
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to generate JWKS');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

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
            'version' => Version::API,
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
                        new OA\Property(property: "openeclass_version", type: "string", description: "Version of the platform code that is running", example: "4.4"),
                        new OA\Property(property: "openeclass_db_version", type: "string", description: "Version the database was provisioned or last upgraded to", example: "4.4"),
                        new OA\Property(property: "site_name", type: "string", example: "Open eClass"),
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
            'api_version' => Version::API,
            'openeclass_version' => Version::platform(),
            'openeclass_db_version' => Version::platformDatabase(),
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
        security: [["bearerAuth" => ["system:read"]]],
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
        
        // Admins, and service accounts holding system:read (RequireScopes)
        if (!$user || ($user['role'] !== 'admin' && !ServiceAccounts::isServiceAccount($user))) {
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