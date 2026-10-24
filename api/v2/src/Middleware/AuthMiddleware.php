<?php

namespace OpenEclass\Api\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\AppSessions;
use OpenEclass\Api\Services\ServiceAccounts;
use Exception;

class AuthMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = new \Slim\Psr7\Response();
        
        // Get authorization header
        $authHeader = $request->getHeaderLine('Authorization');
        
        // Validate authorization header format
        if (empty($authHeader)) {
            return ErrorResponse::unauthorizedResponse($response, 'Authorization header required', [
                'supported_auth' => ['Bearer JWT']
            ]);
        }
        
        if (!preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            return ErrorResponse::unauthorizedResponse($response, 'Invalid authorization format', [
                'expected_format' => 'Bearer <jwt_token>',
                'supported_auth' => ['Bearer JWT']
            ]);
        }
        
        $jwt = trim($matches[1]);
        
        // Validate JWT token format
        if (empty($jwt)) {
            return ErrorResponse::unauthorizedResponse($response, 'JWT token is empty');
        }
        
        // Validate JWT token
        try {
            $user = $this->validateJWT($jwt);
        } catch (Exception $e) {
            return ErrorResponse::unauthorizedResponse($response, 'JWT token validation failed', [
                'reason' => $e->getMessage()
            ]);
        }
        
        if (!$user) {
            return ErrorResponse::unauthorizedResponse($response, 'Authentication failed');
        }
        
        // Add user to request attributes
        $request = $request->withAttribute('user', $user);
        
        return $handler->handle($request);
    }
    
    private function validateJWT($jwt)
    {
        $secret_key = base64_decode(get_config('code_key'));
        if (empty($secret_key)) {
            throw new Exception('JWT secret key (code_key) not configured');
        }

        // Input validation for JWT token
        if (!is_string($jwt) || strlen($jwt) < 10) {
            throw new Exception('Invalid JWT token format');
        }

        // Check for basic JWT structure (3 parts separated by dots)
        $jwtParts = explode('.', $jwt);
        if (count($jwtParts) !== 3) {
            throw new Exception('JWT token must contain exactly 3 parts');
        }

        try {
            $decoded = JWT::decode($jwt, new Key($secret_key, 'HS256'));

            // Validate token timestamps
            if (!isset($decoded->exp) || !isset($decoded->iat) ||
                !is_numeric($decoded->exp) || !is_numeric($decoded->iat)) {
                throw new Exception('Invalid timestamp claims in token');
            }

            if ($decoded->iat > time() + 300) {
                throw new Exception('Token issued in the future');
            }

            if ($decoded->exp < time()) {
                throw new Exception('Token has expired');
            }

            // Service accounts created under External Tools: the row decides
            // whether the token still counts, and which scopes it keeps.
            if (isset($decoded->type) && $decoded->type === ServiceAccounts::TOKEN_TYPE) {
                return ServiceAccounts::authenticate($decoded);
            }

            // Service tokens (chatbot, integrations)
            if (isset($decoded->type) && $decoded->type === 'service') {
                if (empty($decoded->service)) {
                    throw new Exception('Service token missing service claim');
                }
                $storedKey = get_config($decoded->service . '_service_key');
                if (empty($storedKey) || $storedKey !== $jwt) {
                    throw new Exception('Service token has been revoked');
                }
                return [
                    'id' => null,
                    'username' => null,
                    'email' => null,
                    'status' => null,
                    'role' => 'service',
                    'service' => $decoded->service,
                    'courses' => isset($decoded->courses) ? (array)$decoded->courses : [],
                    'all_courses' => !empty($decoded->all_courses),
                    'bot_id' => $decoded->bot_id ?? null,
                    'host' => $decoded->host ?? null,
                    'authenticated_via' => 'jwt_service'
                ];
            }

            // Only access tokens may authenticate API requests. Refresh tokens
            // (type 'refresh_token', 7-day lifetime) must be exchanged at the token
            // endpoint, never used directly as Bearer credentials.
            if (!isset($decoded->type) || $decoded->type !== 'access_token') {
                throw new Exception('Invalid token type for API access');
            }

            // User tokens
            $requiredClaims = ['user_id', 'username', 'sid'];
            foreach ($requiredClaims as $claim) {
                if (!isset($decoded->$claim)) {
                    throw new Exception("Token missing required claim: {$claim}");
                }
            }

            if (!is_numeric($decoded->user_id) || $decoded->user_id <= 0) {
                throw new Exception('Invalid user_id in token');
            }

            if (!is_string($decoded->username) || strlen($decoded->username) < 1 || strlen($decoded->username) > 255) {
                throw new Exception('Invalid username in token');
            }

            // The app session behind the token must still count: not logged
            // out, password unchanged, account active. See AppSessions.
            $user = is_numeric($decoded->sid) ? AppSessions::activeUser((int) $decoded->sid) : null;

            if (!$user || (int) $user->id !== (int) $decoded->user_id) {
                throw new Exception('Session has ended');
            }

            return [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
                'status' => $user->status,
                'role' => $this->getUserRole($user->id),
                'session_id' => (int) $decoded->sid,
                'authenticated_via' => 'jwt'
            ];
            
        } catch (Exception $e) {
            throw new Exception('JWT validation failed: ' . $e->getMessage());
        }
    }
    
    
    private function getUserRole($userId)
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