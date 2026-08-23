<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class AiController
{
    #[OA\Get(
        path: "/ai/providers",
        summary: "AI provider config for the requesting service",
        description: "Returns the AI provider (type, model, endpoint, key) assigned to the requesting service token.",
        operationId: "getAiProviders",
        tags: ["AI"],
        security: [["bearerAuth" => []]],
        responses: [
            new OA\Response(response: 200, description: "Assigned provider config"),
            new OA\Response(response: 403, description: "Requires a service token"),
            new OA\Response(response: 404, description: "No provider assigned to the requesting service")
        ]
    )]
    public function providers(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        // Returns an API key, so it's only available to service tokens.
        if (($user['role'] ?? null) !== 'service') {
            $error = ErrorResponse::forbidden('This endpoint requires a service token');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        // Resolve the service token to its assigned AI module, then to the provider.
        $module = ($user['service'] ?? '') === 'chatbot_course' ? AI_MODULE_CHATBOT_COURSE
                : ((($user['service'] ?? '') === 'chatbot_general') ? AI_MODULE_CHATBOT_HOMEPAGE : null);

        $provider = null;
        if ($module !== null) {
            $provider = \Database::get()->querySingle(
                "SELECT p.provider_type, p.model_name, p.endpoint_url, p.api_key
                   FROM ai_modules m JOIN ai_providers p ON m.ai_provider_id = p.id
                  WHERE m.ai_module_id = ?d AND p.enabled = 1
                  ORDER BY m.id LIMIT 1", $module);
        }

        if (!$provider) {
            $error = ErrorResponse::notFound('AI provider');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
        }

        $data = [
            'data' => [
                'type'         => $provider->provider_type,
                'model'        => $provider->model_name,
                'endpoint_url' => $provider->endpoint_url,
                'api_key'      => $provider->api_key,
            ],
            'meta' => ['version' => Version::API, 'generated_at' => date('c')],
        ];
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
