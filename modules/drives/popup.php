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
require_once 'clouddrive.php';

$drive = CloudDriveManager::getSessionDrive();

$redirect = $_GET[CloudDriveManager::CALLBACK] ?? null;
if ($redirect)
    $_SESSION[$drive->getName() . "_" . CloudDriveManager::CALLBACK] = $redirect;

if ($drive->isAuthorized()) {
    emit_postmessage_and_close($drive, 'ok', null);
    die();
}

$callback_auth = $drive->getCallbackToken();
if (!$callback_auth) {
    header('Location: ' . $drive->getAuthURL());
    die();
}

if ($drive->authorize($callback_auth)) {
    emit_postmessage_and_close($drive, 'ok', null);
} else {
    emit_postmessage_and_close($drive, 'error', 'Unable to authorize user');
}
die();

function emit_postmessage_and_close($drive, $status, $reason): void {
    global $urlServer;

    $payload = ['status' => $status, 'drive' => $drive->getName()];
    if ($reason !== null) $payload['reason'] = $reason;

    $fallbackUrl = null;
    $sessionKey = $drive->getName() . "_" . CloudDriveManager::CALLBACK;
    if (isset($_SESSION[$sessionKey])) {
        $candidate = $_SESSION[$sessionKey];
        if (!strpbrk($candidate, "\r\n") && is_url_accepted($candidate)) {
            $redirectHost = strtolower(parse_url($candidate, PHP_URL_HOST) ?? '');
            $allowedHost = strtolower(parse_url($urlServer, PHP_URL_HOST) ?? '');
            if ($redirectHost !== '' && $redirectHost === $allowedHost) {
                $fallbackUrl = preg_replace_callback(
                    '#://([^/]+)/([^?]+)#',
                    function ($match) {
                        return '://' . $match[1] . '/' . join('/', array_map('rawurlencode', explode('/', $match[2])));
                    },
                    $candidate
                );
            }
        }
    }

    $payloadJson  = json_encode($payload);
    $fallbackJson = json_encode($fallbackUrl);

    echo "<script>\n";
    echo "(function () {\n";
    echo "  try {\n";
    echo "    if (window.opener && !window.opener.closed) {\n";
    echo "      window.opener.postMessage($payloadJson, window.location.origin);\n";
    echo "      window.close();\n";
    echo "      return;\n";
    echo "    }\n";
    echo "  } catch (e) {}\n";
    echo "  var fb = $fallbackJson;\n";
    echo "  if (fb) { window.location.href = fb; } else { document.body.textContent = 'Unable to complete authorization.'; }\n";
    echo "})();\n";
    echo "</script>\n";
}
