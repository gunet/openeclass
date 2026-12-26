<?php

namespace OpenEclass\Api\Models;

use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

#[OA\Schema(
    schema: "Error",
    title: "Error Response",
    description: "Standard error response format",
    type: "object",
    required: ["error"],
    properties: [
        new OA\Property(
            property: "error",
            type: "object",
            required: ["code", "message"],
            properties: [
                new OA\Property(property: "code", type: "string", description: "Error code identifier", example: "COURSE_NOT_FOUND"),
                new OA\Property(property: "message", type: "string", description: "Human-readable error message", example: "Course with ID 123 not found"),
                new OA\Property(
                    property: "details",
                    type: "object",
                    description: "Additional error details",
                    properties: [
                        new OA\Property(property: "parameter", type: "string", example: "course_id"),
                        new OA\Property(property: "value", type: "string", example: "123"),
                        new OA\Property(property: "suggestion", type: "string", example: "Check if the course ID is correct and you have access")
                    ]
                ),
                new OA\Property(property: "timestamp", type: "string", format: "date-time", description: "Error timestamp", example: "2024-01-21T12:00:00Z"),
                new OA\Property(property: "request_id", type: "string", description: "Unique request identifier for debugging", example: "req_abc123def456")
            ]
        )
    ]
)]
class ErrorResponse
{
    public static function create(
        string $code,
        string $message,
        array $details = [],
        int $httpStatus = 500
    ): array {
        $error = [
            'error' => [
                'code' => $code,
                'message' => $message,
                'timestamp' => date('c')
            ]
        ];
        
        if (!empty($details)) {
            $error['error']['details'] = $details;
        }
        
        // Add request ID for debugging
        $error['error']['request_id'] = 'req_' . uniqid();
        
        return $error;
    }
    
    public static function badRequest(string $message, array $details = []): array
    {
        return self::create('INVALID_REQUEST', $message, $details, 400);
    }
    
    public static function unauthorized(string $message = 'Authentication required'): array
    {
        return self::create('UNAUTHORIZED', $message, [], 401);
    }
    
    public static function forbidden(string $message = 'Insufficient permissions'): array
    {
        return self::create('FORBIDDEN', $message, [], 403);
    }
    
    public static function notFound(string $resource, $id = null): array
    {
        $message = $resource . ' not found';
        $details = [];
        
        if ($id !== null) {
            $message = $resource . ' with ID ' . $id . ' not found';
            $details = [
                'resource' => $resource,
                'id' => $id,
                'suggestion' => 'Check if the ID is correct and you have access'
            ];
        }
        
        return self::create('RESOURCE_NOT_FOUND', $message, $details, 404);
    }
    
    public static function conflict(string $message, array $details = []): array
    {
        return self::create('CONFLICT', $message, $details, 409);
    }
    
    public static function validationError(string $message, array $details = []): array
    {
        return self::create('VALIDATION_ERROR', $message, $details, 422);
    }
    
    public static function rateLimited(string $message = 'Too many requests'): array
    {
        return self::create('RATE_LIMITED', $message, [], 429);
    }
    
    public static function internalError(string $message = 'Internal server error'): array
    {
        return self::create('INTERNAL_ERROR', $message, [], 500);
    }
    
    // PSR-7 Response methods for middleware usage
    public static function createResponse(
        ResponseInterface $response,
        string $code,
        string $message,
        int $httpStatus = 500,
        array $details = []
    ): ResponseInterface {
        $errorData = [
            'error' => [
                'code' => $code,
                'message' => $message,
                'timestamp' => date('c'),
                'request_id' => 'req_' . uniqid()
            ]
        ];
        
        if (!empty($details)) {
            $errorData['error']['details'] = $details;
        }
        
        $response->getBody()->write(json_encode($errorData, JSON_PRETTY_PRINT));
        
        return $response
            ->withStatus($httpStatus)
            ->withHeader('Content-Type', 'application/json');
    }
    
    public static function unauthorizedResponse(
        ResponseInterface $response, 
        string $message = 'Authentication required', 
        array $details = []
    ): ResponseInterface {
        $response = self::createResponse($response, 'UNAUTHORIZED', $message, 401, $details);
        return $response->withHeader('WWW-Authenticate', 'Bearer realm="OpenEclass API v2"');
    }
    
    public static function forbiddenResponse(
        ResponseInterface $response, 
        string $message = 'Access denied', 
        array $details = []
    ): ResponseInterface {
        return self::createResponse($response, 'FORBIDDEN', $message, 403, $details);
    }
    
    public static function notFoundResponse(
        ResponseInterface $response, 
        string $message = 'Resource not found', 
        array $details = []
    ): ResponseInterface {
        return self::createResponse($response, 'NOT_FOUND', $message, 404, $details);
    }
    
    public static function internalErrorResponse(
        ResponseInterface $response, 
        string $message = 'Internal server error'
    ): ResponseInterface {
        return self::createResponse($response, 'INTERNAL_ERROR', $message, 500);
    }
}