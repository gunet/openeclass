<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenApi\Attributes as OA;

class UserController
{
    #[OA\Get(
        path: "/users",
        summary: "List users",
        description: "Retrieve a paginated list of users (Admin only)",
        operationId: "listUsers",
        tags: ["Users"],
        parameters: [
            new OA\Parameter(
                name: "page",
                in: "query",
                description: "Page number for pagination",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, default: 1)
            ),
            new OA\Parameter(
                name: "limit",
                in: "query",
                description: "Number of results per page",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, maximum: 100, default: 25)
            ),
            new OA\Parameter(
                name: "status",
                in: "query",
                description: "Filter by user status",
                required: false,
                schema: new OA\Schema(type: "string", enum: ["active", "inactive"])
            ),
            new OA\Parameter(
                name: "search",
                in: "query",
                description: "Search in name, username, or email",
                required: false,
                schema: new OA\Schema(type: "string")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Users retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/User")
                        ),
                        new OA\Property(property: "pagination", ref: "#/components/schemas/Pagination")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Forbidden - admin access required",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function list(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        
        // Only admins can list all users
        if ($user['role'] !== 'admin') {
            $error = ErrorResponse::forbidden('Admin access required');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }
        
        $queryParams = $request->getQueryParams();
        $page = max(1, (int)($queryParams['page'] ?? 1));
        $limit = min(100, max(1, (int)($queryParams['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        
        try {
            $conditions = ["1=1"];
            $params = [];
            
            // Filter by status
            if (isset($queryParams['status'])) {
                if ($queryParams['status'] === 'active') {
                    $conditions[] = "password != ''";
                } elseif ($queryParams['status'] === 'inactive') {
                    $conditions[] = "password = ''";
                }
            }
            
            // Search filter
            if (!empty($queryParams['search'])) {
                $search = '%' . $queryParams['search'] . '%';
                $conditions[] = "(givenname LIKE ?s OR surname LIKE ?s OR username LIKE ?s OR email LIKE ?s)";
                $params = array_merge($params, [$search, $search, $search, $search]);
            }
            
            $whereClause = implode(' AND ', $conditions);
            
            // Get total count
            $totalQuery = "SELECT COUNT(*) as count FROM user WHERE " . $whereClause;
            $total = \Database::get()->querySingle($totalQuery, ...$params)->count;
            
            // Get users
            $usersQuery = "SELECT id, username, givenname, surname, email, am, registered_at 
                          FROM user 
                          WHERE " . $whereClause . " 
                          ORDER BY surname, givenname 
                          LIMIT ?d OFFSET ?d";
            
            $params[] = $limit;
            $params[] = $offset;
            
            $userRecords = \Database::get()->queryArray($usersQuery, ...$params);
            
            // Format user data
            $users = [];
            if ($userRecords) {
                $users = array_map(function($user) {
                    return $this->formatUserData($user);
                }, $userRecords);
            }
            
            $responseData = [
                'data' => $users,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => ceil($total / $limit),
                    'total_results' => $total,
                    'per_page' => $limit
                ]
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve users');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    #[OA\Get(
        path: "/users/me",
        summary: "Get current user profile",
        description: "Retrieve the authenticated user's profile information",
        operationId: "getCurrentUser",
        tags: ["Users"],
        responses: [
            new OA\Response(
                response: 200,
                description: "User profile retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/User")
                    ]
                )
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function me(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        // Service tokens have no associated user; return a clean 403 rather than
        // querying with a null id.
        if (($user['role'] ?? null) === 'service') {
            $error = ErrorResponse::forbidden('This endpoint requires a user token');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        try {
            $userRecord = \Database::get()->querySingle(
                "SELECT * FROM user WHERE id = ?d",
                $user['id']
            );
            
            if (!$userRecord) {
                $error = ErrorResponse::notFound('User', $user['id']);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            $userData = $this->formatDetailedUserData($userRecord);
            
            $responseData = [
                'data' => $userData
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve user profile');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    #[OA\Get(
        path: "/users/{id}",
        summary: "Get user profile",
        description: "Retrieve a specific user's profile information",
        operationId: "getUser",
        tags: ["Users"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "User ID",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "User profile retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/User")
                    ]
                )
            ),
            new OA\Response(
                response: 404,
                description: "User not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function get(Request $request, Response $response, array $args): Response
    {
        $userId = (int)$args['id'];
        $currentUser = $request->getAttribute('user');
        
        // Users can only view their own profile unless they're admin
        if ($currentUser['role'] !== 'admin' && $currentUser['id'] !== $userId) {
            $error = ErrorResponse::forbidden('You can only view your own profile');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }
        
        try {
            $userRecord = \Database::get()->querySingle(
                "SELECT * FROM user WHERE id = ?d",
                $userId
            );
            
            if (!$userRecord) {
                $error = ErrorResponse::notFound('User', $userId);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            $userData = $this->formatDetailedUserData($userRecord);
            
            $responseData = [
                'data' => $userData
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve user');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Placeholder methods for other CRUD operations.
     *
     * They answer 501 rather than doing anything, but they still carry their
     * OpenAPI attribute: RouteLoader builds the route table from those attributes,
     * so an unannotated method is an endpoint that does not exist.
     */
    #[OA\Post(
        path: "/users",
        summary: "Create a user",
        description: "Not implemented yet. Always answers 501.",
        operationId: "createUser",
        tags: ["Users"],
        responses: [
            new OA\Response(
                response: 501,
                description: "User creation is not implemented",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function create(Request $request, Response $response): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'User creation not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    #[OA\Put(
        path: "/users/{id}",
        summary: "Update a user",
        description: "Not implemented yet. Always answers 501.",
        operationId: "updateUser",
        tags: ["Users"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "User ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 789)
            )
        ],
        responses: [
            new OA\Response(
                response: 501,
                description: "User update is not implemented",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function update(Request $request, Response $response, array $args): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'User update not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    private function formatUserData($user): array
    {
        return [
            'id' => (int)$user->id,
            'username' => $user->username,
            'first_name' => $user->givenname,
            'last_name' => $user->surname,
            'email' => $user->email,
            'student_id' => $user->am,
            'registered_at' => $user->registered_at ? date('c', strtotime($user->registered_at)) : null,
            'last_login' => null // Field not available in this version
        ];
    }
    
    private function formatDetailedUserData($user): array
    {
        $basicData = $this->formatUserData($user);
        
        // Add additional profile fields
        $basicData['phone'] = $user->phone ?? '';
        $basicData['description'] = $user->description ?? '';
        $basicData['institution'] = $user->institution ?? '';
        $basicData['department'] = $user->department ?? '';
        $basicData['lang'] = $user->lang ?? 'en';
        
        // Get enrollment statistics
        $enrollmentStats = \Database::get()->querySingle(
            "SELECT COUNT(*) as count FROM course_user WHERE user_id = ?d",
            $user->id
        );
        
        $basicData['enrollment_count'] = (int)$enrollmentStats->count;
        
        return $basicData;
    }
}