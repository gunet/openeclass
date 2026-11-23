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

require_once 'include/lib/learnPathLib.inc.php';
require_once 'modules/learnPath/viewerlib/response_helpers.php';

// Max seconds accepted in a single heartbeat. Regular heartbeats carry ~60s, but time
// held while the user is idle (silent hold + "Still there?" prompt, capped at 60 min) is
// credited in one go once the user interacts. The real guard is the wall-clock clamp below (now - accessed): nothing is
// written while a prompt is pending, so a delta can never exceed real elapsed time.
if (!defined('LP_TIME_MAX_DELTA')) {
    define('LP_TIME_MAX_DELTA', 3700);
}
// Tolerance added to the server-side elapsed time when clamping (network latency, timer drift).
if (!defined('LP_TIME_DELTA_SLACK')) {
    define('LP_TIME_DELTA_SLACK', 10);
}

/**
 * Format seconds in the column's native SCORM 1.2 format: hhhh:mm:ss.cc
 */
function lp_format_scorm_time(int $seconds): string {
    $seconds = max(0, $seconds);
    return sprintf('%04d:%02d:%02d.00', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
}

/**
 * Heartbeat endpoint for non-SCORM modules: adds active viewing time,
 * measured by the viewer, to lp_user_module_progress.total_time / session_time.
 *
 * POST: ump_id, delta (active seconds since last flush), session (cumulative
 * active seconds for this module visit), token (CSRF).
 *
 * @return string JSON envelope, or '' when there was nothing to record (204).
 */
function trackTime(): string {
    global $uid;

    if (!$uid) {
        return resp_return_json(['ok' => false, 'error' => 'Not authorized', 'code' => 'LP_NOT_AUTH']);
    }
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        return resp_return_json(['ok' => false, 'error' => 'Invalid token', 'code' => 'LP_FORBIDDEN']);
    }
    if (!isset($_POST['ump_id'], $_POST['delta'])) {
        return resp_return_json(['ok' => false, 'error' => 'Invalid input', 'code' => 'LP_BAD_REQUEST']);
    }

    $umpId = (int) $_POST['ump_id'];
    $ump = Database::get()->querySingle(
        "SELECT UMP.user_module_progress_id, UMP.learnPath_id, UMP.total_time, UMP.accessed,
                M.contentType, LP.course_id
           FROM lp_user_module_progress AS UMP
           JOIN lp_rel_learnPath_module AS LPM ON LPM.learnPath_module_id = UMP.learnPath_module_id
           JOIN lp_module AS M ON M.module_id = LPM.module_id
           JOIN lp_learnPath AS LP ON LP.learnPath_id = UMP.learnPath_id
          WHERE UMP.user_module_progress_id = ?d
            AND UMP.user_id = ?d",
        $umpId, $uid);
    if (!$ump) {
        return resp_return_json(['ok' => false, 'error' => 'Progress record not found', 'code' => 'LP_NOT_FOUND']);
    }
    if (!lp_is_time_tracked_type($ump->contentType)) {
        // SCORM and exercises record their own time; refuse to avoid double counting
        return resp_return_json(['ok' => false, 'error' => 'Content type not time-tracked', 'code' => 'LP_BAD_REQUEST']);
    }

    // Anti-inflation: a delta can't exceed the per-heartbeat cap nor the
    // wall-clock time elapsed since the previous write to this row.
    $delta = (int) $_POST['delta'];
    $accessedTs = $ump->accessed ? strtotime($ump->accessed) : false;
    $elapsed = $accessedTs ? max(0, time() - $accessedTs) + LP_TIME_DELTA_SLACK : LP_TIME_MAX_DELTA;
    $delta = min($delta, LP_TIME_MAX_DELTA, $elapsed);
    if ($delta <= 0) {
        return '';
    }

    $totalSeconds = scormTimeToSeconds($ump->total_time) + $delta;
    // session_time is the current visit's time; it can never exceed the total
    $sessionSeconds = min(max((int) ($_POST['session'] ?? $delta), $delta), $totalSeconds);

    Database::get()->query("UPDATE lp_user_module_progress
                               SET total_time = ?s,
                                   session_time = ?s,
                                   accessed = " . DBHelper::timeAfter() . "
                             WHERE user_module_progress_id = ?d",
        lp_format_scorm_time($totalSeconds), lp_format_scorm_time($sessionSeconds), $umpId);

    triggerLPGame($ump->course_id, $uid, $ump->learnPath_id, LearningPathEvent::UPDPROGRESS);
    triggerLPAnalytics($ump->course_id, $uid, $ump->learnPath_id);

    return resp_return_json([
        'ok' => true,
        'recorded' => $delta,
        'total_seconds' => $totalSeconds,
    ]);
}
