<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\CourseLimit;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class GroupController
{
    private const GROUP_SELECT = "SELECT g.id, g.course_id, g.name, g.description, g.max_members, g.visible,
            (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id) AS member_count
        FROM `group` g";

    /** `group` table `group.name` is varchar(255). */
    private const NAME_MAX_LENGTH = 255;

    /** Body fields a group creation accepts, `name` and its alias. */
    private const ACCEPTED_FIELDS = ['name', 'description', 'max_members'];

    /** Body fields a group update accepts; the omitted ones keep their value. */
    private const ACCEPTED_UPDATE_FIELDS = ['name', 'description', 'max_members', 'visible'];

    #[OA\Get(
        path: "/courses/{id}/groups",
        summary: "List course groups",
        description: 'Retrieve the groups of a course, ordered by name. The course is addressed by its numeric id, and each
                      item returned, carries course_id, description, max_members, visible and member_count besides
                      the id and name. Every group of the course is listed, visible or not; the visible flag tells them apart.',
                      operationId: "listCourseGroups",
        tags: ["Groups"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the groups belong to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the group list",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/Group")
                        ),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Access denied to this course",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Course not found (or inactive)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Group listing failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["groups:read"]]]
    )]
    public function list(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            // 1. The course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. A group list is visible to the course's members and admins; a
            //    service token reaches the courses of its course limit.
            if (!$this->hasAccessToCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
            }

            $groups = \Database::get()->queryArray(
                self::GROUP_SELECT . " WHERE g.course_id = ?d ORDER BY g.name, g.id",
                $courseId
            );

            $responseData = [
                'data' => array_map([$this, 'formatGroup'], $groups),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API group listing failed (course ' . $courseId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve groups'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/groups/{group_id}",
        summary: "Get course group details",
        description: "Retrieve one group of a course by id, including its members and their tutor
                      flag. The group must belong to the course in the path, and the caller must
                      have access to the course.",
        operationId: "getCourseGroup",
        tags: ["Groups"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the group belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "group_id",
                in: "path",
                description: "Group ID to fetch",
                required: true,
                schema: new OA\Schema(type: "integer", example: 42)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the group and its members",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Group"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Access denied to this course",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Course or group not found (or inactive course)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Group retrieval failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["groups:read"]]]
    )]
    public function show(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $groupId = (int)$args['group_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. The course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Access to the course comes before the group lookup, so an
            //    outsider cannot tell whether a group id exists in it.
            if (!$this->hasAccessToCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
            }

            // 3. The group must be one of that course's.
            $group = \Database::get()->querySingle(
                self::GROUP_SELECT . " WHERE g.id = ?d AND g.course_id = ?d",
                $groupId, $courseId
            );
            if (!$group) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Group', $groupId));
            }

            $responseData = [
                'data' => $this->formatGroupWithMembers($group),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 group retrieval failed (course ' . $courseId . ', group ' . $groupId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve group'));
        }
    }

    /**
     * Group creation.
     *
     * Accept a course_id field and a groupname, created the
     * group's secret document directory and inserted the group row. The same
     * steps run here: the directory comes first (a directory without a row is
     * harmless; a row without its directory is not), then one transaction
     * inserts the group and its group_properties row. v1 named the field
     * groupname; that spelling is still accepted, so a v1 client need only
     * retarget its call to POST /courses/{id}/groups.
     */
    #[OA\Post(
        path: "/courses/{id}/groups",
        summary: "Create a course group",
        description: "Create a new group in a course. Requires course editor rights (course teacher
            or editor), administrators, or a service token with the groups:create scope and the
            course in its course limit. The group gets its own documents directory, and its settings row (group_properties) is created
            with the platform defaults. The body accepts name, an explicit description, forum, wiki. Answers 201 with the
            created group and its Location; v1 answered with the bare id.",
        operationId: "createCourseGroup",
        tags: ["Groups"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the group is created in",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["name"],
                properties: [
                    new OA\Property(property: "name", type: "string", maxLength: 255, description: "Group name", example: "Project Team A"),
                    new OA\Property(property: "description", type: "string", description: "Group description", example: "Project description"),
                    new OA\Property(property: "max_members", type: "integer", description: "Group max member count", example: "10"),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Group created",
                headers: [
                    new OA\Header(header: "Location", description: "Path of the new group resource", schema: new OA\Schema(type: "string"))
                ],
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Group"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Access denied - editor rights required for this course",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Course not found (or inactive)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 422,
                description: "Validation failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Group creation failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["groups:create"]]]
    )]
    public function create(Request $request, Response $response, array $args): Response
    {
        global $webDir;

        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            // 1. The course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id, code FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Only course editors (teacher or editor=1) may create groups,
            //    admins and course-scoped service tokens keep that right too.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            $body = $request->getParsedBody();
            if (!is_array($body)) {
                $body = [];
            }

            // 3. No field outside name / groupname is accepted: the groups the
            //    forum, wiki or members, and this endpoint creates the same group.
            $unknown = array_diff(array_keys($body), self::ACCEPTED_FIELDS);
            if ($unknown) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Unknown field(s) in request body',
                    ['unknown' => array_values($unknown), 'accepted' => self::ACCEPTED_FIELDS]
                ));
            }

            // 4. Validate the name. `name`.
            $errors = [];
            $rawName = $body['name'] ?? null;
            $name = null;
            if ($rawName === null) {
                $errors['name'][] = 'The name field is required';
            } elseif (!is_string($rawName)) {
                $errors['name'][] = 'The name must be a string';
            } else {
                $name = canonicalize_whitespace($rawName);
                if ($name === '') {
                    $errors['name'][] = 'The name field is required';
                } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
                    $errors['name'][] = 'The name must be at most ' . self::NAME_MAX_LENGTH . ' characters';
                }
            }

            if (!empty($errors)) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Group data is invalid', $errors));
            }

            // 5. Create the secret documents directory first, (and the web form) does: 
            //    an empty directory with the insert failed is harmless, the reverse is 
            //    a broken group. The empty index.php stubs keep the web server from 
            //    listing what is in the directories.
            $secretDirectory = uniqid('');
            $groupDir = "$webDir/courses/{$course->code}/group";
            $secretPath = "$groupDir/$secretDirectory";

            if (!make_dir($secretPath)) {
                throw new \RuntimeException('Failed to create the group secret directory');
            }
            if (!is_file("$secretPath/index.php")) {
                @touch("$secretPath/index.php");
            }
            // The web form also leaves an index.php stub in the course's
            // group/ directory itself; create it once when absent.
            if (!is_file("$groupDir/index.php")) {
                @touch("$groupDir/index.php");
            }

            //prepare group description
            $groupDescription = $body['description'] ?? '';

            //prepare group description
            $groupMaxMembers = $body['max_members'] ?? 0;

            // 6. Insert the group and its settings row atomically.
            $groupId = null;
            $committed = \Database::get()->transaction(function () use ($courseId, $name, $groupDescription, $groupMaxMembers, $secretDirectory, &$groupId) {
                $group = $this->mustQuery(
                    'group insert',
                    "INSERT INTO `group` SET
                        course_id = ?d,
                        name = ?s,
                        description = ?s,
                        max_members = ?d,
                        secret_directory = ?s",
                    $courseId, $name, $groupDescription, $groupMaxMembers, $secretDirectory
                );

                $groupId = (int) $group->lastInsertID;
                if (!$groupId) {
                    throw new \RuntimeException('group insert returned no id');
                }

                // The groups pages edit every group's settings through
                // group_properties; the installer defaults the columns get
                // here too (self-registration, forum and documents on).
                $this->mustQuery(
                    'group properties insert',
                    "INSERT INTO group_properties SET course_id = ?d, group_id = ?d",
                    $courseId, $groupId
                );

                return \Database::TRANSACTION_SUCCESS;
            });

            if (!$committed || !$groupId) {
                throw new \RuntimeException('group creation transaction failed');
            }

            // 7. The course log entry the web form writes.
            $this->recordLog($user, $courseId, MODULE_ID_GROUPS, LOG_INSERT, [
                'id' => $groupId,
                'name' => $name,
                'max_members' => 0,
                'secret_directory' => $secretDirectory,
            ]);

            // 8. Read the created group back for the response.
            $group = \Database::get()->querySingle(
                self::GROUP_SELECT . " WHERE g.id = ?d",
                $groupId
            );
            if (!$group) {
                throw new \RuntimeException('created group ' . $groupId . ' could not be read back');
            }

            $responseData = [
                'data' => $this->formatGroup($group),
                'meta' => $this->meta(),
            ];

            $location = rtrim($request->getUri()->getPath(), '/') . '/' . $groupId;

            $response->getBody()->write(json_encode($responseData));
            return $response
                ->withStatus(201)
                ->withHeader('Location', $location)
                ->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            // Throwable, not Exception: errors out of the legacy helpers must
            // reach the client as a JSON 500, not as an HTML error page.
            error_log('API v2 group creation failed (course ' . $courseId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to create group'));
        }
    }

    /**
     * Group update.
     *
     * Partial update of an existing group: every accepted field that is absent
     * from the body keeps the group's current value, so a rename sends only
     * the name. The same fields the creation endpoint accepts, plus visible,
     * which the list and details endpoints already return. Renaming the group
     * also renames its forum, which the web group edit page does as well; the
     * group settings in group_properties stay out of this endpoint, as the
     * creation one leaves them to the platform defaults.
     */
    #[OA\Patch(
        path: "/courses/{id}/groups/{group_id}",
        summary: "Update a course group",
        description: "Update an existing group of a course. Requires course editor rights (course teacher
            or editor), administrators, or a service token with the groups:update scope and the
            course in its course limit. The body is partial: name, description, max_members and
            visible, each optional, and every field that is omitted keeps its current value.
            Answers 200 with the updated group.",
        operationId: "updateCourseGroup",
        tags: ["Groups"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the group belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "group_id",
                in: "path",
                description: "Group ID to update",
                required: true,
                schema: new OA\Schema(type: "integer", example: 42)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "name", type: "string", maxLength: 255, description: "Group name", example: "Project Team A"),
                    new OA\Property(property: "description", type: "string", description: "Group description", example: "Project description"),
                    new OA\Property(property: "max_members", type: "integer", description: "Group max member count", example: "10"),
                    new OA\Property(property: "visible", type: "boolean", description: "Whether the group is visible to students", example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Group updated",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Group"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Access denied - editor rights required for this course",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Course or group not found (or inactive course)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 422,
                description: "Validation failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Group update failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["groups:update"]]]
    )]
    public function update(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $groupId = (int)$args['group_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. The course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Only course editors (teacher or editor=1) may update groups,
            //    admins and course-scoped service tokens keep that right too.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            // 3. The group must be one of that course's, so a caller cannot
            //    touch a group of another course even with its id.
            $group = \Database::get()->querySingle(
                self::GROUP_SELECT . " WHERE g.id = ?d AND g.course_id = ?d",
                $groupId, $courseId
            );
            if (!$group) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Group', $groupId));
            }

            $body = $request->getParsedBody();
            if (!is_array($body)) {
                $body = [];
            }

            // 4. No field outside the accepted set is changed: the same fields
            //    the creation endpoint accepts, plus the visible flag.
            $unknown = array_diff(array_keys($body), self::ACCEPTED_UPDATE_FIELDS);
            if ($unknown) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Unknown field(s) in request body',
                    ['unknown' => array_values($unknown), 'accepted' => self::ACCEPTED_UPDATE_FIELDS]
                ));
            }

            // 5. Validate the fields that are present; the ones that are not
            //    keep the group's current values.
            $errors = [];
            $set = [];
            $params = [];

            if (array_key_exists('name', $body)) {
                $rawName = $body['name'];
                if (!is_string($rawName)) {
                    $errors['name'][] = 'The name must be a string';
                } else {
                    $name = canonicalize_whitespace($rawName);
                    if ($name === '') {
                        $errors['name'][] = 'The name field must not be empty';
                    } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
                        $errors['name'][] = 'The name must be at most ' . self::NAME_MAX_LENGTH . ' characters';
                    } else {
                        $set['name'] = 'name = ?s';
                        $params[] = $name;
                    }
                }
            }

            if (array_key_exists('description', $body)) {
                if (!is_string($body['description'])) {
                    $errors['description'][] = 'The description must be a string';
                } else {
                    $set['description'] = 'description = ?s';
                    $params[] = $body['description'];
                }
            }

            if (array_key_exists('max_members', $body)) {
                $body['max_members'] = (int)$body['max_members'];
                if ($body['max_members'] < 0) {
                    $errors['max_members'][] = 'The max_members must be a non-negative integer';
                } else {
                    $set['max_members'] = 'max_members = ?d';
                    $params[] = $body['max_members'];
                }
            }

            if (array_key_exists('visible', $body)) {
                $set['visible'] = 'visible = ?d';
                $params[] = filter_var($body['visible'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }

            if (!$set) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'No updatable field in request body',
                    ['accepted' => self::ACCEPTED_UPDATE_FIELDS]
                ));
            }

            if (!empty($errors)) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Group data is invalid', $errors));
            }

            // 6. Apply the changes atomically. A rename also renames the
            //    group's forum, the web group edit page does the same.
            $committed = \Database::get()->transaction(function () use ($set, $params, $groupId, $courseId) {
                $this->mustQuery(
                    'group update',
                    'UPDATE `group` SET ' . implode(', ', $set) . ' WHERE id = ?d AND course_id = ?d',
                    ...array_merge($params, [$groupId, $courseId])
                );

                if (isset($set['name'])) {
                    $this->mustQuery(
                        'group forum rename',
                        "UPDATE forum SET name = ?s WHERE id = (SELECT forum_id FROM `group` WHERE id = ?d) AND course_id = ?d",
                        $params[0], $groupId, $courseId
                    );
                }

                return \Database::TRANSACTION_SUCCESS;
            });

            if (!$committed) {
                throw new \RuntimeException('group update transaction failed');
            }

            // 7. The course log entry the web form writes.
            $this->recordLog($user, $courseId, MODULE_ID_GROUPS, LOG_MODIFY, [
                'id' => $groupId,
                'updated_fields' => array_keys($set),
            ]);

            // 8. Read the updated group back for the response.
            $group = \Database::get()->querySingle(
                self::GROUP_SELECT . " WHERE g.id = ?d",
                $groupId
            );
            if (!$group) {
                throw new \RuntimeException('updated group ' . $groupId . ' could not be read back');
            }

            $responseData = [
                'data' => $this->formatGroup($group),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withStatus(200)->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 group update failed (course ' . $courseId . ', group ' . $groupId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to update group'));
        }
    }

    /**
     * The fields every response carries; the details endpoint adds members.
     */
    private function formatGroup($group): array
    {
        return [
            'id' => (int)$group->id,
            'course_id' => (int)$group->course_id,
            'name' => $group->name,
            'description' => (string)($group->description ?? ''),
            'max_members' => (int)$group->max_members,
            'visible' => (bool)$group->visible,
            'member_count' => (int)($group->member_count ?? 0),
        ];
    }

    /**
     * The details response: the group plus its members, tutors first.
     */
    private function formatGroupWithMembers($group): array
    {
        $data = $this->formatGroup($group);

        $members = \Database::get()->queryArray(
            "SELECT u.id, u.username, u.givenname, u.surname, gm.is_tutor
               FROM group_members gm
               JOIN user u ON u.id = gm.user_id
              WHERE gm.group_id = ?d
              ORDER BY gm.is_tutor DESC, u.surname, u.givenname, u.id",
            $group->id
        );

        $data['members'] = array_map(fn($member) => [
            'id' => (int)$member->id,
            'username' => $member->username,
            'first_name' => $member->givenname,
            'last_name' => $member->surname,
            'is_tutor' => (bool)$member->is_tutor,
        ], $members);

        return $data;
    }

    /**
     * The response meta block.
     */
    private function meta(): array
    {
        return [
            'version' => Version::API,
            'generated_at' => date('c'),
        ];
    }

    /**
     * Whether the caller can reach the course at all. A service account got
     * here only by holding the route's groups:* scope, and reaches the courses
     * of its course limit.
     */
    private function hasAccessToCourse($user, $courseId): bool
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, (int) $courseId);
        }

        if (($user['role'] ?? null) === 'admin') {
            return true;
        }

        $enrollment = \Database::get()->querySingle(
            "SELECT 1 FROM course_user WHERE user_id = ?d AND course_id = ?d",
            $user['id'] ?? 0, $courseId
        );

        return (bool)$enrollment;
    }

    /**
     * Whether the caller may create groups in the course: a course teacher or
     * editor of it (admin and service tokens are treated as editors, and
     * RequireScopes has already checked the latter's scope and course limit).
     */
    private function isCourseEditor($user, $courseId): bool
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, (int) $courseId);
        }

        if (($user['role'] ?? null) === 'admin') {
            return true;
        }

        $enrollment = \Database::get()->querySingle(
            "SELECT 1 FROM course_user WHERE user_id = ?d AND course_id = ?d AND (status = ?d OR editor = ?d)",
            $user['id'] ?? 0, $courseId, USER_TEACHER, USER_TEACHER
        );

        return (bool)$enrollment;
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

    /**
     * The course log entry, with the user id a service token has none of.
     */
    private function recordLog(array $user, int $courseId, int $moduleId, int $action, array $details): void
    {
        $userId = 0;
        if (!ServiceAccounts::isServiceAccount($user) && !empty($user['id'])) {
            $userId = (int) $user['id'];
        }

        \Log::record($courseId, $moduleId, $action, $details, $userId);
    }

    /**
     * The write/withStatus/withHeader trio the other methods repeat inline.
     */
    private function jsonError(Response $response, int $status, array $error): Response
    {
        $response->getBody()->write(json_encode($error));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }
}
