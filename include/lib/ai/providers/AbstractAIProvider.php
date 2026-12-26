<?php

require_once dirname(__DIR__) . '/AIProviderInterface.php';

/**
 * Abstract base class for AI providers
 * Provides common functionality and structure for all AI providers
 */
abstract class AbstractAIProvider implements AIProviderInterface {

    protected $apiKey;
    protected $modelName;
    protected $endpointUrl;
    protected $enabled;
    protected $providerConfig;
    protected $aiModule = null;

    /**
     * Constructor
     *
     * @param array $config Provider configuration
     */
    public function __construct(array $config = []) {
        $this->apiKey = $config['api_key'] ?? '';
        $this->modelName = $config['model_name'] ?? $this->getDefaultModel();
        $this->endpointUrl = $config['endpoint_url'] ?? $this->getDefaultEndpoint();
        $this->enabled = $config['enabled'] ?? true;
        $this->providerConfig = $config;

    }

    /**
     * Get the model name for this provider
     *
     * @return string Model name
     */
    public function getModelName(): string {
        return $this->modelName;
    }


    /**
     * Get the default model for this provider
     *
     * @return string Default model name
     */
    abstract protected function getDefaultModel(): string;

    /**
     * Get the default API endpoint for this provider
     *
     * @return string Default endpoint URL
     */
    abstract protected function getDefaultEndpoint(): string;

    /**
     * Make an API request to the provider
     *
     * @param string $endpoint API endpoint
     * @param array $data Request data
     * @param string $method HTTP method
     * @return array Response data
     * @throws Exception On API errors
     */
    abstract protected function makeApiRequest(string $endpoint, array $data, string $method = 'POST'): array;

    /**
     * Format the response from the API into OpenEclass question format
     *
     * @param array $apiResponse Raw API response
     * @param array $options Original request options
     * @return array Formatted questions
     */
    abstract protected function formatQuestionsResponse(array $apiResponse, array $options): array;

    /**
     * Get the models the configured API key can use, asking the provider's API
     * where the provider supports it. Falls back to the built-in list.
     *
     * @return array Model ids mapped to display names
     * @throws Exception On API errors
     */
    public function fetchAvailableModels(): array {
        return $this->getAvailableModels();
    }

    /**
     * Generate questions from content
     *
     * @param string $content Source content
     * @param array $options Generation options
     * @return array Generated questions
     */
    public function generateQuestions(string $content, array $options = []): array {
        $this->checkUsable();
        if (!empty($options['document']) and !$this->supportsDocumentInput()) {
            throw new Exception("Document input is not supported by the " . $this->getProviderType() . " provider");
        }

        $options = $this->prepareQuestionOptions($options);
        $prompt = $this->buildQuestionGenerationPrompt($content, $options);
        $requestData = $this->buildApiRequest($prompt, $options);

        try {
            $response = $this->makeApiRequest($this->endpointUrl, $requestData);
            return $this->formatQuestionsResponse($response, $options);
        } catch (Exception $e) {
            error_log("AI Provider Error ({$this->getProviderType()}): " . $e->getMessage());
            throw new Exception("Failed to generate questions: " . $e->getMessage());
        }
    }

    /**
     * Generate a single question
     *
     * @param string $content Source content
     * @param string $questionType Type of question
     * @param string $difficulty Difficulty level
     * @return array Single question
     */
    public function generateSingleQuestion(string $content, string $questionType = 'multiple_choice', string $difficulty = 'medium'): array {
        $options = [
            'question_count' => 1,
            'difficulty' => $difficulty,
            'question_types' => [$questionType]
        ];

        $questions = $this->generateQuestions($content, $options);
        return !empty($questions) ? $questions[0] : [];
    }

