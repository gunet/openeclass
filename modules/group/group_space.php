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
 *
 * @file group_space.php
 * @brief Display user group info
 */
$require_login = true;
$require_current_course = true;
$require_user_registration = TRUE;
$require_help = true;
$helpTopic = 'groups';

require_once '../../include/baseTheme.php';
require_once 'include/log.class.php';
require_once 'modules/group/group_functions.php';

if ((isset($_GET['selfReg']) or isset($_GET['selfUnReg'])) and isset($_GET['group_id'])) {
    $group_id = getDirectReference($_GET['group_id']);
} else {
    initialize_group_id();
}

if (!is_group_visible($group_id, $course_id) and !$is_editor) {
    Session::Messages($langForbidden, 'alert-danger');
    redirect_to_home_page("modules/group/index.php?course=$course_code");
}

initialize_group_info($group_id);
$user_groups = user_group_info($uid, $course_id);
$user_visible_groups = user_visible_groups($uid, $course_id);

$toolName = $langGroups;
$pageName = $group_name;
$navigation[] = array('url' => 'index.php?course=' . $course_code, 'name' => $langGroups);

$multi_reg = setting_get(SETTING_GROUP_MULTIPLE_REGISTRATION, $course_id);

if ((!$is_editor) and ($status != USER_GUEST)) {
    if (!$is_member and !$self_reg) { // check if we are group member
        Session::Messages($langForbidden, 'alert-danger');
        redirect_to_home_page("modules/group/index.php?course=$course_code");
    }
    if (isset($_GET['selfReg']) and $_GET['selfReg'] == 1) {

        if (($multi_reg == 0) and (!$user_visible_groups)) {
            $user_can_register_to_group = true;
        } else if ($multi_reg == 1) {
            $user_can_register_to_group = true;
        } else if (($multi_reg == 2) and (is_user_register_to_group_category_course($uid, $group_category, $course_id))) {
            $user_can_register_to_group = true;
        } else {
            $user_can_register_to_group = false;
        }
        if ($user_can_register_to_group and (!$max_members or $member_count < $max_members)) {
            $id = Database::get()->query("INSERT INTO group_members SET user_id = ?d, group_id = ?d, description = ''", $uid, $group_id);
            $group = gid_to_name($group_id);
            Log::record($course_id, MODULE_ID_GROUPS, LOG_MODIFY, array( 'uid' => $uid, 'name' => $group));

            Session::Messages($langGroupNowMember, 'alert-success');
            redirect_to_home_page("modules/group/group_space.php?course=$course_code&group_id=$group_id");
        } else {
            Session::Messages($langForbidden, 'alert-danger');
            redirect_to_home_page("modules/group/index.php?course=$course_code");
        }

    }
    if (isset($_GET['selfUnReg']) and $_GET['selfUnReg'] == 1) {
        if ($is_member and $allow_unreg and $status != USER_GUEST) { // if registration is possible

            Database::get()->query("DELETE FROM group_members WHERE user_id = ?d AND group_id = ?d", $uid, $group_id);
            $group = gid_to_name($group_id);
            Log::record($course_id, MODULE_ID_GROUPS, LOG_DELETE, array('uid' => $uid, 'name' => $group));

            Session::Messages($langGroupNowNotMember, 'alert-success');
            redirect_to_home_page("modules/group/index.php?course=$course_code");
        } else {
            Session::Messages($langForbidden, 'alert-danger');
            redirect_to_home_page("modules/group/index.php?course=$course_code");
        }
    }
}

if (isset($_GET['group_as'])) {
    $pageName = $langGroupAssignments;
    $navigation[] = array('url' => "group_space.php?course=$course_code&group_id=" . intval($_GET['group_id']), 'name' => q($group_name));
    $result = Database::get()->queryArray("SELECT *, CAST(UNIX_TIMESTAMP(deadline)-UNIX_TIMESTAMP(NOW()) AS SIGNED) AS time FROM assignment AS a LEFT JOIN assignment_to_specific AS b ON a.id=b.assignment_id
                                                        WHERE a.course_id = ?d AND a.group_submissions= ?d AND (b.group_id= ?d OR b.group_id is null) AND a.active = 1 ORDER BY a.id", $course_id, 1, $_GET['group_id']);
    $data['result'] = $result;
} else {
    $student_to_student_allow = get_config('dropbox_allow_student_to_student');
    $tutors = array();
    $members = array();
    $q = Database::get()->queryArray("SELECT user.id, user.surname, user.givenname, user.has_icon,
                              group_members.is_tutor, group_members.description, user.am, user.email
                          FROM group_members, user
                          WHERE group_members.group_id = ?d AND
                                group_members.user_id = user.id
                          ORDER BY user.surname, user.givenname", $group_id);
    foreach ($q as $user) {
        if ($user->is_tutor) {
            $tutors[] = display_user($user->id, true, false);
        } else {
            $members[] = $user;
        }
    }

    $data['members'] = $members;
    $data['member_count'] = $member_count;
    $data['is_tutor'] = $is_tutor;
    $data['tutors'] = $tutors;
    $data['group_id'] = $group_id;
    $data['group_name'] = $group_name;
    $data['group_description'] = $group_description;
    $data['max_members'] = $max_members;
    $data['has_forum'] = $has_forum;
    $data['forum_id'] = $forum_id;
    $data['wiki'] = $wiki;
    $data['documents'] = $documents;
    $data['booking'] = $booking;
    $data['student_to_student_allow'] = $student_to_student_allow;
    $data['public_users_list'] = $public_users_list;

}

view('modules.group.group_space', $data);

/**
 * @brief check if assignment contains submissions
 * @param $assignment_id
 * @return mixed
 */
function assignment_submissions($assignment_id)
{
    return Database::get()->querySingle("SELECT COUNT(*) AS count FROM assignment_submit WHERE assignment_id = ?d", $assignment_id)->count;
}

function assignment_ungraded_submissions($assignment_id): string
{
    $num_ungraded = Database::get()->querySingle("SELECT COUNT(*) AS count FROM assignment_submit WHERE assignment_id = ?d AND grade IS NULL", $assignment_id)->count;
    if (!$num_ungraded) {
        if (assignment_submissions($assignment_id) > 0) {
            $num_ungraded = '0';
        } else {
            $num_ungraded = '-';
        }
    }
    return $num_ungraded;
}