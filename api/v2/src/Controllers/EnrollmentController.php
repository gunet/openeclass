<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\CourseLimit;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenApi\Attributes as OA;

class EnrollmentController
{
    #[OA\Get(
        path: "/courses/{course_id}/enrollments",
        summary: "List course enrollments",
        description: "Retrieve a list of users enrolled in a specific course",
        operationId: "listCourseEnrollments",
        tags: ["Enrollments"],
        parameters: [
            new OA\Parameter(
                name: "course_id",
                in: "path",
                description: "Course ID",
                required: true,
                schema: new OA\Schema(type: "integer")
            ),
            new OA\Parameter(
                name: "status",
                in: "query",
                description: "Filter by enrollment status",
                required: false,
                schema: new OA\Schema(type: "string", enum: ["teacher", "student"])
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Course enrollments retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(
                                type: "object",
                                properties: [
                                    new OA\Property(property: "user_id", type: "integer"),
                                    new OA\Property(property: "course_id", type: "integer"),
                                    new OA\Property(property: "status", type: "string"),
                                    new OA\Property(property: "enrolled_at", type: "string", format: "date-time"),
                                    new OA\Property(property: "user", ref: "#/components/schemas/User")
                                ]
                            )
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Forbidden - access denied to course",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Course not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["enrollments:read"]]]
    )]
    public function listCourseEnrollments(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['course_id'];
        $user = $request->getAttribute('user');
        $queryParams = $request->getQueryParams();
        
        try {
            // Check if course exists
            $course = \Database::get()->querySingle(
                "SELECT * FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            
            if (!$course) {
                $error = ErrorResponse::notFound('Course', $courseId);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Check if user has access to view enrollments
            if (!$this->canViewEnrollments($user, $courseId)) {
                $error = ErrorResponse::forbidden('Access denied to course enrollments');
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Build query conditions
            $conditions = ["cu.course_id = ?d"];
            $params = [$courseId];
            
            // Filter by status
            if (isset($queryParams['status'])) {
                if ($queryParams['status'] === 'teacher') {
                    $conditions[] = "cu.status = ?d";
                    $params[] = USER_TEACHER;
                } elseif ($queryParams['status'] === 'student') {
                    $conditions[] = "cu.status = ?d";
                    $params[] = USER_STUDENT;
                }
            }
            
            $whereClause = implode(' AND ', $conditions);
            
            // Get enrollments
            $enrollmentsQuery = "SELECT cu.*, u.username, u.givenname, u.surname, u.email, u.am
                               FROM course_user cu
                               JOIN user u ON cu.user_id = u.id
                               WHERE " . $whereClause . "
                               ORDER BY cu.status DESC, u.surname, u.givenname";
            
            $enrollmentRecords = \Database::get()->queryArray($enrollmentsQuery, ...$params);
            
            $enrollments = array_map(function($enrollment) {
                return $this->formatEnrollmentData($enrollment);
            }, $enrollmentRecords);
            
            $responseData = [
                'data' => $enrollments,
                'meta' => [
                    'course_id' => $courseId,
                    'total_enrollments' => count($enrollments)
                ]
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve course enrollments');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    #[OA\Get(
        path: "/users/{user_id}/enrollments",
        summary: "List user enrollments",
        description: "Retrieve a list of courses a user is enrolled in",
        operationId: "listUserEnrollments",
        tags: ["Enrollments"],
        parameters: [
            new OA\Parameter(
                name: "user_id",
                in: "path",
                description: "User ID",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "User enrollments retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(
                                type: "object",
                                properties: [
                                    new OA\Property(property: "course_id", type: "integer"),
                                    new OA\Property(property: "status", type: "string"),
                                    new OA\Property(property: "enrolled_at", type: "string", format: "date-time"),
                                    new OA\Property(property: "course", ref: "#/components/schemas/Course")
                                ]
                            )
                        )
                    ]
                )
            )
        ],
        security: [["bearerAuth" => ["enrollments:read"]]]
    )]
    public function listUserEnrollments(Request $request, Response $response, array $args): Response
    {
        $userId = (int)$args['user_id'];
        $currentUser = $request->getAttribute('user');
        
        // Users can only view their own enrollments unless they're admin
        if ($currentUser['role'] !== 'admin' && !ServiceAccounts::isServiceAccount($currentUser)
                && $currentUser['id'] !== $userId) {
            $error = ErrorResponse::forbidden('You can only view your own enrollments');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        // A service account limited to some courses sees only the people
        // enrolled in them, and only those enrollments; anyone else is "not
        // found", so the reply does not tell whether the user exists.
        if (ServiceAccounts::isServiceAccount($currentUser) && !CourseLimit::allowsUser($currentUser, $userId)) {
            $error = ErrorResponse::notFound('User', $userId);
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
        }

        try {
            $conditions = ['cu.user_id = ?d', 'c.visible != ?d'];
            $params = [$userId, COURSE_INACTIVE];
            if (ServiceAccounts::isServiceAccount($currentUser)
                    && ($inScope = CourseLimit::courseCondition($currentUser, 'c.id')) !== null) {
                $conditions[] = $inScope[0];
                array_push($params, ...$inScope[1]);
            }

            $enrollmentsQuery = "SELECT cu.*, c.title, c.code, c.public_code, c.visible, c.lang
                               FROM course_user cu
                               JOIN course c ON cu.course_id = c.id
                               WHERE " . implode(' AND ', $conditions) . "
                               ORDER BY c.title";

            $enrollmentRecords = \Database::get()->queryArray($enrollmentsQuery, ...$params);
            
            $enrollments = array_map(function($enrollment) {
                return $this->formatUserEnrollmentData($enrollment);
            }, $enrollmentRecords);
            
            $responseData = [
                'data' => $enrollments,
                'meta' => [
                    'user_id' => $userId,
                    'total_enrollments' => count($enrollments)
                ]
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve user enrollments');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    #[OA\Get(
        path: "/users/me/enrollments",
        summary: "Get current user's enrollments",
        description: "Retrieve a list of courses the authenticated user is enrolled in",
        operationId: "getMyEnrollments",
        tags: ["Enrollments"],
        responses: [
            new OA\Response(
                response: 200,
                description: "User enrollments retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(
                                type: "object",
                                properties: [
                                    new OA\Property(property: "course_id", type: "integer"),
                                    new OA\Property(property: "status", type: "string"),
                                    new OA\Property(property: "enrolled_at", type: "string", format: "date-time"),
                                    new OA\Property(property: "course", ref: "#/components/schemas/Course")
                                ]
                            )
                        )
                    ]
                )
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function myEnrollments(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        // Service tokens have no associated user; return a clean 403 rather than
        // querying enrollments with a null id.
        if (($user['role'] ?? null) === 'service') {
            $error = ErrorResponse::forbidden('This endpoint requires a user token');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        // Reuse the listUserEnrollments logic
        $args = ['user_id' => $user['id']];
        return $this->listUserEnrollments($request, $response, $args);
    }
    
    /**
     * Placeholder methods for enrollment management.
     *
     * They answer 501 rather than doing anything, but they still carry their
     * OpenAPI attribute: RouteLoader builds the route table from those attributes,
     * so an unannotated method is an endpoint that does not exist.
     */
    #[OA\Post(
        path: "/courses/{course_id}/enrollments",
        summary: "Enroll a user in a course",
        description: "Not implemented yet. Always answers 501.",
        operationId: "enrollUser",
        tags: ["Enrollments"],
        parameters: [
            new OA\Parameter(
                name: "course_id",
                in: "path",
                description: "Course ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            )
        ],
        responses: [
            new OA\Response(
                response: 501,
                description: "Enrollment is not implemented",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["enrollments:write"]]]
    )]
    public function enroll(Request $request, Response $response, array $args): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'User enrollment not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    #[OA\Delete(
        path: "/courses/{course_id}/enrollments/{user_id}",
        summary: "Remove a user from a course",
        description: "Not implemented yet. Always answers 501.",
        operationId: "unenrollUser",
        tags: ["Enrollments"],
        parameters: [
            new OA\Parameter(
                name: "course_id",
                in: "path",
                description: "Course ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "user_id",
                in: "path",
                description: "User ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 789)
            )
        ],
        responses: [
            new OA\Response(
                response: 501,
                description: "Unenrollment is not implemented",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["enrollments:write"]]]
    )]
    public function unenroll(Request $request, Response $response, array $args): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'User unenrollment not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    private function canViewEnrollments($user, $courseId): bool
    {
        // A service account with enrollments:read, within its course limit
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, (int) $courseId);
        }

        // Admin can view all enrollments
        if ($user['role'] === 'admin') {
            return true;
        }
        
        // Check if user is a teacher in this course
        $teacherCheck = \Database::get()->querySingle(
            "SELECT * FROM course_user WHERE user_id = ?d AND course_id = ?d AND status = ?d",
            $user['id'], $courseId, USER_TEACHER
        );
        
        return (bool)$teacherCheck;
    }
    
    private function formatEnrollmentData($enrollment): array
    {
        return [
            'user_id' => (int)$enrollment->user_id,
            'course_id' => (int)$enrollment->course_id,
            'status' => $this->getStatusString($enrollment->status),
            'enrolled_at' => $enrollment->reg_date ? date('c', strtotime($enrollment->reg_date)) : null,
            'user' => [
                'id' => (int)$enrollment->user_id,
                'username' => $enrollment->username,
                'first_name' => $enrollment->givenname,
                'last_name' => $enrollment->surname,
                'email' => $enrollment->email,
                'student_id' => $enrollment->am
            ]
        ];
    }
    
    private function formatUserEnrollmentData($enrollment): array
    {
        return [
            'course_id' => (int)$enrollment->course_id,
            'status' => $this->getStatusString($enrollment->status),
            'enrolled_at' => $enrollment->reg_date ? date('c', strtotime($enrollment->reg_date)) : null,
            'course' => [
                'id' => (int)$enrollment->course_id,
                'code' => $enrollment->code,
                'title' => $enrollment->title,
                'public_code' => $enrollment->public_code,
                'visibility' => $this->getVisibilityString($enrollment->visible),
                'language' => $enrollment->lang
            ]
        ];
    }
    
    private function getStatusString($status): string
    {
        switch ($status) {
            case USER_TEACHER: return 'teacher';
            case USER_STUDENT: return 'student';
            case USER_GUEST: return 'guest';
            default: return 'unknown';
        }
    }
    
    private function getVisibilityString($visible): string
    {
        switch ($visible) {
            case COURSE_OPEN: return 'open';
            case COURSE_REGISTRATION: return 'registration';
            case COURSE_CLOSED: return 'closed';
            case COURSE_INACTIVE: return 'inactive';
            default: return 'unknown';
        }
    }
}