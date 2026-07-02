<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenApi\Attributes as OA;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class AuthController
{
    #[OA\Post(
        path: "/oauth/token",
        summary: "OAuth2 Token Endpoint",
        description: "OAuth2 Resource Owner Password Credentials flow for token generation",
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
                        enum: ["password", "refresh_token"],
                        description: "OAuth2 grant type",
                        example: "password"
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
                        new OA\Property(property: "refresh_token", type: "string", description: "JWT refresh token"),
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
        
        switch ($grantType) {
            case 'password':
                return $this->handlePasswordGrant($data, $response);
            case 'refresh_token':
                return $this->handleRefreshGrant($data, $response);
            default:
                return $this->oauthError($response, 'unsupported_grant_type', 'Grant type not supported');
        }
    }
    
    private function handlePasswordGrant(array $data, Response $response): Response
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
            
            // Update last login
            \Database::get()->query(
                "UPDATE user SET last_login = NOW() WHERE id = ?d",
                $user->id
            );
            
            // Generate tokens
            $accessToken = $this->generateAccessToken($user);
            $refreshToken = $this->generateRefreshToken($user);
            
            // Get user role
            $role = $this->getUserRole($user->id);
            
            $responseData = [
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'token_type' => 'Bearer',
                'expires_in' => 3600, // 1 hour
                'user' => [
                    'id' => (int)$user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'first_name' => $user->givenname,
                    'last_name' => $user->surname,
                    'role' => $role
                ]
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            return $this->oauthError($response, 'server_error', 'Authentication failed', 500);
        }
    }
    
    private function handleRefreshGrant(array $data, Response $response): Response
    {
        if (empty($data['refresh_token'])) {
            return $this->oauthError($response, 'invalid_request', 'Refresh token is required');
        }
        
        try {
            $refreshToken = $data['refresh_token'];
            
            // Validate refresh token
            $user = $this->validateRefreshToken($refreshToken);
            
            if (!$user) {
                return $this->oauthError($response, 'invalid_grant', 'Invalid or expired refresh token');
            }
            
            // Generate new access token
            $accessToken = $this->generateAccessToken($user);
            
            $responseData = [
                'access_token' => $accessToken,
                'token_type' => 'Bearer',
                'expires_in' => 3600
            ];
            
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            return $this->oauthError($response, 'invalid_grant', 'Invalid refresh token');
        }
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
    
    private function generateAccessToken($user): string
    {
        $secretKey = base64_decode(get_config('code_key'));
        if (empty($secretKey)) {
            throw new \Exception('JWT secret key (code_key) not configured');
        }
        $issuedAt = time();
        $expirationTime = $issuedAt + 3600; // 1 hour
        
        $payload = [
            'iss' => 'openeclass-api-v2',
            'aud' => 'openeclass-api-v2',
            'iat' => $issuedAt,
            'exp' => $expirationTime,
            'user_id' => (int)$user->id,
            'username' => $user->username,
            'type' => 'access_token'
        ];
        
        return JWT::encode($payload, $secretKey, 'HS256');
    }
    
    private function generateRefreshToken($user): string
    {
        $secretKey = base64_decode(get_config('code_key'));
        if (empty($secretKey)) {
            throw new \Exception('JWT secret key (code_key) not configured');
        }
        $issuedAt = time();
        $expirationTime = $issuedAt + (7 * 24 * 3600); // 7 days
        
        $payload = [
            'iss' => 'openeclass-api-v2',
            'aud' => 'openeclass-api-v2',
            'iat' => $issuedAt,
            'exp' => $expirationTime,
            'user_id' => (int)$user->id,
            'username' => $user->username,
            'type' => 'refresh_token'
        ];
        
        return JWT::encode($payload, $secretKey, 'HS256');
    }
    
    private function validateRefreshToken($refreshToken)
    {
        $secretKey = base64_decode(get_config('code_key'));
        if (empty($secretKey)) {
            throw new \Exception('JWT secret key (code_key) not configured');
        }

        try {
            $decoded = JWT::decode($refreshToken, new Key($secretKey, 'HS256'));
            
            // Validate token type
            if (!isset($decoded->type) || $decoded->type !== 'refresh_token') {
                throw new \Exception('Invalid token type');
            }
            
            // Validate token structure
            if (!isset($decoded->user_id) || !isset($decoded->username)) {
                throw new \Exception('Invalid token structure');
            }
            
            // Check if user exists and is active
            $user = \Database::get()->querySingle(
                "SELECT * FROM user WHERE id = ?d AND password != ''", 
                $decoded->user_id
            );
            
            if (!$user) {
                throw new \Exception('User not found or inactive');
            }
            
            return $user;
            
        } catch (\Exception $e) {
            return null;
        }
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