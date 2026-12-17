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


$require_current_course = TRUE;
$require_login = TRUE;
$require_help = TRUE;
require_once '../../include/baseTheme.php';
require_once 'include/sendMail.inc.php';

$pageName = $langAddDescription;
$navigation[] = array("url" => "index.php?course=$course_code", "name" => $langGroups);
$group_id = isset($_REQUEST['group_id']) ? intval($_REQUEST['group_id']) : '';

$userID = $uid;
// make sure that we are in course group
$res = Database::get()->querySingle("SELECT * FROM group_members LEFT JOIN `group` 
                    ON group_members.group_id = `group`.id 
                WHERE group_id = ?d 
                AND user_id = ?d 
                AND `group`.course_id = ?d", $group_id, $userID, $course_id);

if (!$res) {
    redirect_to_home_page("modules/group/index.php?course=$course_code");
}

if (isset($_GET['editByEditor'])) {
    $submit_url = $urlAppend . "modules/group/group_description.php?course=$course_code&amp;editByEditor=1";
    $return_url = "modules/group/group_space.php?course=$course_code&group_id=$group_id";
} else {
    $submit_url = $urlAppend . "modules/group/group_description.php?course=$course_code";
    $return_url = "modules/group/index.php?course=$course_code";
}
if (isset($_GET['editByEditor']) && $_GET['u']) {
    $userID = intval($_GET['u']);
}

if (isset($_GET['delete'])) {
    $sql = Database::get()->query("UPDATE group_members SET description = ''
        WHERE group_id = ?d AND user_id = ?d", $group_id, $userID);
    if ($sql->affectedRows > 0) {
        Session::Messages($langBlockDeleted, 'alert-success');
    }
    redirect_to_home_page($return_url);
} else if (isset($_POST['submit'])) {
    $sql = Database::get()->query("UPDATE group_members SET description = ?s
            WHERE group_id = ?d AND user_id = ?d", purify($_POST['group_desc']), $group_id, $_POST['u_id']);
    if ($sql->affectedRows > 0) {
        Session::Messages($langRegDone, 'alert-success');
    } else {
        Session::Messages($langNoChanges, 'alert-danger');
    }
    redirect_to_home_page($return_url);
} else { // display form
    $data['description'] = $description = Database::get()->querySingle("SELECT description FROM group_members
            WHERE group_id = ?d AND user_id = ?d", $group_id, $userID)->description;

    $data['action_bar'] = action_bar(array(
            array(
                'title' => $langBack,
                'icon' => 'fa-reply',
                'url' => "index.php?course=$course_code",
                'level' => 'primary'
            )
        ));

    $data['userID'] = $userID;
    $data['submit_url'] = $submit_url;
    $data['group_id'] = $group_id;

    view('modules.group.group_description', $data);
}
