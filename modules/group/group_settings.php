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
$require_editor = true;

require_once '../../include/baseTheme.php';
require_once 'include/course_settings.php';
require_once 'modules/group/group_functions.php';

$toolName = $langGroups;

$navigation[] = array('url' => "index.php?course=$course_code", 'name' => $langGroups);
$pageName = $langCourseInfo;

$multi_reg = setting_get(SETTING_GROUP_MULTIPLE_REGISTRATION, $course_id);
$student_desc = setting_get(SETTING_GROUP_STUDENT_DESCRIPTION, $course_id);

if (!has_group_categories($course_id)) {
    $checked_category_reg = " disabled";
} else {
    $checked_category_reg = ($multi_reg == 2)? ' checked' : '';
}

if (isset($_POST['submit'])) {
    if (isset($_POST['group_reg'])) {
        if ($_POST['group_reg'] == 1) {
            setting_set(SETTING_GROUP_MULTIPLE_REGISTRATION, 1, $course_id);
        } elseif ($_POST['group_reg'] == 2) {
            setting_set(SETTING_GROUP_MULTIPLE_REGISTRATION, 2, $course_id);
        } else {
            setting_set(SETTING_GROUP_MULTIPLE_REGISTRATION, 0, $course_id);
        }
    }
    if (isset($_POST['student_desc'])) {
        setting_set(SETTING_GROUP_STUDENT_DESCRIPTION, $_POST['student_desc'], $course_id);
    } else {
        setting_set(SETTING_GROUP_STUDENT_DESCRIPTION, 0, $course_id);

    }
    Session::flash('message',$langGlossaryUpdated);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page("modules/group/group_settings.php?course=$course_code");
} else {
    $data['multi_reg'] = $multi_reg;
    $data['student_desc'] = $student_desc;
    $data['checked_category_reg'] = $checked_category_reg;

    view('modules.group.group_settings', $data);
}
