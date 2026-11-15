<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class AiController
{
    #[OA\Get(
        path: "/ai/providers",
        summary: "AI provider config for the requesting AI assistant",
        description: "Returns the AI provider (type, model, endpoint, key) assigned to the AI assistant whose service account is calling.",
        operationId: "getAiProviders",
        tags: ["AI"],
        security: [["bearerAuth" => ["ai:read"]]],
        responses: [
            new OA\Response(response: 200, description: "Assigned provider config"),
            new OA\Response(response: 403, description: "Requires an AI assistant's service account"),
            new OA\Response(response: 404, description: "No provider assigned to the requesting assistant")
        ]
    )]
    public function providers(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        // Returns an API key, so it's only available to the service account of
        // an AI assistant (modules/admin/aimoduleconf.php creates those).
        if (!ServiceAccounts::isServiceAccount($user)) {
            $error = ErrorResponse::forbidden('This endpoint requires a service account');
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        $modules = ['chatbot_course' => AI_MODULE_CHATBOT_COURSE, 'chatbot_general' => AI_MODULE_CHATBOT_HOMEPAGE];
        $module = $modules[(string) ($user['managed_by'] ?? '')] ?? null;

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
