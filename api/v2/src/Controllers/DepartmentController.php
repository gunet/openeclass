<?php

/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2024, Greek Universities Network - GUnet
 *  *
 *  * Open eClass is an open platform distributed in the hope that it will
 *  * be useful (without any warranty), under the terms of the GNU (General
 *  * Public License) as published by the Free Software Foundation.
 *  * The full license can be read in "/info/license/license_gpl.txt".
 *  *
 *  * Contact address: GUnet Asynchronous eLearning Group
 *  *                  e-mail: info@openeclass.org
 *  * ========================================================================
 *
 */

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

require_once 'include/lib/hierarchy.class.php';
require_once 'include/lib/file_cache.class.php';

/**
 * Department tree (`hierarchy` nested set). Port of the v1 categories
 * endpoint, plus node creation as in modules/admin/hierarchy.php.
 *
 * Differences from v1: requires a token, drops sortorder/timemodified,
 * always returns code, and answers invalid query values with 400.
 *
 * Differences from the admin page when creating a node: API writes are
 * serialized with GET_LOCK (the admin page takes no lock), department
 * managers are checked against the departments they administer, descriptions
 * are purified, and 4-byte characters are refused because add_node() takes
 * utf8 parameters.
 */
class DepartmentController
{
    private const WRITE_LOCK = 'hierarchy_write';
    private const WRITE_LOCK_TIMEOUT = 10;
    private const CODE_MAX_LENGTH = 20;

    private const NODE_SELECT = "SELECT h.id, h.code, h.name, h.description, h.allow_course, h.allow_user,
                                        h.visible, h.order_priority, h.lft, h.rgt,
                                        (SELECT p.id FROM hierarchy p WHERE p.lft < h.lft AND p.rgt > h.rgt ORDER BY p.lft DESC LIMIT 1) AS parent_id,
                                        (SELECT COUNT(*) FROM course_department cd WHERE cd.department = h.id) AS course_count
                                 FROM hierarchy h";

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
                description: "Case-insensitive substring match on the name, in any of its translations. Taken literally: % and _ are not wildcards",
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
                response: 400,
                description: "Invalid query parameter (per-field messages in error.details)",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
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

        $errors = [];

        $parentId = $this->intQueryParam($queryParams, 'parent_id', 0, $errors);

        $allowCourse = null;
        if (array_key_exists('allow_course', $queryParams)) {
            if (!in_array($queryParams['allow_course'], ['0', '1'], true)) {
                $errors['allow_course'][] = 'allow_course must be 0 or 1';
            } else {
                $allowCourse = (int) $queryParams['allow_course'];
            }
        }

        $search = $queryParams['search'] ?? null;
        if ($search !== null && !is_string($search)) {
            $errors['search'][] = 'search must be a string';
            $search = null;
        }

        if ($errors) {
            return $this->jsonError($response, 400, ErrorResponse::validationError('Invalid query parameters', $errors));
        }

        try {
            $conditions = ["1 = 1"];
            $params = [];

            if ($parentId === 0) {
                // Roots: no node strictly encloses them.
                $conditions[] = "NOT EXISTS (SELECT 1 FROM hierarchy p WHERE p.lft < h.lft AND p.rgt > h.rgt)";
            } elseif ($parentId !== null) {
                $parent = $this->querySingle("SELECT lft, rgt FROM hierarchy WHERE id = ?d", $parentId);
                if (!$parent) {
                    return $this->jsonError($response, 404, ErrorResponse::notFound('Department', $parentId));
                }

                // Direct children: inside the parent, with no intermediate
                // node between them and it.
                $conditions[] = "h.lft > ?d AND h.rgt < ?d";
                $conditions[] = "NOT EXISTS (SELECT 1 FROM hierarchy m WHERE m.lft < h.lft AND m.rgt > h.rgt AND m.lft > ?d AND m.rgt < ?d)";
                array_push($params, $parent->lft, $parent->rgt, $parent->lft, $parent->rgt);
            }

            if ($allowCourse !== null) {
                $conditions[] = "h.allow_course = ?d";
                $params[] = $allowCourse;
            }

            $records = $this->queryArray(
                self::NODE_SELECT . " WHERE " . implode(' AND ', $conditions) . " ORDER BY h.lft",
                ...$params
            );

            if ($search !== null && $search !== '') {
                $records = array_filter($records, function ($node) use ($search) {
                    return $this->nameMatches($node->name, $search);
                });
            }

            $departments = array_values(array_map(function ($node) {
                return $this->formatDepartmentData($node);
            }, $records));

            return $this->jsonData($response, $departments);

        } catch (\Throwable $e) {
            error_log('API v2 department listing failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve departments'));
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
                schema: new OA\Schema(type: "integer", minimum: 1, example: 5)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Department details retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/DepartmentDetail"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(
                response: 400,
                description: "The id is not a positive integer",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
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
        $departmentId = $this->pathId($args['id'] ?? '');
        if ($departmentId === null) {
            return $this->jsonError($response, 400, ErrorResponse::validationError(
                'Invalid path parameter',
                ['id' => ['id must be a positive integer']]
            ));
        }

