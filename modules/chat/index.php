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
$require_user_registration = TRUE;

$require_help = true;
$helpTopic = 'chat';

require_once '../../include/baseTheme.php';
require_once 'functions.php';
require_once 'include/log.class.php';
require_once 'include/lib/ai/services/AITextGeneratorService.php';
$coursePath = $webDir . '/courses/';

$toolName = $langChat;

define('COLMOOC_JSON_HEAD', "Content-Type: application/json\r\n");
$data['colmoocapp'] = $colmoocapp = ExtAppManager::getApp(strtolower(ColmoocApp::NAME));

load_js('tools.js');
load_js('validation.js');
load_js('slimselect');

if ($is_editor) {
    if (isset($_GET['visible'])) {
        if ($_GET['visible'] == 1) {
            $status = 'active';
        } else {
            $status = 'inactive';
        }
        $conf_id = $_GET['id'];
        $conf_title = Database::get()->querySingle("SELECT conf_title FROM conference WHERE conf_id = ?d", $conf_id)->conf_title;
        Database::get()->querySingle("UPDATE conference SET status = ?s WHERE conf_id =?d", $status, $conf_id);
        Log::record($course_id, MODULE_ID_CHAT, LOG_MODIFY, array('id' => $conf_id,
            'title' => $conf_title,
            'status' => $status));
    }

    // add new conference
    if (isset($_GET['add_conference'])) {
        $pageName = $langAdd;
        $navigation[] = ['url' => "{$urlServer}modules/chat/index.php?course=$course_code", 'name' => $langChat];

        $html_option = '';
        $data['chat_users'] = $chat_users = get_course_users($course_id);
        foreach ($chat_users as $chat_user_id) {
            $html_option .= "<option value='$chat_user_id'>" . uid_to_name($chat_user_id) . " (" . uid_to_name($chat_user_id, 'username') . ")</option>";
        }
        $data['html_option'] = $html_option;
        $data['rich_text_editor'] = rich_text_editor('description', 4, 20, '', options: array('id' => 'description'));
        $data['aiTextGenerator'] = (new AITextGeneratorService($course_id, $uid))->isEnabledForCourse(AI_MODULE_TEXT_GENERATOR);

        view('modules.chat.edit', $data);
        exit;
    } else if (isset($_GET['delete_conference'])) {
        $id = $_GET['delete_conference'];
        $conf_title = Database::get()->querySingle("SELECT conf_title FROM conference WHERE conf_id = ?d", $id)->conf_title;
        Database::get()->querySingle("DELETE FROM conference WHERE conf_id=?d", $id);
        Log::record($course_id, MODULE_ID_CHAT, LOG_DELETE, array('id' => $id, 'title' => $conf_title));
        $fileChatName = $coursePath . $course_code . '/' . $id . '_chat.txt';
        $tmpArchiveFile = $coursePath . $course_code . '/' . $id . '_tmpChatArchive.txt';

        if (file_exists($fileChatName))
            unlink($fileChatName);
        if (file_exists($tmpArchiveFile))
            unlink($tmpArchiveFile);

        Session::flash('message', $langChatDeleted);
        Session::flash('alert-class', 'alert-success');
        redirect_to_home_page("modules/chat/index.php");

    } else if (isset($_POST['submit'])) {
        $chat_user_id = $chat_group_id = 0; // default value
        $title = $_POST['title'];
        $description = purify($_POST['description']);
        if (isset($_POST['chat_users']) and count($_POST['chat_users']) > 0) {
            $chat_user_id = '';
            foreach ($_POST['chat_users'] as $chatusers) {
                $chat_user_id .= "$chatusers" . ",";
            }
            $chat_user_id = mb_substr($chat_user_id, 0, -1);
        }
        if (isset($_POST['status'])) {
            $status = 'active';
        } else {
            $status = 'inactive';
        }
        if (isset($_POST['chat_activity'])) {
            $chat_activity = true;
        } else {
            $chat_activity = false;
        }
        $skipFlash = false;
        if (isset($_POST['conference_id'])) {
            $conf_id = $_POST['conference_id'];
            Database::get()->querySingle("UPDATE conference SET conf_title= ?s,conf_description = ?s, status = ?s, chat_activity = ?b, user_id = ?s, group_id = ?s
                                            WHERE conf_id =?d", $title, $description, $status, $chat_activity, $chat_user_id, $chat_group_id, $conf_id);

            Log::record($course_id, MODULE_ID_CHAT, LOG_MODIFY, array('id' => $id,
                'title' => $title,
                'description' => $description));
            // handle chat that was colmooc false and became true
            if ($chat_activity) {
                $colmooc_activity_id = Database::get()->querySingle("SELECT * FROM conference WHERE conf_id = ?d", $conf_id)->chat_activity_id;
                if ($colmooc_activity_id == null) {
                    $colmooc_activity_id = colmooc_create_activity($conf_id, $title);
                    if ($colmooc_activity_id) {
                        Database::get()->querySingle("UPDATE conference SET chat_activity_id = ?d WHERE conf_id = ?d", $colmooc_activity_id, $conf_id);
                        Session::flash('message', $langQuotaSuccess . ". " . $langColMoocAgentNeeded);
                        Session::flash('alert-class', 'alert-success');
                        $skipFlash = true;
                    } else {
                        Database::get()->querySingle("UPDATE conference SET chat_activity = false WHERE conf_id = ?d", $conf_id);
                    }
                }
            }
        } else {
            $newChatId = Database::get()->query("INSERT INTO conference (course_id, conf_title, conf_description, status, chat_activity, user_id, group_id)
                      VALUES (?d, ?s, ?s, ?s, ?b, ?s, ?s)", $course_id, $title, $description, $status, $chat_activity, $chat_user_id, $chat_group_id)->lastInsertID;

            Log::record($course_id, MODULE_ID_CHAT, LOG_INSERT, array('id' => $newChatId,
                'title' => $title,
                'description' => $description));
            if ($chat_activity) {
                $colmooc_activity_id = colmooc_create_activity($newChatId, $title);
                if ($colmooc_activity_id) {
                    Database::get()->querySingle("UPDATE conference SET chat_activity_id = ?d WHERE conf_id = ?d", $colmooc_activity_id, $newChatId);
                    Session::flash('message', $langQuotaSuccess . ". " . $langColMoocAgentNeeded);
                    Session::flash('alert-class', 'alert-success');
                    $skipFlash = true;
                } else {
                    Database::get()->querySingle("UPDATE conference SET chat_activity = false WHERE conf_id = ?d", $newChatId);
                }
            }
        }
        // Display result message
        if (!$skipFlash) {
            Session::flash('message', $langQuotaSuccess);
            Session::flash('alert-class', 'alert-success');
        }
        redirect_to_home_page("modules/chat/index.php");
    } elseif (isset($_GET['edit_conference'])) {
        $pageName = $langEdit;
        $navigation[] = ['url' => "{$urlServer}modules/chat/index.php?course=$course_code", 'name' => $langChat];

        $data['conf_id'] = $conf_id = $_GET['edit_conference'];
        $conf = Database::get()->querySingle("SELECT * FROM conference WHERE conf_id = ?d", $conf_id);
        $data['conf_title'] = $conf->conf_title;
        $data['rich_text_editor'] = rich_text_editor('description', 4, 20, $conf->conf_description, options: array('id' => 'description'));
        $data['aiTextGenerator'] = (new AITextGeneratorService($course_id, $uid))->isEnabledForCourse(AI_MODULE_TEXT_GENERATOR);
        $data['conf_chat_activity'] = $conf->chat_activity;
        $data['conf_status'] = $conf->status;
        $data['conf_user_id'] = $conf_user_id = $conf->user_id;
        $html_option = '';
        $chat_users = get_course_users($course_id);

        if ($conf_user_id > 0) {
            $existing_chat_users = explode(',', $conf_user_id);
            foreach ($chat_users as $chat_user_id) {
                if (in_array($chat_user_id, $existing_chat_users)) {
                    $selected = ' selected';
                } else {
                    $selected = '';
                }
                $html_option .= "<option value='$chat_user_id' $selected>" . uid_to_name($chat_user_id) . " (" . uid_to_name($chat_user_id, 'username') . ")</option>";
            }
        } else {
            foreach ($chat_users as $chat_user_id) {
                $html_option .= "<option value='$chat_user_id'>" . uid_to_name($chat_user_id) . " (" . uid_to_name($chat_user_id, 'username') . ")</option>";
            }
        }

        $data['html_option'] = $html_option;
        view('modules.chat.edit', $data);
        exit;
    }
}

$q = array();
if ($is_editor) {
    $data['action_bar'] = action_bar(array(
        array('title' => $langAdd,
            'url' => "index.php?add_conference&amp;course=$course_code",
            'icon' => 'fa-plus-circle',
            'level' => 'primary-label',
            'button-class' => 'btn-success')));
    $q = Database::get()->queryArray("SELECT * FROM conference WHERE course_id=?d ORDER BY conf_id DESC",$course_id);
} else {
    $q = Database::get()->queryArray("SELECT * FROM conference WHERE course_id=?d AND status = 'active' 
        AND (chat_activity = false OR (chat_activity = true AND agent_created = TRUE AND chat_activity_id IS NOT NULL AND agent_id IS NOT NULL)) 
        ORDER BY conf_id DESC", $course_id);
}

$data['q'] = $q;

view('modules.chat.index', $data);

/**
 * @brief display colmooc details (if any)
 * @param $conf_id
 * @param $chat_activity_id
 * @return string
 */
function colmooc_details($conf_id, $chat_activity_id) {

    global $is_editor, $course_id, $uid, $langColMoocCompletions, $langColMoocSessionStatusFinished;

    $conf_details = '';
    if ($is_editor) {
        $compl_cnt = Database::get()->querySingle("SELECT COUNT(cus.id) AS cnt FROM colmooc_user_session cus 
                    JOIN conference c ON (c.chat_activity_id = cus.activity_id) 
                    WHERE c.course_id = ?d AND c.conf_id = ?d AND cus.session_status = 1", $course_id, $conf_id)->cnt;
        $conf_details .= "<br/><small>($langColMoocCompletions: $compl_cnt)</small>";
    } else {
        $colmoocUserSession = Database::get()->querySingle("SELECT * FROM colmooc_user_session WHERE user_id = ?d AND activity_id = ?d", $uid, $chat_activity_id);
        if ($colmoocUserSession && $colmoocUserSession->session_status == 1) {
            $conf_details .= "<br/><small>($langColMoocSessionStatusFinished <i class='fa-solid fa-check'></i>)</small>";
        }
    }
    return $conf_details;
}