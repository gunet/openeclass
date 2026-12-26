<?php

require_once dirname(__DIR__) . '/AIProviderFactory.php';
require_once __DIR__ . '/AIDocumentService.php';

/**
 * Main AI Service class for OpenEclass
 * Orchestrates AI functionality across different modules
 */
class AIService {

    private $primaryProvider;
    public $courseId;
    public $userId;

    /**
     * Constructor
     *
     * @param int|null $courseId Current course ID
     * @param int|null $userId Current user ID
     */
    public function __construct(?int $courseId = null, ?int $userId = null) {
        $this->courseId = $courseId;
        $this->userId = $userId;
        $this->primaryProvider = AIProviderFactory::getPrimaryProvider();
    }

    /**
     * Check if AI functionality is available
     *
     * @return bool True if AI is available and configured
     */
    public function isAvailable(): bool {
        return ($this->primaryProvider !== null && AIProviderFactory::hasEnabledProviders())
            || self::getUserProviderConfig($this->userId) !== null;
    }

    /**
     * Check if AI is enabled for the current course
     * TODO: Implement course-specific AI permissions when admin system is ready
     *
     * @return bool True if AI is enabled for the current course
     */
    public function isEnabledForCourse($ai_module_id): bool {
        return $this->getModuleProviderConfig($ai_module_id) !== null;
    }

    /**
     * @brief Find the provider for an AI module in the current course.
     * The module must be enabled for the course. An institutional provider that
     * covers one of the course's hierarchy nodes is preferred; otherwise the
     * current user's own provider is used, if they have one -- except for the
     * AI assistants, whose requests come from no user (GET /api/v2/ai/providers).
     * @param int $ai_module_id
     * @return object|null ai_providers or ai_user_provider row
     */
    public function getModuleProviderConfig(int $ai_module_id): ?object {
        return self::resolveModuleProvider($ai_module_id, $this->courseId, $this->userId);
    }

