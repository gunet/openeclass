<?php

/* Course assistant chatbot embed: renders the widget <script> on course pages
 * and mints the short-lived RS256 auth_token the chatbot verifies via JWKS. */

use Firebase\JWT\JWT;

function chatbot_course_embed_script($course_id, $uid, $course_name = ''): string {
    global $langChatbotWindowTitle;

    if (empty($course_id) || empty($uid)) {
        return '';
    }

    try {
        // Cheap cached config check first, so unconfigured installs skip building
        // AIService (which queries ai_providers) on the hot course-page path.
        $apiHost   = get_config('chatbot_api_host');
        $botId     = get_config('chatbot_bot_id');
        $publicKey = get_config('chatbot_public_key');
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

        $config = [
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
            'theme' => [
                'button'     => ['backgroundColor' => '#4a5978', 'iconColor' => '#ffffff'],
                'chatWindow' => ['backgroundColor' => '#f8f8f8', 'accentColor' => '#4a5978'],
            ],
        ];

        $importUrl = rtrim($apiHost, '/') . '/embed/v1/index.js';
        // JSON_HEX_* prevents a "</script>" in a name/title breaking out of the inline script.
        $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                   | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

        return "\n<script type=\"module\">\n"
             . "  import eclassBot from " . json_encode($importUrl, $jsonFlags) . ";\n"
             . "  eclassBot.initBubble(" . json_encode($config, $jsonFlags) . ");\n"
             . "</script>\n";

    } catch (\Throwable $e) {
        error_log('Chatbot embed failed (course ' . $course_id . '): ' . $e->getMessage());
        return '';
    }
}
