<?php

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\CourseLimit;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class AiController
{
    #[OA\Get(
        path: "/ai/providers",
        summary: "AI provider config for the requesting AI assistant",
        description: "Returns the AI provider (type, model, endpoint, key) the requesting AI assistant should use for a "
            . "course. The provider is chosen as for every AI feature of the platform: among the providers assigned to "
            . "the assistant, the one attached to the hierarchy node closest to the course. Without course_id, the "
            . "first course the assistant's service account can reach (lowest id) is used; an assistant that reaches "
            . "no course gets the provider that covers the whole platform.",
        operationId: "getAiProviders",
        tags: ["AI"],
        parameters: [
            new OA\Parameter(
                name: "course_id",
                in: "query",
                description: "The course the provider is needed for. It must be one of the assistant's courses.",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, example: 7)
            )
        ],
        security: [["bearerAuth" => ["ai:read"]]],
        responses: [
            new OA\Response(response: 200, description: "Provider config; meta.course_id is the course it was chosen for (null for none)"),
            new OA\Response(response: 400, description: "course_id is not a positive integer"),
            new OA\Response(response: 403, description: "Requires an AI assistant's service account, or the course is outside its courses"),
            new OA\Response(response: 404, description: "Unknown course, or no provider covers it")
        ]
    )]
    public function providers(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        // Returns an API key, so it's only available to the service account of
        // an AI assistant (modules/admin/aimoduleconf.php creates those).
        if (!ServiceAccounts::isServiceAccount($user)) {
            return $this->json($response, 403, ErrorResponse::forbidden('This endpoint requires a service account'));
        }

        $modules = ['chatbot_course' => AI_MODULE_CHATBOT_COURSE, 'chatbot_general' => AI_MODULE_CHATBOT_HOMEPAGE];
        $module = $modules[(string) ($user['managed_by'] ?? '')] ?? null;
        if ($module === null) {
            return $this->json($response, 404, ErrorResponse::notFound('AI provider'));
        }

        $query = $request->getQueryParams();
        if (array_key_exists('course_id', $query)) {
            $courseId = is_string($query['course_id'])
                ? filter_var($query['course_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($courseId === false) {
                return $this->json($response, 400, ErrorResponse::validationError(
                    'Invalid query parameters', ['course_id' => ['course_id must be a positive integer']]));
            }
            if (!\Database::get()->querySingle('SELECT 1 AS found FROM course WHERE id = ?d AND visible != ?d', $courseId, COURSE_INACTIVE)) {
                return $this->json($response, 404, ErrorResponse::notFound('Course', $courseId));
            }
            if (!CourseLimit::allowsCourse($user, $courseId)) {
                return $this->json($response, 403, ErrorResponse::forbidden('The course is not one of this assistant\'s courses'));
            }
        } else {
            $courseId = $this->firstCourse($user);
        }

        // The same resolution as every AI feature of the platform (AIService):
        // the module must be enabled for the course, and among its providers the
        // one attached to the closest hierarchy node wins. There is no user, so
        // no user's own key comes into it.
        require_once 'include/lib/ai/services/AIService.php';
        $provider = (new \AIService($courseId, null))->getModuleProviderConfig($module);

        if (!$provider) {
            return $this->json($response, 404, ErrorResponse::notFound('AI provider'));
        }

        return $this->json($response, 200, [
            'data' => [
                'type'         => $provider->provider_type,
                'model'        => $provider->model_name,
                'endpoint_url' => $provider->endpoint_url,
                'api_key'      => $provider->api_key,
            ],
            'meta' => ['course_id' => $courseId, 'version' => Version::API, 'generated_at' => date('c')],
        ]);
    }

    /**
     * The first course (lowest id) the caller's service account can reach, or
     * null when it reaches none.
     */
    private function firstCourse(array $user): ?int
    {
        $conditions = ['c.visible != ?d'];
        $params = [COURSE_INACTIVE];
        if (($limit = CourseLimit::courseCondition($user, 'c.id')) !== null) {
            $conditions[] = $limit[0];
            array_push($params, ...$limit[1]);
        }

        $course = \Database::get()->querySingle(
            'SELECT c.id FROM course c WHERE ' . implode(' AND ', $conditions) . ' ORDER BY c.id LIMIT 1',
            ...$params
        );

        return $course ? (int) $course->id : null;
    }

    private function json(Response $response, int $status, array $body): Response
    {
        $response->getBody()->write(json_encode($body));
        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }
}
