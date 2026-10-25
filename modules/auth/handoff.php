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
 * @file handoff.php
 * @brief Opens a web session for an app WebView from an API v2 login.
 *
 * The app asks POST /api/v2/auth/web-session for a short-lived URL to this page and
 * loads it in its WebView. The code logs the WebView in as the app's user, in
 * the mobile layout, and redirects to the requested page. The web session
 * remembers the app session it came from and ends with it (see include/init.php).
 *
 * It also sets the eclass_app_webview cookie, which marks the WebView as the
 * app's after its session expires, whatever its User-Agent says.
 *
 * A code that is invalid or expired sends the WebView to the mobile
 * session-expired page, which the app already catches to ask for a fresh URL.
 * See api/v2/src/Services/AppSessions.php.
 */

// This page replaces the WebView's session, so it must not be turned away
// because the session it replaces has ended (see include/init.php).
define('API_HANDOFF', true);
require_once '../../include/baseTheme.php';
require_once 'modules/auth/auth.inc.php';

use OpenEclass\Api\Services\AppSessions;

$code = isset($_GET['code']) && is_string($_GET['code'])
    ? AppSessions::redeemCode(AppSessions::CODE_WEB_SESSION, $_GET['code'])
    : null;
$user = $code ? AppSessions::activeUser((int) $code->session_id) : null;

if (!$user or (int) $user->id !== (int) $code->user_id) {
    redirect_to_home_page('modules/mobile/msession_expired.php');
}

// Whatever this WebView was logged in as before, it is now the app's user.
// Cleared before login_hook(), which records the session id for the double
// login lock and so must see the id the session keeps.
foreach (array_keys($_SESSION) as $key) {
    unset($_SESSION[$key]);
}
session_regenerate_id(true);

$userObj = new User();
$options = login_hook(array(
    'accept' => true,
    'user_id' => $user->id,
    'attributes' => [],
    'status' => $user->status,
    'departments' => $userObj->getDepartmentIds($user->id),
    'am' => $user->am));
if (!$options['accept']) {
    deny_access();
}

$admin_rights = get_admin_rights($user->id);
if ($admin_rights == ADMIN_USER) {
    $_SESSION['is_admin'] = 1;
} elseif ($admin_rights == POWER_USER) {
    $_SESSION['is_power_user'] = 1;
} elseif ($admin_rights == USERMANAGE_USER) {
    $_SESSION['is_usermanage_user'] = 1;
} elseif ($admin_rights == DEPARTMENTMANAGE_USER) {
    $_SESSION['is_departmentmanage_user'] = 1;
}

$_SESSION['uid'] = $user->id;
$_SESSION['uname'] = $user->username;
$_SESSION['surname'] = $user->surname;
$_SESSION['givenname'] = $user->givenname;
$_SESSION['status'] = $user->status;
$_SESSION['email'] = $user->email;
$_SESSION['mobile'] = true;
$_SESSION['api_app_session'] = (int) $code->session_id;
$GLOBALS['language'] = $_SESSION['langswitch'] = $user->lang;
user_hook($user->id);
$session->setLoginTimestamp();
$session->setLoginMethod('eclass');

// Outlives the session, so that once it expires this WebView is still
// recognised and sent to the page the app catches (is_mobile_app_webview()).
setcookie('eclass_app_webview', '1', time() + 10 * 365 * 24 * 3600, $urlAppend);

redirect_to_home_page($code->redirect);
