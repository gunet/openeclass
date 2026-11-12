<?php

require_once __DIR__ . '/AbstractAIProvider.php';

/**
 * Anthropic (Claude) Provider implementation for OpenEclass AI integration
 * TODO: Implement full functionality when needed
 */
class AnthropicProvider extends AbstractAIProvider {
    
    private const DEFAULT_MODEL = 'claude-opus-5-5';
    private const DEFAULT_ENDPOINT = 'https://api.anthropic.com/v1/messages';
    
    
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
    
    public function getAvailableModels(): array {
        return [
            'claude-opus-5-5' => 'Claude Opus 5.5',
            'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
            'claude-haiku-5-5' => 'Claude Haiku 5.5',
            'claude-fable-5-1' => 'Claude Fable 5.1'
        ];
    }
    
    public function isHealthy(): bool {
        // TODO: Implement health check
        return false;
    }
    
    protected function makeApiRequest(string $endpoint, array $data, string $method = 'POST'): array {
        // TODO: Implement Anthropic API request
        throw new Exception("Anthropic provider not yet implemented");
    }
    
    protected function buildApiRequest(string $prompt, array $options): array {
        // TODO: Implement Anthropic request format
        return [];
    }
    
    protected function formatQuestionsResponse(array $apiResponse, array $options): array {
        // TODO: Implement response formatting
        return [];
    }

    /**
     * Evaluate a text response using AI
     */
    public function evaluateText(string $prompt, array $options = []): array {
        throw new Exception("Anthropic provider not yet implemented");
    }

    /**
     * Extract course data from content (syllabus text or manual prompt)
     */
    public function extractCourseData(string $content, string $contentType = 'prompt', array $options = []): array {
        throw new Exception("Anthropic course data extraction not yet implemented");
    }
}