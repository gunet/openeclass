<?php
/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2026, Greek Universities Network - GUnet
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
 * @file webex_webhook.php
 * @brief receive the notifications of Webex about the end of meetings, to update the attendance of their sessions.
 * The address of each session is given to Webex by create_webex_attendance_webhook().
 */

use GuzzleHttp\Client;
use modules\tc\Webex\Api\Repository as WebexRepository;

require_once '../../include/baseTheme.php';
require_once 'modules/tc/functions.php';

session_write_close();

$session = isset($_GET['id']) ? Database::get()->querySingle("SELECT * FROM tc_session WHERE id = ?d", $_GET['id']) : null;
$body = file_get_contents('php://input');
if ($_SERVER['REQUEST_METHOD'] != 'POST' || !$session || !is_webex_api_session($session)
        || !is_valid_webex_webhook_token($session, (string) ($_GET['token'] ?? ''))
        || !WebexRepository::isValidWebhookSignature($body, $_SERVER['HTTP_X_SPARK_SIGNATURE'] ?? '',
            webex_webhook_secret($session))) {
    http_response_code(403);
    exit;
}

// Webex only waits for a few seconds, so reply before contacting it
http_response_code(204);
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

$notification = json_decode($body);
$options = webex_session_options($session);
$instance_id = (string) ($notification->data->id ?? '');
if (($notification->resource ?? '') != 'meetings' || ($notification->event ?? '') != 'ended'
        || (string) ($notification->data->meetingNumber ?? '') !== ($options['webexMeetingNumber'] ?? '')
        || !str_starts_with($instance_id, $session->meeting_id)) {
    exit;
}

// Webex reports the participants of the instance that ended after a few minutes, within 10 minutes as a rule.
// The attendance is updated again by finish_webex_attendance() after the end of the session.
set_time_limit(WEBEX_REPORT_DELAY + 60);
$repository = new WebexRepository(new Client());
for ($waited = 0; $waited < WEBEX_REPORT_DELAY; $waited += 20) {
    try {
        $participants = $repository->getMeetingParticipants($instance_id, $options['webexHost']);
        if ($participants && !array_filter($participants, fn($p) => ($p->state ?? '') != 'end')) {
            break;
        }
    } catch (Exception $e) {
        // the instance may not be known yet
    }
    sleep(20);
}
try {
    with_tc_session_lock($session->id, function ($session) use ($instance_id) {
        // the list of instances may not include the one that ended yet
        import_webex_attendance($session, $instance_id);
    });
} catch (Exception $e) {
    error_log("Webex API: update of attendance in session $session->id failed: " . $e->getMessage());
}
