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
 * @file image_generator.php
 * @brief Generate a course image with AI for the course description / home. Called with AJAX.
 * POST: title, prompt/notes, set_as_course_image (optional bool), token
 * Returns JSON: {success, filename, image_url} or {success, error}
 */

$hasCourse = !empty($_GET['course']);
if ($hasCourse) {
    $require_current_course = true;
    $require_editor = true;
} else {
    $require_login = true;
}

require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/services/AIImageGeneratorService.php';

header('Content-Type: application/json');

if (!$hasCourse && $session->status !== USER_TEACHER && !$is_departmentmanage_user) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'error' => 'Forbidden']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false, 'error' => 'Method not allowed']));
}

if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
    http_response_code(400);
    exit(json_encode(['success' => false, 'error' => 'Invalid token']));
}

try {
    $imageService = new AIImageGeneratorService($hasCourse ? $course_id : null, $uid);
    if (!$imageService->isImageGeneratorEnabled()) {
        throw new Exception($langAINotEnabledCourse ?? 'AI is not enabled for this course');
    }

    $title = mb_substr(trim($_POST['title'] ?? ($hasCourse ? ($currentCourseName ?? '') : '')), 0, 255);
    $notes = mb_substr(trim($_POST['prompt'] ?? $_POST['notes'] ?? ''), 0, 1000);

    if ($title === '' && $notes === '') {
        throw new Exception($langAITitleOrNotesRequired ?? 'Title or description/notes is required');
    }

    if ($hasCourse) {
        $setCourseImage = !empty($_POST['set_as_course_image']) && (
            $_POST['set_as_course_image'] === '1' ||
            $_POST['set_as_course_image'] === 'true' ||
            $_POST['set_as_course_image'] === true
        );

        $result = $imageService->generateCourseImage($course_code, $title, $notes, [
            'set_as_course_image' => $setCourseImage,
            'size' => '1024x1024'
        ]);

        echo json_encode([
            'success' => true,
            'filename' => $result['filename'],
            'image_url' => $result['url']
        ]);
    } else {
        $result = $imageService->generateTempImage($title, $notes, [
            'size' => '1024x1024'
        ]);
        if (!isset($_SESSION['ai_generated_temp_images']) || !is_array($_SESSION['ai_generated_temp_images'])) {
            $_SESSION['ai_generated_temp_images'] = [];
        }
        $_SESSION['ai_generated_temp_images'][$result['filename']] = $result['path'];

        echo json_encode([
            'success' => true,
            'filename' => $result['filename'],
            'image_url' => $result['data_uri']
        ]);
    }

} catch (Exception $e) {
    error_log("AI image generator error: " . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
