<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\CourseLimit;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

/**
 * Course units (course_units table).
 *
 * The listing honours the same visibility model the web UI uses:
 *   - course editors (teachers) and admins see every unit;
 *   - students see only visible units that have started, further restricted by
 *     each unit's `assign_to_specific` targeting (all / specific users / groups).
 */
class UnitController
{
    #[OA\Get(
        path: "/courses/{id}/units",
        summary: "List course units",
        description: "Retrieve the learning units of a course. Teachers and admins "
            . "receive every unit; students receive only the units that are visible, "
            . "already started, and targeted at them through the unit's assignment "
            . "setting (all users, specific users, or specific groups).",
        operationId: "listCourseUnits",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the units belong to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the unit list",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/Unit")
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
                description: "Course not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["units:read"]]]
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
                $error = ErrorResponse::notFound('Course', $courseId);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }

            // 2. The caller must be able to reach the course at all.
            if (!$this->hasAccessToCourse($user, $courseId)) {
                $error = ErrorResponse::forbidden('Access denied to this course');
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }

            $isEditor = $this->isCourseEditor($user, $courseId);

            // 3. Fetch units. Editors may see hidden ones; students never do and are
            //    additionally limited to units whose start date has passed.
            if ($isEditor) {
                $units = \Database::get()->queryArray(
                    "SELECT id, title, comments, start_week, finish_week, visible, public, `order`, assign_to_specific
                       FROM course_units
                      WHERE course_id = ?d
                      ORDER BY `order`",
                    $courseId
                );
            } else {
                $units = \Database::get()->queryArray(
                    "SELECT id, title, comments, start_week, finish_week, visible, public, `order`, assign_to_specific
                       FROM course_units
                      WHERE course_id = ?d
                        AND visible = 1
                        AND (start_week <= CURRENT_DATE() OR start_week IS NULL)
                      ORDER BY `order`",
                    $courseId
                );
            }

            // 4. For students, drop units whose assign_to_specific targeting does
            //    not include them. Editors and service callers keep everything.
            $userId = (int)($user['id'] ?? 0);
            $formatted = [];
            foreach ($units as $unit) {
                if (!$isEditor && !$this->hasAccessToUnit($unit, $userId)) {
                    continue;
                }
                $formatted[] = $this->formatUnit($unit);
            }

            $responseData = [
                'data' => $formatted,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve units');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    #[OA\Post(
        path: "/courses/{id}/units",
        summary: "Create a course unit",
        description: "Create a new learning unit in a course. Requires course editor "
            . "rights (course teacher or editor). The assignment targeting is sent in "
            . "the request body: assign_to_specific selects who the unit is for, and "
            . "assignees carries the user ids (type 1) or group ids (type 2). For type "
            . "0 (everyone) assignees is ignored.",
        operationId: "createCourseUnit",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the unit is created in",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["title", "assign_to_specific"],
                properties: [
                    new OA\Property(property: "title", type: "string", maxLength: 255, example: "Week 1: Introduction"),
                    new OA\Property(property: "comments", type: "string", description: "Unit description (HTML allowed)", example: "<p>Reading for the first week.</p>"),
                    new OA\Property(property: "start_week", type: "string", format: "date", nullable: true, description: "YYYY-MM-DD, or null for always available", example: "2024-10-01"),
                    new OA\Property(property: "finish_week", type: "string", format: "date", nullable: true, example: "2024-10-07"),
                    new OA\Property(property: "visible", type: "boolean", default: true, example: true),
                    new OA\Property(
                        property: "assign_to_specific",
                        type: "integer",
                        enum: [0, 1, 2],
                        description: "0 = all enrolled users, 1 = specific users, 2 = specific groups",
                        example: 1
                    ),
                    new OA\Property(
                        property: "assignees",
                        type: "array",
                        items: new OA\Items(type: "integer"),
                        description: "User ids when assign_to_specific=1, group ids when =2. Ignored when =0. "
                            . "User ids must be enrolled in the course; group ids must belong to it.",
                        example: [12, 34]
                    ),
                    new OA\Property(
                        property: "tags",
                        type: "array",
                        items: new OA\Items(type: "string"),
                        description: "Tags/labels attached to the unit (empty array when none)",
                        example: ["homework", "week-1"]
                    )
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Unit created",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", ref: "#/components/schemas/Unit"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 403, description: "Access denied - editor rights required", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Unit creation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["units:create"]]]
    )]
    public function create(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            // 1. Course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Only course editors (teacher or editor=1) may create content.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            $body = $request->getParsedBody();
            if (!is_array($body)) {
                $body = [];
            }

            // 3. Validate the payload.
            $errors = [];

            // Store the title raw; escaping is the responsibility of the output
            // layer (q() on render), exactly as the web unit editor does.
            $title = is_string($body['title'] ?? null) ? trim($body['title']) : '';
            if ($title === '') {
                $errors['title'][] = 'The title field is required';
            } elseif (mb_strlen($title) > 255) {
                $errors['title'][] = 'The title must be at most 255 characters';
            }

            $assign = array_key_exists('assign_to_specific', $body) ? $this->parseAssign($body['assign_to_specific']) : null;
            if ($assign === null) {
                $errors['assign_to_specific'][] = 'Required; must be one of: 0 (all), 1 (specific users), 2 (specific groups)';
            }

            // Rich text: sanitize on input, as the web editors do for unit content.
            $comments = '';
            if (($body['comments'] ?? null) !== null) {
                if (!is_string($body['comments'])) {
                    $errors['comments'][] = 'Must be a string';
                } else {
                    $comments = $this->purifyHtml($body['comments']);
                }
            }
            $startWeek = $this->normalizeDate($body['start_week'] ?? null, 'start_week', $errors);
            $finishWeek = $this->normalizeDate($body['finish_week'] ?? null, 'finish_week', $errors);
            $visible = array_key_exists('visible', $body) ? (filter_var($body['visible'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : 1;
            // Tags: must be an array of non-empty strings.
            $tags = [];
            if (array_key_exists('tags', $body)) {
                if (!is_array($body['tags'])) {
                    $errors['tags'][] = 'Must be an array of strings';
                } else {
                    foreach ($body['tags'] as $t) {
                        if (!is_string($t)) {
                            $errors['tags'][] = 'Each tag must be a string';
                            break;
                        }
                        $t = trim($t);
                        if ($t === '') {
                            continue;
                        }
                        if (mb_strlen($t) > 255) {
                            $errors['tags'][] = 'Each tag must be at most 255 characters';
                            break;
                        }
                        $tags[] = $t;
                    }
                    $tags = array_values(array_unique($tags));
                }
            }

            // Assignees: required and course-scoped for types 1 and 2.
            $assignees = [];
            if ($assign === 1 || $assign === 2) {
                $raw = $body['assignees'] ?? null;
                if (!is_array($raw) || $raw === []) {
                    $errors['assignees'][] = 'A non-empty array of ids is required when assign_to_specific is 1 or 2';
                } else {
                    $ids = array_values(array_unique(array_filter(
                        array_map('intval', $raw),
                        fn($id) => $id > 0
                    )));
                    $valid = $assign === 1 ? $this->filterEnrolledUserIds($courseId, $ids) : $this->filterCourseGroupIds($courseId, $ids);
                    $unknown = array_diff($ids, $valid);
                    if ($unknown) {
                        $field = $assign === 1 ? 'users not enrolled in this course' : 'groups not in this course';
                        $errors['assignees'][] = 'Unknown ' . $field . ': ' . implode(', ', $unknown);
                    }
                    $assignees = $valid;
                }
            }

            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Unit data is invalid', $errors));
            }

            // 4. Insert the unit and its assignment rows atomically.
            require_once 'modules/tags/eclasstag.class.php';
            $newId = null;
            \Database::get()->transaction(function () use ($courseId, $title, $comments, $startWeek, $finishWeek, $visible, $assign, $assignees, $tags, $user, &$newId) {
                $order = \Database::get()->querySingle(
                    "SELECT MAX(`order`) AS max FROM course_units WHERE course_id = ?d",
                    $courseId
                )->max;
                $order = $order + 1;

                $result = \Database::get()->query(
                    "INSERT INTO course_units SET
                        title = ?s, comments = ?s, start_week = ?s, finish_week = ?s,
                        visible = ?d, assign_to_specific = ?d, `order` = ?d, course_id = ?d",
                    $title, $comments, $startWeek, $finishWeek, $visible, $assign, $order, $courseId
                );
                $newId = $result->lastInsertID;

                // Type 1 -> user_id rows, type 2 -> group_id rows (mirrors unit_assign_to()).
                if ($assign === 1) {
                    foreach ($assignees as $uid) {
                        \Database::get()->query(
                            "INSERT INTO course_units_to_specific (user_id, unit_id) VALUES (?d, ?d)",
                            $uid, $newId
                        );
                    }
                } elseif ($assign === 2) {
                    foreach ($assignees as $gid) {
                        \Database::get()->query(
                            "INSERT INTO course_units_to_specific (group_id, unit_id) VALUES (?d, ?d)",
                            $gid, $newId
                        );
                    }
                }

                // Attach tags through the shared eClassTag helper.
                foreach ($tags as $tagName) {
                    $tagObj = new \eClassTag($tagName);
                    $tagId = $tagObj->findOrCreate();
                    if ($tagId) {
                        \Database::get()->query(
                            "INSERT INTO tag_element_module (course_id, module_id, element_id, user_id, `date`, tag_id)
                             VALUES (?d, ?d, ?d, ?d, NOW(), ?d)",
                            $courseId, MODULE_ID_UNITS, $newId, $user['id'], $tagId
                        );
                    }
                }

                return \Database::TRANSACTION_SUCCESS;
            });

            // 5. Return the created unit.
            $unit = \Database::get()->querySingle(
                "SELECT id, title, comments, start_week, finish_week, visible, public, `order`, assign_to_specific
                   FROM course_units WHERE id = ?d",
                $newId
            );

            $responseData = [
                'data' => $this->formatUnit($unit),
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            error_log('Unit creation failed (course ' . $courseId . '): ' . $e->getMessage());
            return $this->jsonError($response, 500, ErrorResponse::internalError('Unit creation failed'));
        }
    }

    #[OA\Patch(
        path: "/courses/{id}/units/{unit_id}",
        summary: "Update a course unit",
        description: "Update an existing unit in a course. Requires course editor "
            . "rights (course teacher or editor). The assignment targeting is sent in "
            . "the request body: assign_to_specific selects who the unit is for, and "
            . "assignees carries the user ids (type 1) or group ids (type 2). For type "
            . "0 (everyone) assignees is ignored.",
        operationId: "updateCourseUnit",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the unit is created in",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "unit_id",
                in: "path",
                description: "Unit ID that will be updated.",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["title", "assign_to_specific"],
                properties: [
                    new OA\Property(property: "title", type: "string", maxLength: 255, example: "Week 1: Introduction"),
                    new OA\Property(property: "comments", type: "string", description: "Unit description (HTML allowed)", example: "<p>Reading for the first week.</p>"),
                    new OA\Property(property: "start_week", type: "string", format: "date", nullable: true, description: "YYYY-MM-DD, or null for always available", example: "2024-10-01"),
                    new OA\Property(property: "finish_week", type: "string", format: "date", nullable: true, example: "2024-10-07"),
                    new OA\Property(property: "visible", type: "boolean", default: true, example: true),
                    new OA\Property(
                        property: "assign_to_specific",
                        type: "integer",
                        enum: [0, 1, 2],
                        description: "0 = all enrolled users, 1 = specific users, 2 = specific groups",
                        example: 1
                    ),
                    new OA\Property(
                        property: "assignees",
                        type: "array",
                        items: new OA\Items(type: "integer"),
                        description: "User ids when assign_to_specific=1, group ids when =2. Ignored when =0. "
                            . "User ids must be enrolled in the course; group ids must belong to it.",
                        example: [12, 34]
                    ),
                    new OA\Property(
                        property: "tags",
                        type: "array",
                        items: new OA\Items(type: "string"),
                        description: "Tags/labels attached to the unit (empty array when none)",
                        example: ["homework", "week-1"]
                    )
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Unit updated",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", ref: "#/components/schemas/Unit"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 403, description: "Access denied - editor rights required", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course or Unit not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Unit update failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["units:update"]]]
    )]
    public function update(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $unitId = (int)$args['unit_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. Course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Unit must be exist in the course.
            $unit = \Database::get()->querySingle(
                "SELECT * FROM course_units WHERE id = ?d AND course_id = ?d",
                $unitId, $courseId
            );
            if (!$unit) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Unit', $unitId));
            }

            // 3. Only course editors (teacher or editor=1) may create content.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            $body = $request->getParsedBody();
            if (!is_array($body)) {
                $body = [];
            }

            // 4. Validate the payload.
            $errors = [];

            // Store the title raw; escaping is the responsibility of the output
            // layer (q() on render), exactly as the web unit editor does.
            $title = $unit->title;
            if (array_key_exists('title', $body)) {
                if (!is_string($body['title'])) {
                    $errors['title'][] = 'Must be a string';
                } else {
                    $title = trim($body['title']);
                    if ($title === '') {
                        $errors['title'][] = 'The title field is required';
                    } elseif (mb_strlen($title) > 255) {
                        $errors['title'][] = 'The title must be at most 255 characters';
                    }
                }
            }

            $assign = (int)$unit->assign_to_specific;
            if (array_key_exists('assign_to_specific', $body)) {
                $assign = $this->parseAssign($body['assign_to_specific']);
                if ($assign === null) {
                    $errors['assign_to_specific'][] = 'Must be one of: 0 (all), 1 (specific users), 2 (specific groups)';
                }
            }

            // Rich text: sanitize on input, as the web editors do for unit content.
            $comments = $unit->comments;
            if (array_key_exists('comments', $body)) {
                if ($body['comments'] === null) {
                    $comments = '';
                } elseif (!is_string($body['comments'])) {
                    $errors['comments'][] = 'Must be a string';
                } else {
                    $comments = $this->purifyHtml($body['comments']);
                }
            }
            $startWeek = array_key_exists('start_week', $body)
                            ? $this->normalizeDate($body['start_week'] ?? null, 'start_week', $errors)
                            : $unit->start_week;
            $finishWeek = array_key_exists('finish_week', $body)
                            ? $this->normalizeDate($body['finish_week'] ?? null, 'finish_week', $errors)
                            : $unit->finish_week;
            $visible = array_key_exists('visible', $body) ? (filter_var($body['visible'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : $unit->visible;
            // Tags: must be an array of non-empty strings.
            $tags = [];
            if (array_key_exists('tags', $body)) {
                if (!is_array($body['tags'])) {
                    $errors['tags'][] = 'Must be an array of strings';
                } else {
                    foreach ($body['tags'] as $t) {
                        if (!is_string($t)) {
                            $errors['tags'][] = 'Each tag must be a string';
                            break;
                        }
                        $t = trim($t);
                        if ($t === '') {
                            continue;
                        }
                        if (mb_strlen($t) > 255) {
                            $errors['tags'][] = 'Each tag must be at most 255 characters';
                            break;
                        }
                        $tags[] = $t;
                    }
                    $tags = array_values(array_unique($tags));
                }
            } else {
                $tags_u = \Database::get()->queryArray("SELECT t.name FROM tag t
                                                        JOIN tag_element_module tem ON tem.tag_id=t.id
                                                        WHERE tem.module_id = ?d
                                                        AND tem.element_id = ?d", MODULE_ID_UNITS, $unit->id);

                foreach ($tags_u as $tag) {
                    $tags[] = $tag->name;
                }
            }

            // Assignees: required and course-scoped for types 1 and 2.
            $assignees = [];
            if (($assign === 1 || $assign === 2) && isset($body['assign_to_specific'])) {
                $raw = $body['assignees'] ?? null;
                if (!is_array($raw) || $raw === []) {
                    $errors['assignees'][] = 'A non-empty array of ids is required when assign_to_specific is 1 or 2';
                } else {
                    $ids = array_values(array_unique(array_filter(
                        array_map('intval', $raw),
                        fn($id) => $id > 0
                    )));
                    $valid = $assign === 1 ? $this->filterEnrolledUserIds($courseId, $ids) : $this->filterCourseGroupIds($courseId, $ids);
                    $unknown = array_diff($ids, $valid);
                    if ($unknown) {
                        $field = $assign === 1 ? 'users not enrolled in this course' : 'groups not in this course';
                        $errors['assignees'][] = 'Unknown ' . $field . ': ' . implode(', ', $unknown);
                    }
                    $assignees = $valid;
                }
            } elseif (($assign === 1 || $assign === 2) && !isset($body['assign_to_specific'])) {
                $oldIds = [];
                if ($assign === 1) {
                    $res = \Database::get()->queryArray("SELECT user_id FROM course_units_to_specific WHERE unit_id = ?d", $unit->id);
                    foreach ($res as $r) {
                        $oldIds[] = $r->user_id;
                    }
                } else {
                    $res = \Database::get()->queryArray("SELECT group_id FROM course_units_to_specific WHERE unit_id = ?d", $unit->id);
                    foreach ($res as $r) {
                        $oldIds[] = $r->group_id;
                    }
                }
                $valid = $assign === 1 ? $this->filterEnrolledUserIds($courseId, $oldIds) : $this->filterCourseGroupIds($courseId, $oldIds);
                $assignees = $valid;
            }

            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Unit data is invalid', $errors));
            }

            // 4. Insert the unit and its assignment rows atomically.
            require_once 'modules/tags/eclasstag.class.php';
            \Database::get()->transaction(function () use ($courseId, $title, $comments, $startWeek, $finishWeek, $visible, $assign, $assignees, $tags, $user, &$unitId) {

                $result = \Database::get()->query(
                    "UPDATE course_units SET
                        title = ?s, comments = ?s, start_week = ?s, finish_week = ?s,
                        visible = ?d, assign_to_specific = ?d, course_id = ?d
                        WHERE id = ?d",
                    $title, $comments, $startWeek, $finishWeek, $visible, $assign, $courseId, $unitId
                );

                // Type 1 -> user_id rows, type 2 -> group_id rows (mirrors unit_assign_to()).
                \Database::get()->query("DELETE FROM course_units_to_specific WHERE unit_id = ?d", $unitId);
                if ($assign === 1) {
                    foreach ($assignees as $uid) {
                        \Database::get()->query(
                            "INSERT INTO course_units_to_specific (user_id, unit_id) VALUES (?d, ?d)",
                            $uid, $unitId
                        );
                    }
                } elseif ($assign === 2) {
                    foreach ($assignees as $gid) {
                        \Database::get()->query(
                            "INSERT INTO course_units_to_specific (group_id, unit_id) VALUES (?d, ?d)",
                            $gid, $unitId
                        );
                    }
                }

                // Attach tags through the shared eClassTag helper.
                \Database::get()->query("DELETE FROM tag_element_module WHERE course_id = ?d 
                                            AND module_id = ?d AND element_id = ?d", $courseId, MODULE_ID_UNITS, $unitId);
                
                foreach ($tags as $tagName) {
                    $tagObj = new \eClassTag($tagName);
                    $tagId = $tagObj->findOrCreate();
                    if ($tagId) {
                        \Database::get()->query(
                            "INSERT INTO tag_element_module (course_id, module_id, element_id, user_id, `date`, tag_id)
                             VALUES (?d, ?d, ?d, ?d, NOW(), ?d)",
                            $courseId, MODULE_ID_UNITS, $unitId, $user['id'], $tagId
                        );
                    }
                }

                return \Database::TRANSACTION_SUCCESS;
            });

            // 5. Return the updated unit.
            $unit = \Database::get()->querySingle(
                "SELECT id, title, comments, start_week, finish_week, visible, public, `order`, assign_to_specific
                   FROM course_units WHERE id = ?d",
                $unitId
            );

            $responseData = [
                'data' => $this->formatUnit($unit),
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withStatus(200)->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            error_log('Unit update failed (course ' . $courseId . '): ' . $e->getMessage());
            return $this->jsonError($response, 500, ErrorResponse::internalError('Unit update failed'));
        }
    }

    #[OA\Delete(
        path: "/courses/{id}/units/{unit_id}",
        summary: "Delete a course unit",
        description: "Delete a unit from a course, together with its assignment "
            . "targeting, resources, tags and prerequisite units. Requires course "
            . "editor rights (course teacher or editor).",
        operationId: "deleteCourseUnit",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the unit belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "unit_id",
                in: "path",
                description: "Unit ID to delete",
                required: true,
                schema: new OA\Schema(type: "integer", example: 42)
            )
        ],
        responses: [
            new OA\Response(response: 204, description: "Unit deleted (no content)"),
            new OA\Response(response: 403, description: "Access denied - editor rights required", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course or Unit not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Unit deletion failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["units:delete"]]]
    )]
    public function delete(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $unitId = (int)$args['unit_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. Course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Unit must exist in this course.
            $unit = \Database::get()->querySingle(
                "SELECT id FROM course_units WHERE id = ?d AND course_id = ?d",
                $unitId, $courseId
            );
            if (!$unit) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Unit', $unitId));
            }

            // 3. Only course editors delete delete content.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            // 4. Remove the unit
            \Database::get()->transaction(function () use ($courseId, $unitId) {
                \Database::get()->query("DELETE FROM course_units_to_specific WHERE unit_id = ?d", $unitId);
                \Database::get()->query("DELETE FROM unit_resources WHERE unit_id = ?d", $unitId);
                \Database::get()->query(
                    "DELETE FROM tag_element_module WHERE course_id = ?d AND module_id = ?d AND element_id = ?d",
                    $courseId, MODULE_ID_UNITS, $unitId
                );
                // Prerequisite unit in either direction.
                \Database::get()->query(
                    "DELETE FROM unit_prerequisite WHERE unit_id = ?d OR prerequisite_unit = ?d",
                    $unitId, $unitId
                );
                \Database::get()->query(
                    "DELETE FROM course_units WHERE id = ?d AND course_id = ?d",
                    $unitId, $courseId
                );

                return \Database::TRANSACTION_SUCCESS;
            });

            // 204 nothing to return.
            return $response->withStatus(204);

        } catch (\Exception $e) {
            error_log('Unit deletion failed (course ' . $courseId . ', unit ' . $unitId . '): ' . $e->getMessage());
            return $this->jsonError($response, 500, ErrorResponse::internalError('Unit deletion failed'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/units/{unit_id}",
        summary: "Show course unit details",
        description: "Show the unit details from a course, together with its assignment.",
        operationId: "showCourseUnitDetails",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the unit belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "unit_id",
                in: "path",
                description: "Unit ID belongs to course ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 42)
            )
        ],
        responses: [
            new OA\Response(response: 200, description: "Successful response with the unit details"),
            new OA\Response(response: 403, description: "Access denied", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course or Unit not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Show unit details failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["units:read"]]]
    )]
    public function show(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $unitId = (int)$args['unit_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. Course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Unit must exist in this course.
            $sql = '';
            $sqlArgs = [];
            $isCourseEditor = $this->isCourseEditor($user, $courseId);
            if (!$isCourseEditor) {
                $sql = "AND visible = ?d";
                $sqlArgs[] = 1;
            }
            $unit = \Database::get()->querySingle(
                "SELECT * FROM course_units WHERE id = ?d AND course_id = ?d $sql",
                $unitId, $courseId, ...$sqlArgs
            );
            if (!$unit) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Unit', $unitId));
            }

            // 3. Only registered users have access to course.
            if (!$this->hasAccessToCourse($user, $courseId)) {
                $error = ErrorResponse::forbidden('Access denied to this course');
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }

            // 4. Only registered users have access to unit.
            if (!$isCourseEditor && !$this->hasAccessToUnit($unit, $user['id'])) {
                $error = ErrorResponse::forbidden('Access denied to this unit');
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }

            $formatted = $this->formatUnit($unit);
            $responseData = [
                'data' => $formatted,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withStatus(200)->withHeader('Content-Type', 'application/json');
            

        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve unit details');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    #[OA\Post(
        path: "/courses/{id}/units/{unit_id}/resources",
        summary: "Add resource ids to a unit",
        description: "Place one or more resource ids from the course modules into "
            . "a course unit. Requires course editor rights. The resource ids must "
            . "belong to the course. If the resource type is text or dvdr then you have to set ids: [0]"
            . " The comments property is required for the text resource type and optional "
            . "for every other type: when sent, it replaces the source item's description "
            . "(HTML allowed, sanitized). It is ignored for dvdr.",
        operationId: "addUnitResources",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(name: "id", in: "path", required: true, description: "Course ID", schema: new OA\Schema(type: "integer", example: 123)),
            new OA\Parameter(name: "unit_id", in: "path", required: true, description: "Unit ID", schema: new OA\Schema(type: "integer", example: 42))
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["resource_type", "ids"],
                properties: [
                    new OA\Property(property: "resource_type", type: "string", enum: ["doc", "exercise", "work", "text", "dvdr", "link", "lp", "video", "videolink", "videolinkcategory", "forum", "h5p", "poll", "wiki", "chat", "blog", "tc", "ebook"], description: "The resource type that will be added to the course unit", example: "doc"),
                    new OA\Property(property: "ids", type: "array", items: new OA\Items(type: "integer"), description: "Resource ids from the course modules", example: [12, 34]),
                    new OA\Property(property: "comments", type: "string", description: "Resource comments (HTML). Required for text; optional for other types, where it replaces the source description; ignored for dvdr", example: "<p>Reading for the first week.</p>"),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: "Resource added to the unit", content: new OA\JsonContent(properties: [
                new OA\Property(property: "data", type: "array", items: new OA\Items(ref: "#/components/schemas/UnitResource")),
                new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
            ])),
            new OA\Response(response: 403, description: "Access denied - editor rights required", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course or Unit not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Failed to add resources", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["units:update"]]]
    )]
    public function addResources(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $unitId = (int)$args['unit_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. Course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Unit must exist in this course.
            $unit = \Database::get()->querySingle(
                "SELECT id FROM course_units WHERE id = ?d AND course_id = ?d",
                $unitId, $courseId
            );
            if (!$unit) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Unit', $unitId));
            }

            // 3. Only course editors may add content.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            // 4. Validate the ids payload.
            $errors = [];
            $raw = $request->getParsedBody();
            if (!is_array($raw)) {
                $raw = [];
            }
            $idsInput = $raw['ids'] ?? null;
            if (!is_array($idsInput) || $idsInput === []) {
                $errors['ids'][] = 'A non-empty array of ids is required';
            }

            // 5. Validate the resource type.
            $type = is_string($raw['resource_type'] ?? null) ? trim($raw['resource_type']) : '';
            if ($type === '') {
                $errors['resource_type'][] = 'The resource_type field is required';
            } elseif (!isset(self::RESOURCE_MODULES[$type])) {
                $errors['resource_type'][] = 'Must be one of: ' . implode(', ', array_keys(self::RESOURCE_MODULES));
            }

            // 6. Validate comments: optional for every type (sanitized like the web
            //    does with purify()), required for text resources.
            $textComments = '';
            if (($raw['comments'] ?? null) !== null) {
                if (!is_string($raw['comments'])) {
                    $errors['comments'][] = 'Must be a string';
                } else {
                    $textComments = trim($this->purifyHtml($raw['comments']));
                }
            }
            if (!isset($errors['comments']) && $type === 'text' && $textComments === '') {
                $errors['comments'][] = 'The comments field is required for text resources';
            }

            $ids = [];
            if (!$errors) {
                $ids = array_values(array_unique(array_filter(
                    array_map('intval', $idsInput),
                    // id 0 is allowed only for the types that have no source item like text or divider.
                    fn($x) => $x > 0 || ($x === 0 && in_array($type, self::ID_LESS_TYPES, true))
                )));
                // Check if the resource is already placed in this unit.
                foreach ($ids as $id) {
                    $check = \Database::get()->querySingle("SELECT 1 FROM unit_resources WHERE unit_id = ?d AND res_id = ?d AND `type` = ?s AND `type` NOT IN (?s,?s)", $unitId, $id, $type, ...self::ID_LESS_TYPES);
                    if ($check) {
                        $errors['id'][] = 'Resource with id ' . $id . ' exists.';
                    }
                }
                if ($ids === []) {
                    $errors['ids'][] = in_array($type, self::ID_LESS_TYPES, true)
                        ? 'No valid ids provided (use 0 for ' . $type . ')'
                        : 'No valid (positive integer) ids provided';
                }
            }

            if (!$errors) {
                // Keep only ids that actually belong to this course.
                $table = self::RESOURCE_MODULES[$type];
                $rows = $this->fetchCourseItems($table, $courseId, $ids, $type, $textComments);
                $found = array_keys($rows);
                $unknown = array_diff($ids, $found);
                if ($unknown) {
                    $errors['ids'][] = 'Items not found in this course: ' . implode(', ', $unknown);
                }
            }

            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Resource data is invalid', $errors));
            }

            // 5. Insert the unit_resources rows, preserving input order.
            $created = [];
            \Database::get()->transaction(function () use ($unitId, $type, $ids, $rows, $textComments, &$created) {
                $order = (int) \Database::get()->querySingle(
                    "SELECT COALESCE(MAX(`order`), 0) AS maxorder FROM unit_resources WHERE unit_id = ?d",
                    $unitId
                )->maxorder;

                foreach ($ids as $srcId) {
                    $src = $rows[$srcId];
                    [$title, $comments, $visible] = $this->mapResourceFields($type, $src);
                    // Comments sent by the caller replace the source item's
                    // description. The divider keeps its fixed markup.
                    if ($textComments !== '' && $type !== 'dvdr') {
                        $comments = $textComments;
                    }
                    $order++;
                    $res = \Database::get()->query(
                        "INSERT INTO unit_resources SET unit_id = ?d, type = ?s, title = ?s,
                            comments = ?s, visible = ?d, `order` = ?d, `date` = NOW(), res_id = ?d",
                        $unitId, $type, $title, $comments, $visible, $order, $srcId
                    );
                    $created[] = (int) $res->lastInsertID;
                }

                return \Database::TRANSACTION_SUCCESS;
            });

            // 6. Return the created resources.
            $data = [];
            foreach ($created as $rid) {
                $row = \Database::get()->querySingle(
                    "SELECT id, type, title, comments, visible, `order`, res_id FROM unit_resources WHERE id = ?d",
                    $rid
                );
                $data[] = $this->formatUnitResource($row);
            }

            $responseData = [
                'data' => $data,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            error_log('Add unit resources failed (course ' . $courseId . ', unit ' . $unitId . '): ' . $e->getMessage());
            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to add resources'));
        }
    }

    #[OA\Patch(
        path: "/courses/{id}/units/{unit_id}/resources/{resource_id}",
        summary: "Update a unit resource",
        description: "Update the title and/or comments of a resource placed in a course "
            . "unit (unit_resources row), as the web unit editor does. Requires course "
            . "editor rights. At least one of title or comments must be sent; a field "
            . "that is not sent keeps its current value. Text resources have no title, "
            . "so only comments may be sent for them. Comments are sanitized HTML.",
        operationId: "updateUnitResource",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(name: "id", in: "path", required: true, description: "Course ID", schema: new OA\Schema(type: "integer", example: 123)),
            new OA\Parameter(name: "unit_id", in: "path", required: true, description: "Unit ID", schema: new OA\Schema(type: "integer", example: 42)),
            new OA\Parameter(name: "resource_id", in: "path", required: true, description: "Unit resource ID (the `id` of the unit_resources row, not its res_id)", schema: new OA\Schema(type: "integer", example: 501))
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "title", type: "string", maxLength: 255, description: "Resource title (not allowed for text resources)", example: "Lecture 1 slides"),
                    new OA\Property(property: "comments", type: "string", description: "Resource description/comments (HTML allowed)", example: "<p>Read before the lecture.</p>"),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: "Unit resource updated", content: new OA\JsonContent(properties: [
                new OA\Property(property: "data", ref: "#/components/schemas/UnitResource"),
                new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
            ])),
            new OA\Response(response: 403, description: "Access denied - editor rights required", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course, Unit or Resource not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Failed to update resource", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["units:update"]]]
    )]
    public function updateResource(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $unitId = (int)$args['unit_id'];
        $resourceId = (int)$args['resource_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. Course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Unit must exist in this course.
            $unit = \Database::get()->querySingle(
                "SELECT id FROM course_units WHERE id = ?d AND course_id = ?d",
                $unitId, $courseId
            );
            if (!$unit) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Unit', $unitId));
            }

            // 3. Only course editors may change content.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            // 4. The resource must be placed in this unit.
            $resource = \Database::get()->querySingle(
                "SELECT id, type, title, comments FROM unit_resources WHERE id = ?d AND unit_id = ?d",
                $resourceId, $unitId
            );
            if (!$resource) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Resource', $resourceId));
            }

            // 5. Validate the payload.
            $body = $request->getParsedBody();
            if (!is_array($body)) {
                $body = [];
            }

            $errors = [];
            $hasTitle = array_key_exists('title', $body);
            $hasComments = array_key_exists('comments', $body);

            if (!$hasTitle && !$hasComments) {
                $errors['body'][] = 'At least one of title or comments is required';
            }

            // Title is stored raw (escaped on output), as the web unit editor does.
            $title = $resource->title;
            if ($hasTitle) {
                if ($resource->type === 'text') {
                    $errors['title'][] = 'Text resources have no title; send comments only';
                } elseif (!is_string($body['title'])) {
                    $errors['title'][] = 'Must be a string';
                } else {
                    $title = trim($body['title']);
                    if (mb_strlen($title) > 255) {
                        $errors['title'][] = 'The title must be at most 255 characters';
                    }
                }
            }

            // Comments are rich text: sanitize them like purify() in the web editor.
            $comments = $resource->comments;
            if ($hasComments) {
                if (!is_string($body['comments'])) {
                    $errors['comments'][] = 'Must be a string';
                } else {
                    $comments = $this->purifyHtml($body['comments']);
                }
            }

            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Resource data is invalid', $errors));
            }

            // 6. Update the row (mirrors edit_res_submit in modules/units/functions.php).
            \Database::get()->query(
                "UPDATE unit_resources SET title = ?s, comments = ?s WHERE id = ?d AND unit_id = ?d",
                $title, $comments, $resourceId, $unitId
            );

            // 7. Return the updated resource.
            $row = \Database::get()->querySingle(
                "SELECT id, type, title, comments, visible, `order`, res_id FROM unit_resources WHERE id = ?d",
                $resourceId
            );

            $responseData = [
                'data' => $this->formatUnitResource($row),
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withStatus(200)->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            error_log('Update unit resource failed (course ' . $courseId . ', unit ' . $unitId . ', resource ' . $resourceId . '): ' . $e->getMessage());
            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to update resource'));
        }
    }

    #[OA\Delete(
        path: "/courses/{id}/units/{unit_id}/resources/{resource_id}",
        summary: "Remove a resource from a unit",
        description: "Remove a resource (unit_resources row) from a course unit. Only the "
            . "placement is removed; the source item in its course module (document, "
            . "exercise, assignment, ...) is kept. Requires course editor rights.",
        operationId: "deleteUnitResource",
        tags: ["Units"],
        parameters: [
            new OA\Parameter(name: "id", in: "path", required: true, description: "Course ID", schema: new OA\Schema(type: "integer", example: 123)),
            new OA\Parameter(name: "unit_id", in: "path", required: true, description: "Unit ID", schema: new OA\Schema(type: "integer", example: 42)),
            new OA\Parameter(name: "resource_id", in: "path", required: true, description: "Unit resource ID (the `id` of the unit_resources row, not its res_id)", schema: new OA\Schema(type: "integer", example: 501))
        ],
        responses: [
            new OA\Response(response: 204, description: "Resource removed from the unit (no content)"),
            new OA\Response(response: 403, description: "Access denied - editor rights required", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course, Unit or Resource not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Failed to remove resource", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["units:update"]]]
    )]
    public function deleteResource(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $unitId = (int)$args['unit_id'];
        $resourceId = (int)$args['resource_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. Course must exist and be active.
            $course = \Database::get()->querySingle(
                "SELECT id FROM course WHERE id = ?d AND visible != ?d",
                $courseId, COURSE_INACTIVE
            );
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Unit must exist in this course.
            $unit = \Database::get()->querySingle(
                "SELECT id FROM course_units WHERE id = ?d AND course_id = ?d",
                $unitId, $courseId
            );
            if (!$unit) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Unit', $unitId));
            }

            // 3. Only course editors may remove content.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Editor rights required for this course'));
            }

            // 4. The resource must be placed in this unit.
            $resource = \Database::get()->querySingle(
                "SELECT id, type, res_id FROM unit_resources WHERE id = ?d AND unit_id = ?d",
                $resourceId, $unitId
            );
            if (!$resource) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Resource', $resourceId));
            }

            // 5. Remove the placement. An extrepo placement owns its external_resource
            //    row (1:1 model), so it goes too, as the web unit editor does.
            \Database::get()->transaction(function () use ($resource, $resourceId, $unitId) {
                \Database::get()->query(
                    "DELETE FROM unit_resources WHERE id = ?d AND unit_id = ?d",
                    $resourceId, $unitId
                );
                if ($resource->type === 'extrepo' && !empty($resource->res_id)) {
                    \Database::get()->query(
                        "DELETE FROM external_resource WHERE id = ?d",
                        $resource->res_id
                    );
                }

                return \Database::TRANSACTION_SUCCESS;
            });

            // 204 nothing to return.
            return $response->withStatus(204);

        } catch (\Exception $e) {
            error_log('Delete unit resource failed (course ' . $courseId . ', unit ' . $unitId . ', resource ' . $resourceId . '): ' . $e->getMessage());
            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to remove resource'));
        }
    }

    /**
     * Source subsystem per resource type: [source table].
     * The table name is a fixed internal constant, never user input.
     */
    private const RESOURCE_MODULES = [
        'doc'      => 'document',
        'exercise' => 'exercise',
        'work'     => 'assignment',
        'text'     => '',
        'dvdr'     => '',
        'link'     => 'link',
        'lp'       => 'lp_learnPath',
        'video'    => 'video',
        'videolink' => 'videolink',
        'videolinkcategory' => 'video_category',
        'forum'    => 'forum',
        'topic'    => 'forum_topic',
        'h5p'      => 'h5p_content',
        'poll'     => 'poll',
        'wiki'     => 'wiki_properties',
        'chat'     => 'conference',
        'blog'     => 'blog_post',
        'tc'       => 'tc_session',
        'ebook'    => 'ebook'
    ];

    /**
     * Resource types with no source item in a course subsystem; they are sent
     * with id 0 and stored with res_id = 0, as modules/units/insert.php does.
     */
    private const ID_LESS_TYPES = ['text', 'dvdr'];

    /**
     * Fetch the given ids from a course subsystem table, keyed by id.
     *
     * @param int[] $ids
     * @return array<int,object> rows that exist in the course, keyed by their id
     */
    private function fetchCourseItems(string $table, int $courseId, array $ids, string $type, ?string $text_comments = null): array
    {
        if ($ids === []) {
            return [];
        }

        $column_name = 'id';
        if ($table === 'conference') {
            $column_name = 'conf_id';
        } elseif ($table === 'poll') {
            $column_name = 'pid';
        } elseif ($table === 'lp_learnPath') {
            $column_name = 'learnPath_id';
        }

        if (!in_array($type, self::ID_LESS_TYPES, true)) {
            $placeholders = implode(', ', array_fill(0, count($ids), '?d'));
            if ($table === 'forum_topic') {
                $rows = \Database::get()->queryArray("SELECT * FROM `$table` WHERE $column_name IN ($placeholders)", ...$ids);
            } else {
                $rows = \Database::get()->queryArray("SELECT * FROM `$table` WHERE course_id = ?d AND $column_name IN ($placeholders)", $courseId, ...$ids);
            }
        } else {
            // No source row: build one with the fields mapResourceFields() reads.
            $comments = '';
            if ($type === 'dvdr') {
                $comments = '<div class="unit-divider"></div>';
            } elseif ($type === 'text') {
                $comments = !is_null($text_comments) ? $text_comments : '';
            }
            $rows = [(object) [
                'id' => 0,
                'title' => '',
                'comments' => $comments,
                'visible' => 1,
            ]];
        }
        
        $byId = [];
        foreach ($rows as $row) {
            if ($table === 'conference') {
                $byId[(int)$row->conf_id] = $row;
            } elseif ($table === 'poll') {
                $byId[(int)$row->pid] = $row;
            } elseif ($table === 'lp_learnPath') {
                $byId[(int)$row->learnPath_id] = $row;
            } else {
                $byId[(int)$row->id] = $row;
            }
        }

        return $byId;
    }

    /**
     * Map a source subsystem row to the unit_resources [title, comments, visible]
     * triple, mirroring modules/units/insert.php.
     *
     * @return array{0:string,1:string,2:int}
     */
    private function mapResourceFields(string $type, object $src): array
    {
        switch ($type) {
            case 'doc':
                $title = $src->filename;
                $comments = '';
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'exercise':
                $title = $src->title;
                $comments = $src->description;
                $visible = $src->active;
                return [$title, $comments, $visible];
            case 'work':
                $title = $src->title;
                $comments = $src->description;
                $visible = $src->active;
                return [$title, $comments, $visible];
            case 'dvdr':
                $title = '';
                $comments = $src->comments;
                $visible = 1;
                return [$title, $comments, $visible];
            case 'text':
                $title = '';
                $comments = $src->comments;
                $visible = 1;
                return [$title, $comments, $visible];
            case 'link':
                $title = $src->title;
                $comments = $src->description;
                $visible = 1;
                return [$title, $comments, $visible];
            case 'lp':
                $title = $src->name;
                $comments = '';
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'video':
                $title = $src->title;
                $comments = $src->description;
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'videolink':
                $title = $src->title;
                $comments = $src->description;
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'videolinkcategory':
                $title = $src->name;
                $comments = $src->description;
                $visible = 1;
                return [$title, $comments, $visible];
            case 'forum':
                $title = $src->name;
                $comments = $src->desc;
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'topic':
                $title = $src->title;
                $comments = '';
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'ebook':
                $title = $src->title;
                $comments = '';
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'poll':
                $title = $src->name;
                $comments = $src->description;
                $visible = $src->active;
                return [$title, $comments, $visible];
            case 'wiki':
                $title = $src->title;
                $comments = $src->description;
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'chat':
                $title = $src->conf_title;
                $comments = $src->conf_description;
                $visible = $src->status === 'active' ? 1 : 0;
                return [$title, $comments, $visible];
            case 'blog':
                $title = $src->title;
                $comments = '';
                $visible = $src->visible;
                return [$title, $comments, $visible];
            case 'tc':
                $title = $src->title;
                $comments = $src->description;
                $visible = $src->active;
                return [$title, $comments, $visible];
            default:
                return [(string)($src->title ?? ''), (string)($src->description ?? ''), $src->active ? 1 : 0];
        }
    }

    private function formatUnitResource($row): array
    {
        return [
            'id' => (int)$row->id,
            'type' => $row->type,
            'title' => $row->title,
            'comments' => $row->comments,
            'visible' => (bool)$row->visible,
            'order' => (int)$row->order,
            'res_id' => (int)$row->res_id,
        ];
    }


    //////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
    //////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
    //////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

    /**
     * Keep only the ids that are enrolled in the course (any status).
     *
     * @param int[] $ids
     * @return int[]
     */
    private function filterEnrolledUserIds(int $courseId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?d'));
        $rows = \Database::get()->queryArray(
            "SELECT user_id FROM course_user WHERE course_id = ?d AND user_id IN ($placeholders)",
            $courseId, ...$ids
        );
        return array_map(fn($r) => (int)$r->user_id, $rows);
    }

    /**
     * Keep only the group ids that belong to the course.
     *
     * @param int[] $ids
     * @return int[]
     */
    private function filterCourseGroupIds(int $courseId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?d'));
        $rows = \Database::get()->queryArray(
            "SELECT id FROM `group` WHERE course_id = ?d AND id IN ($placeholders)",
            $courseId, ...$ids
        );
        return array_map(fn($r) => (int)$r->id, $rows);
    }

    /**
     * Validate an optional YYYY-MM-DD date. Returns the string, or null when
     * absent/empty; records an error for a malformed value.
     */
    private function normalizeDate($value, string $field, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !\DateTime::createFromFormat('Y-m-d', $value)) {
            $errors[$field][] = 'Must be a date in YYYY-MM-DD format';
            return null;
        }
        return $value;
    }

    /**
     * Parse assign_to_specific: an integer (or digit string) 0, 1 or 2.
     * Returns null for anything else.
     */
    private function parseAssign($value): ?int
    {
        if (is_string($value) && preg_match('/^\d$/', $value)) {
            $value = (int)$value;
        }
        return (is_int($value) && in_array($value, [0, 1, 2], true)) ? $value : null;
    }

    private function jsonError(Response $response, int $status, array $error): Response
    {
        $response->getBody()->write(json_encode($error));
        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }

    /**
     * Copy of CourseController::purifyHtml(). Keep the HTML5 elements: the
     * definition is cached under HTML.DefinitionID and shared with the web UI.
     * Keep in sync with include/init.php.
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

    /**
     * Whether a unit is targeted at a given user, per its assign_to_specific value:
     *   0 - assigned to every enrolled user,
     *   1 - assigned to specific user ids (course_units_to_specific.user_id),
     *   2 - assigned to members of specific group ids (course_units_to_specific.group_id).
     */
    private function hasAccessToUnit($unit, int $userId): bool
    {
        switch ((int)$unit->assign_to_specific) {
            case 0:
                return true;

            case 1:
                $row = \Database::get()->querySingle(
                    "SELECT user_id FROM course_units_to_specific WHERE unit_id = ?d AND user_id = ?d",
                    $unit->id, $userId
                );
                return (bool)$row;

            case 2:
                $row = \Database::get()->querySingle(
                    "SELECT 1
                       FROM course_units_to_specific cus
                       JOIN group_members gm ON gm.group_id = cus.group_id
                      WHERE cus.unit_id = ?d AND gm.user_id = ?d
                      LIMIT 1",
                    $unit->id, $userId
                );
                return (bool)$row;

            default:
                return false;
        }
    }

    private function formatUnit($unit): array
    {
        $assignmentMap = [0 => 'all', 1 => 'specific_users', 2 => 'specific_groups'];
        $assign = (int)$unit->assign_to_specific;

        $unitTags = \Database::get()->queryArray("SELECT t.name FROM tag t
                                                  JOIN tag_element_module tem ON tem.tag_id=t.id
                                                  WHERE tem.module_id = ?d
                                                  AND tem.element_id = ?d", MODULE_ID_UNITS, $unit->id);
        $unitTagsArr = [];
        foreach ($unitTags as $tag) {
            $unitTagsArr[] = $tag->name;
        }

        return [
            'id' => (int)$unit->id,
            'title' => $unit->title,
            'comments' => $unit->comments,
            'start_week' => $unit->start_week,
            'finish_week' => $unit->finish_week,
            'visible' => (bool)$unit->visible,
            'public' => (bool)$unit->public,
            'order' => (int)$unit->order,
            'assignment' => $assignmentMap[$assign] ?? 'all',
            'tags' => $unitTagsArr
        ];
    }

    /**
     * Whether the caller can reach the course. A service account got here only
     * by holding the route's units:* scope, and reaches the courses of its
     * course limit.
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
     * Whether the caller is a teacher/editor *of this course* (not globally).
     * The JWT role 'instructor' means "teacher in some course", so the per-course
     * status is checked here. Admin and service-account tokens are treated as
     * editors; RequireScopes has already checked the latter's scope, and its
     * course limit has to include the course.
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
}
