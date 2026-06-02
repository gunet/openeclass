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

session_start();
require_once '../clouddrive.php';

use Jenssegers\Blade\Blade;

$drive = CloudDriveManager::getSessionDrive();

$url = trim(addslashes(array_key_exists('url', $_POST) ? $_POST['url'] : $drive->getDefaultURL()));
$username = trim(addslashes(array_key_exists('username', $_POST) ? $_POST['username'] : ""));
$password = array_key_exists('password', $_POST) ? $_POST['password'] : "";

if ($drive->checkCredentials($url, $username, $password)) {
    header('Location: ' . '../popup.php?' . $drive->getDriveDefaultParameter() . "&" . $drive->getCallbackName() . '=' . $drive->encodeCredentials($url, $username, $password));
    die();
}

$views = $webDir . '/resources/views/';
$cacheDir = $webDir . '/storage/views/';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}
if (!is_writable($cacheDir)) {
    $cacheDir = sys_get_temp_dir() . '/storage';
    if (!(is_dir($cacheDir) or mkdir($cacheDir, 0755, true))) {
        die("Error: Unable to find a writable storage directory.");
    }
}

$template_base = $urlAppend . 'template/' . $theme;

$themeOverrideUrl = ($theme_id && file_exists($webDir . '/' . $theme_css))
    ? $urlAppend . 'courses/theme_data/' . $theme_id . '/style_str.css?v=' . CACHE_SUFFIX
    : '';

$blade = new Blade($views, $cacheDir);
echo $blade->make('modules.drives.plugins.credential_auth', [
    'url' => $url,
    'username' => $username,
    'driveParam' => $drive->getDriveDefaultParameter(),
    'template_base' => $template_base,
    'language' => $language,
    'themeOverrideUrl' => $themeOverrideUrl,
])->render();
