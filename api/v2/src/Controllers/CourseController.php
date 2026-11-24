<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class CourseController
{
    /**
     * Base course select query
     */
    private const COURSE_SELECT = "SELECT c.*, h.name AS department_name, h.id AS department_id
        FROM course c
        LEFT JOIN hierarchy h ON h.id = (SELECT MIN(cdp.department) FROM course_department cdp WHERE cdp.course = c.id)";

    /** API visibility names => course.visible values. */
    private const VISIBILITY = [
        'closed' => COURSE_CLOSED,
        'registration' => COURSE_REGISTRATION,
        'open' => COURSE_OPEN,
        'inactive' => COURSE_INACTIVE,
    ];

    /** include/license_info.php: 0 = none, 1-6 = CC variants, 10 = all rights reserved. */
    private const LICENSES = [0, 1, 2, 3, 4, 5, 6, 10];

    /**
     * API view types. 'flippedclassroom' is stored as view_type 'units' with
     * flipped_flag 2, and 'sessions' implies a collaborative course, exactly as
     * modules/course_info/index.php stores them.
     */
    private const VIEW_TYPES = ['simple', 'units', 'wall', 'flippedclassroom', 'sessions'];

    /**
     * Writable course fields (request key => type).
     */
    private const COURSE_FIELDS = [
        'title' => 'string',
        'description' => 'html',
        'public_code' => 'string',
        'prof_names' => 'string',
        'lang' => 'string',
        'visible' => 'visibility',
        'course_license' => 'integer',
        'view_type' => 'string',
        'is_collaborative' => 'boolean',
        'doc_quota' => 'quota',
        'group_quota' => 'quota',
        'video_quota' => 'quota',
        'dropbox_quota' => 'quota',
        'start_date' => 'date',
        'end_date' => 'date',
        'reg_start_date' => 'date',
        'reg_end_date' => 'date',
        'password' => 'password',
    ];

    /** Fields only POST /courses accepts, on top of COURSE_FIELDS. */
    private const CREATE_ONLY_FIELDS = [
        'department_id' => 'integer',
        'teacher_username' => 'string',
    ];

    private const QUOTA_FIELDS = ['doc_quota', 'group_quota', 'video_quota', 'dropbox_quota'];


    /** @var array<int,list<int>> admin.privilege values per user id, per request */
    private array $privilegeCache = [];

    #[OA\Get(
        path: "/courses",
        summary: "List courses",
        description: "Retrieve all courses with optional filtering. Inactive courses are never listed.",
        operationId: "listCourses",
        tags: ["Courses"],
        parameters: [
            new OA\Parameter(
                name: "department_id",
                in: "query",
                description: "Filter courses by department ID (matches any of the course's departments)",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, example: 5)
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
            ),
            new OA\Parameter(
                name: "accessible",
                in: "query",
                description: "Only list courses the caller can open with GET /courses/{id}: enrolled courses, "
                    . "open courses and courses the caller administers for a user; the courses in scope for a "
                    . "service token. Administrators, power users and all_courses service tokens are unrestricted.",
                required: false,
                schema: new OA\Schema(type: "boolean", default: false, example: true)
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

        // --- Parameter validation: invalid values are a 400, never silently ignored ---
        $errors = [];

        $departmentId = $this->intQueryParam($queryParams, 'department_id', null, 1, null, $errors);

        $visibility = $queryParams['visibility'] ?? null;
        $listableVisibility = ['open', 'registration', 'closed'];
        if ($visibility !== null && (!is_string($visibility) || !in_array($visibility, $listableVisibility, true))) {
            $errors['visibility'][] = 'visibility must be one of: ' . implode(', ', $listableVisibility);
        }

        $search = $queryParams['search'] ?? null;
        if ($search !== null && !is_string($search)) {
            $errors['search'][] = 'search must be a string';
        }

        $accessibleOnly = false;
        if (isset($queryParams['accessible'])) {
            $accessibleOnly = is_string($queryParams['accessible'])
                ? filter_var($queryParams['accessible'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : null;
            if ($accessibleOnly === null) {
                $errors['accessible'][] = 'accessible must be a boolean (true/false/1/0)';
            }
        }

        if ($errors) {
            return $this->jsonError($response, 400, ErrorResponse::validationError('Invalid query parameters', $errors));
        }

        try {
            // Build query conditions
            $conditions = ["c.visible != ?d"];
            $params = [COURSE_INACTIVE];

            if ($departmentId !== null) {
                $conditions[] = "EXISTS (SELECT 1 FROM course_department cdf WHERE cdf.course = c.id AND cdf.department = ?d)";
                $params[] = $departmentId;
            }

            if ($visibility !== null) {
                $conditions[] = "c.visible = ?d";
                $params[] = self::VISIBILITY[$visibility];
            }

            if ($search !== null && $search !== '') {
                $searchTerm = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $conditions[] = "(c.title LIKE ?s ESCAPE '!' OR c.description LIKE ?s ESCAPE '!')";
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }

            // Optional "accessible" filter: limit the listing to the courses the
            if ($accessibleOnly) {
                $accessible = $this->accessibleCourseCondition($user);
                if ($accessible !== null) {  // null = unrestricted
                    [$accessibleSql, $accessibleParams] = $accessible;
                    $conditions[] = $accessibleSql;
                    array_push($params, ...$accessibleParams);
                }
            }

            $whereClause = implode(' AND ', $conditions);

            // Get all matching courses (c.id breaks title ties so the order is stable)
            $courseRecords = \Database::get()->queryArray(
                self::COURSE_SELECT . " WHERE " . $whereClause . " ORDER BY c.title, c.id",
                ...$params
            );
            if ($courseRecords === null) {
                throw new \RuntimeException('course list query failed');
            }

            $courses = array_map(function ($course) {
                return $this->formatCourseData($course);
            }, $courseRecords);

            $responseData = [
                'data' => $courses,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 course listing failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve courses'));
        }
    }




    #[OA\Get(
        path: "/courses/{id}",
        summary: "Get course details",
        description: "Retrieve detailed information about a specific course. Open courses are readable by any "
            . "authenticated user; other courses by their members and administrators. Inactive courses are "
            . "visible only to those who can manage them.",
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
                response: 403,
                description: "Access denied",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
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
            $course = \Database::get()->querySingle(self::COURSE_SELECT . " WHERE c.id = ?d", $courseId);

            return $this->respondWithCourse($response, $user, $course, $courseId);
        } catch (\Throwable $e) {
            error_log('API v2 course retrieval failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve course'));
        }
    }


    /**
     * Course creation.
     *
     * A port of modules/create_course/create_course.php, the portfolio form.
     * The access check mirrors the form's own gate (teacher account status, or
     * department manager / power user / admin); service tokens may create
     * courses only with the all_courses claim, mirroring the v1 API.
     *
     * The form's follow-up writes (default modules, teacher enrollment,
     * department link, forum category) run in one transaction and every write
     * is checked: inside a transaction Database::query() neither throws nor
     * rolls back on failure, it only returns null. The directory structure is
     * created before the transaction on purpose: a leftover directory is
     * harmless (new_code() skips codes whose directory exists), whereas a
     * course row without its directory is not.
     */
    #[OA\Post(
        path: "/courses",
        summary: "Create course",
        description: "Create a new course. Mirrors the course creation form: the caller must be an admin, a user "
            . "with teacher account status, a power user / department manager, or a service token with the "
            . "all_courses claim. When restrict_teacher_owndep is enabled, non-admin callers may only use one "
            . "of their own departments (allow_course nodes). Quotas may only be set by administrators, power "
            . "users, managers of the department and service tokens. Unknown fields are rejected; null means "
            . "\"use the default\".",
        operationId: "createCourse",
        tags: ["Courses"],
        requestBody: new OA\RequestBody(
            description: "Course creation payload",
            required: true,
            content: new OA\JsonContent(
                type: "object",
                required: ["title", "department_id"],
                properties: [
                    new OA\Property(property: "title", type: "string", description: "Course title", example: "Introduction to Computer Science"),
                    new OA\Property(property: "department_id", type: "integer", description: "Department (hierarchy node) ID the course belongs to; must allow courses", example: 5),
                    new OA\Property(property: "description", type: "string", description: "Course description (HTML, sanitized)", example: "This course introduces..."),
                    new OA\Property(property: "password", type: "string", description: "Optional course password (stored as given)", example: "secret"),
                    new OA\Property(property: "prof_names", type: "string", description: "Instructor names (defaults to the teacher's full name)", example: "John Doe"),
                    new OA\Property(property: "public_code", type: "string", maxLength: 20, description: "Public course code, max 20 chars (defaults to the generated code)", example: "CS101-2024"),
                    new OA\Property(property: "lang", type: "string", description: "Course language (one of the active UI languages; defaults to the teacher's language)", example: "en"),
                    new OA\Property(property: "visible", type: "string", enum: ["closed", "registration", "open", "inactive"], description: "Course visibility (defaults to the platform's default course access)", example: "registration"),
                    new OA\Property(property: "course_license", type: "integer", enum: [0, 1, 2, 3, 4, 5, 6, 10], description: "Course license (0 = none, 1-6 = CC variants, 10 = all rights reserved)", example: 0),
                    new OA\Property(property: "view_type", type: "string", enum: ["simple", "units", "wall", "flippedclassroom", "sessions"], description: "Course view type. flippedclassroom is stored as a units course with the flipped flag; sessions requires collaboration to be enabled and makes the course collaborative.", example: "simple"),
                    new OA\Property(property: "doc_quota", type: "integer", description: "Documents quota in MB (defaults to platform setting; administrators only)", example: 100),
                    new OA\Property(property: "group_quota", type: "integer", description: "Groups quota in MB (administrators only)", example: 100),
                    new OA\Property(property: "video_quota", type: "integer", description: "Video quota in MB (administrators only)", example: 100),
                    new OA\Property(property: "dropbox_quota", type: "integer", description: "Dropbox quota in MB (administrators only)", example: 100),
                    new OA\Property(property: "start_date", type: "string", format: "date", description: "Course start date (Y-m-d, defaults to today)", example: "2024-09-01"),
                    new OA\Property(property: "end_date", type: "string", format: "date", description: "Course end date (Y-m-d, not before start_date)", example: "2025-01-15"),
                    new OA\Property(property: "reg_start_date", type: "string", format: "date", description: "Registration start date (Y-m-d)", example: "2024-08-15"),
                    new OA\Property(property: "reg_end_date", type: "string", format: "date", description: "Registration end date (Y-m-d, not before reg_start_date)", example: "2024-09-05"),
                    new OA\Property(property: "is_collaborative", type: "boolean", description: "Create as a collaborative course (only honoured when collaboration is enabled)", example: false),
                    new OA\Property(property: "teacher_username", type: "string", description: "User to enroll as the course teacher. Service tokens and administrators only; defaults to the caller (service tokens enroll nobody without it).", example: "jdoe")
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Course created successfully",
                headers: [
                    new OA\Header(header: "Location", description: "Path of the new course resource", schema: new OA\Schema(type: "string"))
                ],
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Course"),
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
                response: 403,
                description: "Forbidden - insufficient permissions to create courses, use this department, set quotas or choose the teacher",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 422,
                description: "Validation error - one or more fields are invalid or unknown",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Internal server error",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:create"]]]
    )]
    public function create(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        // Everything runs inside the try: validation queries the database and
        // reaches legacy helpers, and nothing may escape to Slim's HTML handler.
        try {
            // --- Permission check: who may open the course creation form ---
            if (!$this->canCreateCourse($user)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('You do not have permission to create courses'));
            }

            $body = $request->getParsedBody();
            if (!is_array($body)) {
                $body = [];
            }

            $acceptedFields = array_keys(self::COURSE_FIELDS + self::CREATE_ONLY_FIELDS);
            $unknown = array_diff(array_keys($body), $acceptedFields);
            if ($unknown) {
                // Same rule as PATCH: a typo that silently changes nothing is worse than a refusal.
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Unknown field(s) in request body',
                    ['unknown' => array_values($unknown), 'accepted' => $acceptedFields]
                ));
            }

            [$given, $errors] = $this->collectCourseInput($body);
            if (!$errors) {
                $errors = $this->validateCourseInput($given);
            }
            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Validation failed', $errors));
            }

            // --- Department restriction (restrict_teacher_owndep, the form's !$is_admin rule) ---
            if (!$this->isAdmin($user) && $user['role'] !== 'service' && get_config('restrict_teacher_owndep')) {
                $allowed = $this->allowedDepartmentIdsForCourseCreation($user['id']);
                if (!in_array($given['department_id'], $allowed, true)) {
                    return $this->jsonError($response, 403, ErrorResponse::forbidden('You are not allowed to create courses in this department'));
                }
            }

            // --- Quotas are an administrative setting (admin/quotacours.php) ---
            if (array_intersect(self::QUOTA_FIELDS, array_keys($given))
                && !$this->canSetQuotas($user, null, $given['department_id'])) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('You are not allowed to set course quotas'));
            }

            // --- Who becomes the course teacher ---
            $teacher = null;
            if (isset($given['teacher_username'])) {
                if ($user['role'] !== 'service' && !$this->isPlatformCourseAdmin($user)) {
                    return $this->jsonError($response, 403, ErrorResponse::forbidden('Only administrators and service tokens may set teacher_username'));
                }
                $teacher = \Database::get()->querySingle(
                    'SELECT id, givenname, surname, lang FROM user WHERE username = ?s',
                    $given['teacher_username']
                );
                if (!$teacher) {
                    return $this->jsonError($response, 422, ErrorResponse::validationError(
                        'Validation failed',
                        ['teacher_username' => ['User not found']]
                    ));
                }
            } elseif ($user['role'] !== 'service') {
                $teacher = \Database::get()->querySingle(
                    'SELECT id, givenname, surname, lang FROM user WHERE id = ?d',
                    $user['id']
                );
                if (!$teacher) {
                    throw new \RuntimeException('caller account ' . $user['id'] . ' not found');
                }
            }

            $input = $this->resolveCourseDefaults($given, $teacher);

            return $this->createCourseRecord($request, $response, $input, $user, $teacher);
        } catch (\Throwable $e) {
            // Throwable, not Exception: TypeErrors out of the legacy helpers
            // must become a JSON 500 as well.
            error_log('API v2 course creation failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to create course'));
        }
    }

    /**
     * Type-check the submitted fields. On POST an explicit null means "not
     * supplied" (the default applies); only PATCH rejects null, because there it
     * would read as "wipe this field".
     *
     * @return array{0:array<string,mixed>,1:array<string,list<string>>} [given, errors]
     */
    private function collectCourseInput(array $body): array
    {
        $fields = self::COURSE_FIELDS + self::CREATE_ONLY_FIELDS;
        $given = [];
        $errors = [];

        foreach ($body as $field => $value) {
            if ($value === null) {
                continue;
            }
            [$normalised, $error] = $this->normaliseField($field, $value, $fields[$field]);
            if ($error !== null) {
                $errors[$field][] = $error;
                continue;
            }
            $given[$field] = $normalised;
        }

        return [$given, $errors];
    }

    /**
     * @return array<string,list<string>> field => messages, empty when valid
     */
    private function validateCourseInput(array $given): array
    {
        $errors = [];

        if (($given['title'] ?? '') === '') {
            $errors['title'][] = 'The title field is required';
        }

        $departmentId = $given['department_id'] ?? 0;
        if ($departmentId <= 0) {
            $errors['department_id'][] = 'The department_id field is required and must be a positive integer';
        } else {
            $department = \Database::get()->querySingle(
                'SELECT id, code, allow_course FROM hierarchy WHERE id = ?d',
                $departmentId
            );
            if (!$department || empty($department->code)) {
                $errors['department_id'][] = 'Department not found';
            } elseif ((int) $department->allow_course !== 1) {
                // The form's node picker only offers allow_course nodes; the API has no picker.
                $errors['department_id'][] = 'Courses cannot be created in this department';
            }
        }

        if (isset($given['lang'])) {
            $activeLanguages = explode(' ', (string) get_config('active_ui_languages'));
            if (!in_array($given['lang'], $activeLanguages, true)) {
                $errors['lang'][] = 'lang must be one of: ' . implode(', ', $activeLanguages);
            }
        }

        if (isset($given['course_license']) && !in_array($given['course_license'], self::LICENSES, true)) {
            $errors['course_license'][] = 'course_license must be one of: ' . implode(', ', self::LICENSES);
        }

        if (isset($given['view_type'])) {
            $this->validateViewType($given['view_type'], $errors);
        }

        if (isset($given['public_code']) && mb_strlen($given['public_code']) > 20) {
            $errors['public_code'][] = 'public_code must not exceed 20 characters';
        }

        $startDate = ($given['start_date'] ?? '') !== '' ? $given['start_date'] : date('Y-m-d');
        $this->validateDateOrder($startDate, $given['end_date'] ?? null, 'end_date', 'start_date', $errors);
        $this->validateDateOrder($given['reg_start_date'] ?? null, $given['reg_end_date'] ?? null, 'reg_end_date', 'reg_start_date', $errors);

        return $errors;
    }

    /**
     * Fill in the form's defaults: language and instructor names from the
     * teacher, platform default visibility and quotas, today as start date.
     */
    private function resolveCourseDefaults(array $given, ?object $teacher): array
    {
        $activeLanguages = explode(' ', (string) get_config('active_ui_languages'));
        $lang = $given['lang'] ?? null;
        if ($lang === null) {
            $lang = ($teacher && in_array($teacher->lang, $activeLanguages, true))
                ? $teacher->lang
                : ($activeLanguages[0] ?? 'el');
        }

        $profNames = $given['prof_names'] ?? '';
        if ($profNames === '' && $teacher) {
            $profNames = trim($teacher->givenname . ' ' . $teacher->surname);
        }

        $viewType = $given['view_type'] ?? 'simple';
        [$storedViewType, $flippedFlag] = $this->storedViewType($viewType);

        $quotas = [];
        foreach (self::QUOTA_FIELDS as $quotaField) {
            $quotas[$quotaField] = $given[$quotaField] ?? (int) get_config($quotaField);
        }

        $dateOrNull = function (string $field) use ($given) {
            return ($given[$field] ?? '') !== '' ? $given[$field] : null;
        };

        return [
            'title' => $given['title'],
            'department_id' => $given['department_id'],
            'description' => $given['description'] ?? '',
            'password' => $given['password'] ?? '',
            'prof_names' => $profNames,
            'public_code' => $given['public_code'] ?? '',
            'lang' => $lang,
            'visible' => $given['visible'] ?? (int) get_config('default_course_access', COURSE_REGISTRATION),
            'course_license' => $given['course_license'] ?? 0,
            'view_type' => $storedViewType,
            'flipped_flag' => $flippedFlag,
            'is_collaborative' => $this->collaborativeFlag($viewType, $given['is_collaborative'] ?? null, 0),
            'quotas' => $quotas,
            'start_date' => $dateOrNull('start_date') ?? date('Y-m-d'),
            'end_date' => $dateOrNull('end_date'),
            'reg_start_date' => $dateOrNull('reg_start_date'),
            'reg_end_date' => $dateOrNull('reg_end_date'),
        ];
    }

    /**
     * Create the course and perform the follow-up writes the form performs
     * (modules/create_course/create_course.php): default modules, teacher
     * enrollment, department link, forum category, index page, search index.
     */
    private function createCourseRecord(Request $request, Response $response, array $input, array $user, ?object $teacher): Response
    {
        global $webDir;

        require_once 'modules/create_course/functions.php';
        require_once 'include/lib/course.class.php';

        // new_code() and create_course_dirs() use paths relative to the working
        // directory (courses/<CODE>, video/<CODE>): the web pages run from the
        // web root, so do the same here whatever the API front controller's cwd.
        $previousCwd = getcwd();
        if (!chdir($webDir)) {
            throw new \RuntimeException('Cannot change to the web root');
        }
        try {
            // Generate the course code from the department's code generator
            $code = strtoupper(new_code($input['department_id']));
            $code = str_replace(' ', '', $code);

            // Create the course directory structure
            $dirsCreated = create_course_dirs($code);
        } finally {
            chdir($previousCwd);
        }
        if (!$dirsCreated) {
            throw new \RuntimeException('Failed to create course directories');
        }

        $this->prepareModulesGlobal();

        $forumCategoryTitle = $this->forumDefaultCategoryTitle($input['lang']);

        $courseId = null;
        $committed = \Database::get()->transaction(function () use ($input, $teacher, $code, $forumCategoryTitle, &$courseId) {
            $quotas = $input['quotas'];

            $result = $this->mustQuery('course insert',
                "INSERT INTO course SET
                    code = ?s,
                    lang = ?s,
                    title = ?s,
                    visible = ?d,
                    course_license = ?d,
                    prof_names = ?s,
                    public_code = ?s,
                    doc_quota = ?f,
                    video_quota = ?f,
                    group_quota = ?f,
                    dropbox_quota = ?f,
                    password = ?s,
                    flipped_flag = ?d,
                    view_type = ?s,
                    start_date = ?s,
                    end_date = ?s,
                    reg_start_date = ?s,
                    reg_end_date = ?s,
                    keywords = '',
                    created = " . \DBHelper::timeAfter() . ",
                    glossary_expand = 0,
                    glossary_index = 1,
                    is_collaborative = ?d,
                    description = ?s,
                    view_units = 1",
                $code, $input['lang'], $input['title'], $input['visible'], $input['course_license'], $input['prof_names'],
                $input['public_code'] !== '' ? $input['public_code'] : $code,
                $quotas['doc_quota'] * 1024 * 1024, $quotas['video_quota'] * 1024 * 1024,
                $quotas['group_quota'] * 1024 * 1024, $quotas['dropbox_quota'] * 1024 * 1024,
                $input['password'], $input['flipped_flag'], $input['view_type'],
                $input['start_date'], $input['end_date'], $input['reg_start_date'], $input['reg_end_date'],
                $input['is_collaborative'], $input['description']
            );

            $courseId = (int) $result->lastInsertID;
            if (!$courseId) {
                throw new \RuntimeException('course insert returned no id');
            }

            // Register the default course modules. create_modules() runs one
            // INSERT IGNORE and returns nothing, so check that rows landed.
            create_modules($courseId);
            $moduleCount = \Database::get()->querySingle(
                'SELECT COUNT(*) AS count FROM course_module WHERE course_id = ?d',
                $courseId
            );
            if (!$moduleCount || (int) $moduleCount->count === 0) {
                throw new \RuntimeException('course module registration failed');
            }

            // Enroll the teacher (the caller, or teacher_username)
            if ($teacher) {
                $this->mustQuery('teacher enrollment',
                    "INSERT INTO course_user SET
                        course_id = ?d,
                        user_id = ?d,
                        status = " . USER_TEACHER . ",
                        tutor = 1,
                        reg_date = " . \DBHelper::timeAfter() . ",
                        document_timestamp = " . \DBHelper::timeAfter(),
                    $courseId, $teacher->id
                );
            }

            // Attach the department (the database half of Course::refresh())
            $this->mustQuery('department link',
                'INSERT INTO course_department (course, department) VALUES (?d, ?d)',
                $courseId, $input['department_id']
            );

            // Add the default forum category
            $this->mustQuery('forum category',
                'INSERT INTO forum_category SET cat_title = ?s, course_id = ?d',
                $forumCategoryTitle, $courseId
            );

            return \Database::TRANSACTION_SUCCESS;
        });

        if (!$committed || !$courseId) {
            throw new \RuntimeException('course creation transaction failed');
        }

        // Create courses/<CODE>/index.php
        if (!course_index($code)) {
            throw new \RuntimeException('failed to create the course index page for ' . $code);
        }

        // Search index and course metadata (the non-database half of
        // Course::refresh(); null departments skips the department rewrite).
        $this->refreshCourseIndex($courseId);

        $this->recordLog($user, 0, 0, LOG_CREATE_COURSE, [
            'id' => $courseId,
            'code' => $code,
            'title' => $input['title'],
            'language' => $input['lang'],
            'visible' => $input['visible']
        ]);

        // Fetch the created course with its department for the response
        $courseRecord = \Database::get()->querySingle(self::COURSE_SELECT . " WHERE c.id = ?d", $courseId);
        if (!$courseRecord) {
            throw new \RuntimeException('created course ' . $courseId . ' could not be read back');
        }

        $responseData = [
            'data' => $this->formatCourseData($courseRecord),
            'meta' => [
                'version' => Version::API,
                'generated_at' => date('c')
            ]
        ];

        $location = rtrim($request->getUri()->getPath(), '/') . '/' . $courseId;

        $response->getBody()->write(json_encode($responseData));
        return $response
            ->withStatus(201)
            ->withHeader('Location', $location)
            ->withHeader('Content-Type', 'application/json');
    }

    /**
     * create_modules() reads the global $modules map that init.php builds for
     * browser page loads. The API bootstrap is session-free and never loads
     * init.php, so provide the same module id keys here.
     *
     * Keep in sync with the non-collaborative $modules map in include/init.php:
     * create_modules() registers every key missing from default_modules() as a
     * hidden module, so a module added there but not here is never registered
     * for API-created courses. (The form also uses this map for collaborative
     * courses, since it builds $modules outside a course context.)
     */
    private function prepareModulesGlobal(): void
    {
        global $modules;

        $moduleIds = [
            MODULE_ID_AGENDA, MODULE_ID_LINKS, MODULE_ID_DOCS, MODULE_ID_VIDEO,
            MODULE_ID_ASSIGN, MODULE_ID_ANNOUNCE, MODULE_ID_FORUM, MODULE_ID_EXERCISE,
            MODULE_ID_GROUPS, MODULE_ID_MESSAGE, MODULE_ID_GLOSSARY, MODULE_ID_EBOOK,
            MODULE_ID_CHAT, MODULE_ID_QUESTIONNAIRE, MODULE_ID_LP, MODULE_ID_WIKI,
            MODULE_ID_BLOG, MODULE_ID_WALL, MODULE_ID_GRADEBOOK, MODULE_ID_ATTENDANCE,
            MODULE_ID_TC, MODULE_ID_PROGRESS, MODULE_ID_REQUEST, MODULE_ID_STICKY_NOTES,
            MODULE_ID_H5P
        ];

        $modules = [];
        foreach ($moduleIds as $moduleId) {
            $modules[$moduleId] = ['title' => (string)$moduleId, 'link' => '', 'image' => ''];
        }
    }

    /**
     * $langForumDefaultCat in the course language, as the form uses. The
     * language files are large and expect the web bootstrap's globals, so read
     * the one assignment instead of including the whole file.
     */
    private function forumDefaultCategoryTitle(string $lang): string
    {
        global $webDir;

        foreach (array_unique([$lang, 'en']) as $candidate) {
            if (!preg_match('/^[a-z]{2,3}$/', $candidate)) {
                continue;
            }
            $file = "$webDir/lang/$candidate/messages.inc.php";
            if (!is_readable($file)) {
                continue;
            }
            if (preg_match('/^\$langForumDefaultCat\s*=\s*([\'"])(.*?)(?<!\\\\)\1\s*;/mu', (string) file_get_contents($file), $match)) {
                return stripcslashes($match[2]);
            }
        }

        return 'General Forums';
    }

    /**
     * Search index and course metadata refresh. Failures are logged, not
     * fatal: the course itself is already committed and a reindex can be rerun.
     */
    private function refreshCourseIndex(int $courseId): void
    {
        require_once 'include/lib/course.class.php';

        try {
            (new \Course())->refresh($courseId, null);
        } catch (\Throwable $e) {
            error_log('API v2: search index / metadata refresh failed for course ' . $courseId . ': ' . $e->getMessage());
        }
    }

    /**
     * The write/withStatus/withHeader trio the other methods repeat inline.
     */
    private function jsonError(Response $response, int $status, array $error): Response
    {
        $response->getBody()->write(json_encode($error));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }

    /**
     * Database::query() that throws on failure. Inside a transaction a failed
     * query returns null without rolling back (queryImpl() leaves rollback to
     * the transaction owner), so every write has to be checked.
     */
    private function mustQuery(string $what, string $sql, ...$args)
    {
        $result = \Database::get()->query($sql, ...$args);
        if ($result === null) {
            throw new \RuntimeException($what . ' failed');
        }

        return $result;
    }

    /** Log::record() set userId (0 when unset). */
    private function recordLog(array $user, int $courseId, int $moduleId, int $action, array $details): void
    {
        $userId = 0;
        if ($user['role'] !== 'service' && !empty($user['id'])) {
            $userId = (int) $user['id'];
        }

        \Log::record($courseId, $moduleId, $action, $details, $userId);
    }

    /**
     * Partial update of a course.
     *
     * PATCH rather than PUT: the caller sends only what changes. There is no
     * replace-semantics counterpart, so an absent field is never "clear this".
     *
     * Merge-patch with one deliberate departure from RFC 7386: an explicit `null`
     * is rejected rather than read as "delete this field". Clients routinely
     * serialise "unset" as null, and on a course record that would silently wipe
     * critical data. Clearing a field is spelled `""`.
     *
     * Mirrors the course settings page (modules/course_info/index.php): the
     * flipped classroom is stored as units + flipped_flag 2, the password only
     * survives on open / registration courses, certified open courses keep their
     * visibility and license, and a successful save refreshes the search index
     * and is logged. Quotas stay an administrative setting.
     *
     * Course admins (teachers, administrators, power users, managers of the
     * course's department) and service tokens with course access may update a course.
     */
    #[OA\Patch(
        path: "/courses/{id}",
        summary: "Update a course",
        description: "Partial update -- send only the fields that change. Omitted fields are "
            . "left untouched; an explicit null is rejected, and \"\" clears a field. Course "
            . "teachers, administrators, power users, managers of the course's department and service "
            . "tokens with course access may update courses; quotas may only be changed by administrators, "
            . "power users, department managers and service tokens. Moving a course to closed or inactive "
            . "clears its password.",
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
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "title", type: "string", example: "Introduction to Computer Science"),
                    new OA\Property(property: "description", type: "string", example: "Updated course description"),
                    new OA\Property(property: "public_code", type: "string", maxLength: 20, example: "CS101-2024"),
                    new OA\Property(property: "prof_names", type: "string", example: "Dr. John Doe"),
                    new OA\Property(property: "lang", type: "string", example: "en"),
                    new OA\Property(property: "visible", type: "string", enum: ["closed", "registration", "open", "inactive"], description: "Locked to open for certified open courses"),
                    new OA\Property(property: "course_license", type: "integer", enum: [0, 1, 2, 3, 4, 5, 6, 10], description: "Locked for certified open courses"),
                    new OA\Property(property: "view_type", type: "string", enum: ["simple", "units", "wall", "flippedclassroom", "sessions"], description: "sessions requires collaboration to be enabled and makes the course collaborative"),
                    new OA\Property(property: "is_collaborative", type: "boolean", description: "Only honoured when collaboration is enabled"),
                    new OA\Property(property: "doc_quota", type: "integer", description: "Documents quota in MB (administrators only)"),
                    new OA\Property(property: "group_quota", type: "integer", description: "Groups quota in MB (administrators only)"),
                    new OA\Property(property: "video_quota", type: "integer", description: "Video quota in MB (administrators only)"),
                    new OA\Property(property: "dropbox_quota", type: "integer", description: "Dropbox quota in MB (administrators only)"),
                    new OA\Property(property: "start_date", type: "string", format: "date", example: "2024-09-01"),
                    new OA\Property(property: "end_date", type: "string", format: "date", example: "2025-01-15"),
                    new OA\Property(property: "reg_start_date", type: "string", format: "date", example: "2024-08-15"),
                    new OA\Property(property: "reg_end_date", type: "string", format: "date", example: "2024-09-05"),
                    new OA\Property(property: "password", type: "string", description: "Stored as given; only allowed on open and registration courses", example: "course_password")
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Updated course",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", ref: "#/components/schemas/Course"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 403, description: "Not authorized to update this course or to change its quotas", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Update failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["courses:update"]]]
    )]
    public function update(Request $request, Response $response, array $args): Response
    {
        $courseId = (int) $args['id'];
        $currentUser = $request->getAttribute('user');

        try {
            $target = \Database::get()->querySingle('SELECT * FROM course WHERE id = ?d', $courseId);

            if (!$target) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // Check if user has permission to update this course
            if (!$this->canManageCourse($currentUser, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('You do not have permission to update this course'));
            }

            $body = $request->getParsedBody();
            if (!is_array($body) || $body === []) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Supply at least one field to update',
                    ['fields' => array_keys(self::COURSE_FIELDS)]
                ));
            }

            $unknown = array_diff(array_keys($body), array_keys(self::COURSE_FIELDS));
            if ($unknown) {
                // A typo that silently changes nothing is worse than a refusal.
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Unknown field(s) in request body',
                    ['unknown' => array_values($unknown), 'accepted' => array_keys(self::COURSE_FIELDS)]
                ));
            }

            [$changes, $errors] = $this->collectCoursePatch($body, $target);

            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Update data is invalid', $errors));
            }

            // Quotas are an administrative setting (admin/quotacours.php)
            if (array_intersect(self::QUOTA_FIELDS, array_keys($changes)) && !$this->canSetQuotas($currentUser, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('You are not allowed to change course quotas'));
            }

            return $this->applyCoursePatch($response, $currentUser, $target, $changes);
        } catch (\Throwable $e) {
            error_log('API v2 course update failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to update course'));
        }
    }

    /**
     * Delete a course.
     *
     * Course deletion mirrors the web interface flow
     * (modules/course_info/delete_course.php): archive the course to a ZIP file,
     * move it to the garbage directory, then remove all database records and
     * course files. The archive is built by buildCourseArchive() rather than
     * doArchive(): doArchive() keys its working paths on the session CSRF token
     * (empty here, which would put a full archive at a predictable URL under the
     * web root) and redirects to the home page on failure.
     *
     * The archive is kept in courses/garbage as a safety net. Its location is
     * only returned to administrators: courses/ is served by the web server and
     * the archive holds the members' account records.
     *
     * Course admins (teachers, administrators, power users, managers of the
     * course's department) and service tokens with course access may delete a course.
     */
    #[OA\Delete(
        path: "/courses/{id}",
        summary: "Delete a course",
        description: "Permanently delete a course after optionally archiving it. The course can be archived "
            . "to a ZIP file stored in the garbage directory, then all database records and course "
            . "files are removed. Course teachers, administrators, power users, managers of the course's "
            . "department and service tokens with course access may delete courses. archive_location is "
            . "only included for administrators when archive=true.",
        operationId: "deleteCourse",
        tags: ["Courses"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "archive",
                in: "query",
                description: "Whether to archive the course before deletion (default: true)",
                required: false,
                schema: new OA\Schema(type: "boolean", default: true, example: true)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Course deleted successfully",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "message", type: "string", example: "Course successfully deleted"),
                    new OA\Property(property: "data", properties: [
                        new OA\Property(property: "id", type: "integer", example: 123),
                        new OA\Property(property: "code", type: "string", example: "TMA101"),
                        new OA\Property(property: "title", type: "string", example: "Introduction to Computer Science"),
                        new OA\Property(property: "archive_location", type: "string", description: "Administrators only, only present when archive=true", example: "courses/garbage/TMA101.0123abcd/TMA101.zip")
                    ], type: "object"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 403, description: "Not authorized to delete this course", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Deletion failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["courses:delete"]]]
    )]
    public function delete(Request $request, Response $response, array $args): Response
    {
        global $webDir;

        //needed for ExtParam
        require_once 'modules/admin/extconfig/externals.php';
        //for doArchive
        require_once 'modules/course_info/archive_functions.php';

        $courseId = (int) $args['id'];
        $currentUser = $request->getAttribute('user');
        $queryParams = $request->getQueryParams();

        // Determine whether to archive the course (default: true)
        $shouldArchive = true;
        if (isset($queryParams['archive'])) {
            $shouldArchive = is_string($queryParams['archive'])
                ? filter_var($queryParams['archive'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : (bool) $queryParams['archive'];
            if ($shouldArchive === null) {
                $shouldArchive = true; // fallback to default if invalid
            }
        }

        try {
            $course = \Database::get()->querySingle('SELECT * FROM course WHERE id = ?d', $courseId);

            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // Check if user has permission to delete this course
            if (!$this->canManageCourse($currentUser, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('You do not have permission to delete this course'));
            }

            $courseCode = $course->code;
            $courseTitle = $course->title;

            set_time_limit(0);

            // Archive the whole course first (restorable: nothing is redacted)
            $archive = null;
            $archiveLocation = null;
            $token = null;
            
            if ($shouldArchive) {
                $archive = doArchive($course->id, $course->code);

                $garbage = "$webDir/courses/garbage";
                if (!is_dir($garbage) && !make_dir($garbage)) {
                    throw new \RuntimeException('Failed to create the garbage directory');
                }
                touch("$garbage/index.html");

                // Unguessable directory name, as the web flow's CSRF-token suffix
                $token = bin2hex(random_bytes(16));
                $target = "$garbage/$courseCode.$token";
                if (!make_dir($target)) {
                    throw new \RuntimeException('Failed to create the garbage target directory');
                }

                if (!rename($archive, "$target/$courseCode.zip")) {
                    throw new \RuntimeException('Failed to move course archive to garbage');
                }

                $archiveLocation = "courses/garbage/$courseCode.$token/$courseCode.zip";
            }

            // Set user_id for the search indexer (delete_course triggers it)
            if ($currentUser['role'] !== 'service' && !empty($currentUser['id'])) {
                $GLOBALS['uid'] = (int) $currentUser['id'];
            } else {
                // For service tokens, use a system user or skip indexer
                $GLOBALS['uid'] = 0;
            }

            // Delete the course from the database and filesystem
            delete_course($courseId);

            // delete_course() returns nothing
            if (\Database::get()->querySingle('SELECT id FROM course WHERE id = ?d', $courseId)) {
                throw new \RuntimeException('course ' . $courseId . ' still exists after delete_course()');
            }

            $this->recordLog($currentUser, 0, 0, LOG_DELETE_COURSE, [
                'id' => $courseId,
                'code' => $courseCode,
                'title' => $courseTitle,
                'archive' => $archiveLocation
            ]);

            $data = [
                'id' => $courseId,
                'code' => $courseCode,
                'title' => $courseTitle,
            ];
            if ($shouldArchive && $this->isAdmin($currentUser)) {
                $data['archive_location'] = $archiveLocation;
            }

            $payload = [
                'message' => 'Course successfully deleted',
                'data' => $data,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c'),
                ],
            ];

            $response->getBody()->write(json_encode($payload));

            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 course deletion failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to delete course'));
        }
    }

    /**
     * Whether the caller may create courses — mirrors the access check of the
     * course creation form (modules/create_course/create_course.php): teacher
     * account status, or $is_departmentmanage_user (true for admins, power
     * users and department managers). The account status is read from the
     * database, not the token, so a revoked teacher status takes effect at once.
     * Service tokens may create courses only with the all_courses claim
     * (mirroring the v1 API's all_courses api_tokens).
     */
    private function canCreateCourse(array $user): bool
    {
        if (($user['role'] ?? null) === 'service') {
            return !empty($user['all_courses']);
        }

        if ($this->isDepartmentManager($user)) {
            return true;
        }

        $account = \Database::get()->querySingle('SELECT status FROM user WHERE id = ?d', (int) ($user['id'] ?? 0));

        return $account && (int) $account->status === USER_TEACHER;
    }

    /**
     * The hierarchy node ids the caller may create courses in when
     * restrict_teacher_owndep is enabled: the allow_course nodes inside the
     * subtrees of the caller's own departments (same rule as the form).
     */
    private function allowedDepartmentIdsForCourseCreation($userId): array
    {
        require_once 'include/lib/hierarchy.class.php';
        require_once 'include/lib/user.class.php';

        $user = new \User();
        $tree = new \Hierarchy();

        $userDepartments = $user->getDepartmentIds($userId);
        $subtrees = $tree->buildSubtreesFull($userDepartments);

        $allowed = [];
        foreach ($subtrees as $node) {
            if (intval($node->allow_course) === 1) {
                $allowed[] = (int)$node->id;
            }
        }

        return $allowed;
    }

    /**
     * Sanitize rich-text HTML the same way the web pages do (purify()). The API
     * bootstrap never initialises the global $purifier, so set it up lazily with
     * the same configuration as include/init.php.
     *
     * Keep in sync with include/init.php (ideally move both into one shared
     * factory). The HTML5 elements below are part of the definition that
     * HTMLPurifier caches under HTML.DefinitionID in courses/temp. Building the
     * definition without them would cache a stripped definition under the same
     * key, and the web UI would then load it and drop <video>/<audio> everywhere.
     */
    private function purifyHtml(string $text): string
    {
        global $purifier, $webDir;

        if (!isset($purifier)) {
            require_once 'include/HTMLPurifier_Filter_MyIframe.php';
            $purifier = new \HTMLPurifier();
            $purifier->config->set('Cache.SerializerPath', $webDir . '/courses/temp');
            $purifier->config->set('Attr.AllowedFrameTargets', ['_blank']);
            $purifier->config->set('HTML.SafeObject', true);
            $purifier->config->set('Output.FlashCompat', true);
            $purifier->config->set('HTML.FlashAllowFullScreen', true);
            $purifier->config->set('Filter.Custom', [new \HTMLPurifier_Filter_MyIframe()]);
            $purifier->config->set('HTML.DefinitionID', 'html5-definitions');
            if (($def = $purifier->config->maybeGetRawHTMLDefinition())) {
                // http://htmlpurifier.org/phorum/read.php?2,7417,7417
                $def->addElement('video', 'Block', 'Optional: (source, Flow) | (Flow, source) | Flow', 'Common', array(
                  'src' => 'URI',
                  'type' => 'Text',
                  'width' => 'Length',
                  'height' => 'Length',
                  'poster' => 'URI',
                  'preload' => 'Enum#auto,metadata,none',
                  'controls' => 'Text',
                ));
                $def->addElement('audio', 'Block', 'Optional: (source, Flow) | (Flow, source) | Flow', 'Common', array(
                    'src' => 'URI',
                    'type' => 'Text',
                    'preload' => 'Enum#auto,metadata,none',
                    'controls' => 'Text',
                ));
                $def->addElement('source', 'Block', 'Flow', 'Common', array(
                  'src' => 'URI',
                  'type' => 'Text',
                ));
            }
        }

        return $purifier->purify($text);
    }

    #[OA\Get(
        path: "/courses/{id}/export",
        summary: "Export course archive",
        description: "Generate and download a ZIP archive of the course content and metadata. Personal data is "
            . "left out: account, enrolment, submission, grade, tracking, message, post and log tables, the "
            . "dropbox, work, group and temp directories, and course / assignment / exercise / "
            . "teleconference passwords. The archive is therefore not restorable. Course teachers, "
            . "administrators, power users, managers of the course's department and service tokens with "
            . "course access may export. This is a synchronous operation that may take time for large courses.",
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
        require_once 'modules/course_info/archive_functions.php';

        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            // Inactive courses are exportable too: only course admins can export,
            // and they can see their inactive courses.
            $course = \Database::get()->querySingle('SELECT * FROM course WHERE id = ?d', $courseId);

            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->canManageCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('You do not have permission to export this course'));
            }

            set_time_limit(0);

            // Never hand credentials or personal data to the external consumer:
            // the archive is built with personal tables, directories and secret
            // columns left out (see EXPORT_* constants).
            $archive = doArchive($course->id, $course->code);
            $workDir = dirname($archive);
            $fileSize = filesize($archive);
            $filename = basename($archive);

            // Copy the archive into a php://temp stream and close the on-disk
            // file at once (php://temp uses memory up to 2 MB, a system temp
            // file beyond that). The finally block then removes the working
            // directory with no handle left open. This matters on Windows:
            // PHP opens its files without FILE_SHARE_DELETE, so keeping the
            // on-disk zip open for streaming (the old approach, which relies
            // on POSIX keeping the bytes readable after unlink) would stop
            // removeDir() from deleting the file and its directory, leaving
            // garbage under courses/archive/ and triggering "Directory not
            // empty" warnings.
            $zipHandle = fopen($archive, 'rb');
            if ($zipHandle === false) {
                throw new \RuntimeException('Failed to open the course archive');
            }
            $tempHandle = fopen('php://temp', 'w+b');
            if ($tempHandle === false) {
                fclose($zipHandle);
                throw new \RuntimeException('Failed to buffer the course archive');
            }
            $copied = stream_copy_to_stream($zipHandle, $tempHandle);
            fclose($zipHandle);
            if ($copied !== $fileSize) {
                fclose($tempHandle);
                throw new \RuntimeException('Failed to buffer the course archive');
            }
            rewind($tempHandle);
            $stream = new \Slim\Psr7\Stream($tempHandle);

            return $response
                ->withHeader('Content-Type', 'application/zip')
                ->withHeader('Content-Disposition', "attachment; filename=\"{$filename}\"")
                ->withHeader('Content-Length', (string)$fileSize)
                ->withHeader('Cache-Control', 'no-cache')
                ->withBody($stream);

        } catch (\Throwable $e) {
            error_log('Course export failed (course ' . $courseId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Export failed'));
        } finally {
            // Remove the working directory (the zip) on every exit path so
            // nothing lingers under the web root. The on-disk archive file is
            // closed by now (the response is streamed from php://temp), so
            // this succeeds on Windows as well; any leftovers from a hard
            // crash are swept by the cleanup() call inside the next
            // doArchive(), which removes archives older than 10 minutes.
            if (isset($workDir) && is_dir($workDir)) {
                removeDir($workDir);
            }
        }
    }


    // ------------------------------------------------------------------
    // Permissions. These mirror include/init.php's $is_admin,
    // $is_power_user, $is_departmentmanage_user and $is_course_admin.
    // ------------------------------------------------------------------

    /**
     * Platform privileges of a user account (admin table rows; a department
     * manager has one row per managed department). Empty for service tokens.
     *
     * @return list<int>
     */
    private function privilegesOf(array $user): array
    {
        if (($user['role'] ?? null) === 'service' || empty($user['id'])) {
            return [];
        }

        $userId = (int) $user['id'];
        if (!isset($this->privilegeCache[$userId])) {
            $rows = \Database::get()->queryArray('SELECT DISTINCT privilege FROM admin WHERE user_id = ?d', $userId);
            $this->privilegeCache[$userId] = array_map(function ($row) {
                return (int) $row->privilege;
            }, $rows ?: []);
        }

        return $this->privilegeCache[$userId];
    }

    /** init.php's $is_admin. */
    private function isAdmin(array $user): bool
    {
        return ($user['role'] ?? null) === 'admin'
            || in_array(ADMIN_USER, $this->privilegesOf($user), true);
    }

    /** Admins and power users are course admins of every course (init.php). */
    private function isPlatformCourseAdmin(array $user): bool
    {
        return $this->isAdmin($user)
            || in_array(POWER_USER, $this->privilegesOf($user), true);
    }

    /** init.php's $is_departmentmanage_user: admins, power users and department managers. */
    private function isDepartmentManager(array $user): bool
    {
        return $this->isPlatformCourseAdmin($user)
            || in_array(DEPARTMENTMANAGE_USER, $this->privilegesOf($user), true);
    }

    /**
     * The hierarchy nodes (whole subtrees) a department manager administers.
     *
     * @return list<int>
     */
    private function managedDepartmentIds(array $user): array
    {
        if (!in_array(DEPARTMENTMANAGE_USER, $this->privilegesOf($user), true)) {
            return [];
        }

        require_once 'include/lib/hierarchy.class.php';
        require_once 'include/lib/user.class.php';

        $subtrees = (new \Hierarchy())->buildSubtrees((new \User())->getAdminDepartmentIds((int) $user['id']));

        return array_map('intval', $subtrees);
    }

    /** A department manager administers the courses of their departments (init.php). */
    private function managesCourseDepartment(array $user, int $courseId): bool
    {
        $managed = $this->managedDepartmentIds($user);
        if (!$managed) {
            return false;
        }

        require_once 'include/lib/course.class.php';
        $courseDepartments = array_map('intval', (new \Course())->getDepartmentIds($courseId));

        return (bool) array_intersect($courseDepartments, $managed);
    }

    /**
     * Course admin rights (update, delete, export): init.php's
     * $is_course_admin, or a service token scoped to the course.
     */
    private function canManageCourse(array $user, int $courseId): bool
    {
        if (($user['role'] ?? null) === 'service') {
            return $this->serviceCanAccessCourse($user, $courseId);
        }

        if ($this->isPlatformCourseAdmin($user)) {
            return true;
        }

        $teacher = \Database::get()->querySingle(
            "SELECT 1 AS ok FROM course_user WHERE user_id = ?d AND course_id = ?d AND status = ?d",
            (int) ($user['id'] ?? 0), $courseId, USER_TEACHER
        );
        if ($teacher) {
            return true;
        }

        return $this->managesCourseDepartment($user, $courseId);
    }


    /**
     * Quotas are an administrative setting: teachers cannot change them in the
     * web UI (admin/quotacours.php requires a department manager) and the
     * creation form always uses the platform defaults. Service tokens may set
     * them, as in the v1 API.
     *
     * @param int|null $courseId     existing course (PATCH), or null (POST)
     * @param int|null $departmentId target department of a new course (POST)
     */
    private function canSetQuotas(array $user, ?int $courseId, ?int $departmentId = null): bool
    {
        if (($user['role'] ?? null) === 'service') {
            return $courseId === null || $this->serviceCanAccessCourse($user, $courseId);
        }

        if ($this->isPlatformCourseAdmin($user)) {
            return true;
        }

        if ($courseId !== null) {
            return $this->managesCourseDepartment($user, $courseId);
        }

        return $departmentId !== null && in_array($departmentId, $this->managedDepartmentIds($user), true);
    }

    /**
     * SQL condition (and its parameters) for the "accessible" listing filter:
     * the courses hasAccessToCourse() lets the caller open (the listing never
     * includes inactive courses). Null when the caller is unrestricted.
     *
     * @return array{0:string,1:list<int>}|null
     */
    private function accessibleCourseCondition(array $user): ?array
    {
        if (($user['role'] ?? null) === 'service') {
            if (!empty($user['all_courses'])) {
                return null;
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($user['courses'] ?? [])))));
            if (!$ids) {
                return ['1 = 0', []];
            }

            return ['c.id IN (' . implode(', ', array_fill(0, count($ids), '?d')) . ')', $ids];
        }

        if ($this->isPlatformCourseAdmin($user)) {
            return null;
        }

        $parts = [
            'c.visible = ?d',
            'c.id IN (SELECT cu.course_id FROM course_user cu WHERE cu.user_id = ?d)',
        ];
        $params = [COURSE_OPEN, (int) ($user['id'] ?? 0)];

        $managed = $this->managedDepartmentIds($user);
        if ($managed) {
            $parts[] = 'EXISTS (SELECT 1 FROM course_department cda WHERE cda.course = c.id AND cda.department IN ('
                . implode(', ', array_fill(0, count($managed), '?d')) . '))';
            array_push($params, ...$managed);
        }

        return ['(' . implode(' OR ', $parts) . ')', $params];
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

    // ------------------------------------------------------------------
    // Response formatting
    // ------------------------------------------------------------------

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
            'created_at' => isset($course->created_at) ? date('c', strtotime($course->created_at)) : null,
            'view_type' => $this->apiViewType($course),
            'has_password' => !empty($course->password)
        ];
    }

    private function formatDetailedCourseData($course): array
    {
        $basicData = $this->formatCourseData($course);

        // The syllabus is the visible course description section whose type is
        // flagged as the syllabus (course_description_type.syllabus); the
        // course table itself has no such column.
        $syllabus = \Database::get()->querySingle(
            "SELECT cd.comments
               FROM course_description cd
               JOIN course_description_type t ON t.id = cd.type
              WHERE cd.course_id = ?d AND cd.visible = 1 AND t.syllabus = 1
              ORDER BY cd.`order`
              LIMIT 1",
            $course->id
        );
        $basicData['syllabus'] = $syllabus->comments ?? '';
        $basicData['course_license'] = (int) ($course->course_license ?? 0);

        // Get enrollment statistics
        $enrollmentStats = \Database::get()->querySingle(
            "SELECT COUNT(*) as total FROM course_user WHERE course_id = ?d",
            $course->id
        );

        $basicData['enrollment_count'] = (int) ($enrollmentStats->total ?? 0);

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

    /**
     * API view type of a course row: a units course with flipped_flag 2 is the
     * flipped classroom (also accept the literal value older API versions stored).
     */
    private function apiViewType($course): string
    {
        if(!isset($course->view_type))
            $course->view_type = 'units';
        
        if ($course->view_type === 'units' && (int) ($course->flipped_flag ?? 0) === 2) {
            return 'flippedclassroom';
        }

        return (string) $course->view_type;
    }

    /**
     * Stored [view_type, flipped_flag] for an API view type, as
     * modules/course_info/index.php stores them.
     *
     * @return array{0:string,1:int}
     */
    private function storedViewType(string $viewType): array
    {
        if ($viewType === 'flippedclassroom') {
            return ['units', 2];
        }

        return [$viewType, 0];
    }

    /**
     * The is_collaborative value, following the form and the settings page:
     * the sessions view type is always collaborative; with collaboration
     * enabled, "always collaborative" forces it and otherwise the request
     * decides. A request made while collaboration is disabled is ignored.
     */
    private function collaborativeFlag(string $viewType, ?bool $requested, int $current): int
    {
        if ($viewType === 'sessions') {
            return 1;
        }
        if (get_config('show_collaboration') && get_config('show_always_collaboration')) {
            return 1;
        }
        if (get_config('show_collaboration') && $requested !== null) {
            return $requested ? 1 : 0;
        }

        return $current;
    }

    #[OA\Get(
        path: "/courses/code/{code}",
        summary: "Get course by code",
        description: "Retrieve course information by course code. Same access rules as GET /courses/{id}.",
        operationId: "getCourseByCode",
        tags: ["Courses"],
        parameters: [
            new OA\Parameter(
                name: "code",
                in: "path",
                description: "Course code",
                required: true,
                schema: new OA\Schema(type: "string", example: "CS101")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Course retrieved successfully",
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
            ),
            new OA\Response(
                response: 403,
                description: "Access denied",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:read"]]]
    )]
    public function getByCode(Request $request, Response $response, array $args): Response
    {
        $courseCode = (string) $args['code'];
        $user = $request->getAttribute('user');

        try {
            $course = \Database::get()->querySingle(self::COURSE_SELECT . " WHERE c.code = ?s", $courseCode);

            return $this->respondWithCourse($response, $user, $course, $courseCode);
        } catch (\Throwable $e) {
            error_log('API v2 course retrieval by code failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve course'));
        }
    }

    // ------------------------------------------------------------------
    // Field normalisation (shared by POST and PATCH)
    // ------------------------------------------------------------------

    /**
     * Type-check and normalise one submitted field. Integers and booleans also
     * accept their canonical string forms ("5", "true"), so form-encoded bodies
     * work, but nothing is juggled: "5abc" is an error, not 5.
     *
     * @return array{0:mixed,1:?string} [value, error message or null]
     */
    private function normaliseField(string $field, $value, string $type): array
    {
        if ($value === null) {
            // Documented departure from RFC 7386 merge-patch (POST skips nulls before this).
            return [null, 'null is not accepted; use "" to clear a field'];
        }

        switch ($type) {
            case 'string':
                if (!is_string($value) && !is_int($value) && !is_float($value)) {
                    return [null, 'Must be a string'];
                }
                return [trim((string) $value), null];

            case 'password':
                if (!is_string($value)) {
                    return [null, 'Must be a string'];
                }
                // Stored exactly as given: trimming would change the password.
                return [$value, null];

            case 'html':
                if (!is_string($value)) {
                    return [null, 'Must be a string'];
                }
                return [$this->purifyHtml($value), null];

            case 'visibility':
                if (!is_string($value) || !array_key_exists($value, self::VISIBILITY)) {
                    return [null, 'visible must be one of: ' . implode(', ', array_keys(self::VISIBILITY))];
                }
                return [self::VISIBILITY[$value], null];

            case 'integer':
            case 'quota':
                if (is_string($value) && preg_match('/^-?\d+$/', $value)) {
                    $value = (int) $value;
                }
                if (!is_int($value)) {
                    return [null, 'Must be an integer'];
                }
                if ($type === 'quota' && $value <= 0) {
                    return [null, $field . ' must be a number higher than zero'];
                }
                // Quotas stay in MB here; they are converted to bytes when written.
                return [$value, null];

            case 'boolean':
                if (is_string($value) || is_int($value)) {
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                }
                if (!is_bool($value)) {
                    return [null, 'Must be a boolean'];
                }
                return [$value, null];

            case 'date':
                if (!is_string($value)) {
                    return [null, $field . ' must be a date in Y-m-d format'];
                }
                if ($value === '') {
                    return ['', null];  // "" clears the date (PATCH) or takes the default (POST)
                }
                $parsed = \DateTime::createFromFormat('!Y-m-d', $value);
                if (!$parsed || $parsed->format('Y-m-d') !== $value) {
                    return [null, $field . ' must be a date in Y-m-d format'];
                }
                return [$value, null];
        }

        throw new \LogicException("Unknown field type $type for $field");
    }

    /** sessions needs collaboration enabled, as the form only offers it then. */
    private function validateViewType(string $viewType, array &$errors): void
    {
        if (!in_array($viewType, self::VIEW_TYPES, true)) {
            $errors['view_type'][] = 'view_type must be one of: ' . implode(', ', self::VIEW_TYPES);
        } elseif ($viewType === 'sessions' && !get_config('show_collaboration')) {
            $errors['view_type'][] = 'view_type sessions requires collaboration to be enabled';
        }
    }

    /** $to must not be before $from; empty values are not checked. */
    private function validateDateOrder(?string $from, ?string $to, string $toField, string $fromField, array &$errors): void
    {
        if ($from === null || $from === '' || $to === null || $to === '') {
            return;
        }
        if ($to < $from) {  // Y-m-d compares correctly as a string
            $errors[$toField][] = "$toField must not be before $fromField";
        }
    }

    /**
     * Normalise and validate the submitted fields.
     *
     * @return array{0:array<string,mixed>,1:array<string,list<string>>} [changes, errors]
     */
    private function collectCoursePatch(array $body, object $target): array
    {
        $changes = [];
        $errors = [];

        foreach ($body as $field => $value) {
            [$normalised, $error] = $this->normaliseField($field, $value, self::COURSE_FIELDS[$field]);
            if ($error !== null) {
                $errors[$field][] = $error;
                continue;
            }
            $changes[$field] = $normalised;
        }

        if ($errors) {
            return [$changes, $errors];
        }

        $errors = $this->validateCoursePatch($changes, $target);

        return [$changes, $errors];
    }

    /**
     * Value checks, including the cross-field ones against the current course.
     *
     * @param array<string,mixed> $changes
     * @return array<string,list<string>>
     */
    private function validateCoursePatch(array $changes, object $target): array
    {
        $errors = [];

        if (isset($changes['title']) && $changes['title'] === '') {
            $errors['title'][] = 'Title cannot be empty';
        }

        if (isset($changes['public_code']) && mb_strlen($changes['public_code']) > 20) {
            $errors['public_code'][] = 'public_code must not exceed 20 characters';
        }

        if (isset($changes['lang'])) {
            $activeLanguages = explode(' ', (string) get_config('active_ui_languages'));
            if (!in_array($changes['lang'], $activeLanguages, true)) {
                $errors['lang'][] = 'lang must be one of: ' . implode(', ', $activeLanguages);
            }
        }

        if (isset($changes['course_license']) && !in_array($changes['course_license'], self::LICENSES, true)) {
            $errors['course_license'][] = 'course_license must be one of: ' . implode(', ', self::LICENSES);
        }

        if (isset($changes['view_type'])) {
            $this->validateViewType($changes['view_type'], $errors);
        }

        // Certified open courses: the settings page forces visibility to open and
        // keeps the license (modules/course_info/index.php).
        if ((isset($changes['visible']) || isset($changes['course_license'])) && get_config('opencourses_enable')) {
            $review = \Database::get()->querySingle('SELECT is_certified FROM course_review WHERE course_id = ?d', $target->id);
            if ($review && $review->is_certified) {
                if (isset($changes['visible']) && $changes['visible'] !== COURSE_OPEN) {
                    $errors['visible'][] = 'This course is certified as an open course; its visibility must stay open';
                }
                if (isset($changes['course_license']) && $changes['course_license'] !== (int) $target->course_license) {
                    $errors['course_license'][] = 'This course is certified as an open course; its license cannot be changed';
                }
            }
        }

        // Dates: check the order against the merged result, not just the request.
        $merged = function (string $field) use ($changes, $target) {
            return array_key_exists($field, $changes) ? $changes[$field] : $target->$field;
        };
        $this->validateDateOrder($merged('start_date'), $merged('end_date'), 'end_date', 'start_date', $errors);
        $this->validateDateOrder($merged('reg_start_date'), $merged('reg_end_date'), 'reg_end_date', 'reg_start_date', $errors);

        // A password only means something on open / registration courses; the
        // settings page clears it otherwise. Refuse one sent for a course that
        // will not keep it instead of dropping it silently.
        $visible = $changes['visible'] ?? (int) $target->visible;
        if (($changes['password'] ?? '') !== '' && !in_array($visible, [COURSE_OPEN, COURSE_REGISTRATION], true)) {
            $errors['password'][] = 'A password can only be set on open or registration courses';
        }

        return $errors;
    }

    /**
     * Write only the columns that change, then refresh the search index and log
     * the modification, as the settings page does.
     *
     * @param array<string,mixed> $changes
     */
    private function applyCoursePatch(Response $response, array $user, object $target, array $changes): Response
    {
        $courseId = (int) $target->id;

        $assignments = [];
        $params = [];
        $set = function (string $column, string $placeholder, $value = null) use (&$assignments, &$params) {
            if ($placeholder === 'NULL') {
                $assignments[] = "`$column` = NULL";
            } else {
                $assignments[] = "`$column` = $placeholder";
                $params[] = $value;
            }
        };

        foreach ($changes as $field => $value) {
            switch (self::COURSE_FIELDS[$field]) {
                case 'quota':
                    $set($field, '?f', $value * 1024 * 1024);  // MB to bytes
                    break;
                case 'visibility':
                case 'integer':
                    $set($field, '?d', $value);
                    break;
                case 'date':
                    if ($value === '') {
                        $set($field, 'NULL');
                    } else {
                        $set($field, '?s', $value);
                    }
                    break;
                case 'boolean':
                    break;  // is_collaborative, derived below
                default:
                    if ($field !== 'view_type') {  // derived below
                        $set($field, '?s', $value);
                    }
            }
        }

        // Flipped classroom is stored as units + flipped_flag 2
        if (isset($changes['view_type'])) {
            [$storedViewType, $flippedFlag] = $this->storedViewType($changes['view_type']);
            $set('view_type', '?s', $storedViewType);
            $set('flipped_flag', '?d', $flippedFlag);
        }

        if (array_key_exists('view_type', $changes) || array_key_exists('is_collaborative', $changes)) {
            $collaborative = $this->collaborativeFlag(
                $changes['view_type'] ?? $this->apiViewType($target),
                $changes['is_collaborative'] ?? null,
                (int) $target->is_collaborative
            );
            if ($collaborative !== (int) $target->is_collaborative) {
                $set('is_collaborative', '?d', $collaborative);
            }
        }

        // Moving to closed / inactive clears the password, as the settings page does
        $visible = $changes['visible'] ?? (int) $target->visible;
        if (!in_array($visible, [COURSE_OPEN, COURSE_REGISTRATION], true)
            && (string) $target->password !== '' && !array_key_exists('password', $changes)) {
            $set('password', '?s', '');
        }

        if ($assignments) {
            $params[] = $courseId;
            $result = \Database::get()->query(
                'UPDATE course SET ' . implode(', ', $assignments) . ' WHERE id = ?d',
                ...$params
            );
        }

        $updated = \Database::get()->querySingle(self::COURSE_SELECT . " WHERE c.id = ?d", $courseId);

        if (!$updated) {
            error_log('API v2 course update: course ' . $courseId . ' vanished after update');

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to update course'));
        }

        // Title, description and the rest feed the search index and course metadata
        $this->refreshCourseIndex($courseId);

        $this->recordLog($user, $courseId, MODULE_ID_COURSEINFO, LOG_MODIFY, [
            'title' => $updated->title,
            'public_code' => $updated->public_code,
            'visible' => (int) $updated->visible,
            'prof_names' => $updated->prof_names,
            'lang' => $updated->lang,
        ]);

        $payload = [
            'data' => $this->formatDetailedCourseData($updated),
            'meta' => [
                'version' => Version::API,
                'generated_at' => date('c'),
            ],
        ];

        $response->getBody()->write(json_encode($payload));

        return $response->withHeader('Content-Type', 'application/json');
    }

    #[OA\Get(
        path: "/courses/teacher/{username}",
        summary: "Get courses taught by a user",
        description: "Retrieve all courses where a specific user is enrolled as a teacher. Callers other than "
            . "the user and administrators only see the courses they can access.",
        operationId: "getCoursesByTeacher",
        tags: ["Courses"],
        parameters: [
            new OA\Parameter(
                name: "username",
                in: "path",
                description: "User username",
                required: true,
                schema: new OA\Schema(type: "string", example: "jdoe")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Courses retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/Course")
                        ),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 404,
                description: "User not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:read"]]]
    )]
    public function getCoursesByTeacher(Request $request, Response $response, array $args): Response
    {
        $username = (string) $args['username'];
        $user = $request->getAttribute('user');

        try {
            // Verify the user exists
            $targetUser = \Database::get()->querySingle(
                "SELECT id FROM user WHERE username = ?s",
                $username
            );

            if (!$targetUser) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('User', $username));
            }

            // One row per course (primary department), courses without a
            // department included.
            $courses = \Database::get()->queryArray(
                self::COURSE_SELECT . "
                 JOIN course_user cu ON cu.course_id = c.id
                 WHERE cu.user_id = ?d AND cu.status = ?d AND c.visible != ?d
                 ORDER BY c.title, c.id",
                $targetUser->id, USER_TEACHER, COURSE_INACTIVE
            );

            // The token's user id is an int, the database's a string: compare as ints.
            $isSelf = ($user['role'] ?? null) !== 'service'
                && (int) ($user['id'] ?? 0) === (int) $targetUser->id;

            if (!$isSelf && !$this->isPlatformCourseAdmin($user)) {
                // Filter to only courses the current user has access to
                $courses = array_values(array_filter($courses, function ($course) use ($user) {
                    return $this->hasAccessToCourse($user, $course);
                }));
            }

            $formattedCourses = array_map(function ($course) {
                return $this->formatCourseData($course);
            }, $courses);

            $responseData = [
                'data' => $formattedCourses,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 teacher course listing failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve courses'));
        }
    }



    
    /**
     * Read an optional integer query parameter, recording an error when it is
     * not a canonical integer or falls outside [min, max].
     */
    private function intQueryParam(array $query, string $name, ?int $default, int $min, ?int $max, array &$errors): ?int
    {
        if (!array_key_exists($name, $query)) {
            return $default;
        }

        $options = ['min_range' => $min];
        if ($max !== null) {
            $options['max_range'] = $max;
        }
        $value = is_string($query[$name])
            ? filter_var($query[$name], FILTER_VALIDATE_INT, ['options' => $options])
            : false;

        if ($value === false) {
            $errors[$name][] = $max === null
                ? "$name must be an integer >= $min"
                : "$name must be an integer between $min and $max";
            return $default;
        }

        return $value;
    }

    
    /**
     * Shared tail of GET /courses/{id} and GET /courses/code/{code}: 404 for a
     * missing course or an inactive one the caller cannot manage (so inactive
     * courses are not disclosed), 403 when the caller has no access.
     */
    private function respondWithCourse(Response $response, array $user, $course, $requestedId): Response
    {
        if (!$course) {
            return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $requestedId));
        }

        if (!$this->hasAccessToCourse($user, $course)) {
            if ((int) $course->visible === COURSE_INACTIVE) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $requestedId));
            }

            return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
        }

        $response->getBody()->write(json_encode(['data' => $this->formatDetailedCourseData($course)]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    
    /**
     * Read access to a course: course admins always; otherwise open courses for
     * any authenticated user (init.php only blocks non-open courses) and
     * members for registration / closed courses. Inactive courses are for
     * course admins only. Service tokens stay limited to their scope.
     */
    private function hasAccessToCourse(array $user, object $course): bool
    {
        $courseId = (int) $course->id;

        if (($user['role'] ?? null) === 'service') {
            return $this->serviceCanAccessCourse($user, $courseId);
        }

        if ($this->isPlatformCourseAdmin($user)) {
            return true;
        }

        $enrollment = \Database::get()->querySingle(
            "SELECT status FROM course_user WHERE user_id = ?d AND course_id = ?d",
            (int) ($user['id'] ?? 0), $courseId
        );
        if ($enrollment && (int) $enrollment->status === USER_TEACHER) {
            return true;
        }
        if ($this->managesCourseDepartment($user, $courseId)) {
            return true;
        }

        $visible = (int) $course->visible;
        if ($visible === COURSE_INACTIVE) {
            return false;
        }

        // querySingle() returns false when there is no row
        return (bool) $enrollment || $visible === COURSE_OPEN;
    }


    /**
     * Restore a course from a ZIP archive.
     *
     * This endpoint accepts a ZIP archive (created by the export endpoint) and restores
     * it as a new course. The ZIP should contain serialized table data and course files.
     */
    #[OA\Post(
        path: "/courses/restore",
        summary: "Restore a course from archive",
        description: "Restore a course from a ZIP archive created by the export endpoint. "
            . "The archive must contain valid serialized course data. Course teachers, "
            . "administrators, power users, managers of departments and service tokens with "
            . "course create access may restore courses.",
        operationId: "restoreCourse",
        tags: ["Courses"],
        requestBody: new OA\RequestBody(
            description: "ZIP archive file to restore",
            required: true,
            content: new OA\MediaType(
                mediaType: "multipart/form-data",
                schema: new OA\Schema(
                    type: "object",
                    properties: [
                        new OA\Property(
                            property: "archive",
                            type: "string",
                            format: "binary",
                            description: "The ZIP archive file"
                        ),
                        new OA\Property(
                            property: "course_code",
                            type: "string",
                            description: "Optional course code override",
                            example: "CS101-2024"
                        ),
                        new OA\Property(
                            property: "title",
                            type: "string",
                            description: "Optional title override",
                            example: "Introduction to Computer Science"
                        ),
                        new OA\Property(
                            property: "department_id",
                            type: "integer",
                            description: "Department ID for the new course (required)",
                            example: 5
                        ),
                        new OA\Property(
                            property: "add_users",
                            type: "string",
                            enum: ["all", "prof", "none"],
                            default: "all",
                            description: "Which users from the backup to add to the restored course: all "
                                . "enrolled users (all), only the teachers (prof), or none (the backup's "
                                . "first teacher is registered as the caller). Passed to restore_users() "
                                . "as the add_users value. Defaults to all.",
                            example: "all"
                        )
                    ],
                    required: ["archive", "department_id"]
                )
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Course restored successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Course"),
                        new OA\Property(property: "message", type: "string", example: "Course restored successfully"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 400,
                description: "Bad request - invalid parameters or file",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 403,
                description: "Forbidden - insufficient permissions",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 422,
                description: "Validation error - invalid ZIP format or missing course data",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Internal server error - restore failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["courses:create"]]]
    )]
    public function restore(Request $request, Response $response): Response
    {
        global $webDir;

        $this->prepareModulesGlobal();


        require_once 'modules/admin/extconfig/externals.php';
        require_once 'modules/course_info/restorehelper.class.php';
        require_once 'modules/create_course/functions.php';
        require_once 'modules/course_info/restore_functions.php';

        $user = $request->getAttribute('user');

        // Check if user has permission to create courses
        if (!$this->canCreateCourse($user)) {
            return $this->jsonError($response, 403, ErrorResponse::forbidden('You do not have permission to create courses'));
        }

        $uploadedFiles = $request->getUploadedFiles();
        $parsedBody = $request->getParsedBody();

        // Validate archive file was uploaded
        if (!isset($uploadedFiles['archive']) || $uploadedFiles['archive']->getError() !== UPLOAD_ERR_OK) {
            return $this->jsonError($response, 400, ErrorResponse::validationError(
                'Archive file is required',
                ['archive' => ['No file uploaded or upload error']]
            ));
        }

        $archiveFile = $uploadedFiles['archive'];
        $tmpFile = $archiveFile->getStream()->getMetadata('uri');

        // Validate it's a ZIP file
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($tmpFile);
        if ($mimeType !== 'application/zip') {
            return $this->jsonError($response, 422, ErrorResponse::validationError(
                'Invalid file type',
                ['archive' => ['File must be a ZIP archive']]
            ));
        }

        // Validate department_id
        $departmentId = $parsedBody['department_id'] ?? null;
        if ($departmentId === null || !is_numeric($departmentId)) {
            return $this->jsonError($response, 400, ErrorResponse::validationError(
                'department_id is required and must be a number',
                ['department_id' => ['Required field']]
            ));
        }
        $departmentId = (int) $departmentId;

        // Check department exists and allows courses
        $department = \Database::get()->querySingle(
            'SELECT id, code, allow_course, name FROM hierarchy WHERE id = ?d',
            $departmentId
        );
        if (!$department || empty($department->code)) {
            return $this->jsonError($response, 422, ErrorResponse::validationError(
                'Validation failed',
                ['department_id' => ['Department not found']]
            ));
        }
        if ((int) $department->allow_course !== 1) {
            return $this->jsonError($response, 422, ErrorResponse::validationError(
                'Validation failed',
                ['department_id' => ['Courses cannot be created in this department']]
            ));
        }

        // Check department restriction for non-admin users
        if (!$this->isAdmin($user) && $user['role'] !== 'service' && get_config('restrict_teacher_owndep')) {
            $allowed = $this->allowedDepartmentIdsForCourseCreation($user['id']);
            if (!in_array($departmentId, $allowed, true)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('You are not allowed to create courses in this department'));
            }
        }

        // Which backup users to add (restore_users() reads $_POST['add_users']):
        // 'all' enrolled users, only the teachers ('prof'), or 'none' -- the
        // values of the restore form's add_users radio buttons.
        $addUsers = $parsedBody['add_users'] ?? 'all';
        if (!is_string($addUsers) || !in_array($addUsers, ['all', 'prof', 'none'], true)) {
            return $this->jsonError($response, 422, ErrorResponse::validationError(
                'Validation failed',
                ['add_users' => ['add_users must be one of: all, prof, none']]
            ));
        }

        try {
            set_time_limit(0);

            // Setup temp directory for extraction
            $uid = $user['role'] !== 'service' ? (int) ($user['id'] ?? 0) : 0;
            $tempDir = "$webDir/courses/tmpUnzipping/$uid";
            
            // Clean up old temp directories
            $this->cleanupTempDir($tempDir);

            // Extract the ZIP archive using our API-specific function
            $backupFolders = $this->unpackZipForApi($tmpFile, $tempDir);

            if (empty($backupFolders)) {
                throw new \RuntimeException('No valid course backup found in the ZIP archive');
            }

            // Use the first backup folder found
            $restoreThis = $backupFolders[0]['path'] . '/' . $backupFolders[0]['dir'];

            // Verify config_vars exists
            if (!file_exists($restoreThis . '/config_vars')) {
                throw new \RuntimeException('Invalid course backup: missing config_vars');
            }

            // Parse course metadata from the backup
            $courseData = $this->parseCourseBackupData($restoreThis);

            // Apply overrides from request
            if (isset($parsedBody['course_code']) && $parsedBody['course_code'] !== '') {
                $courseData['public_code'] = $parsedBody['course_code'];
            }
            if (isset($parsedBody['title']) && $parsedBody['title'] !== '') {
                $courseData['title'] = $parsedBody['title'];
            }

            // Create the course using the create_course mechanism
            $courseCode = $courseData['public_code'] ?? '';
            $courseTitle = $courseData['title'] ?? 'Restored Course';
            $courseLang = $courseData['lang'] ?? 'en';
            $courseDesc = $courseData['description'] ?? '';
            $courseVis = $courseData['visible'] ?? COURSE_REGISTRATION;
            $courseProf = $courseData['prof_names'] ?? '';

            // Create the course
            $newCourseCode = '';
            $newCourseId = 0;
            
            // Set up global $urlServer and $urlAppend which create_restored_course might need
            $GLOBALS['urlServer'] = get_config('urlServer');
            $GLOBALS['urlAppend'] = get_config('urlAppend');
            $GLOBALS['siteName'] = get_config('siteName');
            $GLOBALS['currentCourseCode'] = null;

            // restore_users() (and clone_users()) read $_POST['add_users'];
            // the API has no restore form, so provide the value from the
            // add_users request parameter.
            $_POST['add_users'] = $addUsers;

            // create_restored_course() reads $_POST['department'] for the new
            // course's departments (create_course() then generates the internal
            // code from that department's code prefix and Course::refresh()
            // links the course to it). Without it the legacy function falls
            // back to SELECT MIN(id) FROM hierarchy -- the root node, whose
            // empty prefix makes new_code() produce bare numeric codes such as
            // "101" -- so provide the requested department_id here.
            $_POST['department'] = [$departmentId];

            // create_restored_course() returns nothing, so record the highest
            // existing course id to identify the course it creates afterwards.
            $maxCourseIdBefore = (int) (\Database::get()->querySingle(
                'SELECT COALESCE(MAX(id), 0) AS max_id FROM course'
            )->max_id ?? 0);

            // restore_users() registers the backup's first teacher as $uid
            // when add_users is 'none'; the API bootstrap sets no $uid.
            $oldUid = $GLOBALS['uid'] ?? null;
            $GLOBALS['uid'] = $uid;

            // Get teacher info for the course
            $teacher = null;
            if ($user['role'] !== 'service') {
                $teacher = \Database::get()->querySingle(
                    'SELECT id, givenname, surname, lang FROM user WHERE id = ?d',
                    $user['id']
                );
            }

            // Create a tool_content variable for create_restored_course
            $toolContent = '';

            // Create the restored course using the existing function
            // This will restore all the data from the backup
            create_restored_course(
                $toolContent,
                $restoreThis,
                $courseCode,
                $courseLang,
                $courseTitle,
                $courseDesc,
                $courseVis,
                $courseProf,
                false, // clone_course
                false  // fetch_course
            );

            // create_restored_course() creates the course through
            // create_course(), which always generates a fresh internal code
            // with new_code() and stores the requested code in public_code, so
            // match the new row on public_code among the courses created
            // during this request. Matching on `code` would silently hit a
            // pre-existing course that still holds the backup's original code.
            $newCourse = \Database::get()->querySingle(
                'SELECT * FROM course WHERE public_code = ?s AND id > ?d ORDER BY id DESC LIMIT 1',
                $courseCode, $maxCourseIdBefore
            );
            if (!$newCourse) {
                // Fallback for backups without any public code: the newest
                // course created during this request.
                $newCourse = \Database::get()->querySingle(
                    'SELECT * FROM course WHERE id > ?d ORDER BY id DESC LIMIT 1',
                    $maxCourseIdBefore
                );
            }
            if (!$newCourse) {
                throw new \RuntimeException('Failed to find the restored course in the database');
            }

            // The course settings create_restored_course() does not write back
            // (its UPDATE handles keywords, quotas, home_layout, view_type,
            // start/end dates and is_collaborative only): re-apply the ones
            // the backup provides, so the password and the flipped classroom
            // view type also survive the restore.
            $this->applyBackupCourseSettings((int) $newCourse->id, $courseData);

            // Link to department if not already done
            $existingDept = \Database::get()->querySingle(
                'SELECT 1 FROM course_department WHERE course = ?d AND department = ?d',
                $newCourse->id, $departmentId
            );
            if (!$existingDept) {
                \Database::get()->query(
                    'INSERT INTO course_department (course, department) VALUES (?d, ?d)',
                    $newCourse->id, $departmentId
                );
            }

            // Record log
            $this->recordLog($user, 0, 0, LOG_CREATE_COURSE, [
                'id' => $newCourse->id,
                'code' => $newCourse->code,
                'title' => $newCourse->title,
                'language' => $courseLang,
                'visible' => $courseVis
            ]);

            // Clean up the restored files from the temp directory
            // The course files have been moved, but we should clean up the extracted archive
            removeDir($backupFolders[0]['path'] . '/' . $backupFolders[0]['dir']);

            // Format the stored row (COURSE_SELECT joins the department), so the
            // response reflects what the restore actually persisted: public
            // code, password presence and the API view type included.
            $restoredCourseRecord = \Database::get()->querySingle(
                self::COURSE_SELECT . ' WHERE c.id = ?d', $newCourse->id
            );
            if (!$restoredCourseRecord) {
                throw new \RuntimeException('restored course ' . $newCourse->id . ' could not be read back');
            }

            $responseData = [
                'message' => 'Course restored successfully',
                'data' => $this->formatCourseData($restoredCourseRecord),
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c'),
                ],
            ];

            // Restore the original $uid
            if ($oldUid !== null) {
                $GLOBALS['uid'] = $oldUid;
            } elseif (isset($GLOBALS['uid'])) {
                unset($GLOBALS['uid']);
            }

            $response->getBody()->write(json_encode($responseData));

            return $response
                ->withStatus(201)
                ->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 course restore failed: ' . get_class($e) . ': ' . $e->getMessage());
            
            // Restore the original $uid
            if (isset($oldUid)) {
                $GLOBALS['uid'] = $oldUid;
            } elseif (isset($GLOBALS['uid'])) {
                unset($GLOBALS['uid']);
            }

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to restore course: ' . $e->getMessage()));
        }
    }

    /**
     * Parse course metadata from backup directory.
     *
     * @return array{public_code: string, title: string, description: string, lang: string, visible: int,
     *               prof_names: string, course_license: int, password: string, view_type: string, flipped_flag: int}
     */
    private function parseCourseBackupData(string $restoreThis): array
    {
        $defaults = [
            'public_code' => '',
            'title' => 'Restored Course',
            'description' => '',
            'lang' => 'en',
            'visible' => COURSE_REGISTRATION,
            'prof_names' => '',
            'course_license' => 0,
            'password' => '',
            'view_type' => 'units',
            'flipped_flag' => 0,
        ];

        try {
            // Try to read config_vars first
            if (file_exists($restoreThis . '/config_vars')) {
                $config = unserialize(file_get_contents($restoreThis . '/config_vars'), [
                    'allowed_classes' => ['stdClass'],
                    'max_depth' => 0,
                ]);
                // config_vars doesn't have course data, but we can check the version
                // $config['version'] if it exists
            }

            // Try to read course data from serialized course file
            $courseFile = $restoreThis . '/course';
            if (file_exists($courseFile)) {
                $courseData = unserialize(file_get_contents($courseFile), [
                    'allowed_classes' => ['stdClass'],
                    'max_depth' => 0,
                ]);
                if (!empty($courseData)) {
                    $course = $courseData[0] ?? [];
                    
                    // public_code is the course's published code; the internal
                    // one (code) is only a fallback, and the restored course
                    // usually gets a freshly generated internal code anyway --
                    // keeping the backup's internal code here would overwrite
                    // its real public code.
                    if (isset($course['public_code']) && $course['public_code'] !== '') {
                        $defaults['public_code'] = $course['public_code'];
                    } elseif (isset($course['code'])) {
                        $defaults['public_code'] = $course['code'];
                    }
                    if (isset($course['title'])) {
                        $defaults['title'] = $course['title'];
                    }
                    if (isset($course['description'])) {
                        $defaults['description'] = $course['description'];
                    }
                    if (isset($course['lang'])) {
                        $defaults['lang'] = $course['lang'];
                    }
                    if (isset($course['visible'])) {
                        $defaults['visible'] = (int) $course['visible'];
                    }
                    if (isset($course['prof_names'])) {
                        $defaults['prof_names'] = $course['prof_names'];
                    }
                    if (isset($course['course_license'])) {
                        $defaults['course_license'] = (int) $course['course_license'];
                    }
                    if (isset($course['password'])) {
                        $defaults['password'] = (string) $course['password'];
                    }
                    if (isset($course['view_type'])) {
                        // weekly courses are restored as units (see restore_functions.php)
                        $defaults['view_type'] = $course['view_type'] === 'weekly' ? 'units' : $course['view_type'];
                    }
                    if (isset($course['flipped_flag'])) {
                        $defaults['flipped_flag'] = (int) $course['flipped_flag'];
                    }
                }
            }

            // Also try old-style cours file
            $oldCourseFile = $restoreThis . '/cours';
            if (file_exists($oldCourseFile)) {
                $courseData = unserialize(file_get_contents($oldCourseFile), [
                    'allowed_classes' => ['stdClass'],
                    'max_depth' => 0,
                ]);
                if (!empty($courseData)) {
                    $course = $courseData[0] ?? [];
                    
                    if (isset($course['fake_code'])) {
                        $defaults['public_code'] = $course['fake_code'];
                    } elseif (isset($course['code'])) {
                        $defaults['public_code'] = $course['code'];
                    }
                    if (isset($course['intitule'])) {
                        $defaults['title'] = $course['intitule'];
                    } elseif (isset($course['title'])) {
                        $defaults['title'] = $course['title'];
                    }
                    if (isset($course['password'])) {
                        $defaults['password'] = (string) $course['password'];
                    }
                }
            }

        } catch (\Throwable $e) {
            // If parsing fails, use defaults
            error_log('Failed to parse course backup data: ' . $e->getMessage());
        }

        return $defaults;
    }

    /**
     * Apply the backup's course settings that the legacy restorer's course
     * UPDATE does not persist on its own (course_info/restore_functions.php):
     * the enrolment password and the flipped classroom flag. Idempotent: it
     * writes the parsed backup values, so it can safely follow the restore in
     * every code path, and per-field guards keep older backups -- whose
     * course table had neither column -- untouched.
     */
    private function applyBackupCourseSettings(int $courseId, array $courseData): void
    {
        $sets = [];
        $args = [];

        if (isset($courseData['password']) && $courseData['password'] !== '') {
            $sets[] = 'password = ?s';
            $args[] = (string) $courseData['password'];
        }

        if (!empty($courseData['view_type']) && is_string($courseData['view_type'])) {
            // weekly view no longer exists; such courses are restored as units
            $sets[] = 'view_type = ?s';
            $args[] = $courseData['view_type'] === 'weekly' ? 'units' : $courseData['view_type'];
        }

        if (isset($courseData['flipped_flag'])) {
            $sets[] = 'flipped_flag = ?d';
            $args[] = (int) $courseData['flipped_flag'];
        }

        if (!$sets) {
            return;
        }

        $args[] = $courseId;
        \Database::get()->query(
            'UPDATE course SET ' . implode(', ', $sets) . ' WHERE id = ?d',
            ...$args
        );
    }

    /**
     * Clean up old temporary directories.
     */
    private function cleanupTempDir(string $tempDir, int $maxAgeSeconds = 3600): void
    {
        if (!is_dir($tempDir)) {
            return;
        }

        $now = time();
        $handle = opendir($tempDir);
        if ($handle === false) {
            return;
        }

        while (($entry = readdir($handle)) !== false) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $fullPath = $tempDir . '/' . $entry;
            if (is_dir($fullPath)) {
                // Check if directory is older than maxAgeSeconds
                $mtime = filemtime($fullPath);
                if ($mtime !== false && ($now - $mtime) > $maxAgeSeconds) {
                    removeDir($fullPath);
                }
            } elseif (is_file($fullPath)) {
                $mtime = filemtime($fullPath);
                if ($mtime !== false && ($now - $mtime) > $maxAgeSeconds) {
                    unlink($fullPath);
                }
            }
        }
        closedir($handle);
    }

    /**
     * Extract a ZIP archive to a temporary directory for API use.
     * This is a modified version of unpack_zip_inner that doesn't use web-specific functions.
     *
     * @param string $zipfile Path to the ZIP file
     * @param string $tempDir Directory to extract to
     * @return array Array of backup folders found
     * @throws \RuntimeException If extraction fails
     */
    private function unpackZipForApi(string $zipfile, string $tempDir): array
    {
        global $webDir;

        require_once 'include/lib/fileUploadLib.inc.php';

        if (!is_dir($tempDir)) {
            if (!make_dir($tempDir)) {
                throw new \RuntimeException('Failed to create temp directory');
            }
        }

        $zip = new \ZipArchive;
        $filesToExtract = [];
        
        if ($zip->open($zipfile) !== true) {
            throw new \RuntimeException('Failed to open ZIP file');
        }

        // Check for file type in zip contents
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            if (str_ends_with($filename, '/')) {
                // Skip directory entries
                continue;
            }
            $base = basename($filename);
            if (strcasecmp($base, 'index.php') === 0) {
                // Exclude index.php
                continue;
            }
            // Validate the filename
            try {
                validateUploadedFile(my_basename($filename), 3, 'html', ['']);
                $filesToExtract[] = $filename;
            } catch (\Throwable $e) {
                // Skip files that fail validation
                continue;
            }
        }

        if (!empty($filesToExtract)) {
            if (!$zip->extractTo($tempDir, $filesToExtract)) {
                $zip->close();
                throw new \RuntimeException('Failed to extract ZIP file');
            }
        }

        // Handle files with backslash as directory separator
        $filesToMove = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            if (str_contains($filename, '\\')) {
                $filesToMove[] = $filename;
            }
        }
        $zip->close();

        // // Move files with backslashes
        // foreach ($filesToMove as $filename) {
        //     $filename = $tempDir . '/' . $filename;
        //     $newname = str_replace('\\', '/', $filename);
        //     $parentdir = my_dirname($newname);
        //     if (!is_dir($parentdir)) {
        //         mkdir($parentdir, 0700, true);
        //     }
        //     if (!is_dir($filename)) {
        //         rename($filename, $newname);
        //     } else {
        //         rmdir($filename);
        //     }
        // }

        // Find backup folders (same logic as find_backup_folders)
        return $this->findBackupFolders($tempDir);
    }

    /**
     * Find backup folders containing config_vars or backup.php files.
     * This is a copy of find_backup_folders from restore_functions.php.
     *
     * @param string $basedir Base directory to search
     * @return array Array of backup folder info
     */
    private function findBackupFolders(string $basedir): array
    {
        $dirlist = [];
        if (is_dir($basedir) && $handle = opendir($basedir)) {
            while (($file = readdir($handle)) !== false) {
                $entry = "$basedir/$file";
                if (is_dir($entry) && $file != '.' && $file != '..') {
                    if (file_exists("$entry/backup.php") || file_exists("$entry/config_vars")) {
                        $dirlist[] = [
                            'path' => $basedir,
                            'dir' => $file
                        ];
                    } else {
                        $dirlist = array_merge($dirlist, $this->findBackupFolders($entry));
                    }
                }
            }
            closedir($handle);
        }
        return $dirlist;
    }
}
