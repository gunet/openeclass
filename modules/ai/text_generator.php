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

/**
 * @file text_generator.php
 * @brief Generate a text with AI for the editor of a course tool. Called with AJAX
 * from the layouts.partials.ai_text_generator view.
 * POST: type (AITextGeneratorService::TEXT_TYPES key), title and/or notes, token
 * Returns JSON: {success, text} or {success, error}
 */

$require_current_course = true;
$require_editor = true;

require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/services/AITextGeneratorService.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false, 'error' => 'Method not allowed']));
}

if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
    http_response_code(400);
    exit(json_encode(['success' => false, 'error' => 'Invalid token']));
}

try {
    $aiService = new AITextGeneratorService($course_id, $uid);
    if (!$aiService->isEnabledForCourse(AI_MODULE_TEXT_GENERATOR)) {
        throw new Exception($langAINotEnabledCourse);
    }

    $type = $_POST['type'] ?? '';
    if (!AITextGeneratorService::isValidType($type)) {
        throw new Exception('Unknown text type');
    }

    // Either may be empty, but not both; generate() checks that
    $text = $aiService->generate($type,
        mb_substr(trim($_POST['title'] ?? ''), 0, 255),
        mb_substr(trim($_POST['notes'] ?? ''), 0, 2000),
        [
            'course_title' => $currentCourseName, 
            'language' => $language
        ]);

    echo json_encode(['success' => true, 'text' => $text]);

} catch (Exception $e) {
    error_log("AI text generator error: " . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
