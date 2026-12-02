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

        $ch = curl_init();
        $curlOptions = [
            CURLOPT_URL => $endpoint ?: self::DEFAULT_ENDPOINT,
            CURLOPT_RETURNTRANSFER => true,
            // Thinking over a long document routinely takes more than a minute
            CURLOPT_TIMEOUT => 180,
            CURLOPT_SSL_VERIFYPEER => true
        ];

        if ($method === 'POST') {
            $curlOptions[CURLOPT_POST] = true;
            $jsonData = json_encode($data);

            // Check if JSON encoding failed
            if ($jsonData === false) {
                throw new Exception('JSON encoding failed: ' . json_last_error_msg());
            }

            $curlOptions[CURLOPT_POSTFIELDS] = $jsonData;
            $headers[] = 'Content-Type: application/json';
            if (isset($data['fallbacks'])) {
                $headers[] = 'anthropic-beta: ' . self::FALLBACK_BETA;
            }
        } else {
            $curlOptions[CURLOPT_HTTPGET] = true;
        }
        $curlOptions[CURLOPT_HTTPHEADER] = $headers;

        curl_setopt_array($ch, $curlOptions);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        if ($error) {
            throw new Exception("cURL error: " . $error);
        }

        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            $errorMessage = $errorData['error']['message'] ?? "HTTP error: " . $httpCode;
            throw new Exception("Anthropic API error: " . $errorMessage);
        }

        $decodedResponse = json_decode($response, true);
        if (!$decodedResponse) {
            throw new Exception("Invalid JSON response from Anthropic API");
        }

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

    /**
     * Format a single question into an OpenEclass format
     */
    protected function formatSingleQuestion(array $questionData): array {
        $formatted = [
            'question_text' => $questionData['question'] ?? '',
            'question_type' => $this->mapQuestionType($questionData['type'] ?? 'multiple_choice'),
            'difficulty' => $questionData['difficulty'] ?? 3,
            'correct_answer' => $questionData['correct_answer'] ?? '',
            'correct_answer_index' => isset($questionData['correct_answer_index']) && is_numeric($questionData['correct_answer_index']) ? intval($questionData['correct_answer_index']) : ($questionData['correct_answer_index'] ?? null),
            'explanation' => $questionData['explanation'] ?? '',
            'provider' => $this->getProviderType(),
            'created_at' => date('Y-m-d H:i:s')
        ];

        // Handle options for multiple choice questions
        if (isset($questionData['options']) && is_array($questionData['options'])) {
            $formatted['options'] = $questionData['options'];
        }

        // Handle different question types
        switch ($formatted['question_type']) {
            case UNIQUE_ANSWER:
            case 'multiple_choice':
                if (!isset($formatted['options']) || count($formatted['options']) < 2) {
                    $formatted['options'] = ['Option A', 'Option B', 'Option C', 'Option D'];
                }
                break;

            case TRUE_FALSE:
            case 'true_false':
                // Use language-appropriate true/false labels from language files
                global $langFalse, $langTrue;
                $formatted['options'] = [$langFalse, $langTrue]; // Order: False=0, True=1
                break;
        }

        return $formatted;
    }

    /**
     * Map AI question types to OpenEclass question types
     */
    protected function mapQuestionType(string $aiType): string {
        $mapping = [
            'multiple_choice' => UNIQUE_ANSWER,
            'true_false' => TRUE_FALSE,
            'fill_blank' => FILL_IN_BLANKS_TOLERANT,
            'fill_in_blanks' => FILL_IN_BLANKS_TOLERANT,
            'essay' => FREE_TEXT,
            'short_answer' => FREE_TEXT,
            'free_text' => FREE_TEXT
        ];

        return $mapping[strtolower($aiType)] ?? UNIQUE_ANSWER;
    }

    /**
     * Build system prompt for course data extraction
     */
    protected function buildCourseExtractionSystemPrompt(string $contentType): string {
        $basePrompt = "You are an expert educational assistant that extracts structured course information for learning management systems. ";

        if ($contentType === 'syllabus') {
            $basePrompt .= "You analyze syllabus documents and extract key course information including title, description, objectives, prerequisites, and metadata.";
        } else {
            $basePrompt .= "You generate comprehensive course information based on user requirements and educational best practices.";
        }

        $basePrompt .= " Always respond with valid JSON format containing the requested course fields.";

        return $basePrompt;
    }

    /**
     * Build user prompt for course data extraction
     */
    protected function buildCourseExtractionPrompt(string $content, string $contentType, array $options): string {
        if ($contentType === 'syllabus') {
            $prompt = "Extract course information from the following syllabus content:\n\n";
            $prompt .= "SYLLABUS CONTENT:\n" . $content . "\n\n";
        } else {
            $prompt = "Generate comprehensive course information based on the following requirements:\n\n";
            $prompt .= "COURSE REQUIREMENTS:\n" . $content . "\n\n";
        }

        $prompt .= "Guidelines:\n";
        $prompt .= "- Extract information accurately from the provided content\n";
        $prompt .= "- Use proper HTML formatting in the description field\n";
        $prompt .= "- Choose appropriate view_type based on course structure\n";
        $prompt .= "- Set formvisible to 1 (registration required) as default for academic courses\n";
        $prompt .= "- Generate realistic course codes if not provided\n";
        $prompt .= "- Detect and respond in the same language as the input content\n";
        $prompt .= "- Ensure all fields are present even if extracted from context or generated\n";
        $prompt .= "- Parse syllabus sections when available: identify and extract structured information for objectives, bibliography, teaching methods, assessment, prerequisites, instructors, target group, textbooks, and additional info\n";
        $prompt .= "- Keep the main description focused on course overview, move detailed sections to syllabus_sections\n";
        $prompt .= "- Look for numbered sections like '(2) ΜΑΘΗΣΙΑΚΑ ΑΠΟΤΕΛΕΣΜΑΤΑ', '(4) ΔΙΔΑΚΤΙΚΕΣ ΜΕΘΟΔΟΙ', '(5) ΒΙΒΛΙΟΓΡΑΦΙΑ'\n";
        $prompt .= "- Also look for patterns like 'Στόχοι:', 'Βιβλιογραφία:', 'Αξιολόγηση:', 'Μέθοδοι:', 'Προαπαιτούμενα:' in Greek content\n";
        $prompt .= "- For English content, look for 'Objectives:', 'Bibliography:', 'Assessment:', 'Methods:', 'Prerequisites:', 'Instructors:'\n";

        return $prompt;
    }

    /**
     * JSON Schema of the course data returned by extractCourseData()
     */
    protected function getCourseDataSchema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'title' => [
                    'type' => 'string',
                    'description' => 'Course title (max 255 characters)',
                    'maxLength' => 255
                ],
                'public_code' => [
                    'type' => 'string',
                    'description' => 'Course code/identifier (uppercase letters and numbers only, max 20 chars)',
                    'maxLength' => 20,
                    'pattern' => '^[A-Z0-9]*$'
                ],
                'description' => [
                    'type' => 'string',
                    'description' => 'Detailed HTML course description including objectives, content, and prerequisites'
                ],
                'prof_names' => [
                    'type' => 'string',
                    'description' => 'Instructor names if mentioned'
                ],
                'language' => [
                    'type' => 'string',
                    'description' => 'Course language code',
                    'enum' => ['el', 'en', 'fr', 'de', 'es', 'it']
                ],
                'view_type' => [
                    'type' => 'string',
                    'description' => 'Course format type',
                    'enum' => ['simple', 'units', 'activity', 'wall', 'flippedclassroom']
                ],
                'formvisible' => [
                    'type' => 'integer',
                    'description' => 'Course access level: 2=open, 1=registration required, 0=closed',
                    'enum' => [0, 1, 2]
                ],
                'course_license' => [
                    'type' => 'integer',
                    'description' => 'License type: 0=no license, 10=copyright, or CC license ID',
                    'minimum' => 0,
                    'maximum' => 10
                ],
                'keywords' => [
                    'type' => 'string',
                    'description' => 'Comma-separated relevant keywords for the course'
                ],
                'syllabus_sections' => [
                    'type' => 'object',
                    'description' => 'Structured syllabus sections parsed from the content',
                    'properties' => [
                        'objectives' => [
                            'type' => 'string',
                            'description' => 'Course learning objectives and goals'
                        ],
                        'bibliography' => [
                            'type' => 'string',
                            'description' => 'Bibliography, references, and required reading'
                        ],
                        'teaching_method' => [
                            'type' => 'string',
                            'description' => 'Teaching methods and instructional approaches'
                        ],
                        'assessment_method' => [
                            'type' => 'string',
                            'description' => 'Assessment and grading methods'
                        ],
                        'prerequisites' => [
                            'type' => 'string',
                            'description' => 'Prerequisites and prior knowledge requirements'
                        ],
                        'instructors' => [
                            'type' => 'string',
                            'description' => 'Instructor information and details'
                        ],
                        'target_group' => [
                            'type' => 'string',
                            'description' => 'Target audience and student group'
                        ],
                        'textbooks' => [
                            'type' => 'string',
                            'description' => 'Recommended textbooks and course materials'
                        ],
                        'additional_info' => [
                            'type' => 'string',
                            'description' => 'Any additional course information not covered in other sections'
                        ]
                    ]
                ]
            ],
            'required' => ['title', 'description', 'language', 'view_type', 'formvisible']
        ];
    }

    /**
     * Format course data decoded from a model response according to OpenEclass requirements
     */
    protected function formatCourseData(array $courseData): array {
        $formattedData = [
            'title' => $courseData['title'] ?? 'Untitled Course',
            'public_code' => $courseData['public_code'] ?? '',
            'description' => $courseData['description'] ?? '',
            'prof_names' => $courseData['prof_names'] ?? '',
            'language' => $courseData['language'] ?? 'en',
            'view_type' => $courseData['view_type'] ?? 'units',
            'formvisible' => intval($courseData['formvisible'] ?? 1),
            'course_license' => intval($courseData['course_license'] ?? 0),
            'keywords' => $courseData['keywords'] ?? '',
            'provider' => $this->getProviderType(),
            'generated_at' => date('Y-m-d H:i:s')
        ];

        // Add structured syllabus sections if present
        if (isset($courseData['syllabus_sections']) && is_array($courseData['syllabus_sections'])) {
            $formattedData['syllabus_sections'] = $courseData['syllabus_sections'];
        }

        return $formattedData;
    }

    /**
     * Decode a JSON object from model output that may wrap it in code fences or
     * text, or contain comments and trailing commas
     */
    protected function decodeJSONObject(string $raw): ?array {
        $content = trim($raw);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $content, $matches)) {
            $content = trim($matches[1]);
        }
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start === false or $end <= $start) {
            return null;
        }
        $content = substr($content, $start, $end - $start + 1);
        $data = json_decode($content, true);
        if (!is_array($data)) {
            $content = preg_replace(['#^\s*//.*$#m', '#/\*[\s\S]*?\*/#', '#,\s*([\}\]])#'], ['', '', '$1'], $content);
            $data = json_decode($content, true);
        }
        return is_array($data) ? $data : null;
    }

}
