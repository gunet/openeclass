<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\AppSessions;
use OpenApi\Attributes as OA;
use Firebase\JWT\JWT;

class AuthController
{
    #[OA\Post(
        path: "/oauth/token",
        summary: "OAuth2 Token Endpoint",
        description: "Issues tokens for the password grant, the authorization code grant (after a browser login "
            . "at /oauth/authorize, with PKCE) and the refresh token grant. Accepts a JSON or form-encoded body.\n\n"
            . "Every login opens an app session that lasts as long as it keeps being used: each refresh returns a "
            . "**new refresh token, which the client must store in place of the old one**, and the session lapses only "
            . "after the platform's idle period (90 days by default) without a refresh. It also ends on logout "
            . "(/oauth/revoke), on a password change, or when the account expires. Only an `invalid_grant` error "
            . "means the user has to log in again; on network errors or 5xx keep the tokens and retry.",
        operationId: "token",
        tags: ["OAuth2"],
        requestBody: new OA\RequestBody(
            description: "OAuth2 token request",
            required: true,
            content: new OA\JsonContent(
                type: "object",
                required: ["grant_type"],
                properties: [
                    new OA\Property(
                        property: "grant_type",
                        type: "string",
                        enum: ["password", "authorization_code", "refresh_token"],
                        description: "OAuth2 grant type",
                        example: "password"
                    ),
                    new OA\Property(
                        property: "client_id",
                        type: "string",
                        description: "Built-in public client. Required for authorization_code, optional otherwise.",
                        example: "eclass-mobile"
                    ),
                    new OA\Property(
                        property: "code",
                        type: "string",
                        description: "Authorization code from the /oauth/authorize redirect (authorization_code grant)"
                    ),
                    new OA\Property(
                        property: "redirect_uri",
                        type: "string",
                        description: "The redirect_uri sent to /oauth/authorize (authorization_code grant)",
                        example: "gr.gunet.eclass3:/oauth/callback"
                    ),
                    new OA\Property(
                        property: "code_verifier",
                        type: "string",
                        description: "PKCE verifier whose S256 challenge was sent to /oauth/authorize (authorization_code grant)"
                    ),
                    new OA\Property(
                        property: "username",
                        type: "string",
                        description: "Username or email (required for password grant)",
                        example: "student123"
                    ),
                    new OA\Property(
                        property: "password",
                        type: "string",
                        description: "User password (required for password grant)",
                        example: "password123"
                    ),
                    new OA\Property(
                        property: "refresh_token",
                        type: "string",
                        description: "Refresh token (required for refresh_token grant)"
                    )
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Token generated successfully",
                content: new OA\JsonContent(
                    type: "object",
                    properties: [
                        new OA\Property(property: "access_token", type: "string", description: "JWT access token"),
                        new OA\Property(property: "refresh_token", type: "string", description: "Opaque refresh token. Replaces the one sent, which stops working."),
                        new OA\Property(property: "token_type", type: "string", example: "Bearer"),
                        new OA\Property(property: "expires_in", type: "integer", description: "Token expiration in seconds", example: 3600),
                        new OA\Property(
                            property: "user",
                            type: "object",
                            properties: [
                                new OA\Property(property: "id", type: "integer", example: 123),
                                new OA\Property(property: "username", type: "string", example: "student123"),
                                new OA\Property(property: "email", type: "string", example: "student@university.edu"),
                                new OA\Property(property: "role", type: "string", example: "student")
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 400,
                description: "Bad request - invalid grant type or missing parameters",
                content: new OA\JsonContent(
                    type: "object",
                    properties: [
                        new OA\Property(property: "error", type: "string", example: "invalid_request"),
                        new OA\Property(property: "error_description", type: "string", example: "Missing grant_type parameter")
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: "Invalid credentials or token",
                content: new OA\JsonContent(
                    type: "object",
                    properties: [
                        new OA\Property(property: "error", type: "string", example: "invalid_grant"),
                        new OA\Property(property: "error_description", type: "string", example: "Invalid username or password")
                    ]
                )
            )
        ]
    )]
    public function token(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();
        
        // Validate grant_type
        if (empty($data['grant_type'])) {
            return $this->oauthError($response, 'invalid_request', 'Missing grant_type parameter');
        }
        
        $grantType = $data['grant_type'];

        $clientId = isset($data['client_id']) && $data['client_id'] !== '' ? (string) $data['client_id'] : null;
        if ($clientId !== null && !AppSessions::isKnownClient($clientId)) {
            return $this->oauthError($response, 'invalid_client', 'Unknown client_id', 401);
        }

        switch ($grantType) {
            case 'password':
                return $this->handlePasswordGrant($data, $clientId, $response);
            case 'authorization_code':
                return $this->handleAuthorizationCodeGrant($data, $clientId, $response);
            case 'refresh_token':
                return $this->handleRefreshGrant($data, $clientId, $response);
            default:
                return $this->oauthError($response, 'unsupported_grant_type', 'Grant type not supported');
        }
    }
    
    private function handlePasswordGrant(array $data, ?string $clientId, Response $response): Response
    {
        // Validate input
        if (empty($data['username']) || empty($data['password'])) {
            return $this->oauthError($response, 'invalid_request', 'Username and password are required');
        }
        
        $username = trim($data['username']);
        $password = $data['password'];
        
        try {
            // Find user by username or email
            $user = \Database::get()->querySingle(
                "SELECT * FROM user WHERE (username = ?s OR email = ?s) AND password != ''",
                $username, $username
            );
            
            if (!$user) {
                return $this->oauthError($response, 'invalid_grant', 'Invalid username or password');
            }
            
            // Verify password
            if (!password_verify($password, $user->password)) {
                return $this->oauthError($response, 'invalid_grant', 'Invalid username or password');
            }

            if (!AppSessions::accountActive($user)) {
                return $this->oauthError($response, 'invalid_grant', 'Account is inactive');
            }

            // Update last login
            \Database::get()->query(
                "UPDATE user SET last_login = NOW() WHERE id = ?d",
                $user->id
            );

            $session = AppSessions::start($user, $clientId);

            return $this->tokenResponse($response, $user, $session['session_id'], $session['refresh_token']);

        } catch (\Exception $e) {
            return $this->oauthError($response, 'server_error', 'Authentication failed', 500);
        }
    }

    /**
     * Authorization code grant (RFC 6749 section 4.1) with PKCE S256 (RFC 7636).
     * The code comes from modules/auth/oauth_authorize.php after a browser login.
     */
    private function handleAuthorizationCodeGrant(array $data, ?string $clientId, Response $response): Response
    {
        foreach (['code', 'redirect_uri', 'code_verifier'] as $field) {
            if (empty($data[$field]) || !is_string($data[$field])) {
                return $this->oauthError($response, 'invalid_request', "Missing $field parameter");
            }
        }
        if ($clientId === null) {
            return $this->oauthError($response, 'invalid_request', 'Missing client_id parameter');
        }

        try {
            $code = AppSessions::redeemCode(AppSessions::CODE_AUTHORIZATION, $data['code']);
            if (!$code
                    || $code->client_id !== $clientId
                    || $code->redirect !== $data['redirect_uri']
                    || !AppSessions::pkceMatches($data['code_verifier'], (string) $code->code_challenge)) {
                return $this->oauthError($response, 'invalid_grant', 'Invalid authorization code');
            }

            $user = \Database::get()->querySingle("SELECT * FROM user WHERE id = ?d AND password != ''", $code->user_id);
            if (!$user || !AppSessions::accountActive($user)) {
                return $this->oauthError($response, 'invalid_grant', 'Account is inactive');
            }

            $session = AppSessions::start($user, $clientId);

            return $this->tokenResponse($response, $user, $session['session_id'], $session['refresh_token']);

        } catch (\Exception $e) {
            return $this->oauthError($response, 'server_error', 'Authentication failed', 500);
        }
    }

    private function handleRefreshGrant(array $data, ?string $clientId, Response $response): Response
    {
        if (empty($data['refresh_token']) || !is_string($data['refresh_token'])) {
            return $this->oauthError($response, 'invalid_request', 'Refresh token is required');
        }

        try {
            $refreshed = AppSessions::refresh($data['refresh_token'], $clientId);
            if (!$refreshed) {
                return $this->oauthError($response, 'invalid_grant', 'Invalid or expired refresh token');
            }

            return $this->tokenResponse($response, $refreshed['user'], $refreshed['session_id'], $refreshed['refresh_token']);

        } catch (\Exception $e) {
            return $this->oauthError($response, 'server_error', 'Token refresh failed', 500);
        }
    }

    /** The token endpoint's success response, the same for every grant. */
    private function tokenResponse(Response $response, object $user, int $sessionId, string $refreshToken): Response
    {
        $responseData = [
            'access_token' => $this->generateAccessToken($user, $sessionId),
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in' => AppSessions::ACCESS_TOKEN_LIFETIME,
            'user' => [
                'id' => (int)$user->id,
                'username' => $user->username,
                'email' => $user->email,
                'first_name' => $user->givenname,
                'last_name' => $user->surname,
                'role' => $this->getUserRole($user->id)
            ]
        ];

        $response->getBody()->write(json_encode($responseData));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Pragma', 'no-cache');
    }
    
    
    #[OA\Get(
        path: "/oauth/authorize",
        summary: "OAuth2 Authorization Endpoint (browser)",
        description: "Start of the authorization code grant for apps. Open this URL in the system browser "
            . "(Custom Tabs, ASWebAuthenticationSession), not in an embedded WebView. The user logs in with any "
            . "method the platform offers -- password, LDAP, CAS, Shibboleth, social -- and the browser is sent to "
            . "`redirect_uri?code=...&state=...`. Exchange the code at /oauth/token with grant_type=authorization_code "
            . "within 60 seconds. PKCE with S256 is required.\n\n"
            . "Built-in client: `client_id=eclass-mobile`, `redirect_uri=gr.gunet.eclass3:/oauth/callback`. "
            . "Loopback redirects (`http://127.0.0.1:<port>/<path>` or `http://[::1]:<port>/<path>`, RFC 8252) are "
            . "accepted too, for desktop apps, command-line tools and testing in a browser.",
        operationId: "authorize",
        tags: ["OAuth2"],
        parameters: [
            new OA\Parameter(name: "response_type", in: "query", required: true, schema: new OA\Schema(type: "string", enum: ["code"])),
            new OA\Parameter(name: "client_id", in: "query", required: true, schema: new OA\Schema(type: "string", example: "eclass-mobile")),
            new OA\Parameter(name: "redirect_uri", in: "query", required: true, schema: new OA\Schema(type: "string", example: "gr.gunet.eclass3:/oauth/callback")),
            new OA\Parameter(name: "code_challenge", in: "query", required: true, description: "BASE64URL(SHA256(code_verifier)), without padding", schema: new OA\Schema(type: "string")),
            new OA\Parameter(name: "code_challenge_method", in: "query", required: true, schema: new OA\Schema(type: "string", enum: ["S256"])),
            new OA\Parameter(name: "state", in: "query", required: false, description: "Returned unchanged; check it on the callback", schema: new OA\Schema(type: "string"))
        ],
        responses: [
            new OA\Response(response: 302, description: "To the platform's login page, and from there to redirect_uri with a code or an error"),
            new OA\Response(response: 400, description: "Unknown client_id or unregistered redirect_uri; nothing is redirected")
        ]
    )]
    public function authorize(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();

        $error = AppSessions::authorizationRequestError($query);
        if ($error && !$error[2]) {
            return $this->oauthError($response, $error[0], $error[1]);
        }
        if ($error) {
            return $response->withStatus(302)->withHeader('Location', AppSessions::redirectWith($query['redirect_uri'], [
                'error' => $error[0],
                'error_description' => $error[1],
                'state' => $query['state'] ?? null,
            ]));
        }

        $params = array_intersect_key($query, array_flip(
            ['response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state']
        ));

        return $response->withStatus(302)->withHeader('Location',
            get_config('base_url') . 'modules/auth/oauth_authorize.php?' . http_build_query($params));
    }

    #[OA\Post(
        path: "/oauth/revoke",
        summary: "Log out (OAuth2 Token Revocation)",
        description: "Ends the app session a refresh token belongs to (RFC 7009): the refresh token, the access "
            . "tokens issued with it and any WebView sessions opened from it all stop working. Answers 200 even "
            . "for an unknown token. Accepts a JSON or form-encoded body.",
        operationId: "revoke",
        tags: ["OAuth2"],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: "object",
                required: ["token"],
                properties: [
                    new OA\Property(property: "token", type: "string", description: "The refresh token"),
                    new OA\Property(property: "token_type_hint", type: "string", enum: ["refresh_token"]),
                    new OA\Property(property: "client_id", type: "string", example: "eclass-mobile")
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: "Revoked, or the token was not valid anyway"),
            new OA\Response(response: 400, description: "No token sent")
        ]
    )]
    public function revoke(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();
        if (empty($data['token']) || !is_string($data['token'])) {
            return $this->oauthError($response, 'invalid_request', 'Missing token parameter');
        }

        try {
            AppSessions::revokeByRefreshToken($data['token']);
        } catch (\Exception $e) {
            return $this->oauthError($response, 'server_error', 'Revocation failed', 500);
        }

        return $response
            ->withStatus(200)
            ->withHeader('Cache-Control', 'no-store');
    }

