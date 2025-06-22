<?php

namespace OpenEclass\Api\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use OpenEclass\Api\Models\ErrorResponse;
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
        global $secret_key;
        
        // Input validation for JWT token
        if (!is_string($jwt) || strlen($jwt) < 10) {
            throw new Exception('Invalid JWT token format');
        }
        
        // Check for basic JWT structure (3 parts separated by dots)
        $jwtParts = explode('.', $jwt);
        if (count($jwtParts) !== 3) {
            throw new Exception('JWT token must contain exactly 3 parts');
        }
        
        // Require proper secret key configuration
        if (!isset($secret_key) || empty($secret_key)) {
            throw new Exception('JWT secret key not configured');
        }
        
        try {
            $decoded = JWT::decode($jwt, new Key($secret_key, 'HS256'));
            
            // Validate token structure and required claims
            $requiredClaims = ['user_id', 'username', 'exp', 'iat'];
            foreach ($requiredClaims as $claim) {
                if (!isset($decoded->$claim)) {
                    throw new Exception("Token missing required claim: {$claim}");
                }
            }
            
            // Validate user_id is numeric
            if (!is_numeric($decoded->user_id) || $decoded->user_id <= 0) {
                throw new Exception('Invalid user_id in token');
            }
            
            // Validate username format
            if (!is_string($decoded->username) || strlen($decoded->username) < 1 || strlen($decoded->username) > 255) {
                throw new Exception('Invalid username in token');
            }
            
            // Validate token timestamps
            if (!is_numeric($decoded->exp) || !is_numeric($decoded->iat)) {
                throw new Exception('Invalid timestamp claims in token');
            }
            
            // Check if token was issued in the future (clock skew protection)
            if ($decoded->iat > time() + 300) { // Allow 5 minutes clock skew
                throw new Exception('Token issued in the future');
            }
            
            // Validate token expiration
            if ($decoded->exp < time()) {
                throw new Exception('Token has expired');
            }
            
            
            // Check if user exists and is active
            $user = \Database::get()->querySingle(
                "SELECT * FROM user WHERE id = ?d AND password != ''", 
                $decoded->user_id
            );
            
            if (!$user) {
                throw new Exception('User not found or inactive');
            }
            
            return [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
                'status' => $user->status,
                'role' => $this->getUserRole($user->id),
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