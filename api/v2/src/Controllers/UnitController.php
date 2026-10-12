<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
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
        security: [["bearerAuth" => []]]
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

        return [
            'id' => (int)$unit->id,
            'title' => $unit->title,
            'comments' => $unit->comments,
            'start_week' => $unit->start_week,
            'finish_week' => $unit->finish_week,
            'visible' => (bool)$unit->visible,
            'public' => (bool)$unit->public,
            'order' => (int)$unit->order,
            'assignment' => $assignmentMap[$assign] ?? 'all'
        ];
    }

    /**
     * Whether the caller can reach the course.
     */
    private function hasAccessToCourse($user, $courseId): bool
    {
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
     * status is checked here. Admins tokens are treated as editors.
     */
    private function isCourseEditor($user, $courseId): bool
    {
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
