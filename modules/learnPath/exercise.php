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
 * @file exercise.php
 * @brief Runs an exercise module of a learning path inside the player's iframe:
 *        includes the exercise module's own pages (exercise_submit.php,
 *        exercise_result.php) with an ExerciseHost, so that every link, form and
 *        redirect comes back here and new attempts are linked to the user's
 *        progress row. Also reached as modules/units/view.php?res_type=lp_exercise.
 *
 * Parameters: lp_path (path id), lp_module (module id), lp_ump (progress row id,
 * 0 for anonymous users), lp_op = run | result | abandon | (landing page).
 *
 * Everything here runs at global scope: the exercise pages read $exerciseHost
 * with `global`. Nothing is printed before an exercise page is included, so its
 * background requests (oral / upload saves, refreshSession, endExerciseNoSubmit)
 * reach it untouched.
 */

// exercise objects live in $_SESSION: their classes must be loaded before the session starts
require_once __DIR__ . '/../exercise/exercise.class.php';
require_once __DIR__ . '/../exercise/question.class.php';
require_once __DIR__ . '/../exercise/answer.class.php';
require_once __DIR__ . '/../exercise/ExerciseHost.php';

$require_current_course = true;
$guest_allowed = true;
require_once __DIR__ . '/../../include/baseTheme.php';
require_once 'include/lib/learnPathLib.inc.php';

$bare_layout = true;
// the bare layout has no fixed header to clear
$head_content .= "<style>.main-section{padding-top:0!important;min-height:0}</style>";

$unit = $unit ?? null; // set by modules/units/view.php
$lp_op = $_GET['lp_op'] ?? '';

// script for pages without a running attempt: clears the leave guard of the
// learning path player (if we are inside it) and, after an attempt, refreshes its progress
$lp_parent_script = fn(bool $commit) => "<script>
    (function () {
        try {
            var lp = window.parent !== window ? window.parent.eclassLP : null;
            if (lp) {
                lp.exerciseGuard = null;" . ($commit ? "
                if (typeof lp.onCommit === 'function') { lp.onCommit(); }" : '') . "
            }
        } catch (e) {}
    })();
</script>";

$lp_alert = function (string $message) use (&$tool_content, &$head_content, $lp_parent_script) {
    $tool_content .= "<div class='col-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$message</span></div></div>";
    $head_content .= $lp_parent_script(false);
    draw($tool_content, 2);
    exit;
};

// abandon is sent while the player moves on to the next module, so for anonymous users
// the session no longer points at this one, that operation only ends attempts of this session
$lp_ctx = lp_exercise_context(intval($_GET['lp_path'] ?? 0), intval($_GET['lp_module'] ?? 0),
    intval($_GET['lp_ump'] ?? 0), intval($uid), (bool) $is_editor, $lp_op != 'abandon');
if (!$lp_ctx) {
    if ($lp_op == 'abandon') {
        http_response_code(403);
        exit;
    }
    $lp_alert($langNoAccessPrivilages);
}
$exerciseId = $lp_ctx->exerciseId;
$exerciseHost = new ExerciseHost(
    lp_exercise_base_url($course_code, $lp_ctx->pathId, $lp_ctx->moduleId, $lp_ctx->umpId, $unit),
    $lp_ctx->umpId ?: null, true);

// the exercise pages take the exercise from the request: force the validated one
// no Safe Exam Browser token login through this page
$_GET['exerciseId'] = $_REQUEST['exerciseId'] = $exerciseId;
if (isset($_POST['exerciseId'])) {
    $_POST['exerciseId'] = $exerciseId;
}
unset($_GET['uid'], $_REQUEST['uid'], $_GET['seb'], $_REQUEST['seb']);

// attempts of this user linked to any of their progress rows of this learning path module
$lp_linked_attempt = function (string $where, ...$args) use ($lp_ctx, $exerciseId, $uid) {
    return Database::get()->querySingle("SELECT EUR.`eurid` FROM `exercise_user_record` AS EUR
            JOIN `lp_user_module_progress` AS UMP ON UMP.`user_module_progress_id` = EUR.`lp_user_module_progress_id`
           WHERE EUR.`eid` = ?d AND EUR.`uid` = ?d AND UMP.`user_id` = ?d
             AND UMP.`learnPath_module_id` = ?d AND UMP.`learnPath_id` = ?d AND $where
           ORDER BY EUR.`eurid` DESC LIMIT 1",
        $exerciseId, $uid, $uid, $lp_ctx->learnPathModuleId, $lp_ctx->pathId, ...$args);
};

