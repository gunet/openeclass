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

        // Set default options
        $options = array_merge([
            'question_count' => 5,
            'difficulty' => 'medium',
            'question_types' => ['multiple_choice'],
            'language' => 'el' // Greek by default for OpenEclass
        ], $options);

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
}
