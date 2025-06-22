<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenApi\Attributes as OA;

class CourseController
{
    #[OA\Get(
        path: "/courses",
        summary: "List courses",
        description: "Retrieve a paginated list of courses with optional filtering",
        operationId: "listCourses",
        tags: ["Courses"],
        parameters: [
            new OA\Parameter(
                name: "page",
                in: "query",
                description: "Page number for pagination",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, default: 1, example: 1)
            ),
            new OA\Parameter(
                name: "limit",
                in: "query",
                description: "Number of results per page",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, maximum: 100, default: 25, example: 25)
            ),
            new OA\Parameter(
                name: "department_id",
                in: "query",
                description: "Filter courses by department ID",
                required: false,
                schema: new OA\Schema(type: "integer", example: 5)
            ),
            new OA\Parameter(
                name: "visibility",
                in: "query",
                description: "Filter by course visibility",
                required: false,
                schema: new OA\Schema(
                    type: "string",
                    enum: ["open", "registration", "closed"],
                    example: "registration"
                )
            ),
            new OA\Parameter(
                name: "search",
                in: "query",
                description: "Search in course title and description",
                required: false,
                schema: new OA\Schema(type: "string", example: "computer science")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with course list",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/Course")
                        ),
                        new OA\Property(property: "pagination", ref: "#/components/schemas/Pagination"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 400,
                description: "Bad request - invalid parameters",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 401,
                description: "Unauthorized - authentication required",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function list(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $queryParams = $request->getQueryParams();
        
        // Pagination parameters
        $page = max(1, (int)($queryParams['page'] ?? 1));
        $limit = min(100, max(1, (int)($queryParams['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        
        // Filter parameters
        $departmentId = isset($queryParams['department_id']) ? (int)$queryParams['department_id'] : null;
        $visibility = $queryParams['visibility'] ?? null;
        $search = $queryParams['search'] ?? null;
        
        try {
            // Build query conditions
            $conditions = ["c.visible != ?d"];
            $params = [COURSE_INACTIVE];
            
            if ($departmentId) {
                $conditions[] = "cd.department = ?d";
                $params[] = $departmentId;
            }
            
            if ($visibility) {
                $visibilityMap = [
                    'open' => COURSE_OPEN,
                    'registration' => COURSE_REGISTRATION,
                    'closed' => COURSE_CLOSED
                ];
                if (isset($visibilityMap[$visibility])) {
                    $conditions[] = "c.visible = ?d";
                    $params[] = $visibilityMap[$visibility];
                }
            }
            
            if ($search) {
                $conditions[] = "(c.title LIKE ?s OR c.description LIKE ?s)";
                $searchTerm = '%' . $search . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $whereClause = implode(' AND ', $conditions);
            
            // Get total count
            $totalQuery = "SELECT COUNT(DISTINCT c.id) as count FROM course c 
                          LEFT JOIN course_department cd ON c.id = cd.course 
                          WHERE " . $whereClause;
            $total = \Database::get()->querySingle($totalQuery, ...$params)->count;
            
            // Get courses
            $coursesQuery = "SELECT c.*, h.name as department_name, h.id as department_id
                           FROM course c 
                           LEFT JOIN course_department cd ON c.id = cd.course
                           LEFT JOIN hierarchy h ON cd.department = h.id 
                           WHERE " . $whereClause . " 
                           ORDER BY c.title 
                           LIMIT ?d OFFSET ?d";
            
            $params[] = $limit;
            $params[] = $offset;
            
            $courseRecords = \Database::get()->queryArray($coursesQuery, ...$params);
            
            // Format course data
            $courses = [];
            if ($courseRecords) {
                $courses = array_map(function($course) {
                    return $this->formatCourseData($course);
                }, $courseRecords);
            }
            
            $responseData = [
                'data' => $courses,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => ceil($total / $limit),
                    'total_results' => $total,
                    'per_page' => $limit
                ],
                'meta' => [
                    'version' => '2.0',
                    'generated_at' => date('c')
                ]
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve courses');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    #[OA\Get(
        path: "/courses/{id}",
        summary: "Get course details",
        description: "Retrieve detailed information about a specific course",
        operationId: "getCourse",
        tags: ["Courses"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Course details retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Course")
                    ]
                )
            ),
            new OA\Response(
                response: 404,
                description: "Course not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function get(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');
        
        try {
            $course = \Database::get()->querySingle(
                "SELECT c.*, h.name as department_name, h.id as department_id
                 FROM course c 
                 LEFT JOIN course_department cd ON c.id = cd.course
                 LEFT JOIN hierarchy h ON cd.department = h.id 
                 WHERE c.id = ?d AND c.visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            
            if (!$course) {
                $error = ErrorResponse::notFound('Course', $courseId);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Check if user has access to this course
            if (!$this->hasAccessToCourse($user, $courseId)) {
                $error = ErrorResponse::forbidden('Access denied to this course');
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            $courseData = $this->formatDetailedCourseData($course);
            
            $responseData = [
                'data' => $courseData
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve course');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Placeholder methods for other CRUD operations
     */
    public function create(Request $request, Response $response): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'Course creation not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    public function update(Request $request, Response $response, array $args): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'Course update not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    public function delete(Request $request, Response $response, array $args): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'Course deletion not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    private function formatCourseData($course): array
    {
        return [
            'id' => (int)$course->id,
            'code' => $course->code,
            'title' => $course->title,
            'description' => $course->description,
            'public_code' => $course->public_code,
            'department' => [
                'id' => (int)($course->department_id ?? 0),
                'name' => $course->department_name ?? 'No Department'
            ],
            'visibility' => $this->getVisibilityString($course->visible),
            'language' => $course->lang,
            'created_at' => $course->created ? date('c', strtotime($course->created)) : null,
            'view_type' => $course->view_type,
            'has_password' => !empty($course->password)
        ];
    }
    
    private function formatDetailedCourseData($course): array
    {
        $basicData = $this->formatCourseData($course);
        
        // Add detailed fields
        $basicData['syllabus'] = $course->objectives ?? '';
        $basicData['course_license'] = $course->course_license ?? '';
        
        // Get enrollment statistics
        $enrollmentStats = \Database::get()->querySingle(
            "SELECT COUNT(*) as total FROM course_user WHERE course_id = ?d",
            $course->id
        );
        
        $basicData['enrollment_count'] = (int)$enrollmentStats->total;
        
        return $basicData;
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
    
    private function hasAccessToCourse($user, $courseId): bool
    {
        // Admin can access all courses
        if ($user['role'] === 'admin') {
            return true;
        }
        
        // Check if user is enrolled in the course
        $enrollment = \Database::get()->querySingle(
            "SELECT * FROM course_user WHERE user_id = ?d AND course_id = ?d",
            $user['id'], $courseId
        );
        
        return (bool)$enrollment;
    }
}