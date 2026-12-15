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
 * @file edit_resource.php
 * @brief Modify session resources
 */

$require_login = true;
$require_current_course = true;
$require_consultant = true;

require_once '../../include/baseTheme.php';
require_once 'functions.php';

check_activation_of_collaboration();

$data['sessionID'] = $sessionID = intval($_GET['session'] ?? 0);
session_exists($sessionID);
check_user_belongs_in_session($sessionID);

$sessionTitle = title_session($course_id,$sessionID);
$pageName = $langEditResource;
$navigation[] = array('url' => 'index.php?course=' . $course_code, 'name' => $langSession);
$navigation[] = array('url' => 'session_space.php?course=' . $course_code . "&session=" . $sessionID , 'name' => $sessionTitle);

if(isset($_POST['modify_resource'])){
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();

    $v = new Valitron\Validator($_POST);
    $v->rule('required', array('title'));
    $v->labels(array(
        'title' => "$langTheField $langTitle"
    ));

    if($v->validate()) {
        $new_title = q($_POST['title']) ?? '';
        $new_passage = purify($_POST['add_new_passage']) ?? '';
        $new_comments = purify($_POST['comments']) ?? '';
        Database::get()->query("UPDATE session_resources SET
                                    title = ?s,
                                    comments = ?s,
                                    passage = ?s
                                    WHERE id = ?d AND session_id = ?d",$new_title,$new_comments,$new_passage,$_POST['resourceId'],$sessionID);

        $typeRes = Database::get()->querySingle("SELECT res_id,type FROM session_resources WHERE id = ?d AND session_id = ?d",$_POST['resourceId'],$sessionID);
        if($typeRes && $typeRes->type == 'tc'){
            require_once 'modules/tc/functions.php';
            $tc = Database::get()->querySingle("SELECT * FROM tc_session WHERE id = ?d AND course_id = ?d AND id_session = ?d",$typeRes->res_id,$course_id,$sessionID);
            if (!update_zoom_meeting($tc, ['title' => $_POST['title'], 'description' => purify($_POST['comments'])])) {
                Session::Messages($langZoomUpdateMeetingError, 'alert-warning');
            }
            if (!update_webex_meeting($tc, ['title' => q($_POST['title']), 'description' => purify($_POST['comments'])])) {
                Session::Messages($langWebexUpdateMeetingError, 'alert-warning');
            }
            Database::get()->query("UPDATE tc_session SET
                                    title = ?s,
                                    description = ?s
                                    WHERE id = ?d AND course_id = ?d AND id_session = ?d",q($_POST['title']),purify($_POST['comments']),$typeRes->res_id,$course_id,$sessionID);
        }
        if($typeRes && $typeRes->type == 'doc'){
            Database::get()->query("UPDATE document SET
                                    title = ?s,
                                    comment = ?s
                                    WHERE id = ?d AND course_id = ?d",q($_POST['title']),purify($_POST['comments']),$typeRes->res_id,$course_id,$sessionID);
        }

        Session::flash('message',$langResourceCompleted);
        Session::flash('alert-class', 'alert-success');
        redirect_to_home_page("modules/session/session_space.php?course=".$course_code."&session=".$sessionID);
    }else{
        Session::flashPost()->Messages($langFormErrors)->Errors($v->errors());
        redirect_to_home_page("modules/session/edit_resource.php?course=".$course_code."&session=".$sessionID."&resource_id=".$_POST['resourceId']);
    }
}

$resource_info = Database::get()->querySingle("SELECT title,comments,passage FROM session_resources WHERE id = ?d AND session_id = ?d",$_GET['resource_id'],$sessionID);
if (!$resource_info) {
    forbidden();
}
$data['resource_id'] = $_GET['resource_id'];
$data['title'] = $resource_info->title;
if(isset($_GET['passage_resource'])){
    $data['comments'] = rich_text_editor('add_new_passage', 5, 40, $resource_info->passage, options: array('id' => 'add_new_passage'));
}else{
    $data['comments'] = rich_text_editor('comments', 5, 40, $resource_info->comments, options: array('id' => 'comments'));
}

$data['action_bar'] = action_bar([
    [ 'title' => $langBack,
        'url' => $urlAppend . 'modules/session/session_space.php?course=' . $course_code . "&session=" . $sessionID,
        'icon' => 'fa-reply',
        'button-class' => 'btn-success',
        'level' => 'primary-label' ]
], false);


view('modules.session.edit_resource', $data);
