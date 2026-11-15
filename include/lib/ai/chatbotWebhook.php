<?php

/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2024, Greek Universities Network - GUnet
 *  *
 *  * Open eClass is an open platform distributed in the hope that it will
 *  * be useful (without any warranty), under the terms of the GNU (General
 *  * Public License) as published by the Free Software Foundation.
 *  * The full license can be read in "/info/license/license_gpl.txt".
 *  *
 *  * Contact address: GUnet Asynchronous eLearning Group
 *  *                  e-mail: info@openeclass.org
 *  * ========================================================================
 *
 */

/* Course assistant webhook: tells the chatbot appliance that a course it covers
 * changed, so it can export the course again.
 *
 *   POST {chatbot_course_api_host}/eclass/events
 *   Authorization: Bearer <RS256 JWT>
 *   Content-Type: application/json
 *
 *   {"event": "course.changed", "course_id": 7, "occurred_at": "2026-11-12T09:41:07Z"}
 *   {"event": "ping"}
 *
 * The Bearer token is signed with the platform key the appliance already trusts
 * for the embed's auth_token, so it verifies it against the same JWKS
 * (/api/v2/jwks); there is no shared secret to configure. The token is short
 * lived and repeats the body's `event` and `course_id` as claims. */

use Firebase\JWT\JWT;

require_once __DIR__ . '/chatbotEmbed.php';

const CHATBOT_WEBHOOK_PATH = '/eclass/events';
const CHATBOT_WEBHOOK_TOKEN_LIFETIME = 300;  // seconds
const CHATBOT_WEBHOOK_TIMEOUT = 5;           // seconds, whole request

/**
 * Queue a course.changed event for a course, if the course assistant covers it.
 * Events are sent once per course per request, after the response has gone out.
 */
function chatbot_webhook_course_changed($courseId): void {
    static $queued = [];

    $courseId = (int) $courseId;
    if ($courseId <= 0 || isset($queued[$courseId])) {
        return;
    }

    try {
        if (!chatbot_webhook_covers_course($courseId)) {
            return;
        }
    } catch (\Throwable $e) {
        error_log('Chatbot webhook scope check failed (course ' . $courseId . '): ' . $e->getMessage());
        return;
    }

    if (!$queued) {
        register_shutdown_function(function () use (&$queued) {
            // Let the user have the page before we talk to the appliance.
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            foreach ($queued as $id => $occurredAt) {
                $result = chatbot_webhook_send('course.changed', $id, $occurredAt);
                if (!$result['ok']) {
                    error_log('Chatbot webhook course.changed failed (course ' . $id . '): ' . $result['error']);
                }
            }
        });
    }
    $queued[$courseId] = gmdate('Y-m-d\TH:i:s\Z');
}

/**
 * Whether the course assistant is set up to receive events and covers the course.
 */
function chatbot_webhook_covers_course(int $courseId): bool {
    // Cached config first, so installs without a course assistant skip the queries.
    if (chatbot_config(AI_MODULE_CHATBOT_COURSE, 'api_host') === ''
            || chatbot_config(AI_MODULE_CHATBOT_COURSE, 'bot_id') === '') {
        return false;
    }

    $module = Database::get()->querySingle(
        "SELECT id, all_courses FROM ai_modules WHERE ai_module_id = ?d", AI_MODULE_CHATBOT_COURSE);
    if (!$module) {
        return false;
    }
    if ($module->all_courses) {
        return true;
    }

    return (bool) Database::get()->querySingle(
        "SELECT 1 FROM ai_courses WHERE ai_module = ?d AND course_id = ?d", $module->id, $courseId);
}

/**
 * Send one event to the course assistant's appliance.
 *
 * @param string $event 'course.changed' or 'ping'
 * @return array{ok:bool,status:int,error:string} status is the HTTP status, 0 when none came back
 */
function chatbot_webhook_send(string $event, ?int $courseId = null, ?string $occurredAt = null): array {
    try {
        return chatbot_webhook_post($event, $courseId, $occurredAt);
    } catch (\Throwable $e) {
        return ['ok' => false, 'status' => 0, 'error' => $e->getMessage()];
    }
}

function chatbot_webhook_post(string $event, ?int $courseId, ?string $occurredAt): array {
    $apiHost = chatbot_config(AI_MODULE_CHATBOT_COURSE, 'api_host');
    $botId = chatbot_config(AI_MODULE_CHATBOT_COURSE, 'bot_id');
    if ($apiHost === '' || $botId === '') {
        return ['ok' => false, 'status' => 0, 'error' => 'The course assistant is not configured'];
    }

    require_once 'modules/lti/classes/JwksHelper.php';
    JwksHelper::verifyPrivateKeyExists();
    $pk = JwksHelper::getPrivateKey();
    if (empty($pk['key']) || empty($pk['kid'])) {
        return ['ok' => false, 'status' => 0, 'error' => 'No platform signing key'];
    }

    $body = ['event' => $event];
    $now = time();
    $claims = [
        'iss'   => $GLOBALS['urlServer'] ?? get_config('base_url'),
        'aud'   => $botId,
        'iat'   => $now,
        'exp'   => $now + CHATBOT_WEBHOOK_TOKEN_LIFETIME,
        'jti'   => bin2hex(random_bytes(16)),
        'event' => $event,
    ];
    if ($courseId !== null) {
        $body['course_id'] = $claims['course_id'] = $courseId;
        $body['occurred_at'] = $occurredAt ?? gmdate('Y-m-d\TH:i:s\Z', $now);
    }
    $token = JWT::encode($claims, $pk['key'], 'RS256', $pk['kid']);

    $ch = curl_init(rtrim($apiHost, '/') . CHATBOT_WEBHOOK_PATH);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => CHATBOT_WEBHOOK_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $result = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($result === false) {
        return ['ok' => false, 'status' => 0, 'error' => $curlError];
    }
    if ($status < 200 || $status >= 300) {
        return ['ok' => false, 'status' => $status, 'error' => 'HTTP ' . $status];
    }

    return ['ok' => true, 'status' => $status, 'error' => ''];
}
