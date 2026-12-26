<?php

require_once __DIR__ . '/AbstractAIProvider.php';

/**
 * OpenAI Provider implementation for OpenEclass AI integration
 * Handles communication with OpenAI's GPT models
 */
class OpenAIProvider extends AbstractAIProvider {

    private const DEFAULT_MODEL = 'gpt-6-luna';
    private const DEFAULT_ENDPOINT = 'https://api.openai.com/v1/chat/completions';
    // Reasoning models count their reasoning against this limit and reject a
    // non-default temperature, so requests set a generous limit and no temperature
    private const MAX_COMPLETION_TOKENS = 16000;


    /**
     * Get provider type identifier
     */
    public function getProviderType(): string {
        return 'openai';
    }

    /**
     * Get display name
     */
    public function getDisplayName(): string {
        return 'OpenAI (ChatGPT)';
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
     * Get available models for OpenAI
     */
    public function getAvailableModels(): array {
        return [
            'gpt-6-luna' => 'GPT-6 Luna',
            'gpt-6.1-sol' => 'GPT-6.1 Sol',
            'gpt-6-astra' => 'GPT-6 Astra',
            'gpt-5.6-terra' => 'GPT-5.6 Terra',
            'gpt-5.6-luna' => 'GPT-5.6 Luna',
            'gpt-5-mini' => 'GPT-5 Mini',
            'gpt-image-1' => 'GPT Image 1 (Image Generation)',
            'gpt-image-1-mini' => 'GPT Image 1 Mini (Image Generation)'
        ];
    }

    /**
     * OpenAI models read PDF files sent as a file content part
     */
    public function supportsDocumentInput(): bool {
        return true;
    }

    /**
     * Get the chat models the configured API key can use, straight from the Models API
     */
    public function fetchAvailableModels(): array {
        if (empty($this->apiKey)) {
            return $this->getAvailableModels();
        }

        $response = $this->makeApiRequest('https://api.openai.com/v1/models', [], 'GET');
        $models = [];
        foreach ($response['data'] ?? [] as $model) {
            $id = $model['id'] ?? '';
            // The endpoint lists every model; keep the text chat ones
            if (preg_match('/^(gpt-|chatgpt-|o\d)/', $id)
                && !preg_match('/audio|realtime|tts|transcribe|image|search|instruct|embedding|moderation/', $id)) {
                $models[$id] = $id;
            }
        }
        krsort($models);
        return $models;
    }

    /**
     * Check if OpenAI service is healthy
     */
    public function isHealthy(): bool {
        try {
            // Use models endpoint for connectivity check - simpler and doesn't consume tokens
            $response = $this->makeApiRequest('https://api.openai.com/v1/models', [], 'GET');
            return isset($response['data']) && is_array($response['data']);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Make API request to OpenAI
     */
    protected function makeApiRequest(string $endpoint, array $data, string $method = 'POST'): array {
        // Reasoning over a long document routinely takes more than a minute
        $decodedResponse = $this->sendJsonRequest($endpoint, ['Authorization: Bearer ' . $this->apiKey], $data, $method, 180, 'OpenAI API');

        if (isset($decodedResponse['usage'])) {
            $this->logApiUsage($data['model'] ?? $this->modelName, $decodedResponse['usage']);
        }

        return $decodedResponse;
    }

    /**
     * Build API request for OpenAI format
     */
    protected function buildApiRequest(string $prompt, array $options): array {
        return [
            'model' => $this->modelName,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You are an educational assistant that generates high-quality questions for learning assessment. Always respond with valid JSON format.'
                ],
                [
                    'role' => 'user',
                    'content' => $this->buildUserContent($prompt, $options)
                ]
            ],
            'max_completion_tokens' => self::MAX_COMPLETION_TOKENS,
            'response_format' => ['type' => 'json_object'] // Ensure JSON response
        ];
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
                'type' => 'file',
                'file' => [
                    'filename' => $options['document']['filename'],
                    'file_data' => 'data:application/pdf;base64,' . base64_encode($options['document']['data'])
                ]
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
        $response = $this->makeApiRequest($this->endpointUrl, [
            'model' => $this->modelName,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $instructions
                ],
                [
                    'role' => 'user',
                    'content' => $this->buildUserContent($prompt, $options)
                ]
            ],
            'max_completion_tokens' => self::MAX_COMPLETION_TOKENS,
            'response_format' => ['type' => 'json_object']
        ]);

