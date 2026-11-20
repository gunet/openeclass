<?php

$require_departmentmanage_user = true;

require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/services/AIThemeCreatorService.php';

use ColorThief\ColorThief;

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
    if (isset($_POST['use_color_primary']) and $_POST['use_color_primary'] == 'on') {
        $colorPaletteArr[] = $_POST['color_primary'];
    }
    if (isset($_POST['use_color_secondary']) and $_POST['use_color_secondary'] == 'on') {
        $colorPaletteArr[] = $_POST['color_secondary'];
    }
    if (isset($_POST['use_color_accent']) and $_POST['use_color_accent'] == 'on') {
        $colorPaletteArr[] = $_POST['color_accent'];
    }
    if (isset($_POST['use_color_canvas']) and $_POST['use_color_canvas'] == 'on') {
        $colorPaletteArr[] = $_POST['color_canvas'];
    }

    if (count($colorPaletteArr) > 0) {
        $colorPalette = implode(',', $colorPaletteArr);
    }

    // Optional platform logo: only its colors are used (sent to the AI); the file is not stored
    $logoColors = [];
    if (isset($_FILES['theme_logo']) && $_FILES['theme_logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['theme_logo']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['theme_logo']['tmp_name'])) {
            throw new Exception($langAIThemeLogoInvalid);
        }

        // up to 2 MB, a real PNG / JPEG / GIF / WebP
        $logoPath = $_FILES['theme_logo']['tmp_name'];
        $logoInfo = filesize($logoPath) <= 2097152 ? @getimagesize($logoPath) : false;
        if (!$logoInfo
            || !in_array($logoInfo[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $logoInfo[0] * $logoInfo[1] > 16000000) {
            throw new Exception($langAIThemeLogoInvalid);
        }

        try {
            $logoPalette = (new ColorThief())->getPalette($logoPath, 5);
        } catch (Throwable $e) {
            error_log("AI theme creator logo colors error: " . $e->getMessage());
            throw new Exception($langAIThemeLogoInvalid);
        }
        foreach ($logoPalette as $color) {
            $logoColors[] = $color->toHex('#');
        }
        if (count($logoColors) == 0) {
            throw new Exception($langAIThemeLogoInvalid);
        }
    }

    $res = $aiService->generateTheme($theme_title, $theme_description, $colorPalette, $logoColors);

    $new_theme_id = null;
    if (!empty($res)) {
        $previous_theme_id = $theme_id;
        $_SESSION['ai_theme_styles'] = serialize($res);
        $_SESSION['ai_theme_name'] = $theme_title;
        $_SESSION['ai_theme_svgs'] = serialize($aiService->getGeneratedSvgs());
        theme_initialization();

        // Open the new theme in preview mode (existing theme_options.php mechanism); the admin activates it from there
        if ($theme_id && $theme_id != $previous_theme_id) {
            $_SESSION['theme_options_id'] = $theme_id;
            $new_theme_id = $theme_id;
        }
    }

    echo json_encode(['success' => true, 'styles' => $res, 'theme_id' => $new_theme_id]);

} catch (Exception $e) {
    error_log("AI theme creator error: " . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
