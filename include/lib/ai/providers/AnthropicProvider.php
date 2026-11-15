<?php

require_once __DIR__ . '/OpenAIProvider.php';

/**
 * Anthropic (Claude) Provider implementation for OpenEclass AI integration
 * Talks to the Anthropic Messages API. Extends the OpenAI provider to share the
 * prompts, the course extraction schema and the OpenEclass question formatting.
 */
class AnthropicProvider extends OpenAIProvider {

    private const DEFAULT_MODEL = 'claude-opus-5-5';
    private const DEFAULT_ENDPOINT = 'https://api.anthropic.com/v1/messages';
    private const MODELS_ENDPOINT = 'https://api.anthropic.com/v1/models';
    private const API_VERSION = '2026-10-21';
    // Claude models think before answering and thinking counts towards max_tokens,
    // so the limit must leave room for it on top of the answer itself.
    private const MIN_MAX_TOKENS = 8192;

    public function getProviderType(): string {
        return 'anthropic';
    }

    public function getDisplayName(): string {
        return 'Anthropic (Claude)';
    }

    protected function getDefaultModel(): string {
        return self::DEFAULT_MODEL;
    }

    protected function getDefaultEndpoint(): string {
        return self::DEFAULT_ENDPOINT;
    }

    /**
     * Fallback model list, used when no API key is available to ask the API
     */
    public function getAvailableModels(): array {
        return [
            'claude-opus-5-5' => 'Claude Opus 5.5',
            'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
            'claude-haiku-5-5' => 'Claude Haiku 5.5',
            'claude-fable-5-1' => 'Claude Fable 5.1'
        ];
    }

    /**
     * Get the models the configured API key can use, straight from the Models API
     */
    public function fetchAvailableModels(): array {
        if (empty($this->apiKey)) {
            return $this->getAvailableModels();
        }

        $response = $this->makeApiRequest(self::MODELS_ENDPOINT . '?limit=100', [], 'GET');
        $models = [];
        foreach ($response['data'] ?? [] as $model) {
            if (!empty($model['id'])) {
                $models[$model['id']] = $model['display_name'] ?? $model['id'];
            }
        }
        return $models;
    }

    /**
     * Check connectivity and the API key through the Models API, which consumes no tokens
     */
    public function isHealthy(): bool {
        try {
            $response = $this->makeApiRequest(self::MODELS_ENDPOINT . '?limit=1', [], 'GET');
            return isset($response['data']) && is_array($response['data']);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Make API request to Anthropic
     */
    protected function makeApiRequest(string $endpoint, array $data, string $method = 'POST'): array {
        $headers = [
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: ' . self::API_VERSION
        ];

        $curlOptions = [
            CURLOPT_URL => $endpoint ?: self::DEFAULT_ENDPOINT,
            CURLOPT_RETURNTRANSFER => true,
            // Reasoning over a long document routinely takes more than a minute
            CURLOPT_TIMEOUT => 180,
            CURLOPT_SSL_VERIFYPEER => true
        ];

        if ($method === 'POST') {
            $jsonData = json_encode($data);
            if ($jsonData === false) {
                throw new Exception('JSON encoding failed: ' . json_last_error_msg());
            }
            $curlOptions[CURLOPT_POST] = true;
            $curlOptions[CURLOPT_POSTFIELDS] = $jsonData;
            $headers[] = 'Content-Type: application/json';
        } else {
            $curlOptions[CURLOPT_HTTPGET] = true;
        }
        $curlOptions[CURLOPT_HTTPHEADER] = $headers;

        $ch = curl_init();
        curl_setopt_array($ch, $curlOptions);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("cURL error: " . $error);
        }

        $decodedResponse = json_decode($response, true);

        if ($httpCode !== 200) {
            $errorMessage = $decodedResponse['error']['message'] ?? "HTTP error: " . $httpCode;
            throw new Exception("Anthropic API error: " . $errorMessage);
        }

        if (!is_array($decodedResponse)) {
            throw new Exception("Invalid JSON response from Anthropic API");
        }

        if (isset($decodedResponse['usage'])) {
            // logApiUsage() reads OpenAI's field names. Thinking is billed as
            // output and not reported separately, so it stays in output_tokens.
            $usage = $decodedResponse['usage'];
            $this->logApiUsage($data['model'] ?? $this->modelName, [
                'prompt_tokens' => ($usage['input_tokens'] ?? 0)
                    + ($usage['cache_creation_input_tokens'] ?? 0) + ($usage['cache_read_input_tokens'] ?? 0),
                'completion_tokens' => $usage['output_tokens'] ?? 0,
            ]);
        }

        return $decodedResponse;
    }

    /**
     * Build a Messages API request
     *
     * @param string $system System prompt
     * @param string $prompt User prompt
     * @param int $maxTokens Requested output limit
     * @param array|null $schema JSON schema the answer must follow, if any
     * @param array $options May include 'document', a PDF to send along
     */
    protected function buildMessagesRequest(string $system, string $prompt, int $maxTokens, ?array $schema = null, array $options = []): array {
        $request = [
            'model' => $this->modelName,
            'max_tokens' => max(self::MIN_MAX_TOKENS, $maxTokens),
            'system' => $system,
            'messages' => [
                ['role' => 'user', 'content' => $this->buildUserContent($prompt, $options)]
            ]
        ];
        if ($schema) {
            $request['output_config'] = ['format' => ['type' => 'json_schema', 'schema' => $schema]];
        }
        return $request;
    }

    /**
     * Content of the user message: the prompt, preceded by the PDF in
     * $options['document'] if any, as a Messages API document block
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
                ],
                'title' => $options['document']['filename'] ?? null
            ],
            [
                'type' => 'text',
                'text' => $prompt
            ]
        ];
    }

    /**
     * Get a JSON object from the model
     */
    public function completeJSON(string $instructions, string $prompt, array $options = []): array {
        $this->checkUsable();
        $response = $this->makeApiRequest($this->getDefaultEndpoint(), $this->buildMessagesRequest(
            $instructions . "\n\nRespond only with a valid raw JSON object, without markdown formatting or any text around it.",
            $prompt,
            $options['max_tokens'] ?? 0,
            null,
            $options
        ));

        $data = json_decode($this->extractJsonObject($this->extractResponseText($response)), true);
        if (!is_array($data)) {
            throw new Exception("Invalid JSON format in Anthropic response");
        }
        return $data;
    }

    /**
     * Get the text of a Messages API response
     */
    protected function extractResponseText(array $apiResponse): string {
        $stopReason = $apiResponse['stop_reason'] ?? '';
        if ($stopReason === 'refusal') {
            throw new Exception("The model declined to answer this request");
        }
        if ($stopReason === 'max_tokens') {
            throw new Exception("The response was cut off because it reached the output limit");
        }

        $text = '';
        foreach ($apiResponse['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'];
            }
        }
        if ($text === '') {
            throw new Exception("Invalid response format from Anthropic");
        }
        return $text;
    }