// a notice of the exercise page (cancel request sent on unload) and the abandon
// operation may still end an attempt of an exercise that became incompatible
$lp_ending = $lp_op == 'abandon' ||
    ($lp_op == 'run' && ($_POST['action'] ?? '') == 'endExerciseNoSubmit');
if (!$lp_ending) {
    $lp_exercise = new Exercise();
    if (!$lp_exercise->read($exerciseId)) {
        $lp_alert($langExerciseNotFound);
    }
    $lp_reason = lp_exercise_incompatibility($lp_exercise);
    if ($lp_reason) {
        $lp_alert($lp_reason == 'exam' ? $langExExamIncompatibleWithLP : $langExIncompatibleWithLP);
    }
}

if ($lp_op == 'run') {
    if (isset($_GET['eurId'])) {
        // resume only an attempt already linked to this module, since resuming
        // through the host moves the attempt to the host's progress row
        if (!$lp_linked_attempt('EUR.`eurid` = ?d', intval($_GET['eurId']))) {
            Session::flash('message', $langNoAccessPrivilages);
            Session::flash('alert-class', 'alert-warning');
            redirect_to_home_page($exerciseHost->backUrl());
        }
    }
    // leave guard for the player: lets it cancel the running attempt when the user moves on
    // pages of this operation without an attempt form clear it
    $lp_abandon_url = json_encode($urlAppend . $exerciseHost->backUrl() . '&lp_op=abandon');
    $lp_token = json_encode($_SESSION['csrf_token']);
    $lp_message = json_encode(html_entity_decode(strip_tags($langLeaveExerciseWarning), ENT_QUOTES, 'UTF-8'));
    $head_content .= "<script>
        $(function () {
            try {
                var lp = window.parent !== window ? window.parent.eclassLP : null;
                if (!lp) { return; }
                if (!document.querySelector('form.exercise')) { lp.exerciseGuard = null; return; }
                lp.exerciseGuard = {
                    message: $lp_message,
                    release: function () {
                        $(window).off('beforeunload unload');
                        document.cookie = 'inExercise=; expires=Thu, 01 Jan 1970 00:00:01 GMT;';
                        var data = new FormData();
                        data.append('token', $lp_token);
                        navigator.sendBeacon($lp_abandon_url, data);
                    }
                };
            } catch (e) {}
        });
    </script>";
    require 'modules/exercise/exercise_submit.php';
    exit;
}

if ($lp_op == 'result') {
    $lp_record = Database::get()->querySingle("SELECT `eid` FROM `exercise_user_record` WHERE `eurid` = ?d",
        intval($_GET['eurId'] ?? 0));
    if (!$lp_record or $lp_record->eid != $exerciseId) {
        Session::flash('message', $langExerciseNotFound);
        Session::flash('alert-class', 'alert-warning');
        redirect_to_home_page($exerciseHost->backUrl());
    }
    if (!isset($_GET['pdf'])) {
        $head_content .= $lp_parent_script(true);
    }
    require 'modules/exercise/exercise_result.php';
    exit;
}