        $data = json_decode($response['choices'][0]['message']['content'] ?? '', true);
        if (!is_array($data)) {
            throw new Exception("Invalid JSON format in OpenAI response");
        }
        return $data;
    }

    /**
     * Format OpenAI response into OpenEclass question format
     */
    protected function formatQuestionsResponse(array $apiResponse, array $options): array {
        if (!isset($apiResponse['choices'][0]['message']['content'])) {
            throw new Exception("Invalid response format from OpenAI");
        }

        $content = $apiResponse['choices'][0]['message']['content'];
        $questionsData = json_decode($content, true);

        if (!$questionsData || !isset($questionsData['questions'])) {
            throw new Exception("Invalid JSON format in OpenAI response");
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
     * @param string $prompt The evaluation prompt
     * @param array $options Request options (response_format)
     * @return array AI response data
     */
    public function evaluateText(string $prompt, array $options = []): array {
        $this->checkUsable();
        $requestData = [
            'model' => $this->modelName,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You are an educational assessment assistant that evaluates student responses fairly and consistently. Always respond with valid JSON format.'
                ],
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ],
            'max_completion_tokens' => self::MAX_COMPLETION_TOKENS,
            'response_format' => $options['response_format'] ?? ['type' => 'json_object']
        ];

        return $this->makeApiRequest($this->endpointUrl, $requestData);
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
        $systemPrompt = $this->buildCourseExtractionSystemPrompt($contentType);
        $userPrompt = $this->buildCourseExtractionPrompt($content, $contentType, $options);

        $requestData = [
            'model' => $this->modelName,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $systemPrompt
                ],
                [
                    'role' => 'user',
                    'content' => $userPrompt
                ]
            ],
            'max_completion_tokens' => self::MAX_COMPLETION_TOKENS,
            'tools' => [$this->getCourseExtractionToolDefinition()],
            'tool_choice' => ['type' => 'function', 'function' => ['name' => 'extract_course_data']]
        ];

        $response = $this->makeApiRequest($this->endpointUrl, $requestData);
        return $this->formatCourseDataFunctionResponse($response, $options);
    }

    /**
     * Get the function/tool definition for course data extraction
     */
    protected function getCourseExtractionToolDefinition(): array {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'extract_course_data',
                'description' => 'Extract or generate structured course information for a learning management system',
                'parameters' => $this->getCourseDataSchema()
            ]
        ];
    }

    /**
     * Format course data response from OpenAI function calling
     */
    protected function formatCourseDataFunctionResponse(array $apiResponse, array $options): array {
        if (!isset($apiResponse['choices'][0]['message']['tool_calls'][0]['function']['arguments'])) {
            throw new Exception("Invalid function response format from OpenAI");
        }

        $functionArgs = $apiResponse['choices'][0]['message']['tool_calls'][0]['function']['arguments'];
        $courseData = json_decode($functionArgs, true);

        if (!$courseData) {
            throw new Exception("Invalid JSON format in OpenAI function response");
        }

        return $this->formatCourseData($courseData);
    }

    /**
     * Generate an image using OpenAI DALL-E
     *
     * @param string $prompt Prompt describing the image
     * @param array $options Options (model, size, quality)
     * @return string Binary image data (PNG)
     * @throws Exception
     */
    public function generateImage(string $prompt, array $options = []): string {
        $this->checkUsable();

        $model = $options['model'] ?? 'gpt-image-1';
        $size = $options['size'] ?? '1024x1024';

        $requestData = [
            'model' => $model,
            'prompt' => $prompt,
            'n' => 1,
            'size' => $size
        ];

        if (!empty($options['quality'])) {
            $requestData['quality'] = $options['quality'];
        }

        try {
            $response = $this->makeApiRequest('https://api.openai.com/v1/images/generations', $requestData);
        } catch (Exception $e) {
            if (stripos($e->getMessage(), 'does not exist') !== false || stripos($e->getMessage(), 'not found') !== false) {
                $modelsResp = $this->makeApiRequest('https://api.openai.com/v1/models', [], 'GET');
                $availableIds = array_column($modelsResp['data'] ?? [], 'id');
                $imageCandidates = array_values(array_filter($availableIds, function ($id) {
                    return stripos($id, 'image') !== false || stripos($id, 'dall-e') !== false;
                }));
                if (empty($imageCandidates)) {
                    throw new Exception($e->getMessage() . " (Your API key has no image generation models available. Check your OpenAI Project/Organization permissions.)");
                }
                // Pick the first available image model that differs from the failed one
                $fallbackModel = null;
                foreach ($imageCandidates as $candidate) {
                    if ($candidate !== $model) {
                        $fallbackModel = $candidate;
                        break;
                    }
                }
                if (!$fallbackModel) {
                    throw $e;
                }
                $requestData['model'] = $fallbackModel;
                $response = $this->makeApiRequest('https://api.openai.com/v1/images/generations', $requestData);
            } else {
                throw $e;
            }
        }

        if (!empty($response['data'][0]['b64_json'])) {
            $imageData = base64_decode($response['data'][0]['b64_json']);
            if ($imageData === false) {
                throw new Exception("Failed to decode base64 image data");
            }
            return $imageData;
        } elseif (!empty($response['data'][0]['url'])) {
            $ch = curl_init($response['data'][0]['url']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_SSL_VERIFYPEER => true
            ]);
            $imageData = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);

            if ($imageData === false || $httpCode !== 200) {
                throw new Exception("Failed to download image from generated URL: " . ($curlError ?: "HTTP $httpCode"));
            }
            return $imageData;
        }

        throw new Exception("No image returned from OpenAI API");
    }

}