    /**
     * Get the JSON object out of a free-form answer, dropping any code fence or text around it
     */
    protected function extractJsonObject(string $text): string {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return trim($text);
        }
        return substr($text, $start, $end - $start + 1);
    }

    /**
     * Build API request for question generation
     */
    protected function buildApiRequest(string $prompt, array $options): array {
        $questionSchema = [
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
            'required' => ['question', 'type', 'difficulty', 'options', 'correct_answer', 'correct_answer_index', 'explanation'],
            'additionalProperties' => false
        ];
        $schema = [
            'type' => 'object',
            'properties' => [
                'questions' => ['type' => 'array', 'items' => $questionSchema]
            ],
            'required' => ['questions'],
            'additionalProperties' => false
        ];

        return $this->buildMessagesRequest(
            'You are an educational assistant that generates high-quality questions for learning assessment.',
            $prompt,
            ($options['question_count'] ?? 5) * 1000,
            $schema,
            $options
        );
    }

    /**
     * Format Anthropic response into OpenEclass question format
     */
    protected function formatQuestionsResponse(array $apiResponse, array $options): array {
        $questionsData = json_decode($this->extractResponseText($apiResponse), true);

        if (!$questionsData || !isset($questionsData['questions'])) {
            throw new Exception("Invalid JSON format in Anthropic response");
        }

        $formattedQuestions = [];
        foreach ($questionsData['questions'] as $question) {
            $formattedQuestions[] = $this->formatSingleQuestion($question);
        }

        return $formattedQuestions;
    }

    /**
     * Evaluate a text response using AI
     *
     * The answer is returned in the Chat Completions shape that callers read
     * (choices[0].message.content), with the content being a JSON object.
     */
    public function evaluateText(string $prompt, array $options = []): array {
        $requestData = $this->buildMessagesRequest(
            'You are an educational assessment assistant that evaluates student responses fairly and consistently. ' .
            'Respond only with a valid raw JSON object, without markdown formatting or any text around it.',
            $prompt,
            $options['max_tokens'] ?? 0,
            null,
            $options
        );

        $response = $this->makeApiRequest($this->getDefaultEndpoint(), $requestData);

        return [
            'model' => $response['model'] ?? $this->modelName,
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => $this->extractJsonObject($this->extractResponseText($response))
                    ]
                ]
            ],
            'usage' => $response['usage'] ?? []
        ];
    }

    /**
     * Extract course data from content (syllabus text or manual prompt)
     */
    public function extractCourseData(string $content, string $contentType = 'prompt', array $options = []): array {
        $schema = $this->toOutputSchema($this->getCourseExtractionToolDefinition()['function']['parameters']);

        $requestData = $this->buildMessagesRequest(
            $this->buildCourseExtractionSystemPrompt($contentType),
            $this->buildCourseExtractionPrompt($content, $contentType, $options),
            $options['max_tokens'] ?? 0,
            $schema
        );

        $response = $this->makeApiRequest($this->getDefaultEndpoint(), $requestData);
        $courseJson = $this->extractResponseText($response);

        // Reuse the shared course data formatting, which reads the function call shape
        return $this->formatCourseDataFunctionResponse([
            'choices' => [
                ['message' => ['tool_calls' => [['function' => ['arguments' => $courseJson]]]]]
            ]
        ], $options);
    }

    /**
     * Adapt a JSON schema to what structured outputs accept: no length, pattern
     * or numeric range constraints, and no additional properties on objects
     */
    protected function toOutputSchema(array $schema): array {
        foreach (['minLength', 'maxLength', 'pattern', 'minimum', 'maximum', 'multipleOf'] as $unsupported) {
            unset($schema[$unsupported]);
        }
        if (($schema['type'] ?? '') === 'object') {
            $schema['additionalProperties'] = false;
            foreach ($schema['properties'] ?? [] as $name => $property) {
                $schema['properties'][$name] = $this->toOutputSchema($property);
            }
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = $this->toOutputSchema($schema['items']);
        }
        return $schema;
    }
}
