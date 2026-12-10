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


$require_login = true;
$require_valid_uid = TRUE;
include '../../include/baseTheme.php';
require_once 'modules/auth/auth.inc.php';
require_once 'include/lib/hierarchy.class.php';
require_once 'include/lib/user.class.php';
require_once 'modules/admin/custom_profile_fields_functions.php';
require_once 'modules/progress/process_functions.php';
require_once 'include/lib/ai/services/AIService.php';

$tree = $data['tree'] = new Hierarchy();
$user = $data['user'] = new User();
$data['action_bar_blog_portfolio'] = $data['action_bar'] = $data['action_bar_unreg'] = $data['provider_type'] = $data['model_name'] = '';
$data['user_ai_services'] = [];

$toolName = $langPortfolio;
$pageName = $langMyProfile;

$is_simple_user = false;
if (isset($_GET['id']) and isset($_GET['token'])) {
    $data['id'] = $id = intval($_GET['id']);
    if (!token_validate($data['id'], $_GET['token'], 3600)) {
        forbidden($_SERVER['REQUEST_URI']);
    }
    $toolName = $langUserProfile;
    $qstatus = Database::get()->querySingle("SELECT status FROM user WHERE id = ?d", $uid)->status;
    if ($qstatus == USER_STUDENT) {
        $is_simple_user = true;
    }
} else {
    $data['id'] = $id = $uid;
}
$data['is_simple_user'] = $is_simple_user;

