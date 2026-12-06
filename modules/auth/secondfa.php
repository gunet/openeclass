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
$require_valid_uid = true;
$secondfa_excluded = true;
$mail_ver_excluded = true;
$force_password_excluded = true;

require_once '../../include/baseTheme.php';
require_once 'modules/auth/auth.inc.php';

check_uid();

$uid = intval($_SESSION['uid']);

if (!isset($_SESSION['secondfa_required'])) {
    redirect_to_home_page('main/portfolio.php');
}

$auth_id = intval($_SESSION['secondfa_auth_id'] ?? secondfaApp::authIdForUser($uid));
$_SESSION['secondfa_auth_id'] = $auth_id;
$policy = secondfaApp::policyForAuthId($auth_id);

if (!secondfaApp::globallyEnabled() || $policy === 0) {
    secondfaApp::clearSessionState();
    redirect_to_home_page('main/portfolio.php');
}

$has_secret = secondfaApp::hasTotpFactor($uid);
if (!$has_secret && $policy !== 2) {
    secondfaApp::clearSessionState();
    redirect_to_home_page('main/portfolio.php');
}

$next = secondfa_normalize_next($_SESSION['secondfa_next'] ?? '');
$data['next'] = $next;
$data['has_secret'] = $has_secret;
$data['qr_svg'] = '';
$data['manual_key'] = '';

if (!$has_secret) {
    $keypack = secondfaApp::beginEnrollment($uid);
    if (!$keypack) {
        Session::Messages($langConfigError, 'alert-danger');
        $data['enrollment_error'] = true;
    } else {
        $data['qr_svg'] = $keypack[0];
        $data['manual_key'] = $keypack[1];
    }
}

if (isset($_POST['submit'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        csrf_token_error();
    }

    $next = secondfa_normalize_next($_POST['next'] ?? $_SESSION['secondfa_next'] ?? '');
    $attempts = intval($_SESSION['secondfa_attempts'] ?? 0);
    $secret = $has_secret ? secondfaApp::getTotpSecret($uid) : ($_SESSION['sfatempkey'] ?? '');
    $answer = $_POST['sfaanswer'] ?? '';

    if ($secret && secondfaApp::verifyCode($uid, $secret, $answer)) {
        if (!$has_secret) {
            secondfaApp::storeTotpSecret($uid, $secret);
        }
        secondfaApp::clearSessionState();
        session_regenerate_id(true);
        redirect_to_home_page($next !== '' ? $next : 'main/portfolio.php');
    }

    $attempts++;
    if ($attempts >= 5) {
        secondfaApp::clearSessionState();
        session_unset();
        session_destroy();
        session_start();
        Session::Messages($langSecondfaTooManyAttempts, 'alert-danger');
        redirect_to_home_page('main/login_form.php');
    }

    $_SESSION['secondfa_attempts'] = $attempts;
    Session::Messages($langSFAfail, 'alert-danger');
    $data['next'] = $next;
}

view('modules.auth.secondfa', $data);
