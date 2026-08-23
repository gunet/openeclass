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
 * @file bootstrap.php
 * @brief Minimal, session-free bootstrap for API v2.
 *
 * Replaces `require_once include/init.php`. That file is written for browser page
 * loads and, when pulled into an API request, does three unwanted things:
 *
 *   - starts a PHP session, producing a second identity derived from the request's
 *     cookies alongside the JWT identity resolved by AuthMiddleware;
 *   - forces `Content-Type: text/html`;
 *   - can end the request with `header('Location:'); exit` from 17 call sites
 *     (maintenance, double-login lock, mail verification, forced password change,
 *     SSO transition, upgrade), sending a JSON client an HTML redirect.
 *
 * v2 needs exactly four things from the legacy stack: the Database class,
 * get_config(), the constants in include/constants.php, and $webDir / $siteName.
 * Everything here is limited to providing those.
 */

/**
 * Fail before Slim exists. Emits JSON instead of redirecting to an HTML page.
 */
function api_v2_bootstrap_fail(string $code, string $message): void
{
    http_response_code(503);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'error' => [
            'code' => $code,
            'message' => $message,
            'timestamp' => date('c'),
        ]
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

date_default_timezone_set('Europe/Athens');   // identical to include/init.php
mb_internal_encoding('UTF-8');

// Repo root. init.php uses fix_directory_separator(), which is declared inside
// init.php itself, so the normalisation is inlined here instead.
$webDir = str_replace('\\', '/', dirname(__DIR__, 2));

// Legacy helpers resolve their includes relative to the repo root, so keep the
// working directory init.php established.
chdir($webDir);

require_once 'vendor/autoload.php';

// main_lib.php provides get_config() and requires include/constants.php, which is
// where COURSE_OPEN / USER_TEACHER and friends come from. It declares functions
// only -- no session, no output, no headers at include time.
require_once 'include/main_lib.php';

// Security headers init.php applied to every response (init.php:642-646).
// add_framebusting_headers() is deliberately NOT called: it pulls in ExtAppManager
// and the LTI publish config on every request, and only the HTML docs page could
// benefit from X-Frame-Options. The other two are single header() calls.
add_nosniff_headers();
add_xxsfilter_headers();

if (!file_exists('config/config.php')) {
    api_v2_bootstrap_fail('NOT_INSTALLED', 'Platform is not installed.');
}
require_once 'config/config.php';

require_once 'modules/db/database.php';
try {
    Database::get();
} catch (Exception $e) {
    api_v2_bootstrap_fail('DATABASE_UNAVAILABLE', 'Database is unavailable.');
}

$siteName = get_config('site_name');
