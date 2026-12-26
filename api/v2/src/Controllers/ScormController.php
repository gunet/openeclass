<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\CourseLimit;
use OpenEclass\Api\Services\LearnPathProgress;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class ScormController
{
    #[OA\Get(
        path: "/courses/{id}/scorms",
        summary: "List course SCORMs",
        description: 'Retrieve the SCORM learning paths of a course, ordered by rank. Only paths with a readable
                      imsmanifest.xml in the course\'s scormPackages directory are listed, and each
                      item carries id, name, summary, order and sco_id. With `unit_id`, only the SCORMs attached
                      to that course unit are listed (v1 `section_id`).',
        operationId: "listCourseScorms",
        tags: ["SCORMs"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the SCORMs belong to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "unit_id",
                in: "query",
                description: "Restrict to the SCORMs attached to this course unit",
                required: false,
                schema: new OA\Schema(type: "integer", example: 42)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the SCORM list",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/Scorm")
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
                description: "Course or unit not found (or inactive course)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 422,
                description: "Invalid query parameter",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "SCORM listing failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["scorms:read"]]]
    )]
    public function list(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            // 1. The course must exist and be active.
            $course = $this->requireActiveCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. SCORM metadata is visible to the course's members and admins;
            //    a service token reaches the courses of its course limit.
            if (!$this->hasAccessToCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
            }

            $errors = [];
            $unitId = $this->intQueryParam($request->getQueryParams(), 'unit_id', null, 1, null, $errors);
            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Query parameters are invalid', $errors));
            }

            $scorms = $this->listScorms($course, $unitId);
            if ($scorms === null) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Unit', $unitId));
            }

            $responseData = [
                'data' => $scorms,
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 SCORM listing failed (course ' . $courseId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve SCORMs'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/scorms/{scorm_id}",
        summary: "Get SCORM details",
        description: 'Retrieve one SCORM learning path of a course by id, with its SCO identifier when the
                      package manifest is readable. The SCORM must belong to the course in the path.',
        operationId: "getCourseScorm",
        tags: ["SCORMs"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the SCORM belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "scorm_id",
                in: "path",
                description: "SCORM (learning path) ID to fetch",
                required: true,
                schema: new OA\Schema(type: "integer", example: 42)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the SCORM",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Scorm"),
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
                description: "Course or SCORM not found (or inactive course)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "SCORM retrieval failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["scorms:read"]]]
    )]
    public function show(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $scormId = (int)$args['scorm_id'];
        $user = $request->getAttribute('user');

        try {
            // 1. The course must exist and be active.
            $course = $this->requireActiveCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // 2. Access to the course comes before the SCORM lookup, so an
            //    outsider cannot tell whether a SCORM id exists in it.
            if (!$this->hasAccessToCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
            }

            $lp = \Database::get()->querySingle(
                'SELECT learnPath_id, name, comment, `rank` FROM lp_learnPath
                 WHERE learnPath_id = ?d AND course_id = ?d',
                $scormId, $courseId
            );
            if (!$lp) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('SCORM', $scormId));
            }

            $responseData = [
                'data' => $this->formatScorm($lp->learnPath_id, $lp->name, $lp->comment, $lp->rank, $course->code),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 SCORM retrieval failed (course ' . $courseId . ', scorm ' . $scormId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve SCORM'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/scorms/tracking",
        summary: "List SCORM tracking (aggregated)",
        description: 'One row per user and SCORM, aggregated over all attempts: the best attempt\'s score,
                      earliest start, latest end, summed duration and attempt count. Covers every SCORM of
                      the course (visible paths with a SCORM module), or one SCORM with `scorm_id`. Users
                      come from `user_id`, from the non-tutor members of `group_id`, or -- with neither --
                      from all students of the course. Users without any attempt are omitted.',
        operationId: "listScormTracking",
        tags: ["SCORM tracking"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the tracking belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "scorm_id",
                in: "query",
                description: "Restrict to this SCORM (learning path) of the course",
                required: false,
                schema: new OA\Schema(type: "integer", example: 42)
            ),
            new OA\Parameter(
                name: "user_id",
                in: "query",
                description: "Track this single user (takes precedence over group_id)",
                required: false,
                schema: new OA\Schema(type: "integer", example: 789)
            ),
            new OA\Parameter(
                name: "group_id",
                in: "query",
                description: "Track the non-tutor members of this course group",
                required: false,
                schema: new OA\Schema(type: "integer", example: 42)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the tracking rows",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/ScormTracking")
                        ),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Access denied to this course\'s tracking",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Course, SCORM or group not found (or inactive course)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 422,
                description: "Invalid query parameter",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "SCORM tracking failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["scormtracking:read"]]]
    )]
    public function tracking(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            [$course, $errors, $scormId, $userId, $groupId] = $this->resolveTrackingScope($request, $courseId);
            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Query parameters are invalid', $errors));
            }
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // Tracking exposes other people's scores: editors, admins and
            // service accounts in their course limit, plus a user tracking
            // themself. Checked before any lookup below, as in show().
            if (!$this->canViewTracking($user, $courseId, $userId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course\'s tracking'));
            }

            $scorms = $this->resolveScorms($course, $scormId);
            if ($scorms === null) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('SCORM', $scormId));
            }

            [$users, $missing] = $this->resolveUsers($courseId, $userId, $groupId);
            if ($missing !== null) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Group', $groupId));
            }

            $groupIds = $groupId === null ? $this->groupIdsForUsers($courseId, $users) : [];

            $rows = [];
            foreach ($scorms as $scorm) {
                foreach ($users as $trackedUserId) {
                    [$progress, $totalTime, $started, $accessed, $status, $attempts] =
                        LearnPathProgress::details($scorm['id'], $trackedUserId, true, null, $courseId, true);
                    if (!$attempts) {
                        continue;
                    }
                    $row = [
                        'user_id' => $trackedUserId,
                        'scorm_id' => $scorm['id'],
                        'sco_id' => $scorm['sco_id'],
                        'start_time' => $started,
                        'end_time' => $accessed,
                        'duration' => $totalTime,
                        'attempts' => (int)$attempts,
                        'score' => $progress,
                        'status' => $status,
                    ];
                    $group = $groupId !== null ? (int)$groupId : ($groupIds[$trackedUserId] ?? null);
                    if ($group !== null) {
                        $row['group_id'] = $group;
                    }
                    $rows[] = $row;
                }
            }

            $responseData = [
                'data' => $rows,
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 SCORM tracking failed (course ' . $courseId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve SCORM tracking'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/scorms/tracking/attempts",
        summary: "List SCORM tracking per attempt",
        description: 'One row per attempt, instead of the aggregate of `GET /courses/{id}/scorms/tracking`.
                      `from_date` (YYYY-MM-DD) only counts attempts started on or after that day, at
                      midnight.',
        operationId: "listScormTrackingAttempts",
        tags: ["SCORM tracking"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the tracking belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 123)
            ),
            new OA\Parameter(
                name: "scorm_id",
                in: "query",
                description: "Restrict to this SCORM (learning path) of the course",
                required: false,
                schema: new OA\Schema(type: "integer", example: 42)
            ),
            new OA\Parameter(
                name: "user_id",
                in: "query",
                description: "Track this single user (takes precedence over group_id)",
                required: false,
                schema: new OA\Schema(type: "integer", example: 789)
            ),
            new OA\Parameter(
                name: "group_id",
                in: "query",
                description: "Track the non-tutor members of this course group",
                required: false,
                schema: new OA\Schema(type: "integer", example: 42)
            ),
            new OA\Parameter(
                name: "from_date",
                in: "query",
                description: "Only attempts started on or after this date (YYYY-MM-DD)",
                required: false,
                schema: new OA\Schema(type: "string", example: "2025-01-01")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the per-attempt tracking rows",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/ScormTrackingAttempt")
                        ),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Access denied to this course\'s tracking",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Course, SCORM or group not found (or inactive course)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 422,
                description: "Invalid query parameter",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "SCORM tracking failed",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["scormtracking:read"]]]
    )]
    public function trackingAttempts(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            [$course, $errors, $scormId, $userId, $groupId] = $this->resolveTrackingScope($request, $courseId);
            $query = $request->getQueryParams();
            $fromDate = null;
            if (array_key_exists('from_date', $query)) {
                $fromDate = is_string($query['from_date']) ? trim($query['from_date']) : '';
                $parsed = $fromDate !== '' ? \DateTime::createFromFormat('Y-m-d', $fromDate) : false;
                if ($parsed === false || $parsed->format('Y-m-d') !== $fromDate) {
                    $errors['from_date'][] = 'from_date must be a date in YYYY-MM-DD format';
                    $fromDate = null;
                } else {
                    $fromDate .= ' 00:00:00';
                }
            }
            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Query parameters are invalid', $errors));
            }
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->canViewTracking($user, $courseId, $userId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course\'s tracking'));
            }

            $scorms = $this->resolveScorms($course, $scormId);
            if ($scorms === null) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('SCORM', $scormId));
            }

            [$users, $missing] = $this->resolveUsers($courseId, $userId, $groupId);
            if ($missing !== null) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Group', $groupId));
            }

            $groupIds = $groupId === null ? $this->groupIdsForUsers($courseId, $users) : [];

            $rows = [];
            foreach ($scorms as $scorm) {
                foreach ($users as $trackedUserId) {
                    $attempts = LearnPathProgress::details($scorm['id'], $trackedUserId, false, $fromDate, $courseId, true);
                    foreach ($attempts as $attempt) {
                        [$progress, $time, $started, $accessed, $status, $attemptNb] = $attempt;
                        $row = [
                            'user_id' => $trackedUserId,
                            'scorm_id' => $scorm['id'],
                            'sco_id' => $scorm['sco_id'],
                            'start_time' => $started,
                            'end_time' => $accessed,
                            'duration' => $time,
                            'attempt' => (int)$attemptNb,
                            'score' => $progress,
                            'status' => $status,
                        ];
                        $group = $groupId !== null ? (int)$groupId : ($groupIds[$trackedUserId] ?? null);
                        if ($group !== null) {
                            $row['group_id'] = $group;
                        }
                        $rows[] = $row;
                    }
                }
            }

            $responseData = [
                'data' => $rows,
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 SCORM tracking by attempt failed (course ' . $courseId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve SCORM tracking'));
        }
    }

    /**
     * SCORM metadata rows for a course, or for one of its units when
     * `$unitId` is given. Returns null when the unit does not belong to the
     * course. Only paths with a readable manifest survive.
     *
     * @return list<array<string, mixed>>|null
     */
    private function listScorms(object $course, ?int $unitId): ?array
    {
        if ($unitId !== null) {
            $unit = \Database::get()->querySingle(
                'SELECT id FROM course_units WHERE id = ?d AND course_id = ?d',
                $unitId, $course->id
            );
            if (!$unit) {
                return null;
            }
            $resources = \Database::get()->queryArray(
                "SELECT title, comments, res_id, `order` FROM unit_resources
                 WHERE unit_id = ?d AND type = 'lp' ORDER BY `order`, res_id",
                $unitId
            );
            $scorms = [];
            foreach ($resources as $resource) {
                $scoId = $this->scoIdFor($course->code, (int)$resource->res_id);
                if ($scoId === null) {
                    continue;
                }
                $scorms[] = [
                    'id' => (int)$resource->res_id,
                    'name' => $resource->title,
                    'summary' => $resource->comments,
                    'order' => (int)$resource->order,
                    'sco_id' => $scoId,
                ];
            }
            return $scorms;
        }

        $lps = \Database::get()->queryArray(
            'SELECT learnPath_id, name, comment, `rank` FROM lp_learnPath
             WHERE course_id = ?d ORDER BY `rank`, learnPath_id',
            $course->id
        );
        $scorms = [];
        foreach ($lps as $lp) {
            $scoId = $this->scoIdFor($course->code, (int)$lp->learnPath_id);
            if ($scoId === null) {
                continue;
            }
            $scorms[] = [
                'id' => (int)$lp->learnPath_id,
                'name' => $lp->name,
                'summary' => $lp->comment,
                'order' => (int)$lp->rank,
                'sco_id' => $scoId,
            ];
        }
        return $scorms;
    }

    /**
     * The SCORMs to track: the one named by `$scormId`, or every visible
     * learning path of the course containing a SCORM module. Returns null
     * when a named SCORM does not belong to the course.
     *
     * @return list<array{id: int, sco_id: ?string}>|null
     */
    private function resolveScorms(object $course, ?int $scormId): ?array
    {
        if ($scormId !== null) {
            $lp = \Database::get()->querySingle(
                'SELECT learnPath_id FROM lp_learnPath WHERE learnPath_id = ?d AND course_id = ?d',
                $scormId, $course->id
            );
            if (!$lp) {
                return null;
            }
            return [[
                'id' => (int)$lp->learnPath_id,
                'sco_id' => $this->scoIdFor($course->code, (int)$lp->learnPath_id),
            ]];
        }

        $lps = \Database::get()->queryArray(
            "SELECT DISTINCT lp_learnPath.learnPath_id
               FROM lp_learnPath
               JOIN lp_rel_learnPath_module ON lp_learnPath.learnPath_id = lp_rel_learnPath_module.learnPath_id
               JOIN lp_module ON lp_module.module_id = lp_rel_learnPath_module.module_id
              WHERE lp_learnPath.course_id = ?d
                AND lp_learnPath.visible = 1
                AND lp_module.contentType = 'SCORM'
              ORDER BY lp_learnPath.`rank`, lp_learnPath.learnPath_id",
            $course->id
        );
        $scorms = [];
        foreach ($lps as $lp) {
            $scorms[] = [
                'id' => (int)$lp->learnPath_id,
                'sco_id' => $this->scoIdFor($course->code, (int)$lp->learnPath_id),
            ];
        }
        return $scorms;
    }

    /**
     * The users to track: `user_id` wins, then the non-tutor members of
     * `group_id`, then all students of the course. The second
     * return value is the offending group id when it does not belong to the
     * course, null otherwise.
     *
     * @return array{0: list<int>, 1: ?int}
     */
    private function resolveUsers(int $courseId, ?int $userId, ?int $groupId): array
    {
        if ($userId !== null) {
            return [[$userId], null];
        }

        if ($groupId !== null) {
            $group = \Database::get()->querySingle(
                'SELECT id FROM `group` WHERE id = ?d AND course_id = ?d',
                $groupId, $courseId
            );
            if (!$group) {
                return [[], $groupId];
            }
            $members = \Database::get()->queryArray(
                'SELECT user_id FROM group_members WHERE group_id = ?d AND is_tutor = 0 ORDER BY user_id',
                $groupId
            );
            return [array_map(static fn ($member) => (int)$member->user_id, $members), null];
        }

        $students = \Database::get()->queryArray(
            'SELECT user_id FROM course_user
             WHERE course_id = ?d AND status = ?d AND editor = 0 ORDER BY user_id',
            $courseId, USER_STUDENT
        );
        return [array_map(static fn ($student) => (int)$student->user_id, $students), null];
    }

    /**
     * Course-group membership of the given users: a single
     * group id, or an array of ids when the user is in several groups.
     *
     * @param list<int> $userIds
     * @return array<int, int|list<int>>
     */
    private function groupIdsForUsers(int $courseId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $memberships = \Database::get()->queryArray(
            'SELECT user_id, group_id FROM group_members, `group`
             WHERE group_id = `group`.id AND course_id = ?d ORDER BY user_id, group_id',
            $courseId
        );
        $groupData = [];
        foreach ($memberships as $item) {
            $uid = (int)$item->user_id;
            if (!in_array($uid, $userIds, true)) {
                continue;
            }
            if (isset($groupData[$uid])) {
                if (is_array($groupData[$uid])) {
                    $groupData[$uid][] = (int)$item->group_id;
                } else {
                    $groupData[$uid] = [$groupData[$uid], (int)$item->group_id];
                }
            } else {
                $groupData[$uid] = (int)$item->group_id;
            }
        }
        return $groupData;
    }

    /**
     * The active course row (id and code), or null when it does not exist
     * or is inactive -- the same 404 the other nested controllers give.
     */
    private function requireActiveCourse(int $courseId): ?object
    {
        return \Database::get()->querySingle(
            'SELECT id, code FROM course WHERE id = ?d AND visible != ?d',
            $courseId, COURSE_INACTIVE
        );
    }

    /**
     * Resolve the course and the tracking selectors shared by both tracking
     * endpoints.
     *
     * @return array{0: ?object, 1: array<string, list<string>>, 2: ?int, 3: ?int, 4: ?int}
     *         [course, validation errors, scorm_id, user_id, group_id]
     */
    private function resolveTrackingScope(Request $request, int $courseId): array
    {
        $query = $request->getQueryParams();
        $errors = [];
        $scormId = $this->intQueryParam($query, 'scorm_id', null, 1, null, $errors);
        $userId = $this->intQueryParam($query, 'user_id', null, 1, null, $errors);
        $groupId = $this->intQueryParam($query, 'group_id', null, 1, null, $errors);
        // user_id takes precedence over group_id.
        if ($userId !== null) {
            $groupId = null;
        }

        return [$this->requireActiveCourse($courseId), $errors, $scormId, $userId, $groupId];
    }

    /**
     * The SCO identifier of the first item of a SCORM package's
     * imsmanifest.xml, or null when the package or the manifest is
     * unreadable. Legacy `get_scorm_sco_id()`.
     */
    private function scoIdFor(string $courseCode, int $lpId): ?string
    {
        $path = "courses/$courseCode/scormPackages/path_$lpId";
        if (!is_dir($path)) {
            return null;
        }
        $xml = @simplexml_load_file($path . '/imsmanifest.xml');
        if (!$xml || !isset($xml->organizations->organization->item['identifier'])) {
            return null;
        }
        return (string)$xml->organizations->organization->item['identifier'];
    }

    private function formatScorm(int $id, string $name, string $summary, int $order, string $courseCode): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'summary' => $summary,
            'order' => $order,
            'sco_id' => $this->scoIdFor($courseCode, $id),
        ];
    }

    /**
     * Whether the caller can reach the course at all. A service account got
     * here only by holding the route's scope, and reaches the courses of
     * its course limit.
     */
    private function hasAccessToCourse($user, $courseId): bool
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, (int)$courseId);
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

    /** Whether the caller is a teacher/editor *of this course*. */
    private function isCourseEditor($user, $courseId): bool
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, (int)$courseId);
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
     * Tracking is visible to course editors, admins and service accounts in
     * their course limit, and to a user tracking themself. Plain students
     * get 403, unlike the SCORM metadata above.
     */
    private function canViewTracking($user, int $courseId, ?int $trackedUserId): bool
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, $courseId);
        }

        if (($user['role'] ?? null) === 'admin' || $this->isCourseEditor($user, $courseId)) {
            return true;
        }

        return $trackedUserId !== null
            && !empty($user['id'])
            && $trackedUserId === (int)$user['id'];
    }

    /**
     * Validate an integer query parameter, recording a per-field error and
     * returning the default when it is absent or invalid. Same helper as
     * CourseController::intQueryParam().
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

    /** The response meta block. */
    private function meta(): array
    {
        return [
            'version' => Version::API,
            'generated_at' => date('c'),
        ];
    }

    /** The write/withStatus/withHeader trio the other methods repeat inline. */
    private function jsonError(Response $response, int $status, array $error): Response
    {
        $response->getBody()->write(json_encode($error));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }
}
