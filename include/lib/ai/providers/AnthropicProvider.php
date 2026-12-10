<?php

require_once __DIR__ . '/AbstractAIProvider.php';

/**
 * Anthropic (Claude) Provider implementation for OpenEclass AI integration
 * Handles communication with the Claude Messages API
 */
class AnthropicProvider extends AbstractAIProvider {

    private const DEFAULT_MODEL = 'claude-opus-5-5';
    private const DEFAULT_ENDPOINT = 'https://api.anthropic.com/v1/messages';
    private const DEFAULT_MODELS_ENDPOINT = 'https://api.anthropic.com/v1/models';
    private const API_VERSION = '2026-10-21';
    // Thinking counts against this limit; it is kept at a size a non-streaming
    // request finishes within the cURL timeout
    private const MAX_TOKENS = 16000;
    // Models on which a request declined by the safety classifiers is re-run by the API on a fallback model
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';
    private const FALLBACK_MODELS = ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];
    // Without a schema the model is asked for bare JSON; decodeJSONObject() still tolerates fences or surrounding text
    private const JSON_ONLY_INSTRUCTION = "\n\nRespond with the JSON object only, without code fences or any other text.";


    /**
     * Get provider type identifier
     */
    public function getProviderType(): string {
        return 'anthropic';
    }

    /**
     * Get display name
     */
    public function getDisplayName(): string {
        return 'Anthropic (Claude)';
    }

    /**
     * Get default model
     */
    protected function getDefaultModel(): string {
        return self::DEFAULT_MODEL;
    }

    /**
     * Get default endpoint
     */
    protected function getDefaultEndpoint(): string {
        return self::DEFAULT_ENDPOINT;
    }

    /**
     * Get available models for Anthropic
     */
    public function getAvailableModels(): array {
        return [
            'claude-opus-5-5' => 'Claude Opus 5.5',
            'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
            'claude-haiku-5-5' => 'Claude Haiku 5.5',
            'claude-fable-5-2' => 'Claude Fable 5.2'
        ];
    }

    /**
     * Claude models read PDF files sent as a document content block
     */
    public function supportsDocumentInput(): bool {
        return true;
    }

    /**
     * Check if the Anthropic service is healthy
     */
    public function isHealthy(): bool {
        try {
            // Models endpoint: a connectivity and key check that doesn't consume tokens
            $response = $this->makeApiRequest($this->getModelsEndpoint(), [], 'GET');
            return isset($response['data']) && is_array($response['data']);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Models endpoint next to the configured messages endpoint (e.g. of a proxy)
     */
    private function getModelsEndpoint(): string {
        $endpoint = $this->endpointUrl ?: self::DEFAULT_ENDPOINT;
        $modelsEndpoint = preg_replace('#/messages/?$#', '/models', $endpoint);
        return ($modelsEndpoint === null || $modelsEndpoint === $endpoint) ? self::DEFAULT_MODELS_ENDPOINT : $modelsEndpoint;
    }

    /**
     * Make API request to Anthropic
     */
    protected function makeApiRequest(string $endpoint, array $data, string $method = 'POST'): array {
        $headers = [
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: ' . self::API_VERSION
        ];
        if ($method === 'POST' && isset($data['fallbacks'])) {
            $headers[] = 'anthropic-beta: ' . self::FALLBACK_BETA;
        }

        // Thinking over a long document routinely takes more than a minute
        $decodedResponse = $this->sendJsonRequest($endpoint, $headers, $data, $method, 180, 'Anthropic API');

        if (isset($decodedResponse['usage'])) {
            // The response names the model that served it, which differs from the requested one after a fallback
            $this->logApiUsage($decodedResponse['model'] ?? $data['model'] ?? $this->modelName, $this->normalizeUsage($decodedResponse['usage']));
        }

        return $decodedResponse;
    }

    /**
     * Usage block in the OpenAI-compatible field names logApiUsage() reads.
     * Cached input is reported apart from input_tokens; thinking is part of output_tokens.
     */
    private function normalizeUsage(array $usage): array {
        return [
            'prompt_tokens' => ($usage['input_tokens'] ?? 0)
                + ($usage['cache_creation_input_tokens'] ?? 0)
                + ($usage['cache_read_input_tokens'] ?? 0),
            'completion_tokens' => $usage['output_tokens'] ?? 0
        ];
    }

    /**
     * Messages API request with a system prompt and one user message
     *
     * @param string $system System instructions
     * @param string|array $userContent Text, or content blocks
     * @param array $extra Further request fields (e.g. output_config)
     */
    private function buildMessagesRequest(string $system, $userContent, array $extra = []): array {
        // No temperature: API version 2026-10-21 rejects sampling parameters.
        // No thinking setting: current models think adaptively by default.
        $request = [
            'model' => $this->modelName,
            'max_tokens' => self::MAX_TOKENS,
            'system' => $system,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $userContent
                ]
            ]
        ] + $extra;

        if (in_array($this->modelName, self::FALLBACK_MODELS, true)) {
            $request['fallbacks'] = 'default';
        }
        return $request;
    }

    /**
     * Build API request for Anthropic format
     */
    protected function buildApiRequest(string $prompt, array $options): array {
        return $this->buildMessagesRequest(
            'You are an educational assistant that generates high-quality questions for learning assessment. Always respond with valid JSON format.',
            $this->buildUserContent($prompt, $options),
            ['output_config' => ['format' => ['type' => 'json_schema', 'schema' => self::questionsSchema()]]]
        );
    }

    /**
     * Content of the user message: the prompt, preceded by the PDF in $options['document'] if any
     */
    protected function buildUserContent(string $prompt, array $options) {
        if (empty($options['document'])) {
            return $prompt;
        }
        return [
            [
                'type' => 'document',
                'source' => [
                    'type' => 'base64',
                    'media_type' => 'application/pdf',
                    'data' => base64_encode($options['document']['data'])
                ]
            ],
            [
                'type' => 'text',
                'text' => $prompt
            ]
        ];
    }

    /**
     * Text of a Messages API response: its text blocks, without thinking or fallback blocks
     *
     * @throws Exception if the model declined the request or ran out of output tokens
     */
    protected function getResponseText(array $response): string {
        $stopReason = $response['stop_reason'] ?? '';
        if ($stopReason === 'refusal') {
            throw new Exception("The Anthropic model declined the request");
        }
        if ($stopReason === 'max_tokens') {
            throw new Exception("The Anthropic response was cut off at the output token limit");
        }

        $text = '';
        foreach ($response['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text' && isset($block['text'])) {
                $text .= $block['text'];
            }
        }
        return $text;
    }

    /**
     * Get a JSON object from the model
     */
    public function completeJSON(string $instructions, string $prompt, array $options = []): array {
        $this->checkUsable();
        $response = $this->makeApiRequest($this->endpointUrl,
            $this->buildMessagesRequest($instructions, $this->buildUserContent($prompt . self::JSON_ONLY_INSTRUCTION, $options)));

        $data = $this->decodeJSONObject($this->getResponseText($response));
        if ($data === null) {
            throw new Exception("Invalid JSON format in Anthropic response");
        }
        return $data;
    }

    /**
     * Format Anthropic response into OpenEclass question format
     */
    protected function formatQuestionsResponse(array $apiResponse, array $options): array {
        $questionsData = $this->decodeJSONObject($this->getResponseText($apiResponse));

        if (!$questionsData || !isset($questionsData['questions']) || !is_array($questionsData['questions'])) {
            throw new Exception("Invalid JSON format in Anthropic response");
        }

        $formattedQuestions = [];
        foreach ($questionsData['questions'] as $question) {
            if (is_array($question)) {
                $formattedQuestions[] = $this->formatSingleQuestion($question);
            }
        }

        return $formattedQuestions;
    }

    /**
     * Structured output schema for generated questions, as described in buildQuestionGenerationPrompt()
     */
    private static function questionsSchema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'questions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'question' => ['type' => 'string'],
                            'type' => ['type' => 'string'],
                            'difficulty' => ['type' => 'string'],
                            'options' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'correct_answer' => ['type' => 'string'],
                            'correct_answer_index' => ['type' => 'integer'],
                            'explanation' => ['type' => 'string']
                        ],
                        'required' => ['question', 'type'],
                        'additionalProperties' => false
                    ]
                ]
            ],
            'required' => ['questions'],
            'additionalProperties' => false
        ];
    }

    /**
     * Evaluate a text response using AI
     *
     * The result is returned in the OpenAI response shape (choices[0].message.content
     * holding the JSON text), which AIExerciseEvaluationService reads.
     * Options temperature and response_format don't apply to this API version.
     *
     * @param string $prompt The evaluation prompt
     * @param array $options Request options
     * @return array AI response data
     */
    public function evaluateText(string $prompt, array $options = []): array {
        $this->checkUsable();
        $response = $this->makeApiRequest($this->endpointUrl, $this->buildMessagesRequest(
            'You are an educational assessment assistant that evaluates student responses fairly and consistently. Always respond with valid JSON format.',
            $prompt . self::JSON_ONLY_INSTRUCTION));

        $text = $this->getResponseText($response);
        $data = $this->decodeJSONObject($text);
        return [
            'choices' => [
                [
                    'message' => [
                        'content' => $data !== null ? json_encode($data, JSON_UNESCAPED_UNICODE) : $text
                    ]
                ]
            ]
        ];
    }

    /**
     * Extract course data from content (syllabus text or manual prompt)
     *
     * @param string $content The source content (syllabus text or course description prompt)
     * @param string $contentType Type of content ('syllabus' or 'prompt')
     * @param array $options Configuration options for extraction
     * @return array Extracted course data formatted for OpenEclass
     */
    public function extractCourseData(string $content, string $contentType = 'prompt', array $options = []): array {
        $this->checkUsable();
        // Structured output instead of a forced tool call, which current Claude models reject
        $response = $this->makeApiRequest($this->endpointUrl, $this->buildMessagesRequest(
            $this->buildCourseExtractionSystemPrompt($contentType),
            $this->buildCourseExtractionPrompt($content, $contentType, $options),
            ['output_config' => ['format' => ['type' => 'json_schema', 'schema' => self::toStructuredOutputSchema($this->getCourseDataSchema())]]]
        ));

        $courseData = $this->decodeJSONObject($this->getResponseText($response));
        if (!$courseData) {
            throw new Exception("Invalid JSON format in Anthropic course data response");
        }
        return $this->formatCourseData($courseData);
    }

    /**
     * Adapt a JSON Schema to structured outputs: objects closed with additionalProperties false,
     * and no numeric or string-length constraints, which structured outputs don't support
     * (AICourseExtractionService validates and sanitizes those fields)
     */
    private static function toStructuredOutputSchema(array $schema): array {
        $schema = array_diff_key($schema, array_flip(['maxLength', 'minLength', 'pattern', 'minimum', 'maximum']));
        if (($schema['type'] ?? '') === 'object') {
            $schema['additionalProperties'] = false;
            foreach ($schema['properties'] ?? [] as $name => $property) {
                $schema['properties'][$name] = self::toStructuredOutputSchema($property);
            }
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = self::toStructuredOutputSchema($schema['items']);
        }
        return $schema;
    }

}
