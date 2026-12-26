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
 * @file oauth_authorize.php
 * @brief Browser half of the API v2 authorization code grant.
 *
 * GET /api/v2/oauth/authorize checks the request and sends the system browser
 * here. A user who is not logged in goes through the platform's own login page,
 * with every method it offers (password, LDAP, CAS, Shibboleth, social), and
 * comes back. A user who was already logged in in this browser is asked to
 * confirm the account first, or to switch to another one. Either way the browser
 * then leaves for the app's redirect_uri with a short-lived code, which the app
 * exchanges at /api/v2/oauth/token. See api/v2/src/Services/AppSessions.php.
 */

require_once '../../include/baseTheme.php';
require_once 'include/log.class.php';

use OpenEclass\Api\Services\AppSessions;

$params = array_intersect_key($_GET, array_flip(
    ['response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state']
));
$selfPath = 'modules/auth/oauth_authorize.php?' . http_build_query($params);

$error = AppSessions::authorizationRequestError($params);
if ($error and !$error[2]) {
    // Never redirect to a client or URI that is not registered.
    Session::flash('message', $langApiAppInvalidRequest);
    Session::flash('alert-class', 'alert-danger');
    redirect_to_home_page();
}
if ($error) {
    redirect_to_home_page(AppSessions::redirectWith($params['redirect_uri'], [
        'error' => $error[0],
        'error_description' => $error[1],
        'state' => $params['state'] ?? null,
    ]), true);
}

// "Use another account": end this browser session and log in afresh. Offered
// only to eclass logins: after a CAS, Shibboleth or similar login the
// provider's own session would sign the same user straight back in.
$canSwitch = $session->getLoginMethod() === 'eclass';
if ($uid and $canSwitch and isset($_GET['switch_account'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
    Database::get()->query("INSERT INTO loginout (loginout.id_user, loginout.ip, loginout.when, loginout.action)
        VALUES (?d, ?s, " . DBHelper::timeAfter() . ", 'LOGOUT')", $uid, Log::get_client_ip());
    foreach (array_keys($_SESSION) as $key) {
        unset($_SESSION[$key]);
    }
    session_regenerate_id(true);
    $uid = 0;
}

if (!$uid) {
    // Remembered across the login, so the user is not asked to confirm the
    // account they have just logged in with, and so a password change or
    // e-mail verification the login forces first comes back here.
    AppSessions::setPendingAuthorization($selfPath);
    redirect_to_home_page('main/login_form.php?next=' . urlencode($selfPath));
}

$justLoggedIn = AppSessions::pendingAuthorization() !== null;
AppSessions::clearPendingAuthorization();

$confirmed = isset($_POST['continue']) && isset($_POST['token']) && validate_csrf_token($_POST['token']);

if ($justLoggedIn or $confirmed) {
    $code = AppSessions::issueCode(AppSessions::CODE_AUTHORIZATION, $uid, [
        'client_id' => $params['client_id'],
        'redirect' => $params['redirect_uri'],
        'code_challenge' => $params['code_challenge'],
    ]);
    redirect_to_home_page(AppSessions::redirectWith($params['redirect_uri'], [
        'code' => $code,
        'state' => $params['state'] ?? null,
    ]), true);
}

$pageName = $langLogin;
$clientName = q(AppSessions::CLIENTS[$params['client_id']]['name']);
$userName = q(trim($_SESSION['givenname'] . ' ' . $_SESSION['surname']) . ' (' . $_SESSION['uname'] . ')');
$prompt = sprintf($langApiAppSignInAs, "<strong>$clientName</strong>", "<strong>$userName</strong>");
$action = q($urlAppend . $selfPath);
$csrf = generate_csrf_token_form_field();
// A link rather than a second submit button, so it takes the secondary
// (outlined) style, like the cancel links of form_buttons().
$switchButton = $canSwitch
    ? "<a href='" . q($urlAppend . $selfPath . '&switch_account=1&' . generate_csrf_token_link_parameter()) . "' class='btn cancelAdminBtn'>$langApiAppUseAnotherAccount</a>"
    : '';

$tool_content = "
<div class='col-12'>
    <div class='form-wrapper form-edit'>
        <p class='mb-4'>$prompt</p>
        <form method='post' action='$action' class='d-flex flex-wrap gap-3'>
            $csrf
            <button type='submit' name='continue' value='1' class='btn submitAdminBtnDefault'>$langContinue</button>
            $switchButton
        </form>
    </div>
</div>";

draw($tool_content, 0);