//Display tutor's available tutor.
if (isset($_GET['view']) and isset($_GET['show_tutor'])) {
    $tutor_id = intval($_GET['show_tutor']);
    $start = date('Y-m-d H:i:s', strtotime($_GET['start']));
    $end = date('Y-m-d H:i:s', strtotime($_GET['end']));
    $eventArr = array();
    $result_events = Database::get()->queryArray("SELECT * FROM date_availability_user
                                                    WHERE start BETWEEN (?t) AND (?t)
                                                    AND user_id = ?d", $start, $end, $tutor_id);

    if($result_events){
        foreach($result_events as $row){
            $eventArr[] = [
                'id' => $row->id,
                'start' => $row->start,
                'end' => $row->end,
                'user_id' => $row->user_id
            ];
        }
    }
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($eventArr);
    exit();
}

$data['userdata'] = Database::get()->querySingle("SELECT surname, givenname, username, email, status, phone, am, registered_at,
                                            has_icon, description, password, eportfolio_enable, eportfolio_token,
                                            email_public, phone_public, am_public, pic_public
                                        FROM user
                                        WHERE id = ?d", $data['id']);

$is_user_teacher = false;
$data['privilege'] = null;
$myBooks = '';
if ($data['userdata']->status == USER_TEACHER) {
    $is_user_teacher = true;
} else {
    $myBooks = '&myBooks=true';
}
$data['is_user_teacher'] = $is_user_teacher;

$q = Database::get()->querySingle('SELECT privilege FROM admin WHERE user_id = ?d', $data['id']);
if ($q) {
    $data['privilege'] = $q->privilege;
}

if ($data['userdata']) {
    $auth = array_search($data['userdata']->password, $auth_ids);
    if (!$auth) {
        $auth = 1;
    }
    if ($auth != 1) {
        $allow_password_change = false;
    } else {
        $allow_password_change = true;
    }
    $data['allow_password_change'] = $allow_password_change;
    if ($uid == $data['id']) {
        $passurl = $urlServer . 'main/profile/password.php';
        $data['action_bar'] =
            action_bar(array(
                array('title' => $langModProfile,
                    'url' => "profile.php?edProfile=true",
                    'icon' => 'fa-edit',
                    'button-class' => 'submitAdminBtn',
                    'level' => 'primary-label'),
                array('title' => $langChangePass,
                    'url' => $passurl,
                    'icon' => 'fa-key',
                    'button-class' => 'submitAdminBtn',
                    'show' => $allow_password_change,
                    'level' => 'primary-label'),
                array('title' => $langAIMyProvider,
                    'url' => 'ai_provider.php',
                    'icon' => 'fa-solid fa-robot',
                    'level' => 'primary-label',
                    'show' => $is_user_teacher && get_config('ai_user_keys', 1)),
                array('title' => "$langNotifyActions $langsOfCourses",
                    'url' => "emailunsubscribe.php",
                    'icon' => 'fa-envelope',
                    'button-class' => 'submitAdminBtn',
                    'level' => 'primary-label',
                    'show' => (!get_config('dont_mail_unverified_mails') or get_mail_ver_status($uid) == EMAIL_VERIFIED) and (!empty($_SESSION['courses']))),
                array('title' => $langThemeSettings,
                    'url' => 'theme_settings.php',
                    'icon' => 'fa-solid fa-palette',
                    'level' => 'primary-label',
                    'show' => get_config('enable_user_theme_customization', 0)),
                array('title' => $langAvailableDateForUser,
                    'url' => "add_available_dates.php?user_id=$uid",
                    'icon' => 'fa-solid fa-calendar',
                    'button-class' => 'submitAdminBtn',
                    'level' => 'secondary',
                    'show' => ($is_user_teacher && get_config('individual_group_bookings'))),
                array('title' => $langMYBookings,
                    'url' => "available_booking.php?user_id=$uid$myBooks",
                    'icon' => 'fa-solid fa-book',
                    'button-class' => 'submitAdminBtn',
                    'level' => 'secondary',
                    'show' => (get_config('individual_group_bookings'))),
                array('title' => $langUnregUser,
                    'url' => '../unreguser.php',
                    'icon' => 'fa-times',
                    'level' => 'secondary',
                    'show' => ($uid == $id))
                ));
        $data['action_bar_unreg'] = 1;

    } else {
        if (get_config('dropbox_allow_personal_messages')) {
            $data['action_bar'] =
                action_bar(array(
                    array('title' => $langProfileSendMail,
                        'url' => $urlAppend . "modules/message/index.php?upload=1&amp;id=$data[id]",
                        'icon' => 'fa-envelope',
                        'button-class' => 'submitAdminBtn mb-2 me-2 rounded-pill',
                        'level' => 'primary-label')
                    ));
        }
    }

    // hybridauth providers information. available only for the current user.
    $data['authFullName'] = $authFullName;
    if ($data['id'] == $uid) {
        $data['extAuthList'] = Database::get()->queryArray("SELECT auth.auth_id, auth_name FROM auth, user_ext_uid
            WHERE auth.auth_id = user_ext_uid.auth_id AND user_ext_uid.user_id = ?d", $data['id']);
    }

    $data['profile_img'] = profile_image($data['id'], IMAGESIZE_LARGE, 'img-responsive img-circle img-profile img-public-profile');
    $data['cert_completed'] = $cert_completed = Database::get()->queryArray("SELECT cert_title,identifier,template_id,cert_issuer,assigned "
                                        . "FROM certified_users "
                                        . "WHERE add_my_profile = ?d AND (user_fullname = ?s OR user_id = ?d)", 1, uid_to_name($uid, 'fullname'), $uid);

    if (count($data['cert_completed']) > 0) {
        foreach ($data['cert_completed'] as $d) {
            $cert_file = '';
            $certFilename = Database::get()->querySingle("SELECT `filename` FROM certificate_template WHERE id = ?d", $d->template_id)->filename;
            if (!str_contains($certFilename, '.html')) { // new way
                $cert_file = getFilenames(true, $d->template_id, 'thumbnail');
            } else { // old way
                $f = explode('.html', $certFilename);
                if (count($f) > 0) {
                    $cert_file = $urlServer . "courses/user_progress_data/cert_templates/" . $f[0] . "_thumbnail.png";
                }
            }
            $d->cert_path = $cert_file;
        }
    }

    // Check if OpenBadges is enabled
    $openBadgesApp = ExtAppManager::getApp('openbadges');
    $openBadgesEnabled = $openBadgesApp && $openBadgesApp->isEnabled();
    $data['openBadgesEnabled'] = $openBadgesEnabled;

    // Personal Info + Academic Info (left) | About Me + Awards (right)
    $data['deptIds'] = $user->getDepartmentIds($id);
    $data['hasCerts'] = count($cert_completed) > 0;
    $data['hasExternal'] = isset($openBadgesEnabled) && $openBadgesEnabled && isset($badge_external) && count($badge_external) > 0;

    //get completed badges (always fetch, but export functionality will be hidden if disabled)
    $gameQ = "SELECT a.*, b.title,"
            . " b.description, b.issuer, b.active, b.created, b.id as badge_id, b.course_id,"
            . " a.id as user_badge_id, a.external_assertion_id, b.allow_export"
            . " FROM user_badge a "
            . " JOIN badge b ON (a.badge = b.id) "
            . " WHERE a.user = ?d "
            . "AND a.completed = 1 "
            . "AND a.add_my_profile = 1 "
            . "AND b.active = 1 "
            . "AND b.bundle != -1 "
            . "AND (b.expires IS NULL OR b.expires > NOW())";
    $data['badge_completed'] = $badge_completed = Database::get()->queryArray($gameQ, $uid);

    $data['hasBadges'] = count($badge_completed) > 0;
    // Get external badges synced from backpack (only if OpenBadges is enabled)
    if ($openBadgesEnabled) {
    $externalBadgesQ = "SELECT id as user_badge_id, "
            . " title, description, issuer, image_url, issued_on as created, "
            . " external_assertion_id, external_collection_id, "
            . " created_at, updated_at "
            . " FROM user_badge_external "
            . " WHERE user_id = ?d "
            . " ORDER BY issued_on DESC";
    $data['badge_external'] = Database::get()->queryArray($externalBadgesQ, $uid);
    } else {
        $data['badge_external'] = [];
    }

    // Get AI tools info (if enabled)
    if ($is_user_teacher && get_config('ai_user_keys', 1)) {
        $q = Database::get()->querySingle("SELECT provider_type, model_name FROM ai_user_provider WHERE user_id = ?d", $uid);
        if ($q) {
            $data['provider_type'] = $provider_type = $q->provider_type;
            $data['model_name'] = $model_name = $q->model_name;
        }

        $ai_services = AIService::getAIServices();
        $user_ai_services = AIService::getAIUserServices();
        foreach ($user_ai_services as $user_ai_service) {
            $data['user_ai_services'][] = $ai_services[$user_ai_service];
        }
    }
}

view('main.profile.index', $data);

/**
 * check access to user profiles
 * @global type $status
 * @param type $level
 * @return boolean
 */
function allow_access($level) {

    global $id;

    if ($id == $_SESSION['uid']) { // if we are current user
        return true;
    } else if ($level == ACCESS_USERS) { // if we have allowed it
        return true;
    } elseif ($_SESSION['status'] == USER_TEACHER) { // if we are a teacher
        return true;
    } elseif (isset($_GET['course'])) {
        $c = $_GET['course'];
        if ($_SESSION['courses'][$c] == USER_TEACHER) { // if we are course teacher
          return true;
        }
    } else {
        return false;
    }
}
