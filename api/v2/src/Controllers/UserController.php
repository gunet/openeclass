<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\CourseLimit;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class UserController
{
    /** eclass_stud_reg: registration produces a request an admin approves. */
    private const REGISTRATION_BY_REQUEST = 1;

    /** eclass_stud_reg: registration produces a live account. */
    private const REGISTRATION_DIRECT = 2;

    /**
     * The auth-method names `user.password` holds in place of a hash when an
     * account authenticates externally. Mirrors $auth_ids in
     * modules/auth/auth.inc.php, minus 'eclass' which is the local method --
     * password_is_editable() (modules/auth/lostpass.php) is `!in_array()` over the
     * same list. Copied rather than read from the global, because the v2 bootstrap
     * loads neither file and $GLOBALS['auth_ids'] is simply absent here.
     */
    private const EXTERNAL_AUTH_METHODS = [
        'pop3', 'imap', 'ldap', 'db', 'shibboleth', 'cas', 'facebook', 'twitter',
        'google', 'live', 'yahoo', 'linkedin', 'lti_publish', 'oauth2', 'keycloak',
    ];

    /** POST /admin/users `status` => user.status. */
    private const ACCOUNT_STATUSES = [
        'student' => USER_STUDENT,
        'teacher' => USER_TEACHER,
    ];

    /** POST /admin/users `email_verified` => user.verified_mail. */
    private const EMAIL_VERIFICATION_STATES = [
        'verified' => EMAIL_VERIFIED,
        'unverified' => EMAIL_UNVERIFIED,
        'pending' => EMAIL_VERIFICATION_REQUIRED,
    ];

    /** PATCH /users/{id} fields that decide who can sign in as the account. */
    private const CREDENTIAL_FIELDS = ['username', 'password', 'email'];

    /** Fields PATCH /users/{id} accepts: request key => [column, type]. */
    private const PATCHABLE_FIELDS = [
        'username' => ['username', 'string'],
        'password' => ['password', 'string'],
        'first_name' => ['givenname', 'string'],
        'last_name' => ['surname', 'string'],
        'email' => ['email', 'string'],
        'student_id' => ['am', 'string'],
        'phone' => ['phone', 'string'],
        'description' => ['description', 'string'],
        'lang' => ['lang', 'string'],
        'email_public' => ['email_public', 'bool'],
        'phone_public' => ['phone_public', 'bool'],
        'departments' => [null, 'departments'],
    ];

    #[OA\Get(
        path: "/users",
        summary: "List users",
        description: "Retrieve a paginated list of users (Admin only)",
        operationId: "listUsers",
        tags: ["Users"],
        parameters: [
            new OA\Parameter(
                name: "page",
                in: "query",
                description: "Page number for pagination",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, default: 1)
            ),
            new OA\Parameter(
                name: "limit",
                in: "query",
                description: "Number of results per page",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, maximum: 100, default: 25)
            ),
            new OA\Parameter(
                name: "status",
                in: "query",
                description: "Filter by user status",
                required: false,
                schema: new OA\Schema(type: "string", enum: ["active", "inactive"])
            ),
            new OA\Parameter(
                name: "search",
                in: "query",
                description: "Search in name, username, or email",
                required: false,
                schema: new OA\Schema(type: "string")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Users retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/User")
                        ),
                        new OA\Property(property: "pagination", ref: "#/components/schemas/Pagination")
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: "Forbidden - admin access required",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["users:read"]]]
    )]
    public function list(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        
        // Only admins can list all users -- and service accounts, which reach
        // here only with users:read (RequireScopes).
        if ($user['role'] !== 'admin' && !ServiceAccounts::isServiceAccount($user)) {
            $error = ErrorResponse::forbidden('Admin access required');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }
        
        $queryParams = $request->getQueryParams();
        $page = max(1, (int)($queryParams['page'] ?? 1));
        $limit = min(100, max(1, (int)($queryParams['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        
        try {
            $conditions = ["1=1"];
            $params = [];
            
            // Filter by status
            if (isset($queryParams['status'])) {
                if ($queryParams['status'] === 'active') {
                    $conditions[] = "password != ''";
                } elseif ($queryParams['status'] === 'inactive') {
                    $conditions[] = "password = ''";
                }
            }
            
            // Search filter
            if (!empty($queryParams['search'])) {
                $search = '%' . $queryParams['search'] . '%';
                $conditions[] = "(givenname LIKE ?s OR surname LIKE ?s OR username LIKE ?s OR email LIKE ?s)";
                $params = array_merge($params, [$search, $search, $search, $search]);
            }

            // A service account limited to some courses lists the people enrolled in them
            if (ServiceAccounts::isServiceAccount($user)
                    && ($inScope = CourseLimit::userCondition($user, 'user.id')) !== null) {
                $conditions[] = $inScope[0];
                $params = array_merge($params, $inScope[1]);
            }
            
            $whereClause = implode(' AND ', $conditions);
            
            // Get total count
            $totalQuery = "SELECT COUNT(*) as count FROM user WHERE " . $whereClause;
            $total = \Database::get()->querySingle($totalQuery, ...$params)->count;
            
            // Get users
            $usersQuery = "SELECT id, username, givenname, surname, email, am, registered_at 
                          FROM user 
                          WHERE " . $whereClause . " 
                          ORDER BY surname, givenname 
                          LIMIT ?d OFFSET ?d";
            
            $params[] = $limit;
            $params[] = $offset;
            
            $userRecords = \Database::get()->queryArray($usersQuery, ...$params);
            
            // Format user data
            $users = [];
            if ($userRecords) {
                $users = array_map(function($user) {
                    return $this->formatUserData($user);
                }, $userRecords);
            }
            
            $responseData = [
                'data' => $users,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => ceil($total / $limit),
                    'total_results' => $total,
                    'per_page' => $limit
                ]
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve users');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    #[OA\Get(
        path: "/users/me",
        summary: "Get current user profile",
        description: "Retrieve the authenticated user's profile information",
        operationId: "getCurrentUser",
        tags: ["Users"],
        responses: [
            new OA\Response(
                response: 200,
                description: "User profile retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/User")
                    ]
                )
            )
        ],
        security: [["bearerAuth" => []]]
    )]
    public function me(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        // Service tokens have no associated user; return a clean 403 rather than
        // querying with a null id.
        if (($user['role'] ?? null) === 'service') {
            $error = ErrorResponse::forbidden('This endpoint requires a user token');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        try {
            $userRecord = \Database::get()->querySingle(
                "SELECT * FROM user WHERE id = ?d",
                $user['id']
            );
            
            if (!$userRecord) {
                $error = ErrorResponse::notFound('User', $user['id']);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            $userData = $this->formatDetailedUserData($userRecord);
            
            $responseData = [
                'data' => $userData
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve user profile');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    #[OA\Get(
        path: "/users/{id}",
        summary: "Get user profile",
        description: "Retrieve a specific user's profile information",
        operationId: "getUser",
        tags: ["Users"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "User ID",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "User profile retrieved successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/User")
                    ]
                )
            ),
            new OA\Response(
                response: 404,
                description: "User not found",
                content: new OA\JsonContent(ref: "#/components/schemas/Error")
            )
        ],
        security: [["bearerAuth" => ["users:read"]]]
    )]
    public function get(Request $request, Response $response, array $args): Response
    {
        $userId = (int)$args['id'];
        $currentUser = $request->getAttribute('user');
        
        // Users can only view their own profile unless they're admin
        if ($currentUser['role'] !== 'admin' && !ServiceAccounts::isServiceAccount($currentUser)
                && $currentUser['id'] !== $userId) {
            $error = ErrorResponse::forbidden('You can only view your own profile');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        // Outside a limited service account's courses, the user is not found
        if (ServiceAccounts::isServiceAccount($currentUser) && !CourseLimit::allowsUser($currentUser, $userId)) {
            $error = ErrorResponse::notFound('User', $userId);
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
        }

        try {
            $userRecord = \Database::get()->querySingle(
                "SELECT * FROM user WHERE id = ?d",
                $userId
            );
            
            if (!$userRecord) {
                $error = ErrorResponse::notFound('User', $userId);
                $response->getBody()->write(json_encode($error));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            $userData = $this->formatDetailedUserData($userRecord);
            
            $responseData = [
                'data' => $userData
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            $error = ErrorResponse::internalError('Failed to retrieve user');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Self-service registration.
     *
     * A port of modules/auth/newuser.php, with three rules tightened:
     *
     *   - The web form never checks `user_registration` or `eclass_stud_reg` on the
     *     server. newuser.php:55-58 reads both only to pick a page title, then
     *     branches on isset($_POST['account_request']), a field the client sends.
     *     A site set to "by request" therefore hands out live accounts to anyone
     *     who omits that field. Here the server reads the two settings itself and
     *     the client has no say.
     *   - `user.email` carries no unique index, and login falls back to
     *     `WHERE email = ?s` (auth.inc.php), picking an arbitrary row when it
     *     matches more than one. A duplicate address is refused with 409. This is
     *     stricter than the web form, which still allows duplicates.
     *   - min_password_len is enforced. acceptable_password() applies it, but
     *     newuser.php is one of the paths that never calls it.
     *
     * Deliberately not carried over, because each needs its own decision:
     * captcha, HybridAuth provider sign-up, custom profile fields, and the
     * welcome / verification / helpdesk mails. The mail gap is not silent -- see
     * the email_verification_required guard below.
     */
    #[OA\Post(
        path: "/users",
        summary: "Register a user",
        description: "Creates an account, or an account request, depending on how the platform "
            . "is configured. Public by design: this is the endpoint a prospective user calls, "
            . "so it carries no security requirement. Whether the submission becomes a live "
            . "account (201) or a pending request (202) is decided by the server from "
            . "`eclass_stud_reg`, never by the caller.",
        operationId: "createUser",
        tags: ["Users"],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["username", "first_name", "last_name"],
                properties: [
                    new OA\Property(property: "username", type: "string", maxLength: 190, example: "student123"),
                    new OA\Property(property: "password", type: "string", format: "password", description: "Required unless the platform registers by request. Must meet min_password_len."),
                    new OA\Property(property: "first_name", type: "string", example: "John"),
                    new OA\Property(property: "last_name", type: "string", example: "Doe"),
                    new OA\Property(property: "email", type: "string", format: "email", description: "Required when email_required is set.", example: "john.doe@university.edu"),
                    new OA\Property(property: "student_id", type: "string", description: "Required when am_required is set.", example: "2024001"),
                    new OA\Property(property: "phone", type: "string", example: "2101234567"),
                    new OA\Property(property: "lang", type: "string", example: "el"),
                    new OA\Property(property: "departments", type: "array", items: new OA\Items(type: "integer"), description: "Hierarchy node ids.", example: [4]),
                    new OA\Property(property: "comment", type: "string", description: "Only recorded when the platform registers by request.")
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Account created",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", ref: "#/components/schemas/User"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(
                response: 202,
                description: "Account request recorded, awaiting administrator approval",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", properties: [
                        new OA\Property(property: "request_id", type: "integer", example: 12),
                        new OA\Property(property: "state", type: "string", example: "pending")
                    ], type: "object"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 403, description: "Registration is disabled on this platform", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 409, description: "Username or email already in use", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 501, description: "Email verification is required but this endpoint cannot send mail", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Registration failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ]
    )]
    public function create(Request $request, Response $response): Response
    {
        // The server decides which path this takes, not the caller.
        if (!get_config('user_registration')) {
            return $this->jsonError($response, 403, ErrorResponse::forbidden('Registration is disabled on this platform'));
        }

        $mode = (int) get_config('eclass_stud_reg');
        if ($mode !== self::REGISTRATION_BY_REQUEST && $mode !== self::REGISTRATION_DIRECT) {
            return $this->jsonError($response, 403, ErrorResponse::forbidden('Registration through eClass is disabled on this platform'));
        }

        // MaintenanceMiddleware is attached only to operations that declare
        // `security` (see RouteLoader::register), and this one is deliberately
        // public -- so it would otherwise keep writing to `user` straight through a
        // migration. Public *reads* staying up during maintenance is the point of
        // that exemption; a public write is not.
        if (get_config('maintenance') == 1) {
            $payload = ['error' => [
                'code' => 'MAINTENANCE',
                'message' => 'The platform is under maintenance. Try again later.',
                'timestamp' => date('c'),
            ]];
            $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $response->withStatus(503)
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Retry-After', '3600');
        }

        $body = $request->getParsedBody();
        if (!is_array($body)) {
            $body = [];
        }

        $input = $this->collectRegistrationInput($body, $mode);
        $errors = $this->validateRegistrationInput($input, $mode);

        if ($errors) {
            return $this->jsonError($response, 422, ErrorResponse::validationError('Registration data is invalid', $errors));
        }

        // Creating an account nobody can verify would lock the user out silently,
        // so refuse instead. Sending the mail needs the language stack that the v2
        // bootstrap deliberately leaves out.
        if (get_config('email_verification_required') && $input['email'] !== '') {
            return $this->jsonError($response, 501, ErrorResponse::create(
                'NOT_IMPLEMENTED',
                'This platform requires email verification, which this endpoint cannot yet send. Register through the web form.'
            ));
        }

        try {
            $conflict = $this->registrationConflict($input);
            if ($conflict !== null) {
                return $this->jsonError($response, 409, ErrorResponse::conflict($conflict[0], $conflict[1]));
            }

            if ($mode === self::REGISTRATION_BY_REQUEST) {
                return $this->recordAccountRequest($response, $input);
            }

            // EMAIL_UNVERIFIED for the reason given in recordAccountRequest().
            return $this->createAccount($response, $input, [
                'status' => USER_STUDENT,
                'password' => password_hash($input['password'], PASSWORD_DEFAULT),
                'verified_mail' => EMAIL_UNVERIFIED,
                'expires_at' => date('Y-m-d H:i:s', time() + (int) get_config('account_duration')),
                'disable_course_registration' => 0,
                'force_password_change' => false,
            ]);
        } catch (\Throwable $e) {
            // Throwable, not Exception: a failed Database::query() returns null
            // rather than throwing, so the guards below surface as Error/
            // RuntimeException, and so do TypeErrors out of the legacy helpers.
            error_log('API v2 registration failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Registration failed'));
        }
    }

    /**
     * Administrative account creation.
     *
     * A port of modules/admin/newuseradmin.php. Like that page, it creates a live
     * account whatever `user_registration` and `eclass_stud_reg` say, and lets the
     * caller set what the page sets: status, authentication method, the email
     * verification state, expiry, course registration and a forced password change.
     *
     * Who may call it is the page's own gate, $require_usermanage_user. Every admin
     * privilege passes it (init.php sets is_usermanage_user for all four), and a
     * department manager is confined to the subtrees of its own departments, as
     * validateNode($depid, isDepartmentAdmin()) does there. The page runs that check
     * only for eclass-authenticated accounts; here it runs for every account.
     *
     * Kept from self-registration where newuseradmin.php is looser: a duplicate
     * email address is refused (login falls back to the address, see
     * registrationConflict()), and min_password_len is enforced.
     *
     * Not carried over: the welcome mail (it carries the plaintext password, and
     * needs the language stack the v2 bootstrap leaves out), approving a pending
     * user_request (`rid`), custom profile fields, and promoting an existing user
     * to teacher (`type=prof`).
     */
    #[OA\Post(
        path: "/admin/users",
        summary: "Create a user as an administrator",
        description: "Creates a live account the way an administrator does from the admin "
            . "pages, regardless of whether self-registration is enabled. Any administrator "
            . "may call it; a department manager may only place the account in departments "
            . "under its own; a service account is not limited to any department. No welcome "
            . "email is sent.",
        operationId: "adminCreateUser",
        tags: ["Users"],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["username", "first_name", "last_name", "departments"],
                properties: [
                    new OA\Property(property: "username", type: "string", maxLength: 190, example: "student123"),
                    new OA\Property(property: "first_name", type: "string", maxLength: 255, example: "John"),
                    new OA\Property(property: "last_name", type: "string", maxLength: 255, example: "Doe"),
                    new OA\Property(property: "email", type: "string", format: "email", maxLength: 255, description: "Required when email_required is set."),
                    new OA\Property(property: "student_id", type: "string", maxLength: 100, description: "Required for students when am_required is set."),
                    new OA\Property(property: "phone", type: "string", maxLength: 20),
                    new OA\Property(property: "lang", type: "string", example: "el", description: "Defaults to the platform's default language."),
                    new OA\Property(property: "departments", type: "array", items: new OA\Items(type: "integer"), description: "Hierarchy node ids, at least one.", example: [4]),
                    new OA\Property(property: "status", type: "string", enum: ["student", "teacher"], default: "student"),
                    new OA\Property(property: "auth_method", type: "string", default: "eclass", description: "\"eclass\", or an external method enabled on the platform (ldap, cas, shibboleth, ...).", example: "eclass"),
                    new OA\Property(property: "password", type: "string", format: "password", description: "Required for, and only accepted with, auth_method eclass. Must meet min_password_len."),
                    new OA\Property(property: "email_verified", type: "string", enum: ["verified", "unverified", "pending"], default: "unverified", description: "\"pending\" blocks login until the address is verified."),
                    new OA\Property(property: "expires_at", type: "string", format: "date-time", description: "ISO 8601 with an offset; fractional seconds allowed. Defaults to one year from now, as the admin page does.", example: "2027-10-10T00:00:00+03:00"),
                    new OA\Property(property: "course_registration_enabled", type: "boolean", default: true),
                    new OA\Property(property: "force_password_change", type: "boolean", default: false, description: "Only with auth_method eclass.")
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Account created",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", ref: "#/components/schemas/User"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 401, description: "Missing or invalid token", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 403, description: "Not an administrator", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 409, description: "Username or email already in use", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed, or a department outside the caller's scope", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Account creation failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["users:create"]]]
    )]
    public function adminCreate(Request $request, Response $response): Response
    {
        $currentUser = $request->getAttribute('user');

        if (ServiceAccounts::isServiceAccount($currentUser)) {
            // Only with users:create (RequireScopes), and with no department
            // restriction. A service account limited to some courses never gets
            // here: users:create is one of ServiceAccounts::PLATFORM_SCOPES.
            $scopedTo = null;
        } else {
            $callerId = (int) ($currentUser['id'] ?? 0);

            // role 'admin' is any row in `admin`, whatever its privilege; the
            // chatbot's service tokens carry no user id and never pass.
            if (($currentUser['role'] ?? null) !== 'admin' || $callerId <= 0) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Administrator access required'));
            }

            $privilege = (int) get_admin_rights($callerId);
            if (!in_array($privilege, [ADMIN_USER, POWER_USER, USERMANAGE_USER, DEPARTMENTMANAGE_USER], true)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Administrator access required'));
            }
            $scopedTo = $privilege === DEPARTMENTMANAGE_USER ? $callerId : null;
        }

        $body = $request->getParsedBody();
        if (!is_array($body)) {
            $body = [];
        }

        $input = $this->collectAdminAccountInput($body);
        $errors = $this->validateAdminAccountInput($input, $scopedTo);

        if ($errors) {
            return $this->jsonError($response, 422, ErrorResponse::validationError('Account data is invalid', $errors));
        }

        try {
            $conflict = $this->registrationConflict($input);
            if ($conflict !== null) {
                return $this->jsonError($response, 409, ErrorResponse::conflict($conflict[0], $conflict[1]));
            }

            return $this->createAccount($response, $input, [
                'status' => self::ACCOUNT_STATUSES[$input['status']],
                // An externally authenticated account stores its method's name in
                // place of a hash, as newuseradmin.php does with $auth_ids.
                'password' => $input['auth_method'] === 'eclass'
                    ? password_hash($input['password'], PASSWORD_DEFAULT)
                    : $input['auth_method'],
                'verified_mail' => self::EMAIL_VERIFICATION_STATES[$input['email_verified']],
                'expires_at' => $input['expires_at'],
                'disable_course_registration' => $input['course_registration_enabled'] ? 0 : 1,
                'force_password_change' => $input['force_password_change'],
            ]);
        } catch (\Throwable $e) {
            error_log('API v2 admin account creation failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Account creation failed'));
        }
    }

    /**
     * The registration fields plus the ones only an administrator sets. Values
     * that fail to parse are kept as they came, for validateAdminAccountInput() to
     * report; expires_at is null when it does not parse.
     */
    private function collectAdminAccountInput(array $body): array
    {
        $input = $this->collectRegistrationInput($body, self::REGISTRATION_DIRECT);

        $input['status'] = $body['status'] ?? 'student';
        $input['auth_method'] = $body['auth_method'] ?? 'eclass';
        $input['email_verified'] = $body['email_verified'] ?? 'unverified';
        $input['course_registration_enabled'] = $body['course_registration_enabled'] ?? true;
        $input['force_password_change'] = $body['force_password_change'] ?? false;

        // newuseradmin.php defaults to a year from now, not account_duration.
        $input['expires_at'] = date('Y-m-d H:i:s', strtotime('now + 1 year'));
        if (array_key_exists('expires_at', $body)) {
            $input['expires_at'] = is_string($body['expires_at'])
                ? $this->parseDateTime($body['expires_at'])
                : null;
        }

        return $input;
    }

    /**
     * An ISO 8601 date-time with an offset ("Z" included, fractional seconds
     * optional), as a 'Y-m-d H:i:s' in PHP's zone -- the DB session runs in that
     * zone (database.php sets time_zone from date('P')).
     *
     * @return string|null null when the value does not parse, or names a date that
     *                     does not exist (createFromFormat would roll 02-31 over
     *                     into March and report it only as a warning)
     */
    private function parseDateTime(string $value): ?string
    {
        foreach (['!Y-m-d\TH:i:sP', '!Y-m-d\TH:i:s.uP'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat($format, $value);
            // false when clean on PHP 8.2+, an array of zero counts before that.
            $problems = \DateTimeImmutable::getLastErrors();

            if ($parsed && !($problems && ($problems['warning_count'] || $problems['error_count']))) {
                return $parsed->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * @param int|null $scopedTo the department manager's user id, null when unscoped
     * @return array<string,list<string>> field => messages, empty when valid
     */
    private function validateAdminAccountInput(array $input, ?int $scopedTo): array
    {
        $errors = $this->accountFieldErrors($input, 100);

        if (!is_string($input['status']) || !isset(self::ACCOUNT_STATUSES[$input['status']])) {
            $errors['status'][] = 'Must be one of: ' . implode(', ', array_keys(self::ACCOUNT_STATUSES));
        } elseif ($input['status'] === 'student' && get_config('am_required') && $input['am'] === '') {
            // newuseradmin.php asks for a student id from students only.
            $errors['student_id'][] = 'A student id is required';
        }

        if (!is_string($input['email_verified']) || !isset(self::EMAIL_VERIFICATION_STATES[$input['email_verified']])) {
            $errors['email_verified'][] = 'Must be one of: ' . implode(', ', array_keys(self::EMAIL_VERIFICATION_STATES));
        }

        if ($input['expires_at'] === null) {
            $errors['expires_at'][] = 'Must be an ISO 8601 date-time with an offset, e.g. 2027-10-10T00:00:00+03:00 or 2027-10-10T00:00:00.000Z';
        }

        foreach (['course_registration_enabled', 'force_password_change'] as $flag) {
            if (!is_bool($input[$flag])) {
                $errors[$flag][] = 'Must be a boolean';
            }
        }

        if (!is_string($input['auth_method']) || !in_array($input['auth_method'], $this->activeAuthMethods(), true)) {
            $errors['auth_method'][] = 'Not an authentication method enabled on this platform';
        } elseif ($input['auth_method'] === 'eclass') {
            $errors = array_merge_recursive($errors, $this->passwordErrors($input['password']));
        } else {
            // The admin form disables both fields for external methods.
            if ($input['password'] !== '') {
                $errors['password'][] = 'Only accepted with auth_method eclass';
            }
            if ($input['force_password_change'] === true) {
                $errors['force_password_change'][] = 'Only accepted with auth_method eclass';
            }
        }

        if (!$input['departments']) {
            $errors['departments'][] = 'At least one department is required';
        }

        foreach ($input['departments'] as $department) {
            // Any node will do -- the allow_user restriction is for self-service
            // pickers, and the admin page offers the whole tree.
            if (!\Database::get()->querySingle('SELECT id FROM hierarchy WHERE id = ?d', $department)) {
                $errors['departments'][] = sprintf('Department %d does not exist', $department);
                continue;
            }

            // validateNode()'s subtree test, on the nested set directly: the node
            // must lie within one of the departments the manager is assigned.
            if ($scopedTo !== null) {
                $inScope = \Database::get()->querySingle(
                    'SELECT node.id FROM hierarchy node
                        JOIN hierarchy root ON node.lft BETWEEN root.lft AND root.rgt
                        JOIN admin ON admin.department_id = root.id
                        WHERE node.id = ?d AND admin.user_id = ?d AND admin.privilege = ?d
                        LIMIT 1',
                    $department, $scopedTo, DEPARTMENTMANAGE_USER
                );
                if (!$inScope) {
                    $errors['departments'][] = sprintf('Department %d is outside the departments you manage', $department);
                }
            }
        }

        return $errors;
    }

    /**
     * get_auth_active_methods() (modules/auth/auth.inc.php), by name rather than
     * id. The v2 bootstrap does not load that file.
     *
     * @return list<string>
     */
    private function activeAuthMethods(): array
    {
        // Ids follow $auth_ids: 1 is eclass, then EXTERNAL_AUTH_METHODS in order.
        $names = array_merge(['eclass'], self::EXTERNAL_AUTH_METHODS);

        $active = [];
        $rows = \Database::get()->queryArray(
            "SELECT auth_id FROM auth WHERE auth_default <> 0 AND (auth_settings <> '' OR auth_id = 1)"
        );
        foreach ($rows ?: [] as $row) {
            $name = $names[(int) $row->auth_id - 1] ?? null;
            if ($name !== null) {
                $active[] = $name;
            }
        }

        return $active;
    }

    /**
     * Pull the registration fields out of the request body, normalised the way
     * newuser.php normalises them.
     */
    private function collectRegistrationInput(array $body, int $mode): array
    {
        $string = static function ($value): string {
            return is_scalar($value) ? trim((string) $value) : '';
        };

        $departments = [];
        if (isset($body['departments']) && is_array($body['departments'])) {
            foreach ($body['departments'] as $department) {
                if (is_numeric($department) && (int) $department > 0) {
                    $departments[] = (int) $department;
                }
            }
        }

        return [
            'username' => canonicalize_whitespace($string($body['username'] ?? '')),
            'password' => is_string($body['password'] ?? null) ? $body['password'] : '',
            'givenname' => $string($body['first_name'] ?? ''),
            'surname' => $string($body['last_name'] ?? ''),
            'email' => mb_strtolower($string($body['email'] ?? '')),
            'am' => $string($body['student_id'] ?? ''),
            'phone' => $string($body['phone'] ?? ''),
            'lang' => $string($body['lang'] ?? '') ?: (get_config('default_language') ?: 'el'),
            'departments' => array_values(array_unique($departments)),
            'comment' => $mode === self::REGISTRATION_BY_REQUEST ? $string($body['comment'] ?? '') : '',
        ];
    }

    /**
     * @return array<string,list<string>> field => messages, empty when valid
     */
    private function validateRegistrationInput(array $input, int $mode): array
    {
        // user.am is VARCHAR(100), user_request.am only VARCHAR(20).
        $errors = $this->accountFieldErrors($input, $mode === self::REGISTRATION_BY_REQUEST ? 20 : 100);

        if (get_config('am_required') && $input['am'] === '') {
            $errors['student_id'][] = 'A student id is required';
        }

        // newuser.php collects no password in request mode, and the approving
        // administrator sets one, so only a direct registration needs it.
        if ($mode === self::REGISTRATION_DIRECT) {
            $errors = array_merge_recursive($errors, $this->passwordErrors($input['password']));
        }

        // user_request.faculty_id holds one node, so a request cannot carry the
        // several that a direct registration can.
        if ($mode === self::REGISTRATION_BY_REQUEST && count($input['departments']) > 1) {
            $errors['departments'][] = 'An account request records a single department';
        }

        foreach ($input['departments'] as $department) {
            // buildUserNodePickerIndirect() offers only `allow_user` nodes
            // (hierarchy.class.php), so accepting any id here would let an
            // unauthenticated caller attach itself to a node the UI never offers --
            // and user_hook() then autoenrolls it into that node's courses.
            $exists = \Database::get()->querySingle(
                'SELECT id FROM hierarchy WHERE id = ?d AND allow_user = 1',
                $department
            );
            if (!$exists) {
                $errors['departments'][] = sprintf('Department %d does not exist or does not accept users', $department);
            }
        }

        return $errors;
    }

    /**
     * The checks both account-creating endpoints share: required names, the
     * username, email_required, email syntax, column lengths and the language.
     *
     * @return array<string,list<string>> field => messages, empty when valid
     */
    private function accountFieldErrors(array $input, int $amMax): array
    {
        $errors = [];

        if ($input['username'] === '') {
            $errors['username'][] = 'A username is required';
        } elseif (mb_strlen($input['username']) > 190) {
            $errors['username'][] = 'Username must be at most 190 characters';
        }

        if ($input['givenname'] === '') {
            $errors['first_name'][] = 'A first name is required';
        }

        if ($input['surname'] === '') {
            $errors['last_name'][] = 'A last name is required';
        }

        if (get_config('email_required') && $input['email'] === '') {
            $errors['email'][] = 'An email address is required';
        }

        if ($input['email'] !== '' && !valid_email($input['email'])) {
            $errors['email'][] = 'Email address is not valid';
        }

        // Without these, an over-long value becomes a "Data too long" insert
        // failure under strict mode instead of a 422.
        $limits = [
            'givenname' => ['first_name', 255],
            'surname' => ['last_name', 255],
            'email' => ['email', 255],
            'phone' => ['phone', 20],
            'am' => ['student_id', $amMax],
        ];
        foreach ($limits as $field => [$label, $max]) {
            if (mb_strlen($input[$field]) > $max) {
                $errors[$label][] = sprintf('Must be at most %d characters', $max);
            }
        }

        if (!isset($GLOBALS['language_codes'][$input['lang']]) || !is_dir('lang/' . $input['lang'])) {
            $errors['lang'][] = 'Unknown language code';
        }

        return $errors;
    }

    /**
     * @return array<string,list<string>> ['password' => messages], empty when valid
     */
    private function passwordErrors(string $password): array
    {
        $minimum = (int) get_config('min_password_len');

        if ($password === '') {
            return ['password' => ['A password is required']];
        }

        if ($minimum > 0 && mb_strlen($password, 'UTF-8') < $minimum) {
            return ['password' => [sprintf('Password must be at least %d characters', $minimum)]];
        }

        return [];
    }

    /**
     * @return array{0:string,1:array<string,string>}|null [message, details] on conflict
     */
    private function registrationConflict(array $input): ?array
    {
        // Mirrors user_app_exists() / the login lookup: the username column is
        // utf8mb4_bin, so a case-insensitive site has to say so explicitly.
        $collation = get_config('case_insensitive_usernames')
            ? 'COLLATE utf8mb4_general_ci'
            : 'COLLATE utf8mb4_bin';

        $taken = \Database::get()->querySingle(
            "SELECT id FROM user WHERE username $collation = ?s",
            $input['username']
        );
        if ($taken) {
            return ['That username is already taken', ['field' => 'username']];
        }

        $pending = \Database::get()->querySingle(
            "SELECT id FROM user_request WHERE state = 1 AND username $collation = ?s",
            $input['username']
        );
        if ($pending) {
            return ['That username is already reserved by a pending request', ['field' => 'username']];
        }

        // email has no unique index, and auth.inc.php logs in by email when the
        // username misses, taking whichever row comes back first.
        if ($input['email'] !== '') {
            $duplicate = \Database::get()->querySingle(
                'SELECT id FROM user WHERE email = ?s',
                $input['email']
            );
            if ($duplicate) {
                return ['That email address is already registered', ['field' => 'email']];
            }
        }

        return null;
    }

    /**
     * eclass_stud_reg = 1: record a request for an administrator to approve.
     * The password column stays empty, exactly as the three web paths leave it.
     */
    private function recordAccountRequest(Response $response, array $input): Response
    {
        // create() has already refused the only case that would need
        // EMAIL_VERIFICATION_REQUIRED -- verification on with an address supplied.
        // What reaches here is either a platform that does not verify, or a
        // registration carrying no address at all; newuser.php stores
        // EMAIL_UNVERIFIED for both, which means a verification-required platform
        // still admits address-less accounts. That is its rule, not a new one.
        $verifiedMail = EMAIL_UNVERIFIED;

        $result = \Database::get()->query(
            "INSERT INTO user_request SET
                givenname = ?s, surname = ?s, username = ?s, email = ?s,
                faculty_id = ?d, phone = ?s, am = ?s, state = 1,
                status = " . USER_STUDENT . ", verified_mail = ?d,
                date_open = " . \DBHelper::timeAfter() . ",
                comment = ?s, lang = ?s, request_ip = ?s",
            $input['givenname'], $input['surname'], $input['username'], $input['email'],
            $input['departments'][0] ?? 0, $input['phone'], $input['am'], $verifiedMail,
            $input['comment'], $input['lang'], \Log::get_client_ip()
        );

        if (!$result) {
            throw new \RuntimeException('user_request insert failed');
        }

        $payload = [
            'data' => [
                'request_id' => (int) $result->lastInsertID,
                'state' => 'pending',
            ],
            'meta' => [
                'version' => Version::API,
                'generated_at' => date('c'),
            ],
        ];

        $response->getBody()->write(json_encode($payload));

        return $response->withStatus(202)->withHeader('Content-Type', 'application/json');
    }

    /**
     * Create a live account: eclass_stud_reg = 2 self-registration, and
     * POST /admin/users. The follow-up writes are the ones newuser.php and
     * newuseradmin.php perform; user_hook() in particular is what applies the
     * autoenroll rules, and skipping it fails silently.
     *
     * $account carries what the two callers decide differently:
     *   status, password (a hash, or an external auth-method name),
     *   verified_mail, expires_at ('Y-m-d H:i:s'), disable_course_registration,
     *   force_password_change.
     */
    private function createAccount(Response $response, array $input, array $account): Response
    {
        $userId = null;

        $committed = \Database::get()->transaction(function () use ($input, $account, &$userId) {
            $result = \Database::get()->query(
                "INSERT INTO user (surname, givenname, username, password, email,
                        status, am, phone, registered_at, expires_at,
                        lang, verified_mail, whitelist, description, disable_course_registration)
                    VALUES (?s, ?s, ?s, ?s, ?s, ?d, ?s, ?s, " . \DBHelper::timeAfter() . ",
                        ?t, ?s, ?d, '', '', ?d)",
                $input['surname'], $input['givenname'], $input['username'], $account['password'], $input['email'],
                $account['status'], $input['am'], $input['phone'], $account['expires_at'], $input['lang'],
                $account['verified_mail'], $account['disable_course_registration']
            );

            if (!$result) {
                // Database::query() reports failure by returning null
                // (database.php errorFound), so without this the UNIQUE clash from
                // two concurrent registrations that both cleared
                // registrationConflict() would fatal on ->lastInsertID.
                throw new \RuntimeException('user insert failed');
            }

            $userId = (int) $result->lastInsertID;

            if ($account['force_password_change']) {
                set_user_option($userId, 'force_password_change', '1');
            }

            \Database::get()->query('INSERT IGNORE INTO personal_calendar_settings(user_id) VALUES (?d)', $userId);

            if ($input['departments']) {
                // The v2 bootstrap loads no page-level classes, so pull this one in
                // where it is used, as CourseController and SystemController do.
                require_once 'include/lib/user.class.php';
                (new \User())->refresh($userId, $input['departments']);
            }

            // Applies the autoenroll rules. Skipped, it fails silently: the user
            // is simply never enrolled in anything.
            user_hook($userId);

            return \Database::TRANSACTION_SUCCESS;
        });

        if (!$committed || !$userId) {
            return $this->jsonError($response, 500, ErrorResponse::internalError('Account creation failed'));
        }

        $created = \Database::get()->querySingle('SELECT * FROM user WHERE id = ?d', $userId);

        if (!$created) {
            // Reading properties off null is only a warning in PHP 8, so without
            // this the caller would get 201 and a body of nulls.
            error_log('API v2 account creation: user ' . $userId . ' vanished after insert');

            return $this->jsonError($response, 500, ErrorResponse::internalError('Account creation failed'));
        }

        $payload = [
            'data' => $this->formatUserData($created),
            'meta' => [
                'version' => Version::API,
                'generated_at' => date('c'),
            ],
        ];

        $response->getBody()->write(json_encode($payload));

        return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
    }

    /**
     * The write/withStatus/withHeader trio the other methods repeat inline. Only
     * the new registration code uses it; the existing methods are left as they are.
     */
    private function jsonError(Response $response, int $status, array $error): Response
    {
        $response->getBody()->write(json_encode($error));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }

    /**
     * Partial update of a user.
     *
     * PATCH rather than PUT: the caller sends only what changes. There is no
     * replace-semantics counterpart, so an absent field is never "clear this".
     *
     * Merge-patch with one deliberate departure from RFC 7386: an explicit `null`
     * is rejected rather than read as "delete this field". Clients routinely
     * serialise "unset" as null, and on a user record that would silently wipe an
     * address or a student id. Clearing a field is spelled `""`.
     *
     * The field locks are the ones main/profile/profile.php applies -- external
     * authentication, block_username_change, disable_name_surname_change,
     * disable_am_change, disable_email_change, restrict_owndep. profile.php
     * enforces them by quietly overwriting the submitted value with the stored one
     * (profile.php:185-200); here a locked field in the body is a 422 instead, so a
     * client is told its change was refused rather than believing it took.
     *
     * Not handled, each needing its own decision: status/role changes (a privilege
     * operation, not a profile edit), the profile picture, custom profile fields,
     * and existing tokens are not revoked when the password changes.
     */
    #[OA\Patch(
        path: "/users/{id}",
        summary: "Update a user",
        description: "Partial update -- send only the fields that change. Omitted fields are "
            . "left untouched; an explicit null is rejected, and \"\" clears a field. Callers "
            . "may patch themselves; administrators may patch anyone. Fields the platform has "
            . "locked (external authentication, or one of the disable_*_change settings) are "
            . "refused with 422 rather than silently ignored.",
        operationId: "updateUser",
        tags: ["Users"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "User ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 789)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "username", type: "string", maxLength: 190),
                    new OA\Property(property: "password", type: "string", format: "password"),
                    new OA\Property(property: "first_name", type: "string", maxLength: 255),
                    new OA\Property(property: "last_name", type: "string", maxLength: 255),
                    new OA\Property(property: "email", type: "string", format: "email", maxLength: 255),
                    new OA\Property(property: "student_id", type: "string", maxLength: 100),
                    new OA\Property(property: "phone", type: "string", maxLength: 20),
                    new OA\Property(property: "description", type: "string"),
                    new OA\Property(property: "lang", type: "string", example: "el"),
                    new OA\Property(property: "email_public", type: "boolean"),
                    new OA\Property(property: "phone_public", type: "boolean"),
                    new OA\Property(property: "departments", type: "array", items: new OA\Items(type: "integer"))
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Updated user",
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: "data", ref: "#/components/schemas/User"),
                    new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                ])
            ),
            new OA\Response(response: 403, description: "Not your profile and you are not an administrator, or a service account tried to change an administrator's username, password or email", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "User not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 409, description: "Username or email already in use", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed, or a locked field was supplied", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 501, description: "Email verification is required but this endpoint cannot send mail", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Update failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["users:update"]]]
    )]
    public function update(Request $request, Response $response, array $args): Response
    {
        $userId = (int) $args['id'];
        $currentUser = $request->getAttribute('user');
        // A service account reaches here only with users:update (RequireScopes).
        $isAdmin = ($currentUser['role'] ?? null) === 'admin' || ServiceAccounts::isServiceAccount($currentUser);

        if (!$isAdmin && (int) ($currentUser['id'] ?? 0) !== $userId) {
            return $this->jsonError($response, 403, ErrorResponse::forbidden('You can only update your own profile'));
        }

        // Outside a limited service account's courses, the user is not found
        if (ServiceAccounts::isServiceAccount($currentUser) && !CourseLimit::allowsUser($currentUser, $userId)) {
            return $this->jsonError($response, 404, ErrorResponse::notFound('User', $userId));
        }

        try {
            $target = \Database::get()->querySingle('SELECT * FROM user WHERE id = ?d', $userId);

            if (!$target) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('User', $userId));
            }

            $body = $request->getParsedBody();
            if (!is_array($body) || $body === []) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Supply at least one field to update',
                    ['fields' => array_keys(self::PATCHABLE_FIELDS)]
                ));
            }

            $unknown = array_diff(array_keys($body), array_keys(self::PATCHABLE_FIELDS));
            if ($unknown) {
                // A typo that silently changes nothing is worse than a refusal.
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Unknown field(s) in request body',
                    ['unknown' => array_values($unknown), 'accepted' => array_keys(self::PATCHABLE_FIELDS)]
                ));
            }

            // The sign-in fields of an administrator are out of a service account's
            // reach: resetting one of them (or the email a reset goes to) would turn
            // users:update into a way of signing in as that administrator.
            if (ServiceAccounts::isServiceAccount($currentUser)
                && array_intersect(array_keys($body), self::CREDENTIAL_FIELDS)
                && get_admin_rights($userId) >= 0
            ) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden(
                    'A service account cannot change the username, password or email of an administrator'
                ));
            }

            // Nor those of anyone, for an account limited to some courses: signing
            // in as a teacher of one of its courses would reach the teacher's other
            // courses too.
            if (CourseLimit::isLimited($currentUser)
                && array_intersect(array_keys($body), self::CREDENTIAL_FIELDS)
            ) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden(
                    'A service account limited to some courses cannot change a username, password or email'
                ));
            }

            $locked = $this->lockedUserFields($target);
            $refused = array_intersect(array_keys($body), array_keys($locked));
            if ($refused) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'One or more fields cannot be changed on this account',
                    array_intersect_key($locked, array_flip($refused))
                ));
            }

            [$changes, $errors] = $this->collectUserPatch($body, $target);

            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Update data is invalid', $errors));
            }

            $conflict = $this->userPatchConflict($changes, $userId);
            if ($conflict !== null) {
                return $this->jsonError($response, 409, ErrorResponse::conflict($conflict[0], $conflict[1]));
            }

            // Same reasoning as registration: a new address on a platform that
            // verifies would need a mail this endpoint cannot send, leaving the
            // account pointing at an unconfirmed address.
            if (array_key_exists('email', $changes)
                && $changes['email'] !== $target->email
                && get_config('email_verification_required')
            ) {
                return $this->jsonError($response, 501, ErrorResponse::create(
                    'NOT_IMPLEMENTED',
                    'This platform verifies email addresses, and this endpoint cannot yet send the verification mail. Change the address through the web profile.'
                ));
            }

            return $this->applyUserPatch($response, $userId, $changes);
        } catch (\Throwable $e) {
            error_log('API v2 user update failed: ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to update user'));
        }
    }

    /**
     * Which fields this account may not change, and why.
     *
     * Mirrors main/profile/profile.php:55-89. The two *_prevent_autoset_change
     * settings also consult $_SESSION['auth_user_info'], which a token-authenticated
     * request does not have, so only their config half applies here.
     *
     * @return array<string,string> field => reason
     */
    private function lockedUserFields(object $target): array
    {
        $locked = [];

        $externalAuth = in_array($target->password, self::EXTERNAL_AUTH_METHODS, true);

        if ($externalAuth) {
            $locked['username'] = 'Account uses external authentication';
            $locked['password'] = 'Account uses external authentication';
        } elseif (get_config('block_username_change')) {
            $locked['username'] = 'Username changes are disabled on this platform';
        }

        if (in_array($target->password, ['shibboleth', 'cas', 'ldap'], true) || get_config('disable_name_surname_change')) {
            $locked['first_name'] = 'Name changes are disabled on this platform';
            $locked['last_name'] = 'Name changes are disabled on this platform';
        }

        if (get_config('disable_am_change')) {
            $locked['student_id'] = 'Student id changes are disabled on this platform';
        }

        if (get_config('disable_email_change')) {
            $locked['email'] = 'Email changes are disabled on this platform';
        }

        if (get_config('restrict_owndep')) {
            $locked['departments'] = 'Department changes are disabled on this platform';
        }

        return $locked;
    }

    /**
     * Normalise and validate the submitted fields.
     *
     * @return array{0:array<string,mixed>,1:array<string,list<string>>} [changes, errors]
     */
    private function collectUserPatch(array $body, object $target): array
    {
        $changes = [];
        $errors = [];

        foreach ($body as $field => $value) {
            if ($value === null) {
                // Documented departure from RFC 7386 merge-patch.
                $errors[$field][] = 'null is not accepted; use "" to clear a field';
                continue;
            }

            [$column, $type] = self::PATCHABLE_FIELDS[$field];

            if ($type === 'departments') {
                if (!is_array($value)) {
                    $errors[$field][] = 'Must be an array of department ids';
                    continue;
                }
                $ids = [];
                foreach ($value as $department) {
                    if (!is_numeric($department) || (int) $department <= 0) {
                        $errors[$field][] = 'Department ids must be positive integers';
                        continue 2;
                    }
                    $ids[] = (int) $department;
                }
                $changes[$field] = array_values(array_unique($ids));
                continue;
            }

            if ($type === 'bool') {
                if (!is_bool($value)) {
                    $errors[$field][] = 'Must be true or false';
                    continue;
                }
                $changes[$field] = $value ? 1 : 0;
                continue;
            }

            if (!is_scalar($value)) {
                $errors[$field][] = 'Must be a string';
                continue;
            }

            $changes[$field] = $field === 'password' ? (string) $value : trim((string) $value);
        }

        if ($errors) {
            return [$changes, $errors];
        }

        $errors = $this->validateUserPatch($changes, $target);

        return [$changes, $errors];
    }

    /**
     * @param array<string,mixed> $changes
     * @return array<string,list<string>>
     */
    private function validateUserPatch(array $changes, object $target): array
    {
        $errors = [];
        $limits = ['first_name' => 255, 'last_name' => 255, 'email' => 255, 'phone' => 20, 'student_id' => 100, 'username' => 190];

        foreach ($limits as $field => $max) {
            if (isset($changes[$field]) && mb_strlen((string) $changes[$field]) > $max) {
                $errors[$field][] = sprintf('Must be at most %d characters', $max);
            }
        }

        if (isset($changes['username'])) {
            $changes['username'] = canonicalize_whitespace($changes['username']);
            if ($changes['username'] === '') {
                $errors['username'][] = 'Username cannot be empty';
            }
        }

        foreach (['first_name', 'last_name'] as $field) {
            if (isset($changes[$field]) && $changes[$field] === '') {
                $errors[$field][] = 'Cannot be empty';
            }
        }

        if (isset($changes['email']) && $changes['email'] !== '' && !valid_email($changes['email'])) {
            $errors['email'][] = 'Email address is not valid';
        }

        if (isset($changes['email']) && $changes['email'] === '' && get_config('email_required')) {
            $errors['email'][] = 'An email address is required on this platform';
        }

        if (isset($changes['student_id']) && $changes['student_id'] === '' && get_config('am_required')) {
            $errors['student_id'][] = 'A student id is required on this platform';
        }

        if (isset($changes['password'])) {
            $minimum = (int) get_config('min_password_len');
            if ($changes['password'] === '') {
                $errors['password'][] = 'A password is required';
            } elseif ($minimum > 0 && mb_strlen($changes['password'], 'UTF-8') < $minimum) {
                $errors['password'][] = sprintf('Password must be at least %d characters', $minimum);
            }
        }

        if (isset($changes['lang'])
            && (!isset($GLOBALS['language_codes'][$changes['lang']]) || !is_dir('lang/' . $changes['lang']))
        ) {
            $errors['lang'][] = 'Unknown language code';
        }

        foreach ($changes['departments'] ?? [] as $department) {
            $exists = \Database::get()->querySingle(
                'SELECT id FROM hierarchy WHERE id = ?d AND allow_user = 1',
                $department
            );
            if (!$exists) {
                $errors['departments'][] = sprintf('Department %d does not exist or does not accept users', $department);
            }
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $changes
     * @return array{0:string,1:array<string,string>}|null
     */
    private function userPatchConflict(array $changes, int $userId): ?array
    {
        if (isset($changes['username'])) {
            $collation = get_config('case_insensitive_usernames')
                ? 'COLLATE utf8mb4_general_ci'
                : 'COLLATE utf8mb4_bin';

            $taken = \Database::get()->querySingle(
                "SELECT id FROM user WHERE username $collation = ?s AND id <> ?d",
                $changes['username'], $userId
            );
            if ($taken) {
                return ['That username is already taken', ['field' => 'username']];
            }
        }

        // Kept in step with registration: without it the uniqueness rule enforced on
        // create would be one PATCH away from being bypassed.
        if (isset($changes['email']) && $changes['email'] !== '') {
            $duplicate = \Database::get()->querySingle(
                'SELECT id FROM user WHERE email = ?s AND id <> ?d',
                $changes['email'], $userId
            );
            if ($duplicate) {
                return ['That email address is already registered', ['field' => 'email']];
            }
        }

        return null;
    }

    /**
     * Write only the columns that were supplied.
     *
     * user_hook() is deliberately not called on a department change: profile.php
     * does not call it either, and doing so here would silently autoenroll the user
     * into that department's courses as a side effect of a profile edit.
     *
     * @param array<string,mixed> $changes
     */
    private function applyUserPatch(Response $response, int $userId, array $changes): Response
    {
        $assignments = [];
        $params = [];

        foreach ($changes as $field => $value) {
            if ($field === 'departments') {
                continue;
            }

            [$column, $type] = self::PATCHABLE_FIELDS[$field];

            if ($field === 'password') {
                $assignments[] = "$column = ?s";
                $params[] = password_hash($value, PASSWORD_DEFAULT);
                continue;
            }

            $assignments[] = $type === 'bool' ? "$column = ?d" : "$column = ?s";
            $params[] = $value;
        }

        $committed = \Database::get()->transaction(function () use ($assignments, $params, $changes, $userId) {
            if ($assignments) {
                $params[] = $userId;
                $result = \Database::get()->query(
                    'UPDATE user SET ' . implode(', ', $assignments) . ' WHERE id = ?d',
                    ...$params
                );

                if ($result === null) {
                    throw new \RuntimeException('user update failed');
                }
            }

            if (isset($changes['departments'])) {
                require_once 'include/lib/user.class.php';
                (new \User())->refresh($userId, $changes['departments']);
            }

            return \Database::TRANSACTION_SUCCESS;
        });

        if (!$committed) {
            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to update user'));
        }

        $updated = \Database::get()->querySingle('SELECT * FROM user WHERE id = ?d', $userId);

        if (!$updated) {
            error_log('API v2 user update: user ' . $userId . ' vanished after update');

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to update user'));
        }

        $payload = [
            'data' => $this->formatDetailedUserData($updated),
            'meta' => [
                'version' => Version::API,
                'generated_at' => date('c'),
            ],
        ];

        $response->getBody()->write(json_encode($payload));

        return $response->withHeader('Content-Type', 'application/json');
    }

    private function formatUserData($user): array
    {
        return [
            'id' => (int)$user->id,
            'username' => $user->username,
            'first_name' => $user->givenname,
            'last_name' => $user->surname,
            'email' => $user->email,
            'student_id' => $user->am,
            'registered_at' => $user->registered_at ? date('c', strtotime($user->registered_at)) : null,
            'last_login' => null // Field not available in this version
        ];
    }
    
    private function formatDetailedUserData($user): array
    {
        $basicData = $this->formatUserData($user);
        
        // Add additional profile fields
        $basicData['phone'] = $user->phone ?? '';
        $basicData['description'] = $user->description ?? '';
        $basicData['institution'] = $user->institution ?? '';
        $basicData['department'] = $user->department ?? '';
        $basicData['lang'] = $user->lang ?? 'en';
        
        // Get enrollment statistics
        $enrollmentStats = \Database::get()->querySingle(
            "SELECT COUNT(*) as count FROM course_user WHERE user_id = ?d",
            $user->id
        );
        
        $basicData['enrollment_count'] = (int)$enrollmentStats->count;
        
        return $basicData;
    }
}