<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

/**
 * The department tree (the `hierarchy` nested set), a port of the v1
 * `categories` endpoint (api/v1/categories/index.php).
 *
 * Any authenticated caller may read the tree -- departments are shown in
 * public pickers all over the platform, and v1 even served them anonymously.
 * Service accounts are gated by the departments:read scope (RequireScopes).
 *
 * Deviations from v1, all deliberate:
 *
 *   - v1 answered without a token; v2 requires authentication (roadmap
 *     decision: everything under /api/v2 sits behind bearer auth except the
 *     explicitly public endpoints).
 *   - v1's `sortorder` (hardcoded 0) and `timemodified` (MIN(course.created),
 *     a join artefact rather than a modification time) are dropped; `code`
 *     is now present on every node, which v1 returned only on `?all`.
 *   - No `visible` filtering, matching v1: hidden nodes are returned.
 *   - `search` matches against the raw `name` column, a PHP-serialized
 *     langCode => text blob, so it is a crude substring match over every
 *     translation at once.
 *
 * The list endpoint is deliberately NOT paginated: the hierarchy tree is
 * small (tens to hundreds of nodes) and consumers typically need all of it
 * to rebuild the tree client-side.
 *
 * Names and descriptions are decoded with getSerializedMessage(), which picks
 * the global $language with fallbacks. The v2 bootstrap is session-free, so
 * that is always the platform's default language -- there is no per-caller
 * localization.
 */
