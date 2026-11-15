<?php

/* Chatbot embeds: renders the widget <script> for the public general assistant
 * and for the course assistant, which also gets a short-lived RS256 auth_token
 * the chatbot verifies via JWKS. */

use Firebase\JWT\JWT;

/**
 * Map a chatbot ai_module_id to its service name (used as the JWT `service`
 * claim and as the prefix of that assistant's config keys).
 */
function chatbot_service_name($module) {
    return ($module == AI_MODULE_CHATBOT_COURSE) ? 'chatbot_course' : 'chatbot_general';
}

/**
 * Per-assistant embed setting ('api_host', 'bot_id' or 'public_key'), stored as "{service}_{field}".
 */
function chatbot_config($module, $field): string {
    return get_config(chatbot_service_name($module) . '_' . $field) ?: '';
}

/**
 * Build the module <script> that loads the widget from $apiHost and opens the bubble.
 */
function chatbot_render_embed($apiHost, array $config): string {
    $config['theme'] = [
        'button'     => ['backgroundColor' => '#4a5978', 'iconColor' => '#ffffff'],
        'chatWindow' => ['backgroundColor' => '#f8f8f8', 'accentColor' => '#4a5978'],
    ];

    $importUrl = rtrim($apiHost, '/') . '/embed/v1/index.js';
    // JSON_HEX_* prevents a "</script>" in a name/title breaking out of the inline script.
    $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
               | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    return "\n<script type=\"module\">\n"
         . "  import eclassBot from " . json_encode($importUrl, $jsonFlags) . ";\n"
         . "  eclassBot.initBubble(" . json_encode($config, $jsonFlags) . ");\n"
         . "</script>\n";
}

/**
 * Public general assistant: no user or course context, so no auth_token.
 */
function chatbot_general_embed_script($lang): string {
    global $langChatbotGeneralWindowTitle;

    try {
        $apiHost   = chatbot_config(AI_MODULE_CHATBOT_HOMEPAGE, 'api_host');
        $botId     = chatbot_config(AI_MODULE_CHATBOT_HOMEPAGE, 'bot_id');
        $publicKey = chatbot_config(AI_MODULE_CHATBOT_HOMEPAGE, 'public_key');
        if (empty($apiHost) || empty($botId) || empty($publicKey)) {
            return '';
        }

        // On when a provider covering the whole platform is assigned to it, the
        // same answer GET /api/v2/ai/providers gives the assistant.
        require_once 'include/lib/ai/services/AIService.php';
        if (!AIService::resolveModuleProvider(AI_MODULE_CHATBOT_HOMEPAGE, null)) {
            return '';
        }

        return chatbot_render_embed($apiHost, [
            'botId'     => $botId,
            'apiHost'   => $apiHost,
            'publicKey' => $publicKey,
            'title'     => $langChatbotGeneralWindowTitle ?: 'Open eClass Assistant',
            'prefilledVariables' => [
                'lang' => (string) $lang,
            ],
        ]);

    } catch (\Throwable $e) {
        error_log('General chatbot embed failed: ' . $e->getMessage());
        return '';
    }
}

function chatbot_course_embed_script($course_id, $uid, $course_name = ''): string {
    global $langChatbotWindowTitle;

    if (empty($course_id) || empty($uid)) {
        return '';
    }

    try {
        // Cheap cached config check first, so unconfigured installs skip building
        // AIService (which queries ai_providers) on the hot course-page path.
        $apiHost   = chatbot_config(AI_MODULE_CHATBOT_COURSE, 'api_host');
        $botId     = chatbot_config(AI_MODULE_CHATBOT_COURSE, 'bot_id');
        $publicKey = chatbot_config(AI_MODULE_CHATBOT_COURSE, 'public_key');
        if (empty($apiHost) || empty($botId) || empty($publicKey)) {
            return '';
        }

        require_once 'include/lib/ai/services/AIService.php';
        require_once 'modules/lti/classes/JwksHelper.php';

        $aiService = new AIService($course_id, $uid);
        if (!$aiService->isEnabledForCourse(AI_MODULE_CHATBOT_COURSE)) {
            return '';
        }

        $u = Database::get()->querySingle(
            "SELECT givenname, surname, email FROM user WHERE id = ?d", $uid);
        if (!$u) {
            return '';
        }
        $userName   = trim(($u->givenname ?? '') . ' ' . ($u->surname ?? ''));
        $courseName = ($course_name !== '' && $course_name !== null)
            ? $course_name
            : (string) course_id_to_title($course_id);

        JwksHelper::verifyPrivateKeyExists();
        $pk = JwksHelper::getPrivateKey();
        if (empty($pk['key']) || empty($pk['kid'])) {
            return '';
        }
        $now = time();
        $authToken = JWT::encode([
            'iss'       => $GLOBALS['urlServer'],
            'sub'       => (string) $uid,
            'aud'       => $botId,
            'iat'       => $now,
            'exp'       => $now + 3600,
            'name'      => $userName,
            'email'     => $u->email ?? '',
            'course_id' => (int) $course_id,
        ], $pk['key'], 'RS256', $pk['kid']);

        return chatbot_render_embed($apiHost, [
            'botId'     => $botId,
            'apiHost'   => $apiHost,
            'publicKey' => $publicKey,
            'title'     => $langChatbotWindowTitle ?: 'Open eClass Tutor',
            'prefilledVariables' => [
                'course_id'   => (string) $course_id,
                'course_name' => $courseName,
                'user_name'   => $userName,
                'auth_token'  => $authToken,
            ],
        ]);

    } catch (\Throwable $e) {
        error_log('Chatbot embed failed (course ' . $course_id . '): ' . $e->getMessage());
        return '';
    }
}
