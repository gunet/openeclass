<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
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
        security: [["bearerAuth" => ["courses:read"]]]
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

            // Optional "accessible" filter: limit the listing to the courses the
            // caller can actually reach — enrolled courses for a user, scoped
            // courses for a service token. Off by default (lists all courses).
            $accessibleOnly = filter_var($queryParams['accessible'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($accessibleOnly) {
                $accessibleIds = $this->accessibleCourseIds($user);
                if ($accessibleIds !== null) {  // null = unrestricted (admin / all_courses service)
                    if (empty($accessibleIds)) {
                        $conditions[] = "1 = 0";
                    } else {
                        $conditions[] = "c.id IN (" . implode(', ', array_fill(0, count($accessibleIds), '?d')) . ")";
                        foreach ($accessibleIds as $cid) {
                            $params[] = $cid;
                        }
                    }
                }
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
                    'version' => Version::API,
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
        security: [["bearerAuth" => ["courses:read"]]]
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
     * Placeholder methods for other CRUD operations.
     *
     * They answer 501 rather than doing anything, but they still carry their
     * OpenAPI attribute: RouteLoader builds the route table from those attributes,
     * so an unannotated method is an endpoint that does not exist.
     */
    #[OA\Post(
        path: "/courses",
        summary: "Create a course",
        description: "Not implemented yet. Always answers 501.",
        operationId: "createCourse",
        tags: ["Courses"],
        responses: [
            new OA\Response(
                response: 501,
                description: "Course creation is not implemented",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:create"]]]
    )]
    public function create(Request $request, Response $response): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'Course creation not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    #[OA\Patch(
        path: "/courses/{id}",
        summary: "Update a course",
        description: "Not implemented yet. Always answers 501. Partial update: send only the fields that change.",
        operationId: "updateCourse",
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
                response: 501,
                description: "Course update is not implemented",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:update"]]]
    )]
    public function update(Request $request, Response $response, array $args): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'Course update not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }
    
    #[OA\Delete(
        path: "/courses/{id}",
        summary: "Delete a course",
        description: "Not implemented yet. Always answers 501.",
        operationId: "deleteCourse",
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
                response: 501,
                description: "Course deletion is not implemented",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:delete"]]]
    )]
    public function delete(Request $request, Response $response, array $args): Response
    {
        $error = ErrorResponse::create('NOT_IMPLEMENTED', 'Course deletion not implemented yet');
        $response->getBody()->write(json_encode($error));
        return $response->withStatus(501)->withHeader('Content-Type', 'application/json');
    }

    #[OA\Get(
        path: "/courses/{id}/export",
        summary: "Export course archive",
        description: "Generate and download a ZIP archive of the course including all content, documents, and metadata. This is a synchronous operation that may take time for large courses.",
        operationId: "exportCourse",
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
                description: "Course archive ZIP file",
                content: new OA\MediaType(
                    mediaType: "application/zip"
                )
            ),
            new OA\Response(
                response: 404,
                description: "Course not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 403,
                description: "Access denied",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Export failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:export"]]]
    )]
    public function export(Request $request, Response $response, array $args): Response
    {
        global $webDir;

        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            $course = \Database::get()->querySingle(
                "SELECT * FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );

            if (!$course) {
                $error = ErrorResponse::notFound('Course', $courseId);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }

            if (!$this->canExportCourse($user, $courseId)) {
                $error = ErrorResponse::forbidden('Access denied - export requires admin or service role');
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }

            set_time_limit(0);

            require_once 'modules/course_info/archive_functions.php';

            $token = bin2hex(random_bytes(16));
            $tokenDir = "$webDir/courses/archive/$token";
            $basedir = "$tokenDir/$course->code";
            make_dir($basedir);

            $backup_date = date('Ymd-His');
            $backup_date_short = date('Ymd');
            $archivedir = "$basedir/$backup_date";
            make_dir($archivedir);

            archiveTables($courseId, $archivedir);

            // Never hand user credentials or personal data to the external chatbot
            // service: drop the sensitive table dumps before packaging the archive.
            foreach (['user'] as $sensitiveTable) {
                $dump = "$archivedir/$sensitiveTable";
                if (file_exists($dump)) {
                    unlink($dump);
                }
            }

            $zipfile = "$tokenDir/$course->code-$backup_date_short.zip";

            $zip = new \ZipArchive;
            if ($zip->open($zipfile, \ZipArchive::CREATE) !== true) {
                throw new \Exception('Failed to open archive for writing');
            }

            // Mirror doArchive(): treat a failure to add any part as fatal rather
            // than silently serving a truncated ZIP.
            $ok = $zip->addGlob("$archivedir/*", GLOB_NOSORT, ['remove_path' => $tokenDir]);
            $ok = addDir($zip, "$webDir/courses/$course->code", "$course->code/$backup_date/html") && $ok;
            $ok = addDir($zip, "$webDir/video/$course->code", "$course->code/$backup_date/video_files") && $ok;
            $zip->close();

            if (!$ok || !file_exists($zipfile)) {
                throw new \Exception('Failed to build course archive');
            }

            $fileSize = filesize($zipfile);
            $filename = "$course->code-$backup_date_short.zip";

            // Open the handle before the finally block removes the on-disk copy;
            // the OS keeps the bytes readable through the open descriptor.
            $stream = new \Slim\Psr7\Stream(fopen($zipfile, 'rb'));

            return $response
                ->withHeader('Content-Type', 'application/zip')
                ->withHeader('Content-Disposition', "attachment; filename=\"$filename\"")
                ->withHeader('Content-Length', (string)$fileSize)
                ->withHeader('Cache-Control', 'no-cache')
                ->withBody($stream);

        } catch (\Exception $e) {
            error_log('Course export failed (course ' . $courseId . '): ' . $e->getMessage());
            $error = ErrorResponse::internalError('Export failed');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        } finally {
            // Remove the working directory (table dumps plus the zip) on every exit
            // path so nothing sensitive lingers under the web root.
            if (isset($tokenDir) && is_dir($tokenDir)) {
                removeDir($tokenDir);
            }
        }
    }

    /**
     * The set of course ids the caller can access, for the "accessible" listing
     * filter. Returns null when the caller is unrestricted (admin, or an
     * all_courses service token) so the listing is left unfiltered; otherwise an
     * array of course ids (possibly empty) to restrict to.
     */
    private function accessibleCourseIds($user): ?array
    {
        $role = $user['role'] ?? null;

        if ($role === 'admin' || ServiceAccounts::isServiceAccount($user)) {
            return null;
        }

        if ($role === 'service') {
            if (!empty($user['all_courses'])) {
                return null;
            }
            return array_values(array_filter(array_map('intval', (array)($user['courses'] ?? []))));
        }

        // Regular user: courses they are enrolled in.
        $rows = \Database::get()->queryArray(
            "SELECT course_id FROM course_user WHERE user_id = ?d", $user['id'] ?? 0
        );
        return array_map(function ($r) { return (int)$r->course_id; }, $rows);
    }

    private function canExportCourse($user, $courseId): bool
    {
        // A service account reaches here only with the route's scope
        // (RequireScopes), and its scopes carry no course restriction.
        if ($user['role'] === 'admin' || ServiceAccounts::isServiceAccount($user)) {
            return true;
        }

        // Service tokens are limited to the courses baked into their scope.
        if ($user['role'] === 'service') {
            return $this->serviceCanAccessCourse($user, $courseId);
        }

        $enrollment = \Database::get()->querySingle(
            "SELECT * FROM course_user WHERE user_id = ?d AND course_id = ?d AND status = ?d",
            $user['id'], $courseId, USER_TEACHER
        );

        return (bool)$enrollment;
    }

    /**
     * Whether a service token may access a given course, based on the
     * 'courses' / 'all_courses' claims baked into the token.
     */
    private function serviceCanAccessCourse($user, $courseId): bool
    {
        if (!empty($user['all_courses'])) {
            return true;
        }
        $courses = array_map('intval', (array)($user['courses'] ?? []));
        return in_array((int)$courseId, $courses, true);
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
        // Admin can access all courses, and so can a service account with courses:read
        if ($user['role'] === 'admin' || ServiceAccounts::isServiceAccount($user)) {
            return true;
        }

        // Service tokens are limited to the courses baked into their scope.
        if ($user['role'] === 'service') {
            return $this->serviceCanAccessCourse($user, $courseId);
        }

        // Check if user is enrolled in the course
        $enrollment = \Database::get()->querySingle(
            "SELECT * FROM course_user WHERE user_id = ?d AND course_id = ?d",
            $user['id'], $courseId
        );

        return (bool)$enrollment;
    }
}