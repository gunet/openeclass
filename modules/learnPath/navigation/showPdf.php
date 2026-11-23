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
 * @file showPdf.php
 * @brief Renders a PDF document module of a learning path with pdf.js, inside the
 *        LP player iframe. Being same-origin (unlike the browser's PDF plugin), it lets
 *        the player's time tracker observe reading activity (scroll, keys, mouse).
 */

$require_current_course = true;
if (isset($_GET['unit'])) {
    require_once '../../../include/init.php';
} else {
    require_once '../../../include/baseTheme.php';
}
require_once 'include/lib/learnPathLib.inc.php';
require_once 'include/lib/fileDisplayLib.inc.php';
require_once 'modules/document/doc_init.php';
require_once 'modules/learnPath/viewerlib/render_helpers.php';

$moduleId = isset($_GET['viewModule_id']) ? intval($_GET['viewModule_id']) : 0;
$pathId = isset($_SESSION['path_id']) ? intval($_SESSION['path_id']) : 0;

// The file is resolved from the module
$module = Database::get()->querySingle("SELECT M.`name`, A.`path`
        FROM `lp_module` AS M
        JOIN `lp_asset` AS A ON A.`asset_id` = M.`startAsset_id`
        JOIN `lp_rel_learnPath_module` AS LPM ON LPM.`module_id` = M.`module_id`
       WHERE M.`module_id` = ?d
         AND M.`course_id` = ?d
         AND M.`contentType` = ?s
         AND LPM.`learnPath_id` = ?d",
    $moduleId, $course_id, CTDOCUMENT_, $pathId);

if (!$module) {
    http_response_code(404);
    exit;
}

doc_init();
$fileUrl = html_entity_decode(file_url($module->path), ENT_QUOTES);

echo render_lp_partial('modules.learnPath.pdf_viewer', [
    'charset'   => $charset,
    'language'  => $language,
    'urlAppend' => $urlAppend,
    'title'     => $module->name,
    'fileUrl'   => $fileUrl,
]);