    /**
     * @brief getModuleProviderConfig() for a given course and user, without
     * building an AIService (which instantiates the enabled providers).
     * @param int $ai_module_id
     * @param int|null $course_id
     * @param int|null $user_id
     * @return object|null ai_providers or ai_user_provider row
     */
    public static function resolveModuleProvider(int $ai_module_id, ?int $course_id, ?int $user_id = null): ?object {
        $q = Database::get()->queryArray("SELECT ai_modules.id AS ai_module, all_courses, ai_providers.*
                    FROM ai_modules
                    LEFT JOIN ai_providers ON ai_modules.ai_provider_id = ai_providers.id
                    WHERE ai_module_id = ?d
                    ORDER BY ai_modules.id", $ai_module_id);
        $q = array_filter($q, function ($row) use ($course_id) {
            return $row->all_courses or
                Database::get()->querySingle("SELECT 1 FROM ai_courses WHERE course_id = ?d AND ai_module = ?d", $course_id, $row->ai_module);
        });

        if (!$q) {
            return null;
        }
        $institutional = array_filter($q, function ($row) {
            return $row->id and $row->enabled;
        });
        $config = self::selectProviderForCourse($institutional, $course_id);
        if ($config or in_array($ai_module_id, AI_ASSISTANT_MODULES)) {
            return $config;
        }
        return self::getUserProviderConfig($user_id);
    }

    /**
     * @brief Get a user's own AI provider, if they have one and the admin allows it
     * @param int|null $user_id
     * @return object|null ai_user_provider row
     */
    public static function getUserProviderConfig(?int $user_id): ?object {
        if (!$user_id or !get_config('ai_user_keys', 1)) {
            return null;
        }
        return Database::get()->querySingle("SELECT * FROM ai_user_provider WHERE user_id = ?d", $user_id) ?: null;
    }

    /**
     * @brief Get a provider instance for an AI module in the current course
     * @param int $ai_module_id
     * @return AIProviderInterface|null
     */
    public function getModuleProvider(int $ai_module_id): ?AIProviderInterface {
        $config = $this->getModuleProviderConfig($ai_module_id);
        if (!$config) {
            return null;
        }
        $provider = AIProviderFactory::create($config->provider_type, (array) $config);
        $provider->setAIModule($ai_module_id);
        return $provider;
    }

    /**
     * @brief Pick the provider attached to the hierarchy node closest to the course.
     * @param array $configs candidate ai_providers rows, in order of preference for ties
     * @param int|null $course_id
     * @return object|null
     */
    public static function selectProviderForCourse(array $configs, ?int $course_id): ?object {
        return self::selectProvider($configs, 'course_department', 'course', $course_id);
    }

    /**
     * @brief Pick the provider attached to the hierarchy node closest to the user.
     * @param array $configs candidate ai_providers rows, in order of preference for ties
     * @param int|null $user_id
     * @return object|null
     */
    public static function selectProviderForUser(array $configs, ?int $user_id): ?object {
        return self::selectProvider($configs, 'user_department', 'user', $user_id);
    }

    private static function selectProvider(array $configs, string $table, string $column, ?int $id): ?object {
        $best = null;
        $bestCoverage = null;
        foreach ($configs as $config) {
            $coverage = self::providerCoverage($config->id, $table, $column, $id);
            if ($coverage !== null and ($bestCoverage === null or $coverage > $bestCoverage)) {
                $best = $config;
                $bestCoverage = $coverage;
            }
        }
        return $best;
    }

    /**
     * @brief How specifically a provider covers a course or user: null if it doesn't,
     * 0 if it covers the whole platform (no nodes), otherwise the lft of the deepest
     * covering node. Covering nodes are ancestors of the same node, so a larger lft
     * means a closer ancestor.
     */
    private static function providerCoverage(int $provider_id, string $table, string $column, ?int $id): ?int {
        if (!Database::get()->querySingle("SELECT 1 FROM ai_provider_department WHERE provider = ?d", $provider_id)) {
            return 0;
        }
        if (!$id) {
            return null;
        }
        $q = Database::get()->querySingle("SELECT MAX(p.lft) AS lft FROM ai_provider_department apd
                    JOIN hierarchy p ON p.id = apd.department
                    JOIN hierarchy h ON h.lft BETWEEN p.lft AND p.rgt
                    JOIN `$table` d ON d.department = h.id
                    WHERE apd.provider = ?d AND d.`$column` = ?d", $provider_id, $id);
        return ($q and $q->lft !== null) ? intval($q->lft) : null;
    }

    /**
     * Check if user has permission to use AI features
     * TODO: Implement user permission checks when admin system is ready
     *
     * @return bool True if a user can use AI
     */
    public function canUserUseAI(): bool {
        if (!$this->isAvailable() || !$this->userId) {
            return false;
        }

        // TODO: Check user permissions from database
        // For now, allow all users if AI is available
        return true;
    }

    /**
     * Generate questions using AI
     *
     * @param string $content Source content
     * @param array $options Generation options
     * @return array Generated questions
     * @throws Exception If AI is not available or generation fails
     */
    public function generateQuestions(string $content, array $options = []): array {

        global $langAINotAvailable, $langAIUserForbidden, $langAINotEnabledCourse;

        if (!$this->isAvailable()) {
            throw new Exception("$langAINotAvailable");
        }

        if (!$this->canUserUseAI()) {
            throw new Exception("$langAIUserForbidden");
        }

        $provider = $this->getModuleProvider(AI_MODULE_QUESTION_POOL);
        if (!$provider) {
            throw new Exception("$langAINotEnabledCourse");
        }

        // Log the AI usage
        $this->logAIUsage('question_generation', [
            'content_length' => strlen($content),
            'document_size' => isset($options['document']) ? strlen($options['document']['data']) : 0,
            'options' => array_diff_key($options, ['document' => true])
        ]);

        try {
            return $provider->generateQuestions($content, $options);
        } catch (Exception $e) {
            $this->logAIError('question_generation', $e->getMessage());
            throw $e;
        }
    }

    /**
     * Whether the provider an AI module uses in this course can read a PDF itself
     *
     * @param int $ai_module_id
     * @return bool
     */
    public function canReadDocuments(int $ai_module_id): bool {
        $provider = $this->getModuleProvider($ai_module_id);
        return $provider and $provider->supportsDocumentInput();
    }

    /**
     * @brief Prepare a document for an AI request: its text when it has any, otherwise
     * (a PDF without a text layer, e.g. a scan) the PDF itself, cut down to the selected
     * pages, if the module's provider reads documents
     * @param object $file Document from AIDocumentService (path, filename, extension)
     * @param string $pages page or slide range; empty for the whole document
     * @param int $ai_module_id
     * @return array 'content' (text to send; empty when the file is sent) and 'document'
     *               (provider option or null), plus 'text_length' and 'truncated' for
     *               text, or 'read_as_file'
     */
    protected function prepareDocument(object $file, string $pages, int $ai_module_id): array {
        try {
            $text = AIDocumentService::extractText($file->path, $file->extension, $pages);
        } catch (AIDocumentNoTextException $e) {
            if ($file->extension !== 'pdf' or !$this->canReadDocuments($ai_module_id)) {
                throw $e;
            }
            $data = trim($pages) === '' ? null : AIDocumentService::getPDFPages($file->path, $pages);
            return [
                'content' => '',
                'document' => [
                    'filename' => $file->filename,
                    'data' => $data ?? file_get_contents($file->path),
                    // A file that couldn't be cut down is sent whole, with the pages to use
                    'pages' => $data === null ? $pages : ''
                ],
                'read_as_file' => true
            ];
        }

        $content = AIDocumentService::limitText($text);
        return [
            'content' => $content,
            'document' => null,
            'text_length' => mb_strlen($content),
            'truncated' => mb_strlen($content) < mb_strlen($text)
        ];
    }

    /**
     * Generate a single question using AI
     *
     * @param string $content Source content
     * @param string $questionType Type of question
     * @param string $difficulty Difficulty level
     * @return array Single-generated question
     */
    public function generateSingleQuestion(string $content, string $questionType = 'multiple_choice', string $difficulty = 'medium'): array {
        global $langAINotAvailable;

        if (!$this->isAvailable()) {
            throw new Exception("$langAINotAvailable");
        }

        return $this->primaryProvider->generateSingleQuestion($content, $questionType, $difficulty);
    }

    /**
     * Get available question types for AI generation
     *
     * @return array Array of question types with display names
     */
    public function getAvailableQuestionTypes(): array {

        global $langUniqueSelect, $langTrueFalse, $langFillBlanksTolerant;

        return [
            'multiple_choice' => $langUniqueSelect,
            'true_false' => $langTrueFalse,
            'fill_blank' => $langFillBlanksTolerant
        ];
    }

    /**
     * Get available difficulty levels
     *
     * @return array Array of difficulty levels
     */
    public function getAvailableDifficultyLevels(): array {

        global $langQuestionEasy, $langQuestionModerate, $langQuestionDifficult;

        return [
            'easy' => $langQuestionEasy,
            'medium' => $langQuestionModerate,
            'hard' => $langQuestionDifficult
        ];
    }

    /**
     * Get information on the provider an AI module uses in the current course, for display
     *
     * @param int $ai_module_id
     * @return array Provider information
     */
    public function getProviderInfo(int $ai_module_id): array {
        $provider = $this->getModuleProvider($ai_module_id);
        if (!$provider) {
            return ['name' => 'None', 'type' => 'none', 'available' => false];
        }

        return [
            'name' => $provider->getDisplayName(),
            'type' => $provider->getProviderType(),
            'available' => true,
            'models' => $provider->getAvailableModels()
        ];
    }

    /**
     * @brief Get AI services for display
     * @return array
     */
    public static function getAIServices(): array {

        global $langExercises, $langQuestionPool, $langEvaluationFreeText,
               $langCourseCreate, $langSyllabus, $langChatbotHomepage, $langChatbotCourse,
               $langQuestionnaire, $langAITextGenerator, $langAiThemeCreator, $langAiImageGenerator,
               $langLearningPaths, $langAIScormGenerator;

        return [
            AI_MODULE_QUESTION_POOL => "$langExercises - $langQuestionPool",
            AI_MODULE_FREE_TEXT_EVALUATION => "$langExercises - $langEvaluationFreeText",
            AI_MODULE_CREATE_COURSE => "$langCourseCreate - $langSyllabus (syllabus)",
            AI_MODULE_CHATBOT_HOMEPAGE => $langChatbotHomepage,
            AI_MODULE_CHATBOT_COURSE => $langChatbotCourse,
            AI_MODULE_QUESTIONNAIRE => $langQuestionnaire,
            AI_MODULE_TEXT_GENERATOR => $langAITextGenerator,
            AI_MODULE_THEME_CREATOR => $langAiThemeCreator,
            AI_MODULE_IMAGE_GENERATOR => $langAiImageGenerator,
            AI_MODULE_SCORM_GENERATOR => "$langLearningPaths - $langAIScormGenerator",
        ];
    }

    /**
     * @brief Get AI user services, that is, ai services that can be used with user's key.
     * @return array
     */
    public static function getAIUserServices(): array {

        $ai_enable_services = [];
        //$ai_available_services = AIService::getAIServices();
        //$q = Database::get()->queryArray("SELECT ai_module_id FROM ai_modules");
        $q = Database::get()->queryArray("SELECT ai_module_id FROM ai_modules WHERE ai_provider_id = 0");
        if (count($q) > 0) {
            foreach ($q as $row) {
                $ai_enable_services[] = $row->ai_module_id;
            }
        }
        return $ai_enable_services;
        //return array_diff(array_keys($ai_available_services), $ai_enable_services);
    }


    /**
     * Test AI connectivity
     *
     * @return array Test result
     */
    public function testConnection(): array {
        if (!$this->primaryProvider) {
            return ['status' => 'error', 'message' => 'No AI provider configured'];
        }

        try {
            if ($this->primaryProvider->isHealthy()) {
                return ['status' => 'success', 'message' => 'AI service is working correctly'];
            } else {
                return ['status' => 'error', 'message' => 'AI service is not responding'];
            }
        } catch (Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Set course context
     *
     * @param int $courseId Course ID
     */
    public function setCourseId(int $courseId): void {
        $this->courseId = $courseId;
    }

    /**
     * Set user context
     *
     * @param int $userId User ID
     */
    public function setUserId(int $userId): void {
        $this->userId = $userId;
    }

    /**
     * Log AI usage for monitoring and analytics
     * TODO: Implement proper database logging when admin system is ready
     *
     * @param string $action Action performed
     * @param array $metadata Additional metadata
     */
    protected function logAIUsage(string $action, array $metadata = []): void {
        // TODO: Implement database logging
        // Database::get()->query("INSERT INTO ai_usage_log (user_id, course_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)",
        //     [$this->userId, $this->courseId, $action, json_encode($metadata), date('Y-m-d H:i:s')]);

        // For now, just log to error log
        error_log("AI Usage - User: {$this->userId}, Course: {$this->courseId}, Action: {$action}, Metadata: " . json_encode($metadata));
    }

    /**
     * Log AI errors for debugging
     * TODO: Implement proper error logging when admin system is ready
     *
     * @param string $action Action that failed
     * @param string $error Error message
     */
    private function logAIError(string $action, string $error): void {
        // TODO: Implement database error logging
        // Database::get()->query("INSERT INTO ai_error_log (user_id, course_id, action, error_message, created_at) VALUES (?, ?, ?, ?, ?)",
        //     [$this->userId, $this->courseId, $action, $error, date('Y-m-d H:i:s')]);

        // For now, just log to error log
        error_log("AI Error - User: {$this->userId}, Course: {$this->courseId}, Action: {$action}, Error: {$error}");
    }
}