    /**
     * Validate API key by making a test request
     *
     * @return bool True if valid
     */
    public function validateApiKey(): bool {
        if (empty($this->apiKey)) {
            return false;
        }

        try {
            return $this->isHealthy();
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * @brief Fill in the default question generation options
     * @param array $options Generation options given by the caller
     * @return array
     */
    protected function prepareQuestionOptions(array $options): array {
        return array_merge([
            'question_count' => 5,
            'difficulty' => 'medium',
            'question_types' => ['multiple_choice'],
            'language' => 'el' // Greek by default for OpenEclass
        ], $options);
    }

    /**
     * Build the prompt for question generation
     *
     * @param string $content Source content
     * @param array $options Generation options
     * @return string Generated prompt
     */
    protected function buildQuestionGenerationPrompt(string $content, array $options): string {
        $questionTypes = implode(', ', $options['question_types']);
        $difficulty = $options['difficulty'];
        $count = $options['question_count'];
        $language = $options['language'] === 'el' ? 'Greek' : 'English';
        if ($content === '' and !empty($options['document'])) {
            $contentSection = empty($options['document']['pages'])
                ? "Content: the attached document.\n\n"
                : "Content: pages {$options['document']['pages']} of the attached document. Ignore the other pages.\n\n";
        } else {
            $contentSection = "Content:\n{$content}\n\n";
        }

        return "Generate {$count} educational questions in {$language} based on the following content. " .
               "Question types: {$questionTypes}. Difficulty level: {$difficulty}.\n\n" .
               $contentSection .
               "IMPORTANT Rules for output:\n" .
               "- For multiple choice: options must be an array of strings (e.g. [\"Option A\", \"Option B\", \"Option C\", \"Option D\"]), and correct_answer_index must be the 0-based integer index of the correct option (e.g. 0, 1, 2, 3).\n" .
               "- For true/false: options must be [\"False\", \"True\"], and correct_answer_index must be 0 for False or 1 for True.\n" .
               "- For fill-in-the-blanks: in question text, use [correct_answer] format where correct_answer is inside brackets (e.g., 'Athens is the capital of [Greece]'), and options must be an array containing the blank answers.\n" .
               "- Respond ONLY with a valid raw JSON object. Do not include any comments (no // comments), markdown formatting, or surrounding conversation.\n\n" .
               "Structure:\n" .
               "{\n" .
               "  \"questions\": [\n" .
               "    {\n" .
               "      \"question\": \"The question text\",\n" .
               "      \"type\": \"multiple_choice\",\n" .
               "      \"difficulty\": \"medium\",\n" .
               "      \"options\": [\"Option A\", \"Option B\", \"Option C\", \"Option D\"],\n" .
               "      \"correct_answer\": \"Option A\",\n" .
               "      \"correct_answer_index\": 0,\n" .
               "      \"explanation\": \"Explanation of the correct answer\"\n" .
               "    }\n" .
               "  ]\n" .
               "}";
    }

    /**
     * Build the API request data structure
     *
     * @param string $prompt The generated prompt
     * @param array $options Request options
     * @return array API request data
     */
    abstract protected function buildApiRequest(string $prompt, array $options): array;

    /**
     * Get configuration value with fallback
     *
     * @param string $key Configuration key
     * @param mixed $default Default value
     * @return mixed Configuration value
     */
    protected function getConfig(string $key, $default = null) {
        return $this->providerConfig[$key] ?? $default;
    }

    /**
     * @brief Check that the provider can be sent requests
     * @throws Exception if it is disabled or has no API key
     */
    protected function checkUsable(): void {
        global $langAPIKeyNotConfigured, $langProviderDisabled;

        if (!$this->enabled) {
            throw new Exception($langProviderDisabled);
        }
        if (empty($this->apiKey)) {
            throw new Exception($langAPIKeyNotConfigured);
        }
    }

    /**
     * @brief Whether generateQuestions() can read a PDF passed as $options['document']
     * @return bool
     */
    public function supportsDocumentInput(): bool {
        return false;
    }

    /**
     * @brief Set the AI module (AI_MODULE_*) this provider is used for, recorded with its usage
     * @param int $ai_module
     */
    public function setAIModule(int $ai_module): void {
        $this->aiModule = $ai_module;
    }

    /**
     * @brief Record the tokens used by an API request in ai_usage_log, for the current user and course.
     * A provider built from a user's own key (ai_user_provider row) is recorded as such.
     * @param string $model Model the request was sent to
     * @param array $usage The response's usage block (OpenAI-compatible field names)
     */
    protected function logApiUsage(string $model, array $usage) {
        $user_key = isset($this->providerConfig['user_id']);
        try {
            Database::get()->query("INSERT INTO ai_usage_log
                    (user_id, course_id, ai_module, provider_id, user_key, provider_type, model_name, input_tokens, output_tokens, reasoning_tokens)
                    VALUES (?d, ?d, ?d, ?d, ?d, ?s, ?s, ?d, ?d, ?d)",
                $GLOBALS['uid'] ?? null,
                $GLOBALS['course_id'] ?? null,
                $this->aiModule,
                $user_key ? null : ($this->providerConfig['id'] ?? null),
                $user_key ? 1 : 0,
                $this->getProviderType(),
                $model,
                $usage['prompt_tokens'] ?? 0,
                $usage['completion_tokens'] ?? 0,
                $usage['completion_tokens_details']['reasoning_tokens'] ?? 0);
        } catch (Exception $e) {
            // Usage tracking must never break the AI call itself
            error_log("Failed to log AI usage: " . $e->getMessage());
        }
    }

    /**
     * @brief Send a JSON request with cURL and decode the JSON response
     * @param string $url Request URL
     * @param array $headers Provider headers (authentication, version etc.)
     * @param array $data Request body, sent JSON-encoded for POST requests
     * @param string $method POST or GET
     * @param int $timeout Request timeout in seconds
     * @param string $errorLabel Name of the API in error messages (e.g. 'OpenAI API')
     * @return array Decoded response
     * @throws Exception On cURL, HTTP or JSON errors
     */
    protected function sendJsonRequest(string $url, array $headers, array $data, string $method, int $timeout, string $errorLabel): array {
        $curlOptions = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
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

        if ($error) {
            throw new Exception("cURL error: " . $error);
        }

        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            $errorMessage = $errorData['error']['message'] ?? ($errorData['message'] ?? ("HTTP error: " . $httpCode));
            throw new Exception("{$errorLabel} error: " . $errorMessage);
        }

        $decodedResponse = json_decode($response, true);
        if (!$decodedResponse) {
            throw new Exception("Invalid JSON response from {$errorLabel}");
        }
        return $decodedResponse;
    }

    /**
     * Decode a JSON object from model output that may wrap it in code fences or
     * text, or contain comments and trailing commas
     *
     * @param string $raw Model output
     * @return array|null The decoded object, null if none could be found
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

    /**
     * Format a single question into an OpenEclass format
     *
     * @param array $questionData Question as returned by the model
     * @return array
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
     *
     * @param string $aiType Question type as returned by the model
     * @return string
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
     *
     * @param string $contentType 'syllabus' or 'prompt'
     * @return string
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
     *
     * @param string $content Syllabus text or course requirements
     * @param string $contentType 'syllabus' or 'prompt'
     * @param array $options Extraction options
     * @return string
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
     *
     * @return array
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
     * Structured output schema for generated questions, as described in buildQuestionGenerationPrompt()
     */
    protected static function questionsSchema(): array {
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
     * Adapt a JSON Schema to structured outputs: objects closed with additionalProperties false,
     * and no numeric or string-length constraints, which structured outputs don't support
     * (AICourseExtractionService validates and sanitizes those fields)
     */
    protected static function toStructuredOutputSchema(array $schema): array {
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
     * Format course data decoded from a model response according to OpenEclass requirements
     *
     * @param array $courseData Decoded course data
     * @return array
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
     * Default implementation of completeJSON
     * Concrete providers should override this method
     *
     * @param string $instructions System instructions
     * @param string $prompt The request
     * @param array $options Request options
     * @return array The decoded JSON object
     * @throws Exception If not implemented by concrete provider
     */
    public function completeJSON(string $instructions, string $prompt, array $options = []): array {
        throw new Exception("JSON completion not implemented for " . $this->getProviderType() . " provider");
    }

    /**
     * Default implementation of evaluateText
     * Concrete providers should override this method
     *
     * @param string $prompt The evaluation prompt
     * @param array $options Request options
     * @return array AI response data
     * @throws Exception If not implemented by concrete provider
     */
    public function evaluateText(string $prompt, array $options = []): array {
        throw new Exception("Text evaluation not implemented for " . $this->getProviderType() . " provider");
    }

    /**
     * Default implementation of generateImage
     * Concrete providers supporting image generation should override this method
     *
     * @param string $prompt Prompt describing the image
     * @param array $options Options (model, size, quality)
     * @return string Binary image data
     * @throws Exception If not implemented by concrete provider
     */
    public function generateImage(string $prompt, array $options = []): string {
        throw new Exception("Image generation is not supported by the " . $this->getProviderType() . " provider");
    }

    /**
     * Default implementation of extractCourseData
     * Concrete providers supporting course data extraction should override this method
     *
     * @param string $content The source content (syllabus text or course description prompt)
     * @param string $contentType Type of content ('syllabus' or 'prompt')
     * @param array $options Configuration options for extraction
     * @return array Extracted course data formatted for OpenEclass
     * @throws Exception If not implemented by concrete provider
     */
    public function extractCourseData(string $content, string $contentType = 'prompt', array $options = []): array {
        throw new Exception("Course data extraction is not supported by the " . $this->getProviderType() . " provider");
    }
}