class DepartmentController
{
    #[OA\Get(
        path: "/departments",
        summary: "List departments",
        description: "Retrieve the department (hierarchy) tree nodes in tree order (left-to-right nested-set order), with optional filtering by parent node, course-hosting flag and name. Not paginated: the tree is small and returned in full",
        operationId: "getDepartments",
        tags: ["Departments"],
        parameters: [
            new OA\Parameter(
                name: "parent_id",
                in: "query",
                description: "Only the direct children of this node; 0 lists the root nodes (nodes with no parent)",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 0, example: 0)
            ),
            new OA\Parameter(
                name: "allow_course",
                in: "query",
                description: "Filter by whether the node may host courses",
                required: false,
                schema: new OA\Schema(type: "integer", enum: [0, 1], example: 1)
            ),
            new OA\Parameter(
                name: "search",
                in: "query",
                description: "Case-insensitive substring match on the (serialized) name; matches any translation",
                required: false,
                schema: new OA\Schema(type: "string", example: "informatics")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with department list",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/Department")
                        ),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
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
                description: "Forbidden - missing the required scope",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "parent_id does not name an existing node",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Internal server error",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["departments:read"]]]
    )]
    public function list(Request $request, Response $response): Response
    {
        $queryParams = $request->getQueryParams();

        try {
            $conditions = ["1 = 1"];
            $params = [];

            if (isset($queryParams['parent_id'])) {
                $parentId = (int)$queryParams['parent_id'];

                if ($parentId === 0) {
                    // Roots: no node strictly encloses them.
                    $conditions[] = "NOT EXISTS (SELECT 1 FROM hierarchy p WHERE p.lft < h.lft AND p.rgt > h.rgt)";
                } else {
                    $parent = \Database::get()->querySingle(
                        "SELECT lft, rgt FROM hierarchy WHERE id = ?d",
                        $parentId
                    );
                    if (!$parent) {
                        $error = ErrorResponse::notFound('Department', $parentId);
                        $response->getBody()->write(json_encode($error));
                        return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
                    }

                    // Direct children: inside the parent, with no intermediate
                    // node between them and it.
                    $conditions[] = "h.lft > ?d AND h.rgt < ?d";
                    $conditions[] = "NOT EXISTS (SELECT 1 FROM hierarchy m WHERE m.lft < h.lft AND m.rgt > h.rgt AND m.lft > ?d AND m.rgt < ?d)";
                    $params[] = $parent->lft;
                    $params[] = $parent->rgt;
                    $params[] = $parent->lft;
                    $params[] = $parent->rgt;
                }
            }

            if (isset($queryParams['allow_course']) && in_array($queryParams['allow_course'], ['0', '1', 0, 1], true)) {
                $conditions[] = "h.allow_course = ?d";
                $params[] = (int)$queryParams['allow_course'];
            }

            if (!empty($queryParams['search'])) {
                $conditions[] = "h.name LIKE ?s";
                $params[] = '%' . $queryParams['search'] . '%';
            }

            $whereClause = implode(' AND ', $conditions);

            $query = "SELECT h.id, h.code, h.name, h.description, h.allow_course, h.allow_user, h.visible,
                             (SELECT p.id FROM hierarchy p WHERE p.lft < h.lft AND p.rgt > h.rgt ORDER BY p.lft DESC LIMIT 1) AS parent_id,
                             (SELECT COUNT(*) FROM course_department cd WHERE cd.department = h.id) AS course_count
                      FROM hierarchy h
                      WHERE " . $whereClause . "
                      ORDER BY h.lft";

            $records = \Database::get()->queryArray($query, ...$params);

            $departments = [];
            if ($records) {
                $departments = array_map(function ($node) {
                    return $this->formatDepartmentData($node);
                }, $records);
            }

            $responseData = [
                'data' => $departments,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve departments');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    #[OA\Get(
        path: "/departments/{id}",
        summary: "Get department details",
        description: "Retrieve a single hierarchy node, with its ancestor path from the root and its direct children",
        operationId: "getDepartment",
        tags: ["Departments"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Department ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 5)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Department details retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Department"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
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
                description: "Forbidden - missing the required scope",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 404,
                description: "Department not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            ),
            new OA\Response(
                response: 500,
                description: "Internal server error",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["departments:read"]]]
    )]
    public function get(Request $request, Response $response, array $args): Response
    {
        $departmentId = (int)$args['id'];

        try {
            $node = \Database::get()->querySingle(
                "SELECT h.id, h.code, h.name, h.description, h.allow_course, h.allow_user, h.visible, h.lft, h.rgt,
                        (SELECT p.id FROM hierarchy p WHERE p.lft < h.lft AND p.rgt > h.rgt ORDER BY p.lft DESC LIMIT 1) AS parent_id,
                        (SELECT COUNT(*) FROM course_department cd WHERE cd.department = h.id) AS course_count
                 FROM hierarchy h
                 WHERE h.id = ?d",
                $departmentId
            );

            if (!$node) {
                $error = ErrorResponse::notFound('Department', $departmentId);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }

            $department = $this->formatDepartmentData($node);

            // The path from the root down to (and excluding) the node itself.
            $ancestors = \Database::get()->queryArray(
                "SELECT id, name FROM hierarchy WHERE lft < ?d AND rgt > ?d ORDER BY lft ASC",
                $node->lft, $node->rgt
            );
            $department['ancestors'] = array_map(function ($ancestor) {
                return [
                    'id' => (int)$ancestor->id,
                    'name' => getSerializedMessage($ancestor->name)
                ];
            }, $ancestors ?: []);

            // Direct children: inside the node, with no intermediate node
            // between them and it.
            $children = \Database::get()->queryArray(
                "SELECT h.id, h.code, h.name FROM hierarchy h
                 WHERE h.lft > ?d AND h.rgt < ?d
                   AND NOT EXISTS (SELECT 1 FROM hierarchy m WHERE m.lft < h.lft AND m.rgt > h.rgt AND m.lft > ?d AND m.rgt < ?d)
                 ORDER BY h.lft",
                $node->lft, $node->rgt, $node->lft, $node->rgt
            );
            $department['children'] = array_map(function ($child) {
                return [
                    'id' => (int)$child->id,
                    'code' => $child->code !== null && $child->code !== '' ? $child->code : null,
                    'name' => getSerializedMessage($child->name)
                ];
            }, $children ?: []);

            $responseData = [
                'data' => $department,
                'meta' => [
                    'version' => Version::API,
                    'generated_at' => date('c')
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve department');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    private function formatDepartmentData($node): array
    {
        return [
            'id' => (int)$node->id,
            'code' => $node->code !== null && $node->code !== '' ? $node->code : null,
            'name' => getSerializedMessage($node->name),
            'description' => getSerializedMessage($node->description ?? ''),
            'parent_id' => $node->parent_id !== null ? (int)$node->parent_id : null,
            'allow_course' => (bool)$node->allow_course,
            'allow_user' => (bool)$node->allow_user,
            // Raw hierarchy.visible: 2 = open (NODE_OPEN), 1 = subscribed
            // users only (NODE_SUBSCRIBED), 0 = closed (NODE_CLOSED).
            'visible' => (int)$node->visible,
            'course_count' => (int)$node->course_count
        ];
    }
}