        try {
            $department = $this->loadDepartment($departmentId);
            if ($department === null) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Department', $departmentId));
            }

            return $this->jsonData($response, $department);

        } catch (\Throwable $e) {
            error_log('API v2 department retrieval failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve department'));
        }
    }

    #[OA\Post(
        path: "/departments",
        summary: "Create a department",
        description: "Creates one hierarchy node under a parent node, or a new root with parent_id 0, as the admin "
            . "page's \"add node\" form does. Platform administrators, power users and service accounts may "
            . "create nodes anywhere; a department manager only under the departments it administers, and "
            . "never a root. No faculty image is set.",
        operationId: "createDepartment",
        tags: ["Departments"],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["parent_id", "name"],
                properties: [
                    new OA\Property(property: "parent_id", type: "integer", minimum: 0, description: "Parent node; 0 creates a new root (not allowed for department managers).", example: 4),
                    new OA\Property(
                        property: "name",
                        description: "Either an object of language code => name (codes limited to the platform's active UI languages, at least one non-empty), or a plain string stored under the default language.",
                        oneOf: [
                            new OA\Schema(type: "object", additionalProperties: new OA\AdditionalProperties(type: "string")),
                            new OA\Schema(type: "string")
                        ],
                        example: ["el" => "Τμήμα Πληροφορικής", "en" => "Department of Informatics"]
                    ),
                    new OA\Property(
                        property: "description",
                        description: "Same shape as name; optional. HTML is sanitized.",
                        oneOf: [
                            new OA\Schema(type: "object", additionalProperties: new OA\AdditionalProperties(type: "string")),
                            new OA\Schema(type: "string")
                        ]
                    ),
                    new OA\Property(property: "code", type: "string", maxLength: 20, pattern: "^[A-Za-z0-9_-]+$", nullable: true, description: "Optional; Latin letters, digits, _ and -. Need not be unique.", example: "CS"),
                    new OA\Property(property: "allow_course", type: "boolean", default: false, description: "Whether the node may host courses"),
                    new OA\Property(property: "allow_user", type: "boolean", default: false, description: "Whether users may register under the node"),
                    new OA\Property(property: "visible", type: "integer", enum: [0, 1, 2], default: 2, description: "2 = open, 1 = subscribed users only, 0 = closed"),
                    new OA\Property(property: "order_priority", type: "integer", nullable: true, default: null, description: "Higher values are listed first among siblings")
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Department created",
                headers: [
                    new OA\Header(header: "Location", description: "Path of the new department resource", schema: new OA\Schema(type: "string"))
                ],
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", ref: "#/components/schemas/DepartmentDetail"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 401, description: "Missing or invalid token", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 403, description: "Caller may not create departments, or the service account lacks the scope", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed, unknown parent, or a parent outside the caller's scope (per-field messages in error.details)", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Department creation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["departments:create"]]]
    )]
    public function create(Request $request, Response $response): Response
    {
        $caller = $this->callerScope($request->getAttribute('user'));
        if ($caller === null) {
            return $this->jsonError($response, 403, ErrorResponse::forbidden('Administrator access required'));
        }

        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->jsonError($response, 422, ErrorResponse::validationError(
                'Department data is invalid',
                ['body' => ['The request body must be a JSON object']]
            ));
        }

        try {
            [$input, $errors] = $this->validateInput($this->collectInput($body), $caller);
            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Department data is invalid', $errors));
            }

            $departmentId = $this->insertNode($input);
            if ($departmentId === null) {
                // Parent deleted after validation.
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Department data is invalid',
                    ['parent_id' => [sprintf('Department %d does not exist', $input['parent_id'])]]
                ));
            }

            $department = $this->loadDepartment($departmentId);
            if ($department === null) {
                throw new \RuntimeException("department $departmentId not found after insert");
            }

            $location = rtrim($request->getUri()->getPath(), '/') . '/' . $departmentId;

            return $this->jsonData($response->withStatus(201)->withHeader('Location', $location), $department);

        } catch (\Throwable $e) {
            error_log('API v2 department creation failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to create department'));
        }
    }

    /**
     * @return array{restrictedTo:?int}|null null if the caller may not create
     *         departments; restrictedTo is set for department managers
     */
    private function callerScope($user): ?array
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return ['restrictedTo' => null];
        }

        $callerId = (int) ($user['id'] ?? 0);

        // Role 'admin' covers every privilege level, checked below.
        if (($user['role'] ?? null) !== 'admin' || $callerId <= 0) {
            return null;
        }

        $privilege = (int) get_admin_rights($callerId);
        if ($privilege === ADMIN_USER || $privilege === POWER_USER) {
            return ['restrictedTo' => null];
        }
        if ($privilege === DEPARTMENTMANAGE_USER) {
            return ['restrictedTo' => $callerId];
        }

        return null;
    }

    private function collectInput(array $body): array
    {
        return [
            'parent_id' => $body['parent_id'] ?? null,
            'name' => $body['name'] ?? null,
            'description' => $body['description'] ?? null,
            'code' => $body['code'] ?? null,
            'allow_course' => $body['allow_course'] ?? false,
            'allow_user' => $body['allow_user'] ?? false,
            'visible' => $body['visible'] ?? NODE_OPEN,
            'order_priority' => $body['order_priority'] ?? null,
        ];
    }

    /**
     * @return array{0:array<string,mixed>,1:array<string,list<string>>} [input, errors]
     */
    private function validateInput(array $input, array $caller): array
    {
        $errors = [];
        $languages = $this->activeLanguages();

        $parentId = $input['parent_id'];
        if ($parentId === null) {
            $errors['parent_id'][] = 'parent_id is required';
        } elseif (!is_int($parentId) || $parentId < 0) {
            $errors['parent_id'][] = 'parent_id must be an integer >= 0';
        } elseif ($parentId === 0) {
            if ($caller['restrictedTo'] !== null) {
                $errors['parent_id'][] = 'Department managers cannot create root departments';
            }
        } elseif (!$this->querySingle('SELECT id FROM hierarchy WHERE id = ?d', $parentId)) {
            $errors['parent_id'][] = sprintf('Department %d does not exist', $parentId);
        } elseif ($caller['restrictedTo'] !== null && !$this->managesNode($caller['restrictedTo'], $parentId)) {
            $errors['parent_id'][] = sprintf('Department %d is outside the departments you manage', $parentId);
        }

        $names = $this->translations('name', $input['name'], $languages, $errors, false);
        if ($input['name'] === null) {
            $errors['name'][] = 'name is required';
        } elseif ($names === [] && empty($errors['name'])) {
            $errors['name'][] = 'name needs at least one non-empty translation';
        }
        $descriptions = $this->translations('description', $input['description'], $languages, $errors, true);

        $code = $input['code'];
        if ($code === null) {
            $code = '';
        } elseif (!is_string($code)) {
            $errors['code'][] = 'code must be a string';
            $code = '';
        } else {
            $code = canonicalize_whitespace($code);
            if ($code !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $code)) {
                $errors['code'][] = 'code may contain only Latin letters, digits, _ and -';
            } elseif (strlen($code) > self::CODE_MAX_LENGTH) {
                $errors['code'][] = 'code must not exceed ' . self::CODE_MAX_LENGTH . ' characters';
            }
        }

        foreach (['allow_course', 'allow_user'] as $flag) {
            if (!is_bool($input[$flag])) {
                $errors[$flag][] = "$flag must be a boolean";
            }
        }

        if (!is_int($input['visible']) || !in_array($input['visible'], [NODE_CLOSED, NODE_SUBSCRIBED, NODE_OPEN], true)) {
            $errors['visible'][] = 'visible must be 0, 1 or 2';
        }

        if ($input['order_priority'] !== null && !is_int($input['order_priority'])) {
            $errors['order_priority'][] = 'order_priority must be an integer or null';
        }

        if ($errors) {
            return [$input, $errors];
        }

        return [[
            'parent_id' => $parentId,
            'name' => serialize($names),
            'description' => serialize($descriptions),
            'code' => $code,
            'allow_course' => $input['allow_course'] ? 1 : 0,
            'allow_user' => $input['allow_user'] ? 1 : 0,
            'visible' => $input['visible'],
            'order_priority' => $input['order_priority'],
        ], []];
    }

    /**
     * A plain string is stored under the default language. Empty values are dropped.
     *
     * @return array<string,string> langCode => text
     */
    private function translations(string $field, $value, array $languages, array &$errors, bool $purify): array
    {
        if ($value === null) {
            return [];
        }
        if (is_string($value)) {
            $value = [$this->defaultLanguage() => $value];
        } elseif (!is_array($value) || array_is_list($value) && $value !== []) {
            $errors[$field][] = "$field must be a string or an object of language code => text";
            return [];
        }

        $result = [];
        foreach ($value as $lang => $text) {
            if (!in_array($lang, $languages, true)) {
                $errors[$field][] = sprintf('Unknown language "%s"; expected one of: %s', $lang, implode(', ', $languages));
                continue;
            }
            if (!is_string($text)) {
                $errors[$field][] = sprintf('%s.%s must be a string', $field, $lang);
                continue;
            }
            $text = canonicalize_whitespace($text);
            if ($purify && $text !== '') {
                $text = trim($this->purifyHtml($text));
            }
            if ($text === '') {
                continue;
            }
            if (preg_match('/[\x{10000}-\x{10FFFF}]/u', $text)) {
                $errors[$field][] = sprintf('%s.%s contains unsupported characters (e.g. emoji)', $field, $lang);
                continue;
            }
            $result[$lang] = $text;
        }

        return $result;
    }

    /**
     * @return int|null the new node id, or null if the parent no longer exists
     */
    private function insertNode(array $input): ?int
    {
        $lockName = $this->writeLockName();
        $lock = $this->querySingle('SELECT GET_LOCK(?s, ?d) AS acquired', $lockName, self::WRITE_LOCK_TIMEOUT);
        if (!$lock || (int) $lock->acquired !== 1) {
            throw new \RuntimeException('could not acquire the hierarchy write lock');
        }

        $nodeId = null;
        $parentGone = false;

        try {
            $committed = \Database::get()->transaction(function () use ($input, &$nodeId, &$parentGone) {
                try {
                    $parentLft = 0;
                    if ($input['parent_id'] > 0) {
                        $parent = $this->querySingle('SELECT lft FROM hierarchy WHERE id = ?d FOR UPDATE', $input['parent_id']);
                        if (!$parent) {
                            $parentGone = true;
                            return \Database::TRANSACTION_ERROR;
                        }
                        $parentLft = (int) $parent->lft;
                    }

                    $id = (new \Hierarchy())->addNode(
                        $input['name'], $input['description'], $parentLft, $input['code'],
                        $input['allow_course'], $input['allow_user'], $input['order_priority'],
                        $input['visible'], ''
                    );
                    if (!$id) {
                        // PDO returns no insert id for CALL add_node().
                        $last = $this->querySingle('SELECT LAST_INSERT_ID() AS id');
                        $id = $last ? (int) $last->id : 0;
                    }
                    if (!$id) {
                        throw new \RuntimeException('Hierarchy::addNode() returned no id');
                    }
                    $nodeId = (int) $id;

                    return \Database::TRANSACTION_SUCCESS;
                } catch (\Exception $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    // Database::transaction() only rolls back on Exception.
                    throw new \RuntimeException($e->getMessage(), 0, $e);
                }
            });
        } finally {
            $this->querySingle('SELECT RELEASE_LOCK(?s) AS released', $lockName);
        }

        if ($parentGone) {
            return null;
        }
        if (!$committed || $nodeId === null) {
            throw new \RuntimeException('department insert was not committed');
        }

        // Same caches updateNode() clears.
        (new \FileCache('nodes', 300))->clear();
        (new \FileCache('coursedeps', 300))->clear();

        return $nodeId;
    }

    private function loadDepartment(int $id): ?array
    {
        $node = $this->querySingle(self::NODE_SELECT . " WHERE h.id = ?d", $id);
        if (!$node) {
            return null;
        }

        $department = $this->formatDepartmentData($node);

        // The path from the root down to (and excluding) the node itself.
        $ancestors = $this->queryArray(
            "SELECT id, code, name FROM hierarchy WHERE lft < ?d AND rgt > ?d ORDER BY lft ASC",
            $node->lft, $node->rgt
        );
        $department['ancestors'] = array_map([$this, 'formatNodeSummary'], $ancestors);

        // Direct children: inside the node, with no intermediate node between
        // them and it.
        $children = $this->queryArray(
            "SELECT h.id, h.code, h.name FROM hierarchy h
             WHERE h.lft > ?d AND h.rgt < ?d
               AND NOT EXISTS (SELECT 1 FROM hierarchy m WHERE m.lft < h.lft AND m.rgt > h.rgt AND m.lft > ?d AND m.rgt < ?d)
             ORDER BY h.lft",
            $node->lft, $node->rgt, $node->lft, $node->rgt
        );
        $department['children'] = array_map([$this, 'formatNodeSummary'], $children);

        return $department;
    }

    private function formatDepartmentData($node): array
    {
        return [
            'id' => (int) $node->id,
            'code' => $this->codeOrNull($node->code),
            'name' => $this->localized($node->name),
            'description' => $this->localized($node->description ?? ''),
            'parent_id' => $node->parent_id !== null ? (int) $node->parent_id : null,
            'allow_course' => (bool) $node->allow_course,
            'allow_user' => (bool) $node->allow_user,
            // Raw hierarchy.visible: 2 = open (NODE_OPEN), 1 = subscribed
            // users only (NODE_SUBSCRIBED), 0 = closed (NODE_CLOSED).
            'visible' => (int) $node->visible,
            'order_priority' => $node->order_priority !== null ? (int) $node->order_priority : null,
            'course_count' => (int) $node->course_count
        ];
    }

    private function formatNodeSummary($node): array
    {
        return [
            'id' => (int) $node->id,
            'code' => $this->codeOrNull($node->code),
            'name' => $this->localized($node->name),
        ];
    }

    private function codeOrNull($code): ?string
    {
        return $code !== null && $code !== '' ? $code : null;
    }

    private function localized($blob): string
    {
        return getSerializedMessage((string) $blob, $this->defaultLanguage());
    }

    /** Matches any translation, not the raw serialized value. */
    private function nameMatches($blob, string $search): bool
    {
        $decoded = @unserialize((string) $blob, ['allowed_classes' => false]);
        $texts = is_array($decoded) ? $decoded : [(string) $blob];

        foreach ($texts as $text) {
            if (is_string($text) && mb_stripos($text, $search) !== false) {
                return true;
            }
        }

        return false;
    }

    /** Whether the node is (under) a department the user administers. */
    private function managesNode(int $managerId, int $nodeId): bool
    {
        return (bool) $this->querySingle(
            'SELECT node.id FROM hierarchy node
                JOIN hierarchy root ON node.lft BETWEEN root.lft AND root.rgt
                JOIN admin ON admin.department_id = root.id
                WHERE node.id = ?d AND admin.user_id = ?d AND admin.privilege = ?d
                LIMIT 1',
            $nodeId, $managerId, DEPARTMENTMANAGE_USER
        );
    }

    private function defaultLanguage(): string
    {
        return (string) (get_config('default_language') ?: 'el');
    }

    /** @return list<string> */
    private function activeLanguages(): array
    {
        $languages = preg_split('/\s+/', (string) get_config('active_ui_languages'), -1, PREG_SPLIT_NO_EMPTY);

        return $languages ?: [$this->defaultLanguage()];
    }

    /** Lock names are server-wide. */
    private function writeLockName(): string
    {
        global $mysqlMainDb;

        return substr($mysqlMainDb . '.' . self::WRITE_LOCK, 0, 64);
    }

    /**
     * Copy of CourseController::purifyHtml(). Keep the HTML5 elements: the
     * definition is cached in courses/temp and shared with the web UI.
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

    private function intQueryParam(array $query, string $name, int $min, array &$errors): ?int
    {
        if (!array_key_exists($name, $query)) {
            return null;
        }

        $value = is_string($query[$name])
            ? filter_var($query[$name], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]])
            : false;

        if ($value === false) {
            $errors[$name][] = "$name must be an integer >= $min";
            return null;
        }

        return $value;
    }

    private function pathId($raw): ?int
    {
        if (!is_string($raw) || !ctype_digit($raw)) {
            return null;
        }
        $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    /** Throws on DB errors, so they become a 500 and not a 404. */
    private function querySingle(string $sql, ...$args)
    {
        return \Database::get()->querySingle($sql, $this->throwOnDbError(), ...$args);
    }

    private function queryArray(string $sql, ...$args): array
    {
        return \Database::get()->queryArray($sql, $this->throwOnDbError(), ...$args);
    }

    private function throwOnDbError(): \Closure
    {
        return function ($message) {
            throw new \RuntimeException('database error: ' . $message);
        };
    }

    private function jsonData(Response $response, $data): Response
    {
        $response->getBody()->write(json_encode([
            'data' => $data,
            'meta' => [
                'version' => Version::API,
                'generated_at' => date('c')
            ]
        ]));

        return $response->withHeader('Content-Type', 'application/json');
    }

    private function jsonError(Response $response, int $status, array $error): Response
    {
        $response->getBody()->write(json_encode($error));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }
}