    #[OA\Post(
        path: "/auth/web-session",
        summary: "Open a platform page in an app WebView, logged in",
        description: "Returns a short-lived URL that logs the WebView in as the token's user and then shows `redirect`. "
            . "Load it within 60 seconds. The web session ends with the app session.\n\n"
            . "If the web session expires while the WebView is open, the platform sends the WebView to "
            . "`modules/mobile/msession_expired.php?return=<page URL>`. Catch that navigation, call this endpoint "
            . "again with the return page and load the new URL.",
        operationId: "webSession",
        tags: ["OAuth2"],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: "object",
                properties: [
                    new OA\Property(property: "redirect", type: "string", description: "Page path relative to the platform's base URL. Defaults to the user's portfolio.", example: "modules/announcements/myannouncements.php")
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: "Short-lived URL", content: new OA\JsonContent(properties: [
                new OA\Property(property: "url", type: "string"),
                new OA\Property(property: "expires_in", type: "integer", example: 60)
            ])),
            new OA\Response(response: 401, description: "Missing or invalid token", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 403, description: "Not a user token", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "redirect is not a page path", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => []]]
    )]
    public function webSession(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        if (empty($user['session_id'])) {
            return ErrorResponse::forbiddenResponse($response, 'Only user tokens can open a web session');
        }

        $data = $request->getParsedBody();
        $redirect = is_array($data) && isset($data['redirect']) && is_string($data['redirect']) ? $data['redirect'] : '';
        $path = AppSessions::webSessionPath($redirect);
        if ($path === null) {
            return ErrorResponse::createResponse($response, 'VALIDATION_ERROR', 'redirect must be a page path on this platform', 422);
        }

        try {
            $code = AppSessions::issueCode(AppSessions::CODE_WEB_SESSION, (int) $user['id'], [
                'session_id' => (int) $user['session_id'],
                'redirect' => $path,
            ]);
        } catch (\Exception $e) {
            return ErrorResponse::internalErrorResponse($response, 'Could not open a web session');
        }

        $response->getBody()->write(json_encode([
            'url' => get_config('base_url') . 'modules/auth/handoff.php?code=' . urlencode($code),
            'expires_in' => 60,
        ]));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Generate a long-lived service token for trusted backend integrations.
     *
     * @param string $service  Service identifier, also used for revocation lookup
     *                         (the token is valid only while it matches the
     *                         "{service}_service_key" config entry).
     * @param array  $claims   Extra claims merged into the payload, e.g.
     *                         'courses' (array of course ids the token may access),
     *                         'all_courses' (bool), 'bot_id', 'host'.
     */
    public static function generateServiceToken(string $service, array $claims = []): string
    {
        $secretKey = base64_decode(get_config('code_key'));
        if (empty($secretKey)) {
            throw new \Exception('JWT secret key (code_key) not configured');
        }

        $issuedAt = time();
        $expirationTime = $issuedAt + (50 * 365 * 24 * 3600);

        $payload = array_merge([
            'iss' => 'openeclass-api-v2',
            'aud' => 'openeclass-api-v2',
            'iat' => $issuedAt,
            'exp' => $expirationTime,
            'type' => 'service',
            'service' => $service,
        ], $claims);

        return JWT::encode($payload, $secretKey, 'HS256');
    }

    private function oauthError(Response $response, string $error, string $description = '', int $status = 400): Response
    {
        $errorResponse = [
            'error' => $error,
            'error_description' => $description ?: $this->getErrorDescription($error)
        ];
        
        $response->getBody()->write(json_encode($errorResponse));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Pragma', 'no-cache');
    }
    
    private function getErrorDescription(string $error): string
    {
        $descriptions = [
            'invalid_request' => 'The request is missing a required parameter, includes an invalid parameter value, or is otherwise malformed.',
            'invalid_client' => 'Client authentication failed.',
            'invalid_grant' => 'The provided authorization grant is invalid, expired, revoked, or does not match the redirection URI.',
            'unauthorized_client' => 'The client is not authorized to request an authorization code using this method.',
            'unsupported_grant_type' => 'The authorization grant type is not supported by the authorization server.',
            'invalid_scope' => 'The requested scope is invalid, unknown, or malformed.',
            'server_error' => 'The authorization server encountered an unexpected condition that prevented it from fulfilling the request.'
        ];
        
        return $descriptions[$error] ?? 'Unknown error occurred.';
    }
    
    /**
     * A one-hour JWT for an app session. `sid` ties it to the session, which
     * AuthMiddleware checks on every request.
     */
    private function generateAccessToken($user, int $sessionId): string
    {
        $secretKey = base64_decode(get_config('code_key'));
        if (empty($secretKey)) {
            throw new \Exception('JWT secret key (code_key) not configured');
        }
        $issuedAt = time();

        $payload = [
            'iss' => 'openeclass-api-v2',
            'aud' => 'openeclass-api-v2',
            'iat' => $issuedAt,
            'exp' => $issuedAt + AppSessions::ACCESS_TOKEN_LIFETIME,
            'user_id' => (int)$user->id,
            'username' => $user->username,
            'sid' => $sessionId,
            'type' => 'access_token'
        ];

        return JWT::encode($payload, $secretKey, 'HS256');
    }

    private function getUserRole($userId): string
    {
        // Check if user is admin
        $adminCheck = \Database::get()->querySingle(
            "SELECT * FROM admin WHERE user_id = ?d", 
            $userId
        );
        
        if ($adminCheck) {
            return 'admin';
        }
        
        // Check if user has instructor privileges in any course
        $instructorCheck = \Database::get()->querySingle(
            "SELECT * FROM course_user WHERE user_id = ?d AND status = ?d", 
            $userId, USER_TEACHER
        );
        
        if ($instructorCheck) {
            return 'instructor';
        }
        
        return 'student';
    }
}