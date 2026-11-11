<?php

$require_admin = true;
require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/AIProviderFactory.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $providerType = $_POST['provider'] ?? '';
    $response = ['provider' => $providerType, 'models' => []];

    try {
        if ($providerType === 'other') {
            $providerType = 'custom';
        }

        $apiKey = trim($_POST['api_key'] ?? '');
        $provider = AIProviderFactory::create($providerType, ['provider_type' => $providerType, 'api_key' => $apiKey]);

        // Ask the provider's API for the models the key can use; without a key,
        // or if the request fails, offer the built-in list
        try {
            $models = $provider->fetchAvailableModels();
        } catch (Exception $e) {
            error_log("Error fetching models in aigetmodels.php: " . $e->getMessage());
            $models = $provider->getAvailableModels();
            $response['live_error'] = $e->getMessage();
        }
        
        if (empty($models)) {
            $response['error'] = 'No models available. Please check your API key.';
            $response['success'] = false;
        } else {
            $response['models'] = $models;
            $response['success'] = true;
        }
    } catch (Exception $e) {
        error_log("Error in aigetmodels.php: " . $e->getMessage());
        $response['error'] = $e->getMessage();
        $response['success'] = false;
    }

    // Return the response as JSON
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}