if ($lp_op == 'abandon') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' or !validate_csrf_token($_POST['token'] ?? '')) {
        http_response_code(403);
        exit;
    }
    require_once 'include/log.class.php';
    if ($uid) {
        $lp_active = Database::get()->queryArray("SELECT `eurid` FROM `exercise_user_record`
            WHERE `lp_user_module_progress_id` = ?d AND `uid` = ?d AND `eid` = ?d AND `attempt_status` = ?d",
            $lp_ctx->umpId, $uid, $exerciseId, ATTEMPT_ACTIVE);
        $lp_active = array_map(fn($row) => intval($row->eurid), $lp_active);
    } else {
        // anonymous attempts are not linked, use the ones of this session
        $lp_active = array_values(array_filter(array_map('intval', $_SESSION['exerciseUserRecordID'][$exerciseId] ?? []),
            fn($eurid) => (bool) Database::get()->querySingle("SELECT 1 AS found FROM `exercise_user_record`
                WHERE `eurid` = ?d AND `uid` = 0 AND `eid` = ?d AND `attempt_status` = ?d", $eurid, $exerciseId, ATTEMPT_ACTIVE)));
    }
    $lp_row = Database::get()->querySingle("SELECT `title` FROM `exercise` WHERE `id` = ?d", $exerciseId);
    $lp_title = $lp_row ? $lp_row->title : '';
    foreach ($lp_active as $lp_eurid) {
        // as the cancel request of exercise_submit.php (action=endExerciseNoSubmit)
        Database::get()->query("UPDATE `exercise_user_record` SET `record_end_date` = ?t, `attempt_status` = ?d, `secs_remaining` = ?d
            WHERE `eurid` = ?d", date('Y-m-d H:i:s'), ATTEMPT_CANCELED, 0, $lp_eurid);
        Log::record($course_id, MODULE_ID_EXERCISE, LOG_MODIFY, [
            'title' => $lp_title,
            'legend' => $langCancel,
            'eurid' => $lp_eurid]);
        // session entries of that attempt, as unset_exercise_var() in exercise_submit.php
        foreach (array_keys($_SESSION['exerciseUserRecordID'][$exerciseId] ?? [], $lp_eurid) as $lp_attempt_value) {
            unset($_SESSION['exerciseUserRecordID'][$exerciseId][$lp_attempt_value],
                $_SESSION['exerciseResult'][$exerciseId][$lp_attempt_value],
                $_SESSION['questionList'][$exerciseId][$lp_attempt_value],
                $_SESSION['password'][$exerciseId][$lp_attempt_value]);
        }
    }
    // the cached exercise must not outlive the visit (it skips the hidden-exercise check)
    unset($_SESSION['objExercise'][$exerciseId]);
    if ($lp_ctx->umpId) {
        lp_sync_exercise_progress($lp_ctx->umpId);
    }
    http_response_code(204);
    exit;
}

// landing page (also the host's back URL): start or continue an attempt, see the last result
$startUrl = q($urlAppend . $exerciseHost->startUrl());
$lp_resume = $lp_linked_attempt('EUR.`attempt_status` = ?d', ATTEMPT_PAUSED);
$lp_resume_active = false;
if (!$lp_resume and $lp_exercise->continueTimeLimit()) {
    $lp_resume = $lp_linked_attempt('EUR.`attempt_status` = ?d AND TIME_TO_SEC(TIMEDIFF(NOW(), EUR.`record_end_date`)) < ?d',
        ATTEMPT_ACTIVE, 60 * $lp_exercise->continueTimeLimit());
    $lp_resume_active = (bool) $lp_resume;
}
$lp_last_result = $lp_linked_attempt('EUR.`attempt_status` = ?d', ATTEMPT_COMPLETED);

$pageName = $lp_exercise->selectTitle();
$lp_password = '';
if ($lp_exercise->selectPasswordLock() and !$is_editor) {
    $lp_password = "<div class='mb-3'>
            <label for='lp_password' class='control-label-notes'>$langExercisePasswordModalTitle</label>
            <input type='password' class='form-control' id='lp_password' name='password' autocomplete='off' required>
        </div>";
}
if ($lp_resume) {
    $lp_action = $startUrl . '&amp;eurId=' . intval($lp_resume->eurid);
    $lp_button = $langContinueAttempt;
    $lp_notice = $lp_resume_active ? "<p>$langContinueAttemptNotice</p>" : '';
} else {
    $lp_action = $startUrl;
    $lp_button = $langStart;
    $lp_notice = '';
}
$lp_description = $lp_exercise->selectDescription();
$tool_content .= "<div class='col-12'><div class='card panelCard card-default px-lg-4 py-lg-3'>
    <div class='card-header border-0'><h2 class='text-heading-h3 mb-0'>" . q($pageName) . "</h2></div>
    <div class='card-body'>" .
        ($lp_description ? "<div class='mb-4'>" . standard_text_escape($lp_description) . "</div>" : '') . "
        <form method='post' action='$lp_action'>
            $lp_notice
            $lp_password
            <div class='d-flex flex-wrap align-items-center gap-3'>
                <button type='submit' class='btn submitAdminBtn'>$lp_button</button>";
if ($lp_last_result) {
    $tool_content .= "<a class='btn submitAdminBtnDefault' href='" .
        q($urlAppend . $exerciseHost->resultUrl(intval($lp_last_result->eurid))) . "'>$langExercicesResult</a>";
}
$tool_content .= "</div></form></div></div></div>";
$head_content .= $lp_parent_script(true);
draw($tool_content, 2, null, $head_content);
