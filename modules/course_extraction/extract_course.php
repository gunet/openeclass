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

$require_current_course = true;
$require_course_admin = true;
$require_login = true;

require_once '../../include/baseTheme.php';
require_once 'include/lib/fileManageLib.inc.php';
require_once 'extract_functions.php';

$up = new Permissions();
if (!$up->has_course_backup_permission()) {
    Session::Messages($langCheckCourseAdmin, 'alert-danger');
    redirect_to_home_page('courses/' . $course_code);
}

if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) {
    csrf_token_error();
}

$includeDescription = isset($_GET['include_description']) && $_GET['include_description'] === '1';
$includeUnits = isset($_GET['include_units']) && $_GET['include_units'] === '1';
$includeAgenda = isset($_GET['include_agenda']) && $_GET['include_agenda'] === '1';

$idsByType = getSelectedExtractionIdsByType((int) $course_id);
if (empty($idsByType) && !$includeDescription && !$includeUnits && !$includeAgenda) {
    Session::Messages($langCourseExtractionNoItemsSelected, 'alert-warning');
    redirect_to_home_page("modules/course_extraction/index.php?course=$course_code");
}

set_time_limit(0);

doExtractionArchive((int) $course_id, $course_code, $idsByType, $includeDescription, $includeUnits, $includeAgenda);

Session::Messages($langCourseExtractionZipSuccess, 'alert-success');
redirect_to_home_page("modules/course_extraction/index.php?course=$course_code");
