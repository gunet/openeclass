<?php

require_once __DIR__ . '/AbstractAIProvider.php';

/**
 * Google Gemini Provider implementation for OpenEclass AI integration
 */
class GeminiProvider extends AbstractAIProvider {

    private const DEFAULT_MODEL = 'gemini-3.8-flash';
    private const DEFAULT_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private const MAX_OUTPUT_TOKENS = 16000;
    // Finish reasons of a response the model or its safety filters declined
    private const BLOCKED_FINISH_REASONS = ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'ESCALATION'];
    private const JSON_ONLY_INSTRUCTION = "\n\nRespond with the JSON object only, without code fences or any other text.";


    public function getProviderType(): string {
        return 'gemini';
    }

    public function getDisplayName(): string {
        return 'Google Gemini';
    }

    protected function getDefaultModel(): string {
        return self::DEFAULT_MODEL;
    }

    protected function getDefaultEndpoint(): string {
        return self::DEFAULT_ENDPOINT;
    }

    public function getAvailableModels(): array {
        return [
            'gemini-3.8-flash' => 'Gemini 3.8 Flash',
            'gemini-4-carbon' => 'Gemini 4 Carbon',
            'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite'
        ];
    }

    /**
     * Gemini models read PDF files sent as an inline data part
     */
    public function supportsDocumentInput(): bool {
        return true;
    }

    /**
     * Check if the Gemini service is healthy
     */
    public function isHealthy(): bool {
        try {
            $response = $this->makeApiRequest($this->getBaseEndpoint(), [], 'GET');
            return isset($response['models']) && is_array($response['models']);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Models collection URL: the configured endpoint (e.g. of a proxy), without a
     * trailing {model}:generateContent if a full request URL was configured
     */
    private function getBaseEndpoint(): string {
        $endpoint = $this->endpointUrl ?: self::DEFAULT_ENDPOINT;
        $base = preg_replace('#/[^/]+:generateContent/?$#', '', $endpoint);
        return rtrim($base ?? $endpoint, '/');
    }

    /**
     * generateContent URL of the configured model, or the configured endpoint as is
     * if it already is a generateContent URL
     */
    private function getGenerateEndpoint(): string {
        $endpoint = $this->endpointUrl ?: self::DEFAULT_ENDPOINT;
        if (strpos($endpoint, ':generateContent') !== false) {
            return $endpoint;
        }
        return rtrim($endpoint, '/') . '/' . rawurlencode($this->modelName) . ':generateContent';
    }

    /**
     * Make API request to Gemini
     */
    protected function makeApiRequest(string $endpoint, array $data, string $method = 'POST'): array {
        
        $headers = ['x-goog-api-key: ' . $this->apiKey];
        $decodedResponse = $this->sendJsonRequest($endpoint, $headers, $data, $method, 180, 'Gemini API');

        if (isset($decodedResponse['usageMetadata'])) {
            $this->logApiUsage($decodedResponse['modelVersion'] ?? $this->modelName, $this->normalizeUsage($decodedResponse['usageMetadata']));
        }

        return $decodedResponse;
    }

    /**
     * Usage block in the OpenAI-compatible field names logApiUsage() reads.
     * Thinking is reported apart from candidatesTokenCount and billed as output.
     */
    private function normalizeUsage(array $usage): array {
        $thoughts = $usage['thoughtsTokenCount'] ?? 0;
        return [
            'prompt_tokens' => $usage['promptTokenCount'] ?? 0,
            'completion_tokens' => ($usage['candidatesTokenCount'] ?? 0) + $thoughts,
            'completion_tokens_details' => ['reasoning_tokens' => $thoughts]
        ];
    }

    /**
     * generateContent request with system instructions and one user turn, asking for a JSON response
     *
     * @param string $system System instructions
     * @param array $parts Parts of the user turn
     * @param array|null $schema JSON Schema the response must conform to, if any
     */
    private function buildGenerateRequest(string $system, array $parts, ?array $schema = null): array {
        $textFormat = ['mimeType' => 'APPLICATION_JSON'];
        if ($schema !== null) {
            $textFormat['schema'] = $schema;
        }

        // No temperature, as with the other providers: current models are tuned for the default
        return [
            'systemInstruction' => [
                'parts' => [['text' => $system]]
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts
                ]
            ],
            'generationConfig' => [
                'maxOutputTokens' => self::MAX_OUTPUT_TOKENS,
                'responseFormat' => ['text' => $textFormat]
            ]
        ];
    }

    /**
     * Build API request for Gemini format
     */
    protected function buildApiRequest(string $prompt, array $options): array {
        return $this->buildGenerateRequest(
            'You are an educational assistant that generates high-quality questions for learning assessment. Always respond with valid JSON format.',
            $this->buildUserParts($prompt, $options),
            self::questionsSchema()
        );
    }

    /**
     * Parts of the user turn: the prompt, preceded by the PDF in $options['document'] if any
     */
    protected function buildUserParts(string $prompt, array $options): array {
        $parts = [];
        if (!empty($options['document'])) {
            $parts[] = [
                'inlineData' => [
                    'mimeType' => 'application/pdf',
                    'data' => base64_encode($options['document']['data'])
                ]
            ];
        }
        $parts[] = ['text' => $prompt];
        return $parts;
    }

    /**
     * Text of a generateContent response: the text parts of its first candidate, without thought parts
     *
     * @throws Exception if the request or response was blocked, cut off or ended unexpectedly
     */
    protected function getResponseText(array $response): string {
        if (!empty($response['promptFeedback']['blockReason'])) {
            throw new Exception("The Gemini model declined the request");
        }
        if (empty($response['candidates'][0])) {
            throw new Exception("No response returned from Gemini API");
        }

        $candidate = $response['candidates'][0];
        $finishReason = $candidate['finishReason'] ?? '';
        if (in_array($finishReason, self::BLOCKED_FINISH_REASONS, true)) {
            throw new Exception("The Gemini model declined the request");
        }
        if ($finishReason === 'MAX_TOKENS' || $finishReason === 'CONTINUATION') {
            throw new Exception("The Gemini response was cut off at the output token limit");
        }
        // Any other reason (e.g. LANGUAGE, OTHER, MALFORMED_RESPONSE) means the output is unusable
        if (!in_array($finishReason, ['', 'STOP', 'FINISH_REASON_UNSPECIFIED'], true)) {
            throw new Exception("The Gemini response ended unexpectedly (" . $finishReason . ")");
        }

        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (empty($part['thought']) && isset($part['text'])) {
                $text .= $part['text'];
            }
        }
        return $text;
    }

    /**
     * Get a JSON object from the model
     */
    public function completeJSON(string $instructions, string $prompt, array $options = []): array {
        $this->checkUsable();
        $response = $this->makeApiRequest($this->getGenerateEndpoint(),
            $this->buildGenerateRequest($instructions, $this->buildUserParts($prompt . self::JSON_ONLY_INSTRUCTION, $options)));

        $data = $this->decodeJSONObject($this->getResponseText($response));
        if ($data === null) {
            throw new Exception("Invalid JSON format in Gemini response");
        }
        return $data;
    }

    /**
     * Generate questions from content
     *
     * Same as the parent, except that the request goes to the model's generateContent
     * URL, which the parent's single endpoint can't express
     */
    public function generateQuestions(string $content, array $options = []): array {
        $this->checkUsable();
        $options = $this->prepareQuestionOptions($options);
        $requestData = $this->buildApiRequest($this->buildQuestionGenerationPrompt($content, $options), $options);

        try {
            $response = $this->makeApiRequest($this->getGenerateEndpoint(), $requestData);
            return $this->formatQuestionsResponse($response, $options);
        } catch (Exception $e) {
            error_log("AI Provider Error ({$this->getProviderType()}): " . $e->getMessage());
            throw new Exception("Failed to generate questions: " . $e->getMessage());
        }
    }

    /**
     * Format Gemini response into OpenEclass question format
     */
    protected function formatQuestionsResponse(array $apiResponse, array $options): array {
        $questionsData = $this->decodeJSONObject($this->getResponseText($apiResponse));

        if (!$questionsData || !isset($questionsData['questions']) || !is_array($questionsData['questions'])) {
            throw new Exception("Invalid JSON format in Gemini response");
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
     * Evaluate a text response using AI
     *
     * The result is returned in the OpenAI response shape (choices[0].message.content
     * holding the JSON text), which AIExerciseEvaluationService reads.
     * Options temperature and response_format are not used: the request always asks for JSON.
     *
     * @param string $prompt The evaluation prompt
     * @param array $options Request options
     * @return array AI response data
     */
    public function evaluateText(string $prompt, array $options = []): array {
        $this->checkUsable();
        $response = $this->makeApiRequest($this->getGenerateEndpoint(), $this->buildGenerateRequest(
            'You are an educational assessment assistant that evaluates student responses fairly and consistently. Always respond with valid JSON format.',
            $this->buildUserParts($prompt . self::JSON_ONLY_INSTRUCTION, [])));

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
        $response = $this->makeApiRequest($this->getGenerateEndpoint(), $this->buildGenerateRequest(
            $this->buildCourseExtractionSystemPrompt($contentType),
            $this->buildUserParts($this->buildCourseExtractionPrompt($content, $contentType, $options), []),
            self::toStructuredOutputSchema($this->getCourseDataSchema())
        ));

        $courseData = $this->decodeJSONObject($this->getResponseText($response));
        if (!$courseData) {
            throw new Exception("Invalid JSON format in Gemini course data response");
        }
        return $this->formatCourseData($courseData);
    }

}
