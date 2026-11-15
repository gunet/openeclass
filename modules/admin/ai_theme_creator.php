<?php

$require_departmentmanage_user = true;

require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/services/AIThemeCreatorService.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false, 'error' => 'Method not allowed']));
}

if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
    http_response_code(400);
    exit(json_encode(['success' => false, 'error' => 'Invalid token']));
}

// AI generation of the full color set can exceed the default execution time
set_time_limit(300);

try {
    $aiService = new AIThemeCreatorService(null, $uid);

    // Plain text for the AI prompt; output escaping happens wherever it is displayed
    $theme_title = mb_substr(trim($_POST['theme_title'] ?? ''), 0, 255);
    $theme_description = mb_substr(trim($_POST['theme_description'] ?? ''), 0, 2000);

    $colorPalette = '';
    $colorPaletteArr = [];
    if (isset($_POST['use_color_primary'])) {
        $colorPaletteArr[] = $_POST['color_primary'];
    }
    if (isset($_POST['use_color_secondary'])) {
        $colorPaletteArr[] = $_POST['color_secondary'];
    }
    if (isset($_POST['use_color_accent'])) {
        $colorPaletteArr[] = $_POST['color_accent'];
    }
    if (isset($_POST['use_color_canvas'])) {
        $colorPaletteArr[] = $_POST['color_canvas'];
    }

    if (count($colorPaletteArr) > 0) {
        $colorPalette = implode(',', $colorPaletteArr);
    }

    $res = $aiService->generateTheme($theme_title, $theme_description, $colorPalette);

    if (!empty($res)) {
        $_SESSION['ai_theme_styles'] = serialize($res);
        $_SESSION['ai_theme_name'] = $theme_title;
        theme_initialization();
    }

    echo json_encode(['success' => true, 'styles' => $res, 'theme_id' => $theme_id]);

} catch (Exception $e) {
    error_log("AI theme creator error: " . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
