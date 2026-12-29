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
 * @brief display all certificates -- initial screen
 */
function display_certificates(): void
{
    global $course_id, $tool_content, $head_content, $course_code, $is_editor, $uid,
           $langNoCertificates, $langNoCertificatesStud, $langActive, $langInactive, $langNoThumbnail,
           $langEditChange, $langNewCertificate, $langActivate, $langDeactivate,
           $webDir, $langTotalPercentCompleteness, $langDelete, $langConfirmDelete;

    if ($is_editor) {
        $sql_cer = Database::get()->queryArray("SELECT id, title, description, active, template FROM certificate WHERE course_id = ?d", $course_id);
    } else {
        $sql_cer = Database::get()->queryArray("SELECT id, title, description, active, template FROM certificate WHERE course_id = ?d AND active = 1", $course_id);
    }


    $tool_content .= "<div class='col-12 mt-4'>";

    if ($is_editor) {
        $tool_content .= "
            <div class='d-flex justify-content-end mb-3'>
                <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;newcert=1' class='btn submitAdminBtn'>
                    <span class='fa fa-plus'></span>&nbsp;&nbsp;&nbsp;$langNewCertificate
                </a>
            </div>";
    }

    if (count($sql_cer) == 0) {
        $msg = $is_editor ? $langNoCertificates : $langNoCertificatesStud;
        $tool_content .= "<p class='text-center text-muted'>$msg</p>";
    } else {
        foreach ($sql_cer as $data) {
            $template_details    = get_certificate_template($data->template);
            $template_name       = key($template_details);
            $template_filename   = $template_details[$template_name];
            $thumbnail_filename  = preg_replace('/.html/', '_thumbnail.png', $template_filename);

            if (!file_exists($webDir . CERT_TEMPLATE_PATH . $thumbnail_filename)) {
                $img_html = "<i class='fa-solid fa-ban fa-2x text-muted' title='$langNoThumbnail'></i>";
            } else {
                $cert_thumbnail = certificate_thumbnails($data->template);
                $img_html = "<img src='{$cert_thumbnail}' style='width:80px;height:auto;border-radius:6px;' alt='" . q($template_name) . "'>";
            }

            $pill = $data->active
                ? "<span class='badge-outline-success' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:600;background:transparent;'>$langActive</span>"
                : "<span class='badge-outline-danger' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:600;background:transparent;'>$langInactive</span>";

            if (!$is_editor) {
                $total = Database::get()->querySingle("SELECT COUNT(*) as cnt FROM certificate_criterion WHERE certificate = ?d", $data->id)->cnt;
                $done  = Database::get()->querySingle(
                    "SELECT COUNT(*) as cnt FROM user_certificate_criterion
                     JOIN certificate_criterion ON user_certificate_criterion.certificate_criterion = certificate_criterion.id
                     AND certificate_criterion.certificate = ?d AND user = ?d", $data->id, $uid)->cnt;
                $pct = $total > 0 ? round($done / $total * 100) : 0;
                $right_html = "
                    <div class='reward-bar-inner'>
                        <div class='text_muted_cl' style='font-size:13px; margin-bottom:8px;'>$langTotalPercentCompleteness</div>
                        <div class='d-flex align-items-center gap-3'>
                            <div class='progress_bar_certificates'>
                                <div class='progress_bar_fill_certificates' style='width:{$pct}%;'></div>
                            </div>
                            <span class='text_muted_cl' style='font-size:14px;font-weight:600;min-width:40px;text-align:right;'>{$pct}%</span>
                        </div>
                    </div>";
            } else {
                $right_html = action_button(array(
                    array(
                        'title' => $langEditChange,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;certificate_id=$data->id&amp;edit=1",
                        'icon' => 'fa-pencil'
                    ),
                    array(
                        'title' => $data->active ? $langDeactivate : $langActivate,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;certificate_id=$data->id&amp;vis=" . ($data->active ? '0' : '1'),
                        'icon' => $data->active ? 'fa-eye-slash' : 'fa-eye'
                    ),
                    array(
                        'title' => $langDelete,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;del_cert=$data->id",
                        'icon' => 'fa-xmark',
                        'class' => 'delete',
                        'confirm' => $langConfirmDelete,
                        'form-fields' => generate_csrf_token_form_field()
                    ),
                ));
            }

            $cert_url = "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;certificate_id=$data->id";
            if ($is_editor) {
                $tool_content .= "
                <div class='reward-list-card' onclick=\"window.location.href='$cert_url'\" style='cursor:pointer;'>
                    <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                        <div class='reward-img-col'>$img_html</div>
                        <div class='reward-title-col'>
                            <div style='font-size:16px;font-weight:700;margin-bottom:8px;'>" . q($data->title) . "</div>
                            $pill
                        </div>
                        <div class='reward-bar-col d-flex align-items-center justify-content-end' onclick='event.stopPropagation();'>$right_html</div>
                    </div>
                </div>";
            } else {
                $tool_content .= "
                <a href='$cert_url' class='reward-list-card'>
                    <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                        <div class='reward-img-col'>$img_html</div>
                        <div class='reward-title-col'>
                            <div style='font-size:16px;font-weight:700;margin-bottom:8px;'>" . q($data->title) . "</div>
                            $pill
                        </div>
                        <div class='reward-bar-col d-flex align-items-center'>$right_html</div>
                    </div>
                </a>";
            }
        }
    }

    $tool_content .= "</div>";
}


/**
 * @brief display all badges -- initial screen
 */
function display_badges(): void
{
    global $course_id, $tool_content, $head_content, $course_code, $is_editor, $uid,
           $langNoBadges, $langNoBadgesStud, $langEditChange, $langDelete,
           $langActivate, $langDeactivate, $langNewBadge, $langConfirmDelete,
           $langActive, $langInactive, $urlServer, $langTotalPercentCompleteness;

    if ($is_editor) {
        $sql_cer = Database::get()->queryArray("SELECT id, title, description, active, icon FROM badge WHERE course_id = ?d AND bundle >= 0", $course_id);
    } else {
        $sql_cer = Database::get()->queryArray("SELECT id, title, description, active, icon FROM badge WHERE course_id = ?d AND active = 1 AND bundle >= 0", $course_id);
    }

    $tool_content .= "<div class='col-12 mt-4'>";

    if ($is_editor) {
        $tool_content .= "
            <div class='d-flex justify-content-end mb-3'>
                <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;newbadge=1' class='btn submitAdminBtn'>
                    <span class='fa fa-plus'></span>&nbsp;&nbsp;&nbsp;$langNewBadge
                </a>
            </div>";
    }

    if (count($sql_cer) == 0) {
        $msg = $is_editor ? $langNoBadges : $langNoBadgesStud;
        $tool_content .= "<p class='text-center text-muted'>$msg</p>";
    } else {
        foreach ($sql_cer as $data) {
            $badge_details = get_badge_icon($data->icon);
            $badge_icon    = $badge_details[key($badge_details)];
            $icon_name     = key($badge_details);
            $icon_link     = $urlServer . BADGE_TEMPLATE_PATH . $badge_icon;

            $pill = $data->active
                ? "<span class='badge-outline-success' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:600;background:transparent;'>$langActive</span>"
                : "<span class='badge-outline-danger' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:600;background:transparent;'>$langInactive</span>";

            if (!$is_editor) {
                $total = Database::get()->querySingle("SELECT COUNT(*) as cnt FROM badge_criterion WHERE badge = ?d", $data->id)->cnt;
                $done  = Database::get()->querySingle(
                    "SELECT COUNT(*) as cnt FROM user_badge_criterion
                     JOIN badge_criterion ON user_badge_criterion.badge_criterion = badge_criterion.id
                     AND badge_criterion.badge = ?d AND user = ?d", $data->id, $uid)->cnt;
                $pct = $total > 0 ? round($done / $total * 100) : 0;
                $right_html = "
                    <div class='reward-bar-inner'>
                        <div class='text_muted_cl' style='font-size:13px;margin-bottom:8px;'>$langTotalPercentCompleteness</div>
                        <div class='d-flex align-items-center gap-3'>
                            <div class='progress_bar_badges'>
                                <div class='progress_bar_fill_badges' style='width:{$pct}%;'></div>
                            </div>
                            <span class='text_muted_cl' style='font-size:14px;font-weight:600;min-width:40px;text-align:right;'>{$pct}%</span>
                        </div>
                    </div>";
            } else {
                $right_html = action_button(array(
                    array(
                        'title' => $langEditChange,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;badge_id=$data->id&amp;edit=1",
                        'icon' => 'fa-pencil'
                    ),
                    array(
                        'title' => $data->active ? $langDeactivate : $langActivate,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;badge_id=$data->id&amp;vis=" . ($data->active ? '0' : '1'),
                        'icon' => $data->active ? 'fa-eye-slash' : 'fa-eye'
                    ),
                    array(
                        'title' => $langDelete,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;del_badge=$data->id",
                        'icon' => 'fa-xmark',
                        'class' => 'delete',
                        'confirm' => $langConfirmDelete,
                        'form-fields' => generate_csrf_token_form_field()
                    )
                ));
            }

            $badge_url = "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;badge_id=$data->id";
            if ($is_editor) {
                $tool_content .= "
                <div class='reward-list-card' onclick=\"window.location.href='$badge_url'\" style='cursor:pointer;'>
                    <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                        <div class='reward-img-col'>
                            <img alt='$icon_name' src='$icon_link' style='width:64px;height:auto;'>
                        </div>
                        <div class='reward-title-col'>
                            <div style='font-size:16px;font-weight:700;margin-bottom:8px;'>" . q($data->title) . "</div>
                            $pill
                        </div>
                        <div class='reward-bar-col d-flex align-items-center justify-content-end' onclick='event.stopPropagation();'>$right_html</div>
                    </div>
                </div>";
            } else {
                $tool_content .= "
                <a href='$badge_url' class='reward-list-card'>
                    <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                        <div class='reward-img-col'>
                            <img alt='$icon_name' src='$icon_link' style='width:64px;height:auto;'>
                        </div>
                        <div class='reward-title-col'>
                            <div style='font-size:16px;font-weight:700;margin-bottom:8px;'>" . q($data->title) . "</div>
                            $pill
                        </div>
                        <div class='reward-bar-col d-flex align-items-center'>$right_html</div>
                    </div>
                </a>";
            }
        }
    }

    $tool_content .= "</div>";
}

/**
 * @brief display all points games -- initial screen
 */
function display_points_games(): void
{
    global $course_id, $tool_content, $head_content, $course_code, $is_editor,
           $langResetPointsGame, $langConfirmResetPointsGame,
           $langNoPointsGames, $langNoPointsGamesStud, $langEditChange, $langPurge,
           $langActivate, $langDeactivate, $langNewPointsGame,
           $langActive, $langInactive, $langConfirmPurgePointsGame,
           $langPoints, $langLevel, $langReadMore,
           $uid, $langTotalPercentCompleteness, $urlServer, 
           $langInProgress, $langHasExpired, $langHasNotStarted;

    $current_time = date('Y-m-d H:i:s', strtotime('now'));

    if ($is_editor) {
        $sql_cer = Database::get()->queryArray("SELECT id, title, description, active, starts, expires FROM points_game WHERE course_id = ?d ORDER BY starts DESC", $course_id);
    } else {
        $sql_cer = Database::get()->queryArray("SELECT id, title, description, active, starts, expires FROM points_game WHERE course_id = ?d AND active = 1 ORDER BY starts DESC", $course_id);
    }

    $tool_content .= "<div class='col-12 mt-4'>";

    if ($is_editor) {
        $tool_content .= "<div class='d-flex justify-content-end mb-3'>
            <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;newpointsgame=1' class='btn submitAdminBtn'>
                <span class='fa fa-plus'></span>&nbsp;&nbsp;$langNewPointsGame
            </a>
        </div>";
    }

    if (count($sql_cer) == 0) {
        $msg = $is_editor ? $langNoPointsGames : $langNoPointsGamesStud;
        $tool_content .= "<p class='text-center text-muted py-4'>$msg</p>";
    } else {
        foreach ($sql_cer as $data) {

            $start_date = date_format(date_create_from_format('Y-m-d H:i:s', $data->starts), 'd/m/Y');
            $end_date   = date_format(date_create_from_format('Y-m-d H:i:s', $data->expires), 'd/m/Y');
            $status_html = '';
            if ($data->active) {
                $status_html .= "<span class='badge Primary-600-bg'>$langActive</span>";
                if ($current_time >= $data->starts && $current_time <= $data->expires) {
                    $status_html .= "<span class='d-flex align-items-center gap-1'>
                                        $langInProgress
                                        <div style='width: 12px; height:12px;' class='spinner-grow text-success' role='status'></div>
                                        <div style='width: 12px; height:12px;' class='spinner-grow text-danger' role='status'></div>
                                        <div style='width: 12px; height:12px;' class='spinner-grow text-warning' role='status'></div>
                                        <div style='width: 12px; height:12px;' class='spinner-grow text-info' role='status'></div>
                                    </span>";
                } elseif ($current_time < $data->starts) {
                    $status_html .= "<span class='badge Warning-200-bg'>$langHasNotStarted</span>";
                } elseif ($current_time > $data->expires) {
                    $status_html .= "<span class='badge Accent-200-bg'>$langHasExpired</span>";
                }
            } else {
                $status_html .= "<span class='badge Accent-200-bg'>$langInactive</span>";
            }
            $desc_html = !empty($data->description)
                ? "<div class='pg-list-desc' title='" . htmlspecialchars($data->description) . "'>" . htmlspecialchars($data->description) . "</div>"
                : '';

            $badge_html = "<div class='pg-list-badge' style='display:flex;align-items:center;justify-content:center;background:#2563eb;border-radius:10px;'>
                <i class='fa-solid fa-puzzle-piece' style='color:#fff;font-size:22px;'></i>
            </div>";

            if (!$is_editor) {
                $user_progress = PointsGame::getNextLevelInfo($uid, $data->id);
                $current_points = $user_progress['current_points'];
                $level_num = $user_progress['current_level_num'] ?? '';
                //$pct = $user_progress['progress_percentage'] ?? 0;
                $pct = 0;
                $pointslevels = Database::get()->queryArray("SELECT * FROM points_game_levels WHERE points_game = ?d ORDER BY required_points ASC", $data->id);
                if (!empty($level_num) && count($pointslevels) > 0) {
                    $pct = round(($level_num/count($pointslevels))*100, 2);
                }
                $level_part = $level_num !== '' && $level_num !== null
                    ? "<span class='pg-list-sep'>|</span><span>$langLevel $level_num</span>"
                    : '';
                $points_part = "<span class='pg-list-sep'>|</span><span>$current_points $langPoints</span>";

                // Resolve level icon: current level's, or first level's as fallback
                $icon_level_id = $user_progress['current_level_id'] ?? null;
                if (!$icon_level_id && isset($pointslevels[0])) {
                    $icon_level_id = $pointslevels[0]->id;
                }
                $level_icon_fn = null;
                if ($icon_level_id) {
                    $lbi = Database::get()->querySingle(
                        "SELECT bi.filename FROM points_game_levels pgl JOIN badge_icon bi ON bi.id = pgl.icon WHERE pgl.id = ?d", $icon_level_id);
                    if ($lbi) { $level_icon_fn = $lbi->filename; }
                }
                if ($level_icon_fn) {
                    $badge_html = "<img src='" . $urlServer . BADGE_TEMPLATE_PATH . q($level_icon_fn) . "' class='pg-list-badge' style='background:transparent;object-fit:contain;border-radius:10px;' alt=''>";
                }

                $progress_html = "
                <div class='mt-3'>
                    <div class='pg-list-bar-label'>$langTotalPercentCompleteness</div>
                    <div class='d-flex align-items-center gap-2'>
                        <div class='pg-list-bar-outer'>
                            <div class='pg-list-bar-inner' style='width:{$pct}%'></div>
                        </div>
                        <span class='pg-list-bar-pct'>{$pct}%</span>
                    </div>
                </div>";
            } else {
                $level_part = '';
                $points_part = '';
                $progress_html = '';
            }

            $game_url = "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;points_game_id=$data->id";
            $pg_link_open  = (!$is_editor && $current_time >= $data->starts) ? "<a href='$game_url' class='pg-list-card-link' style='display:block;text-decoration:none;color:inherit;'>" : '';
            $pg_link_close = (!$is_editor && $current_time >= $data->starts) ? "</a>" : '';

            $tool_content .= "{$pg_link_open}<div class='pg-list-card'>
                <div class='d-flex align-items-start gap-3'>
                    $badge_html
                    <div class='flex-grow-1 min-w-0'>
                        <div class='d-flex align-items-start justify-content-between gap-3 flex-wrap'>
                            <div class='pg-list-meta'>
                                <span class='pg-list-title'>" . htmlspecialchars($data->title) . "</span>
                                $status_html
                                $level_part
                                $points_part
                            </div>
                            <span class='pg-list-date'>$start_date &ndash; $end_date</span>";

            if ($is_editor) {
                $tool_content .= action_button(array(
                    array(
                        'title' => $langEditChange,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;points_game_id=$data->id&amp;edit=1",
                        'icon' => 'fa-edit'
                    ),
                    array(
                        'title' => $data->active ? $langDeactivate : $langActivate,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;points_game_id=$data->id&amp;vis=" . ($data->active ? '0' : '1'),
                        'icon' => $data->active ? 'fa-eye-slash' : 'fa-eye'
                    ),
                    array(
                        'title' => $langResetPointsGame,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;reset_points_game=$data->id",
                        'icon' => 'fa-arrows-rotate',
                        'confirm' => $langConfirmResetPointsGame,
                        'form-fields' => generate_csrf_token_form_field()
                    ),
                    array(
                        'title' => $langPurge,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;purge_points_game=$data->id",
                        'icon' => 'fa-solid fa-xmark',
                        'class' => 'delete',
                        'confirm' => $langConfirmPurgePointsGame,
                        'form-fields' => generate_csrf_token_form_field()
                    )
                ));
            }

            $read_more = $is_editor ? "<a href='$game_url' class='pg-list-more'>$langReadMore &rarr;</a>" : '';
            $tool_content .= "
                        </div>
                        $progress_html
                        $desc_html
                        $read_more
                    </div>
                </div>
            </div>{$pg_link_close}";
        }
    }

    $tool_content .= "</div>";
}


/**
 * @brief display course completion (special type of badge)
 */
function display_course_completion(): void
{
    global $course_id, $tool_content, $head_content, $course_code, $is_editor, $uid, $urlServer,
           $langDelete, $langCourseCompletionNotActivated, $langActivateCourseCompletion,
           $langCriteria, $langCompleted, $langSurveyNotStarted, $langActive, $langInactive,
           $langRubricCrit, $langNoActivCert, $langActivate, $langDeactivate, $langTotalPercentCompleteness,
           $langsActivities, $langYouHaveCompleted, $langFrom2, $langCourseCompletion, $langConfirmDelete;

    $data = Database::get()->querySingle("SELECT id, title, description, active, icon FROM badge
                                         WHERE course_id = ?d AND bundle = -1 AND unit_id = 0", $course_id);

    if (!$data && !$is_editor) {
        return;
    }

    if (!$data) {
        $tool_content .= "
            <div class='col-12 mt-4'>
                <div class='card rounded-3'>
                    <div class='card-body p-4 text-center py-5'>
                        <i class='fa fa-trophy fa-3x text-muted mb-3'></i>
                        <p class='text-muted'>$langCourseCompletionNotActivated</p>
                        <a href='{$_SERVER['SCRIPT_NAME']}?course={$course_code}&amp;tab=course_completion&amp;newcc=1' class='btn submitAdminBtn'>
                            <i class='fa fa-power-off'></i>&nbsp;&nbsp;$langActivateCourseCompletion</a>
                    </div>
                </div>
            </div>";
        return;
    }

    // Fetch criteria
    $all_criteria = Database::get()->queryArray("SELECT id, activity_type, threshold, operator FROM badge_criterion WHERE badge = ?d", $data->id);
    $total = count($all_criteria);

    // Completed criteria for current user
    $done_ids = [];
    if (!$is_editor) {
        $done_rows = Database::get()->queryArray(
            "SELECT badge_criterion FROM user_badge_criterion
             JOIN badge_criterion ON user_badge_criterion.badge_criterion = badge_criterion.id
             AND badge_criterion.badge = ?d AND user = ?d", $data->id, $uid);
        foreach ($done_rows as $r) {
            $done_ids[] = $r->badge_criterion;
        }
    }

    $editor_btns = action_button(array(
        array('title' => $data->active ? $langDeactivate : $langActivate,
             'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;badge_id={$data->id}&amp;vis=" . ($data->active ? '0' : '1'),
             'icon' => 'fa-power-off'
        ),
        array('title' => $langDelete,
             'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;del_badge=$data->id&amp;tab=course_completion",
             'icon' => 'fa-xmark',
             'class' => 'delete',
             'confirm' => $langConfirmDelete,
             'form-fields' => generate_csrf_token_form_field()
        ),
    ));

    $done = count($done_ids);
    $pct  = $total > 0 ? round($done / $total * 100) : 0;

    // Donut SVG
    $r = 35; $cx = 45; $cy = 45; $sw = 8;
    $circ   = round(2 * M_PI * $r, 2);
    $filled = round($circ * $pct / 100, 2);
    $donut_svg = "<svg width='90' height='90' viewBox='0 0 90 90'>
        <circle cx='$cx' cy='$cy' r='$r' fill='none' stroke='#e5e7eb' stroke-width='$sw'/>
        <circle cx='$cx' cy='$cy' r='$r' fill='none' stroke='#2563eb' stroke-width='$sw'
            stroke-dasharray='$filled $circ' stroke-linecap='round'
            transform='rotate(-90 $cx $cy)'/>
    </svg>";

    $status_pill = $data->active
        ? "<span class='cc-pill-active'>$langActive</span>"
        : "<span class='cc-pill-inactive'>$langInactive</span>";

    $sub_text = $is_editor
        ? "$total $langCriteria"
        : "$langYouHaveCompleted $done $langFrom2 $total $langsActivities";

    // Summary card
    if ($is_editor) {
        $tool_content .= "
            <div class='reward-list-card' onclick=\"window.location.href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;badge_id=$data->id'\" style='cursor:pointer;'>
                <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                    <div class='reward-title-col'>
                        <div style='font-size:16px;font-weight:700;margin-bottom:8px;'>$langCourseCompletion</div>
                        $status_pill
                    </div>
                    <div class='reward-bar-col d-flex align-items-center justify-content-end' onclick='event.stopPropagation();'>
                        $editor_btns
                    </div>
                </div>
            </div>";
    } else {
        $tool_content .= "
            <div class='col-12 mt-4'>
                <div class='card rounded-3'>
                    <div class='card-body p-4'>
                        <div class='d-flex justify-content-center align-items-center gap-4'>
                            <div class='cc-donut-wrap'>
                                $donut_svg
                                <div class='cc-donut-pct'>{$pct}%</div>
                            </div>
                            <div>
                                <div class='default-dark-text' style='font-size:17px;font-weight:700;margin-bottom:4px;'>$langTotalPercentCompleteness</div>
                                <div class='text_muted_cl' style='font-size:13px;margin-bottom:10px;'>$sub_text</div>                            
                            </div>
                        </div>
                    </div>
                </div>
            </div>";
    }

    if (!$is_editor || isset($_GET['badge_id'])) { // Activities card
        $tool_content .= "
        <div class='col-12 mt-4'>
            <div class='card rounded-3'>
                <div class='card-body p-4'>
                    <div class='d-flex justify-content-between align-items-center mb-3'>
                        <h2 class='text-heading-h3 mb-0'>$langCriteria</h2>
                    </div>";

        if ($total > 0) {
            $tool_content .= "<div class='row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3 mt-1'>";

            foreach ($all_criteria as $criterion) {
                $resource_data = get_resource_details('badge', $criterion->id);
                $activity_style = get_activity_style($criterion->activity_type);
                $activity_title = q($resource_data['title']);
                $activity_type_label = q($resource_data['type']);

                if (!empty($criterion->operator) && $criterion->threshold !== null) {
                    $op = get_operators();
                    $op_content = $op[$criterion->operator] ?? $criterion->operator;
                    $threshold = (int)$criterion->threshold == $criterion->threshold ? (int)$criterion->threshold : $criterion->threshold;
                    $criteria_html = "<div class='progress-activity-criteria'>$langRubricCrit: $op_content $threshold</div>";
                } else {
                    $criteria_html = '';
                }

                $is_done = in_array($criterion->id, $done_ids);
                if ($is_editor) {
                    $act_status_pill = '';
                } elseif ($is_done) {
                    $act_status_pill = "<div style='display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;margin-top:auto;align-self:flex-start;border:1.5px solid #16a34a;color:#16a34a;background:transparent;'><i class='fa fa-check-circle'></i> $langCompleted</div>";
                } else {
                    $act_status_pill = "<div style='display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;margin-top:auto;align-self:flex-start;border:1.5px solid #f97316;color:#ea580c;background:transparent;'><i class='fa fa-clock-o'></i> $langSurveyNotStarted</div>";
                }

                $act_url = $resource_data['url'] ?? null;
                $act_link_open = $act_url ? "<a class='progress-activity-card-link' href='{$urlServer}{$act_url}' style='display:block;text-decoration:none;color:inherit;height:100%;'>" : '';
                $act_link_close = $act_url ? "</a>" : '';
                $tool_content .= "
                <div class='col'>
                    {$act_link_open}<div class='progress-activity-card'>
                        <div class='d-flex align-items-center gap-3 mb-2'>
                            <div class='progress-activity-icon' style='background:{$activity_style['color']};'>
                                <i class='fa {$activity_style['icon']}'></i>
                            </div>
                            <span class='progress-activity-type-label'>$activity_type_label</span>
                        </div>
                        <div class='progress-activity-name'>$activity_title</div>
                        $criteria_html
                        $act_status_pill
                    </div>{$act_link_close}
                </div>";
            }
            $tool_content .= "</div>";
        } else {
            $tool_content .= "<p class='text-center text-muted'>$langNoActivCert</p>";
        }
    }
    $tool_content .= "
                </div>
            </div>
        </div>";
}

/**
 * @brief display all certificate activities
 * @param type $element
 * @param type $certificate_id
 */
function display_activities($element, $id, $unit_id = 0) {

    global $tool_content, $course_code, $is_editor, $action_bar,
           $langNoActivCert, $langTitle, $langType, $langRefreshProgress,
           $langOfAssignment, $langExerciseAsModuleLabel, $langOfBlog,
           $langMediaAsModuleLabel, $langOfEBook, $langOfPoll, $langWiki,
           $langNumInForum, $langOfBlogComments, $langConfirmDelete,
           $langOfLearningPath, $langOfLearningPathDuration, $langOfLearningPathProgressMeasure,
           $langDelete, $langEditChange, $langDocumentAsModuleLabel, $langCourseParticipation,
           $langAdd, $langBack, $langUsers, $langOfGradebook, $langOfLearningPathLessonStatus,
           $langValue, $langNumInForumTopic, $langOfCourseCompletion, $langOfUnitCompletion,
           $course_id, $langUnitCompletion, $langUnitPrerequisites, $langNewUnitPrerequisite,
           $langNoUnitPrerequisite, $langAssignmentParticipation, $langAttendance,
           $langPointsGameRecActivities, $langPointsGameOneTimeActivities, $langPointsGameNoRecActivities,
           $langPointsGameNoOneTimeActivities, $langPoints, $langForumParticipation,
           $langRubricCrit, $head_content, $uid, $langCompleted, $langExport,
           $langSurveyNotStarted, $urlServer, $langCriteria, $langRefreshProgressInfo,
           $langPrint, $langFullScreen, $langNewTab, $langCancel;

    require_once 'include/lib/modalboxhelper.class.php';
    ModalBoxHelper::loadModalBox(false);

    load_js('tools.js');
    load_js('bootstrap-table');
    
    //fix for delete confirmation not showing due to bootstrap-table plugin
    $tool_content .= "
    <script>
        $(document).on('post-body.bs.table', function () {
            $('.confirmAction').off('click');
            act_confirm();
        });
    </script>
    
    <script>

        $(document).on('click', '.colorboxframe', function (e) {
            $('.colorboxframe').colorbox();
        });

        $(document).on('click', '.fileModal', function (e) {
            e.preventDefault();
            var fileURL = $(this).attr('href');
            var fileTitle = q($(this).attr('title') || '');

            // BUTTONS declare
            var bts = {
                print: {
                    label: '$langPrint',
                    className: 'submitAdminBtn gap-1',
                    callback: function () {
                        var iframe = document.getElementById('fileFrame');
                        iframe.contentWindow.print();
                    }
                }
            };

            if (screenfull.enabled) {
                bts.fullscreen = {
                    label: '$langFullScreen',
                    className: 'submitAdminBtn gap-1',
                    callback: function () {
                        screenfull.request(document.getElementById('fileFrame'));
                        return false;
                    }
                };
            }

            bts.newtab = {
                label: '$langNewTab',
                className: 'submitAdminBtn gap-1',
                callback: function () {
                    window.open(fileURL, '_blank');
                    return false;
                }
            };

            bts.cancel = {
                label: '$langCancel',
                className: 'cancelAdminBtn'
            };

            bootbox.dialog({
                size: 'large',
                title: fileTitle,
                onEscape: true,
                backdrop: true,
                message:
                    '<div class=\"row\">' +
                        '<div class=\"col-12\">' +
                            '<div class=\"iframe-container\" style=\"height:500px;\">' +
                                '<iframe ' +
                                    'title=\"' + fileTitle + '\" ' +
                                    'id=\"fileFrame\" ' +
                                    'src=\"' + fileURL + '\" ' +
                                    'style=\"width:100%; height:500px; border:0;\">' +
                                '</iframe>' +
                            '</div>' +
                        '</div>' +
                    '</div>',
                buttons: bts
            });
        });
        
    </script>";

    if ($unit_id) {
        $link_id = "course=$course_code&amp;manage=1&amp;unit_id=$unit_id&amp;badge_id=$id";
        $show_users = false;
    } else {
        $show_users = true;
        if ($element == 'certificate') {
            $link_id = "course=$course_code&amp;certificate_id=$id";
        } elseif ($element == 'badge') {
            $link_id = "course=$course_code&amp;badge_id=$id";
        } else {
            $link_id = "course=$course_code&amp;points_game_id=$id";
            if (!$is_editor) {
                $pg_config = Database::get()->querySingle("SELECT config FROM points_game WHERE id = ?d", $id);
                $config = json_decode($pg_config->config, TRUE);
                if (empty($config['enable_leaderboard'])) {
                    $show_users = false;
                }
            }
        }
    }

    $action_bar = action_bar(
            array(
                array('title' => $langBack,
                    'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code",
                    'icon' => 'fa-reply',
                    'level' => 'primary',
                    'show'  => !$unit_id),
                array('title' => $langRefreshProgress,
                    'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;refresh=true",
                    'icon' => 'fa-refresh',
                    'link-attrs' => "title='$langRefreshProgressInfo'",
                    'level' => 'primary-label',
                    'show' => $element != 'points_game'
                ),
                array('title' => "$langExport",
                    'url' => "dumpcertificateresults.php?$link_id",
                    'icon' => 'fa-file-excel',
                    'level' => 'primary-label',
                    'show' => $element != 'points_game'
                )
            ));
    $tool_content .= $action_bar;
    if ($unit_id) {
        // check if unit completion is enabled
        $cc_enable = Database::get()->querySingle("SELECT count(id) as active FROM badge
                                                            WHERE course_id = ?d AND unit_id = ?d
                                                            AND bundle = -1", $course_id, $unit_id)->active;

        // check if current element is unit completion badge
        $cc_is_current = false;
        if ($element == 'badge') {
            $bundle = Database::get()->querySingle("select bundle from badge where id = ?d", $id)->bundle;
            if ($bundle && $bundle == -1) {
                $cc_is_current = true;
            }
        }
    } else {
        // check if course completion is enabled
        $cc_enable = Database::get()->querySingle("SELECT count(id) as active FROM badge
                                                            WHERE course_id = ?d AND bundle = -1
                                                            AND unit_id = ?d", $course_id, $unit_id)->active;

        // check if current element is course completion badge
        $cc_is_current = false;
        if ($element == 'badge') {
            $bundle = Database::get()->querySingle("select bundle from badge where id = ?d", $id)->bundle;
            if ($bundle && $bundle == -1) {
                $cc_is_current = true;
            }
        }
    }

    if ($element == 'points_game') {
        $tool_content .= display_points_game_settings($id);
    } else {
        // certificate details
        $tool_content .= display_settings($element, $id, $unit_id);
    }
    $addActivityBtn = action_button(array(
        array('title' => $unit_id ? $langOfUnitCompletion : $langOfCourseCompletion,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=". ($unit_id ? "unitcompletion" : "coursecompletion"),
            'icon' => 'fa fa-trophy',
            'show' => !$cc_enable && $element != 'points_game'),
        array('title' => $langOfAssignment,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . AssignmentEvent::ACTIVITY,
            'icon' => 'fa fa-flask space-after-icon',
            'class' => ''),
        array('title' => $langAssignmentParticipation,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . AssignmentSubmitEvent::ACTIVITY,
            'icon' => 'fa fa-flask space-after-icon',
            'class' => ''),
        array('title' => $langExerciseAsModuleLabel,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . ExerciseEvent::ACTIVITY,
            'icon' => 'fa fa-square-pen',
            'class' => ''),
        array('title' => $langOfBlog,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . BlogEvent::ACTIVITY,
            'icon' => 'fa fa-globe fa-fw',
            'show' => ($unit_id == 0),
            'class' => ''),
        array('title' => $langOfBlogComments,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=blogcomments",
            'icon' => 'fa fa-comment fa-fw',
            'show' => ($unit_id == 0),
            'class' => ''),
        /*array('title' => $langOfCourseComments,
              'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=coursecomments",
              'icon' => 'fa fa-edit space-after-icon',
              'class' => ''),*/
        array('title' => $langNumInForum,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . ForumEvent::ACTIVITY,
            'icon' => 'fa fa-comments fa-fw',
            'show' => ($unit_id == 0),
            'class' => ''),
        array('title' => $langNumInForumTopic,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . ForumTopicEvent::ACTIVITY,
            'icon' => 'fa fa-comments fa-fw',
            'class' => ''),
        array('title' => $langOfLearningPath,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=lp",
            'icon' => 'fa fa-solid fa-timeline fa-fw',
            'class' => '',
            'show' => $element != 'points_game'),
        array('title' => $langOfLearningPathDuration,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=lpduration",
            'icon' => 'fa fa-solid fa-timeline fa-fw',
            'class' => '',
            'show' => $element != 'points_game'),
        array('title' => $langOfLearningPathProgressMeasure,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=lpprogressmeasure",
            'icon' => 'fa fa-solid fa-timeline fa-fw',
            'class' => '',
            'show' => $element != 'points_game'),
        array('title' => $langOfLearningPathLessonStatus,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=lplessonstatus",
            'icon' => 'fa fa-solid fa-timeline fa-fw',
            'class' => '',
            'show' => $element != 'points_game'),
        /*array('title' => $langOfLikesSocial,
              'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=likesocial",
              'icon' => 'fa fa-edit space-after-icon',
              'class' => ''),
        array('title' => $langOfLikesForum,
              'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=likeforum",
              'icon' => 'fa fa-edit space-after-icon',
              'class' => ''),*/
        array('title' => $langDocumentAsModuleLabel,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=document",
            'icon' => 'fa fa-regular fa-folder fa-fw',
            'class' => ''),
        array('title' => $langMediaAsModuleLabel,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=multimedia",
            'icon' => 'fa fa-film space-after-icon',
            'class' => ''),
        array('title' => $langOfEBook,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=ebook",
            'icon' => 'fa fa-solid fa-book fa-fw',
            'class' => ''),
        array('title' => $langOfPoll,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=poll",
            'icon' => 'fa fa-solid fa-question fa-fw',
            'class' => ''),
        array('title' => $langWiki,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . WikiEvent::ACTIVITY,
            'icon' => 'fa fa-won-sign fa-fw',
            'class' => ''),
        array('title' => $langCourseParticipation,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=participation",
            'icon' => 'fa fa-area-chart fa-fw',
            'class' => '',
            'show' => $element != 'points_game'),
        array('title' => $langOfGradebook,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . GradebookEvent::ACTIVITY,
            'icon' => 'fa fa-solid fa-a space-after-icon',
            'show' => ($unit_id == 0) && ($element != 'points_game'),
            'class' => ''),
        array('title' => $langAttendance,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . AttendanceEvent::ACTIVITY,
            'icon' => 'fa fa-clipboard-user space-after-icon',
            'show' => ($unit_id == 0) && ($element != 'points_game'),
            'class' => ''),
        array('title' => $langOfCourseCompletion,
            'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act=" . CourseCompletionEvent::ACTIVITY,
            'icon' => 'fa fa-trophy',
            'show' => $cc_enable && !$cc_is_current && $element != 'points_game')),
        array(
            'secondary_title' => $langAdd,
            'secondary_icon' => 'fa-plus',
            'secondary_btn_class' => 'submitAdminBtn'
        ));

    if ($element == 'points_game') {

        $addRecActivityBtn = action_button(array(
            array('title' => $langOfBlog,
                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act_rec=" . BlogEvent::ACTIVITY,
                'icon' => 'fa fa-globe fa-fw',
                'show' => ($unit_id == 0),
                'class' => ''),
            array('title' => $langOfBlogComments,
                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act_rec=blogcomments",
                'icon' => 'fa fa-comment fa-fw',
                'show' => ($unit_id == 0),
                'class' => ''),
            array('title' => $langForumParticipation,
                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act_rec=" . ForumEvent::ACTIVITY,
                'icon' => 'fa fa-comments fa-fw',
                'show' => ($unit_id == 0),
                'class' => ''),
            array('title' => $langWiki,
                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;add=true&amp;act_rec=" . WikiEvent::ACTIVITY,
                'icon' => 'fa fa-won-sign fa-fw',
                'class' => '')),
            array(
                'secondary_title' => $langAdd,
                'secondary_icon' => 'fa-plus',
                'secondary_btn_class' => 'submitAdminBtn'
            ));

        //get available recurrent activities
        $result_recurrent = Database::get()->queryArray("SELECT * FROM points_game_criterion WHERE points_game = ?d AND criterion_type = ?s 
                            ORDER BY `id` DESC", $id, 'recurring');

        //get available one-time activities
        $result_onetime = Database::get()->queryArray("SELECT * FROM points_game_criterion WHERE points_game = ?d AND criterion_type = ?s
                           ORDER BY `id` DESC", $id, 'onetime');
    } else {
        //get available activities
        $result = Database::get()->queryArray("SELECT * FROM {$element}_criterion WHERE $element = ?d ORDER BY `id` DESC", $id);
    }
    

    if (!$unit_id) {
        if ($element == 'points_game') {

            //recurrent activities
            $tool_content .= "
                <div class='col-12 mt-4'>
                    <div class='card rounded-3'>
                        <div class='card-body p-4'>
                            <div class='d-flex justify-content-between align-items-center mb-3'>
                                <h2 class='text-heading-h3 mb-0'>$langPointsGameRecActivities</h2>";
                                if ($is_editor) {
                                    $tool_content .= "<div>$addRecActivityBtn</div>";
                                }
            $tool_content .= "
                            </div>";
                                if (count($result_recurrent) == 0) {
                                    $tool_content .= "<p class='text-center text-muted'>$langPointsGameNoRecActivities</p>";
                                } else {
                                    $tool_content .= "<div class='row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 mt-1'>";
                                    foreach ($result_recurrent as $details) {
                                        $resource_data = get_resource_details($element, $details->id);
                                        $activity_style = get_activity_style($details->activity_type);
                                        $activity_title = q($resource_data['title']);
                                        $activity_type_label = q($resource_data['type']);
                                        $pts_info = "$langPoints: {$details->points}";
                                        if ($details->max_points_from_criterion) {
                                            $pts_info .= " &nbsp;|&nbsp; Max: {$details->max_points_from_criterion}";
                                        }
                                        if ($details->max_points_from_criterion_time_period) {
                                            $pts_info .= " &nbsp;|&nbsp; {$details->max_points_from_criterion_time_period} / {$details->time_period_in_days}d";
                                        }
                                        $act_url = $resource_data['url'] ?? null;
                                        if ($is_editor && $act_url) {
                                            $act_link_open  = "<div onclick=\"window.location.href='{$urlServer}{$act_url}'\" class='progress-activity-card-link' style='cursor:pointer;display:block;height:100%;'>";
                                            $act_link_close = "</div>";
                                        } else {
                                            $act_link_open  = $act_url ? "<a class='progress-activity-card-link' href='{$urlServer}{$act_url}' style='display:block;text-decoration:none;color:inherit;height:100%;'>" : '';
                                            $act_link_close = $act_url ? "</a>" : '';
                                        }
                                        $editor_btn_rec = $is_editor ?
                                            "<div onclick='event.stopPropagation()'>" .
                                            action_button(array(
                                                array('title' => $langEditChange, 'icon' => 'fa-edit',
                                                    'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;act_rec_mod=$details->id",
                                                    'show' => in_array($details->activity_type, criteria_with_operators())),
                                                array('title' => $langDelete, 'icon' => 'fa-xmark',
                                                    'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;del_cert_res=$details->id",
                                                    'confirm' => $langConfirmDelete, 'form-fields' => generate_csrf_token_form_field(), 'class' => 'delete'))) .
                                            "</div>" : '';
                                        $tool_content .= "
                                            <div class='col'>
                                                {$act_link_open}<div class='progress-activity-card'>
                                                    <div class='d-flex align-items-center gap-3 mb-2'>
                                                        <div class='progress-activity-icon' style='background:{$activity_style['color']};'>
                                                            <i class='fa {$activity_style['icon']}'></i>
                                                        </div>
                                                        <span class='progress-activity-type-label'>$activity_type_label</span>
                                                    </div>
                                                    <div class='progress-activity-name'>$activity_title</div>
                                                    <div class='d-flex align-items-center justify-content-between'>
                                                        <div class='progress-activity-criteria'>$pts_info</div>
                                                        $editor_btn_rec
                                                    </div>";
                                        if (!$is_editor) {
                                            $rec_count = Database::get()->querySingle(
                                                "SELECT COUNT(*) as cnt FROM user_points_game_criterion WHERE points_game_criterion = ?d AND user = ?d",
                                                $details->id, $uid)->cnt;
                                            if ($rec_count > 0) {
                                                $tool_content .= "<div class='progress-activity-status status-completed'><i class='fa fa-check-circle'></i> $langCompleted &times;$rec_count</div>";
                                            } else {
                                                $tool_content .= "<div class='progress-activity-status status-not-started'><i class='fa fa-clock-o'></i> $langSurveyNotStarted</div>";
                                            }
                                        }
                                        $tool_content .= "
                                                </div>{$act_link_close}
                                            </div>";
                                    }
                                    $tool_content .= "</div>";
                                }
            $tool_content .= "
                        </div>
                    </div>
                </div>";

                //onetime activities
                $tool_content .= "
                <div class='col-12 mt-4'>
                    <div class='card rounded-3'>
                        <div class='card-body p-4'>
                            <div class='d-flex justify-content-between align-items-center mb-3'>
                                <h2 class='text-heading-h3 mb-0'>$langPointsGameOneTimeActivities</h2>";
                                if ($is_editor) {
                                    $tool_content .= "<div>$addActivityBtn</div>";
                                }
            $tool_content .= "
                            </div>";
                                if (count($result_onetime) == 0) {
                                    $tool_content .= "<p class='text-center text-muted'>$langPointsGameNoOneTimeActivities</p>";
                                } else {
                                    $tool_content .= "<div class='row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 mt-1'>";
                                    foreach ($result_onetime as $details) {
                                        $resource_data = get_resource_details($element, $details->id);
                                        $activity_style = get_activity_style($details->activity_type);
                                        $activity_title = q($resource_data['title']);
                                        $activity_type_label = q($resource_data['type']);
                                        if (!empty($details->operator) && $details->activity_type != AssignmentSubmitEvent::ACTIVITY) {
                                            $op = get_operators();
                                            $criteria_text = "$langRubricCrit: " . $op[$details->operator] . " " . $details->threshold;
                                        } else {
                                            $criteria_text = "";
                                        }
                                        $act_url = $resource_data['url'] ?? null;
                                        $typeResClass = '';
                                        $fileTitle = '';
                                        if ($details->activity_type == 'document') {
                                            $file = Database::get()->querySingle("SELECT * FROM document WHERE id = ?d AND course_id = ?d", $details->resource, $course_id);
                                            if ($file->format != '.dir') {
                                                require_once 'include/lib/fileDisplayLib.inc.php';
                                                require_once 'include/lib/mediaresource.factory.php';
                                                require_once 'include/lib/multimediahelper.class.php';
                                                require_once 'modules/document/doc_init.php';
                                                doc_init();
                                                $file_obj = MediaResourceFactory::initFromDocument($file);
                                                $file_obj->setAccessURL(file_url($file->path, $file->filename));
                                                $file_obj->setPlayURL(file_playurl($file->path, $file->filename));
                                                $fileObjUrl = ltrim($file_obj->getAccessURL(), '/');
                                                $act_url = $fileObjUrl ?? null;
                                                $typeResClass = 'fileURL fileModal';
                                                $fileTitle = $file_obj->getTitle() ?? '';
                                            } else {
                                                $act_url = "modules/document/index.php?course=$course_code&openDir=$file->path";
                                            }
                                        } elseif ($details->activity_type == 'video') {
                                            require_once 'include/lib/mediaresource.factory.php';
                                            require_once 'include/lib/multimediahelper.class.php';
                                            $video = Database::get()->querySingle("SELECT * FROM video WHERE id = ?d AND course_id = ?d", $details->resource, $course_id);
                                            $video_obj = MediaResourceFactory::initFromVideo($video);
                                            $video_url = parse_url($video_obj->getAccessURL());
                                            if ($video_url) {
                                                $act_url = ltrim($video_url['path'], '/') . '?' . $video_url['query'];
                                            } else {
                                                $act_url = null;
                                            }
                                            $typeResClass = 'colorbox fileURL cboxElement';
                                        } elseif ($details->activity_type == 'videolink') {
                                            require_once 'include/lib/mediaresource.factory.php';
                                            require_once 'include/lib/multimediahelper.class.php';
                                            $video = Database::get()->querySingle("SELECT * FROM videolink WHERE id = ?d AND course_id = ?d", $details->resource, $course_id);
                                            $video_obj = MediaResourceFactory::initFromVideoLink($video);
                                            $video_url = parse_url($video_obj->getPlayURL());
                                            if ($video_url) {
                                                $act_url = ltrim($video_url['path'], '/') . '?' . $video_url['query'];
                                            } else {
                                                $act_url = null;
                                            }
                                            $typeResClass = 'colorboxframe fileURL cboxElement';
                                        } elseif ($details->activity_type == 'ebook') {
                                            $act_url = "modules/ebook/show.php?$course_code/$details->resource/";
                                        }

                                        if ($is_editor && $act_url) {
                                            $act_link_open  = "<div onclick=\"window.location.href='{$urlServer}{$act_url}'\" class='progress-activity-card-link' style='cursor:pointer;display:block;height:100%;'>";
                                            $act_link_close = "</div>";
                                        } else {
                                            $act_link_open  = $act_url ? "<a class='progress-activity-card-link $typeResClass' href='{$urlServer}{$act_url}' title='" . q($fileTitle) . "' style='display:block;text-decoration:none;color:inherit;height:100%;'>" : '';
                                            $act_link_close = $act_url ? "</a>" : '';
                                        }
                                        $editor_btn_one = $is_editor ?
                                            "<div onclick='event.stopPropagation()'>" .
                                            action_button(array(
                                                array('title' => $langEditChange, 'icon' => 'fa-edit',
                                                    'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;act_rec_mod=$details->id",
                                                    'show' => in_array($details->activity_type, criteria_with_operators())),
                                                array('title' => $langDelete, 'icon' => 'fa-xmark',
                                                    'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;del_cert_res=$details->id",
                                                    'confirm' => $langConfirmDelete, 'form-fields' => generate_csrf_token_form_field(), 'class' => 'delete'))) .
                                            "</div>" : '';
                                        $tool_content .= "
                                            <div class='col'>
                                                {$act_link_open}<div class='progress-activity-card'>
                                                    <div class='d-flex align-items-center gap-3 mb-2'>
                                                        <div class='progress-activity-icon' style='background:{$activity_style['color']};'>
                                                            <i class='fa {$activity_style['icon']}'></i>
                                                        </div>
                                                        <span class='progress-activity-type-label'>$activity_type_label</span>
                                                    </div>
                                                    <div class='progress-activity-name'>$activity_title</div>
                                                    <div class='d-flex align-items-start justify-content-between'>
                                                        <div>
                                                            " . ($criteria_text ? "<div class='progress-activity-criteria'>$criteria_text</div>" : "") . "
                                                            <div class='progress-activity-criteria'>$langPoints: {$details->points}</div>
                                                        </div>
                                                        $editor_btn_one                                                    </div>";
                                        if (!$is_editor) {
                                            $is_completed = Database::get()->querySingle(
                                                "SELECT COUNT(*) as cnt FROM user_points_game_criterion WHERE points_game_criterion = ?d AND user = ?d",
                                                $details->id, $uid)->cnt > 0;
                                            if ($is_completed) {
                                                $tool_content .= "<div class='progress-activity-status status-completed'><i class='fa fa-check-circle'></i> $langCompleted</div>";
                                            } else {
                                                $tool_content .= "<div class='progress-activity-status status-not-started'><i class='fa fa-clock-o'></i> $langSurveyNotStarted</div>";
                                            }
                                        }
                                        $tool_content .= "
                                                </div>{$act_link_close}
                                            </div>";
                                    }
                                    $tool_content .= "</div>";
                                }
            $tool_content .= "
                        </div>
                    </div>
                </div>";

        } else {
            $tool_content .= "
                <div class='col-12 mt-4'>
                    <div class='card rounded-3'>
                        <div class='card-body p-4'>
                            <div class='d-flex justify-content-between align-items-center mb-3'>
                                <h2 class='text-heading-h3 mb-0'>$langCriteria</h2>";
                            if ($is_editor) {
                                $tool_content .= "<div>$addActivityBtn</div>";
                            }
            $tool_content .= "
                            </div>";
                            if (count($result) == 0) {
                                $tool_content .= "<p class='text-center text-muted'>$langNoActivCert</p>";
                            } else {
                                // Pre-fetch completed criteria for student
                                $done_ids = [];
                                if (!$is_editor) {
                                    $table = $element == 'certificate' ? 'user_certificate_criterion' : 'user_badge_criterion';
                                    $col   = $element == 'certificate' ? 'certificate_criterion' : 'badge_criterion';
                                    $done_rows = Database::get()->queryArray(
                                        "SELECT $col AS crit_id FROM $table WHERE user = ?d", $uid);
                                    foreach ($done_rows as $r) {
                                        $done_ids[] = $r->crit_id;
                                    }
                                }

                                $tool_content .= "<div class='row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 mt-1'>";
                                foreach ($result as $details) {
                                    $resource_data   = get_resource_details($element, $details->id);
                                    $activity_style  = get_activity_style($details->activity_type);
                                    $activity_title  = q($resource_data['title']);
                                    $activity_type_label = q($resource_data['type']);

                                    if (!empty($details->operator) && $details->activity_type != AssignmentSubmitEvent::ACTIVITY) {
                                        $op = get_operators();
                                        $criteria_html = "<div class='progress-activity-criteria'>$langRubricCrit: {$op[$details->operator]} {$details->threshold}</div>";
                                    } else {
                                        $criteria_html = '';
                                    }

                                    if ($is_editor) {
                                        $status_pill = '';
                                    } elseif (in_array($details->id, $done_ids)) {
                                        $status_pill = "<div class='progress-activity-status status-completed'><i class='fa fa-check-circle'></i> $langCompleted</div>";
                                    } else {
                                        $status_pill = "<div class='progress-activity-status status-not-started'><i class='fa fa-clock-o'></i> $langSurveyNotStarted</div>";
                                    }

                                    $editor_btns = $is_editor ? "<div class='text-end' onclick='event.stopPropagation()'>" .
                                        action_button(array(
                                            array('title' => $langEditChange, 'icon' => 'fa-edit',
                                                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;act_mod=$details->id",
                                                'show' => in_array($details->activity_type, criteria_with_operators())),
                                            array('title' => $langDelete, 'icon' => 'fa-xmark',
                                                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;del_cert_res=$details->id",
                                                'confirm' => $langConfirmDelete, 'form-fields' => generate_csrf_token_form_field(), 'class' => 'delete'))) .
                                        "</div>" : '';

                                    $act_url = $resource_data['url'] ?? null;
                                    if ($is_editor && $act_url) {
                                        $act_link_open  = "<div onclick=\"window.location.href='{$urlServer}{$act_url}'\" class='progress-activity-card-link' style='cursor:pointer;display:block;height:100%;'>";
                                        $act_link_close = "</div>";
                                    } else {
                                        $act_link_open  = $act_url ? "<a class='progress-activity-card-link' href='{$urlServer}$act_url' style='display:block;text-decoration:none;color:inherit;height:100%;'>" : '';
                                        $act_link_close = $act_url ? "</a>" : '';
                                    }
                                    $tool_content .= "
                                        <div class='col'>
                                            {$act_link_open}<div class='progress-activity-card'>
                                                <div class='d-flex justify-content-between align-items-center gap-3'>
                                                    <div class='d-flex align-items-center gap-3'>
                                                        <div class='progress-activity-icon' style='background:{$activity_style['color']};'>
                                                            <i class='fa {$activity_style['icon']}'></i>
                                                        </div>
                                                        <span class='progress-activity-type-label text-wrap me-4' style='line-height: 16px;' '>$activity_type_label</span>
                                                    </div>
                                                    $editor_btns
                                                </div>
                                                <div class='progress-activity-name'>
                                                    $activity_title
                                                </div>
                                                $criteria_html
                                                $status_pill                                                
                                            </div>{$act_link_close}
                                        </div>";
                                }
                                $tool_content .= "</div>";
                            }
            $tool_content .= "
                        </div>
                    </div>
                </div>";

        }

        if (!$unit_id && $is_editor && $element != 'points_game') {
            $tool_content .= "
            <div class='card rounded-3 mt-4'>
                <div class='card-body p-4'>
                    <h2 class='text-heading-h3 mb-3'>$langUsers</h2>";

                    display_users_progress($element, $id);

            $tool_content .= "
                </div>
            </div>";
        }

    } else {
            $tool_content .= "<div class='main-content'>
                                <div class='col-12'>
                                    <div class='card px-lg-4 py-lg-3'>
                                        <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                                            <h2 class='text-heading-h3'>
                                                $langUnitCompletion
                                            </h2>
                                            <div>
                                                $addActivityBtn
                                            </div>
                                        </div>
                                        <div class='panel-body'>";

                                            if (count($result) == 0) {
                                                $tool_content .= "<p class='margin-top-fat text-center text-muted mb-3'>$langNoActivCert</p>";
                                            } else {

                                                $tool_content .= " <div class='res-table-wrapper'>
                                                                        <div class='table-responsive'>
                                                                            <table class='table-default'><thead>
                                                                                <tr class='list-header'>
                                                                                    <th>
                                                                                        $langTitle
                                                                                    </th>
                                                                                    <th>
                                                                                        $langType
                                                                                    </th>
                                                                                    <th>
                                                                                        $langValue
                                                                                    </th>
                                                                                    <th>
                                                                                        <i class='fa fa-cogs'></i>
                                                                                    </th>
                                                                                </tr></thead>";
                                                                                foreach ($result as $details) {
                                                                                    $resource_data = get_resource_details($element, $details->id, $unit_id);
                                                                                    $tool_content .= "
                                                                                    <tr>
                                                                                        <td>".$resource_data['title']."</td>
                                                                                        <td>". $resource_data['type']."</td>
                                                                                        <td>";
                                                                                    if (!empty($details->operator) && $details->activity_type != AssignmentSubmitEvent::ACTIVITY) {
                                                                                        $op = get_operators();
                                                                                        $tool_content .= $op[$details->operator];
                                                                                    } else {
                                                                                        $tool_content .= "&mdash;";
                                                                                    }
                                                                                    if ($details->activity_type == AssignmentSubmitEvent::ACTIVITY) {
                                                                                        $tool_content .= "&nbsp;</td>";
                                                                                    } else {
                                                                                        $tool_content .= "&nbsp;$details->threshold</td>";
                                                                                    }
                                                                                    $tool_content .= "<td class='text-end'>".
                                                                                        action_button(array(
                                                                                            array('title' => $langEditChange,
                                                                                                'icon' => 'fa-edit',
                                                                                                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;act_mod=$details->id",
                                                                                                'show' => in_array($details->activity_type, criteria_with_operators())
                                                                                            ),
                                                                                            array('title' => $langDelete,
                                                                                                'icon' => 'fa-xmark',
                                                                                                'url' => "$_SERVER[SCRIPT_NAME]?$link_id&amp;del_cert_res=$details->id",
                                                                                                'confirm' => $langConfirmDelete,
                                                                                                'class' => 'delete'))).
                                                                                        "</td></tr>";
                                                                                }

                                                          $tool_content .= "</table>
                                                                        </div>
                                                                    </div>";
                                            }
                       $tool_content .= "</div>
                                    </div>";

                        //************* UNIT PREREQUISITES *************//
                        $course_units = Database::get()->queryArray("SELECT * FROM course_units
                                                                            WHERE course_id = ?d", $course_id);

                        $unit_prerequisite_id = Database::get()->querySingle("SELECT up.prerequisite_unit
                                                                                    FROM unit_prerequisite up
                                                                                    JOIN course_units cu ON (cu.id = up.unit_id)
                                                                                    WHERE cu.id = ".$unit_id);

                        $action_button_content = [];

                        foreach ($course_units as $prereq) {
                            if ($prereq->id == $unit_id) { // Don't include current unit on prerequisites list
                                continue;
                            }
                            $action_button_content[] = [
                                'title' =>  $prereq->title,
                                'icon'  =>  'fa fa-book fa-fw',
                                'url'   =>  "$_SERVER[SCRIPT_NAME]?course=$course_code&prereq=$prereq->id&unit_id=$unit_id",
                                'class' =>  '',
                                'show'  =>  !is_unit_prereq_enabled($unit_id),
                            ];
                        }
                        $addPrereqBtn = action_button($action_button_content,
                            array(
                                'secondary_title' => $langNewUnitPrerequisite,
                                'secondary_icon' => 'fa-plus',
                                'secondary_btn_class' => 'submitAdminBtn',
                            ));
        $tool_content .= "

                        <div class='card panelCard card-default px-lg-4 py-lg-3 mt-3'>
                            <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                                <h2 class='text-heading-h3'>
                                    $langUnitPrerequisites
                                </h2>
                                <div>
                                    $addPrereqBtn
                                </div>
                            </div>
                            <div class='card-body'>
                                <div class='res-table-wrapper'>";
                                        $delPrereqBtn = action_button(array(
                                        array('title' => $langDelete,
                                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&del_un_prereq=1&unit_id=$unit_id",
                                            'icon' => 'fa-xmark',
                                            'class' => 'delete',
                                            'confirm' => $langConfirmDelete)));

                                if ( $unit_prerequisite_id ) {
                                    $prereq_unit_title = Database::get()->querySingle("SELECT title FROM course_units
                                                                                                WHERE id = ?d", $unit_prerequisite_id->prerequisite_unit)->title;

                                        $tool_content .= "
                                        <div class='table-responsive mt-0'>
                                            <table class='table-default'>
                                                <tr>
                                                    <td><p>$prereq_unit_title</p></td>

                                                    <td class='text-end'>$delPrereqBtn</td>
                                                </tr>
                                            </table>
                                        </div>";
                                } else {
                                    $tool_content .= "<p class='text-center text-muted'>$langNoUnitPrerequisite</p>";
                                }

            $tool_content .= "  </div>
                            </div>
                        </div>

                </div>
            </div>";
    }

}

/**
 * @param int $unit_id
 * @return bool
 */
function is_unit_prereq_enabled($unit_id) {
    $prereq_id = Database::get()->queryArray("SELECT prerequisite_unit FROM unit_prerequisite
                                                        WHERE unit_id = ?d", $unit_id);
    if (count($prereq_id) > 0) {
        return true;
    }
    return false;
}

/**
 * @brief choose activity for inserting in certificate / badge
 * @param type $element_id
 * @param type $element
 * @param type $activity
 * @param type $unit_id
 * @param type $unit_resource_id
 */
function insert_activity($element, $element_id, $activity, $unit_id = 0, $unit_resource_id = 0) {

    switch ($activity) {
        case 'coursecompletion':
            if ($element != 'points_game') {
                add_course_completion_to_certificate($element_id);
            }
            break;
        case 'unitcompletion':
            if ($element != 'points_game') {
                add_unit_completion_to_certificate($element_id, $unit_id);
            }
            break;
        case AssignmentEvent::ACTIVITY:
        case 'work':
            display_available_assignments($element, $element_id, AssignmentEvent::ACTIVITY, $unit_id, $unit_resource_id);
            break;
        case AssignmentSubmitEvent::ACTIVITY:
            display_available_assignments($element, $element_id, AssignmentSubmitEvent::ACTIVITY, $unit_id, $unit_resource_id);
            break;
        case ExerciseEvent::ACTIVITY:
            display_available_exercises($element, $element_id, $unit_id, $unit_resource_id);
            break;
        case BlogEvent::ACTIVITY:
            display_available_blogs($element, $element_id, $unit_id);
            break;
        case 'blogcomments':
            display_available_blogcomments($element, $element_id, $unit_id);
            break;
        case 'coursecomments':
            display_available_coursecomments($element, $element_id, $unit_id);
            break;
        case ForumEvent::ACTIVITY:
            display_available_forums($element, $element_id, $unit_id);
            break;
        case ForumTopicEvent::ACTIVITY:
        case 'topic':
            display_available_forumtopics($element, $element_id, $unit_id, $unit_resource_id);
            break;
        case 'lp':
            if ($element != 'points_game') {
                display_available_lps($element, $element_id, LearningPathEvent::ACTIVITY, $unit_id, $unit_resource_id);
            }
            break;
        case 'lpduration':
            if ($element != 'points_game') {
                display_available_lps($element, $element_id, LearningPathDurationEvent::ACTIVITY, $unit_id, $unit_resource_id);
            }
            break;
        case 'lpprogressmeasure':
            if ($element != 'points_game') {
                display_available_lps($element, $element_id, LearningPathProgressMeasureEvent::ACTIVITY, $unit_id, $unit_resource_id);
            }
            break;
        case 'lplessonstatus':
            if ($element != 'points_game') {
                display_available_lps($element, $element_id, LearningPathLessonStatusEvent::ACTIVITY, $unit_id, $unit_resource_id);
            }
            break;
        case 'document':
        case 'doc':
            display_available_documents($element, $element_id, $unit_id, $unit_resource_id);
            break;
        case 'multimedia':
        case 'video':
            display_available_multimedia($element, $element_id, $unit_id, $unit_resource_id);
            break;
        case 'ebook':
            display_available_ebooks($element, $element_id, $unit_id, $unit_resource_id);
            break;
        case 'poll':
            display_available_polls($element, $element_id, $unit_id, $unit_resource_id);
            break;
        case 'wiki':
            display_available_wiki($element, $element_id, $unit_id);
            break;
        case 'participation':
            if ($element != 'points_game') {
                display_available_participation($element, $element_id, $unit_id);
            }
            break;
        case GradebookEvent::ACTIVITY:
            if ($element != 'points_game') {
                display_available_gradebooks($element, $element_id, $unit_id);
            }
            break;
        case CourseCompletionEvent::ACTIVITY:
            if ($element != 'points_game') {
                display_available_coursecompletiongrade($element, $element_id, $unit_id);
            }
            break;
        case AttendanceEvent::ACTIVITY:
            if ($element != 'points_game') {
                display_available_attendances($element, $element_id, $unit_id);
            }
            break;
        default: break;
        }
}

/**
 * @brief choose activity for inserting in certificate / badge
 * @param type $points_game_id
 * @param type $activity
 */
function insert_rec_activity($points_game_id, $activity): void
{
    switch ($activity) {
        case BlogEvent::ACTIVITY:
            display_blog_rec_act_form($points_game_id);
            break;
        case 'blogcomments':
            display_blogcomments_rec_act_form($points_game_id);
            break;
        case ForumEvent::ACTIVITY:
            display_forums_rec_act_form($points_game_id);
            break;
        case 'wiki':
            display_wiki_rec_act_form($points_game_id);
            break;
        default: break;    
    }
}

function display_blog_rec_act_form($points_game_id) {
    global $tool_content, $langResourceAlreadyAdded, $langPoints, $langAddModulesButton,  $course_code, $langPollFillText, $langTitle,
        $langActivityMaxPoints, $langActivityMaxPointsInPeriod, $langActivityMaxPointsTimePeriod, $langBlogPost;

    $result = Database::get()->queryArray("SELECT resource FROM points_game_criterion WHERE points_game = ?d
                                            AND resource IS NULL
                                            AND criterion_type = 'recurring'
                                            AND activity_type = '" . BlogEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_BLOG . "", $points_game_id);

    if (count($result) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {

        $tool_content .= "<form action=index.php?course=$course_code method='post'>" .
                "<input type='hidden' name='points_game_id' value='$points_game_id'>" .
                "<input type='hidden' name='blog' value='1'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: 45%;'>&nbsp;$langTitle</th>" .
                "<th style='width: 10%;'>$langPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsInPeriod</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsTimePeriod</th>" .
                "</tr></thead>";

        $tool_content .= "<tr>
                            <td style='width: 45%'>$langBlogPost</td>
                            <td style='width: 10%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='points' value='' required></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion_time_period' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='time_period_in_days' value=''></td>
                        </tr>";

        $tool_content .= "
                    </table></div>
                <div class='text-end mt-3'>
                    <input class='btn submitAdminBtn' type='submit' name='add_rec_blog' value='$langAddModulesButton'>
                </div></form>";

    }
        
}

function display_blogcomments_rec_act_form($points_game_id) {
    global $tool_content, $langResourceAlreadyAdded, $langPoints, $langAddModulesButton,  $course_code, $langPollFillText, $langTitle, 
        $langActivityMaxPoints, $langActivityMaxPointsInPeriod, $langActivityMaxPointsTimePeriod, $langCommentsBlog;;

    $result = Database::get()->queryArray("SELECT resource FROM points_game_criterion WHERE points_game = ?d
                                            AND resource IS NULL
                                            AND criterion_type = 'recurring'
                                            AND activity_type = '" . CommentEvent::BLOG_ACTIVITY . "'
                                            AND module = " . MODULE_ID_COMMENTS . "", $points_game_id);

    if (count($result) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {
        $tool_content .= "<form action=index.php?course=$course_code method='post'>" .
                "<input type='hidden' name='points_game_id' value='$points_game_id'>" .
                "<input type='hidden' name='blogcomment' value='1'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: 45%;'>&nbsp;$langTitle</th>" .
                "<th style='width: 10%;'>$langPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsInPeriod</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsTimePeriod</th>" .
                "</tr></thead>";

        $tool_content .= "<tr>
                            <td style='width: 45%'>$langCommentsBlog</td>
                            <td style='width: 10%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='points' value='' required></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion_time_period' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='time_period_in_days' value=''></td>
                        </tr>";

        $tool_content .= "
                    </table></div>
                <div class='text-end mt-3'>
                    <input class='btn submitAdminBtn' type='submit' name='add_rec_blogcomment' value='$langAddModulesButton'>
                </div></form>";
    }  
}

function display_forums_rec_act_form($points_game_id) {
    global $tool_content, $langResourceAlreadyAdded, $langPoints, $langAddModulesButton,  $course_code, $langForumParticipation, $langTitle,
        $langActivityMaxPoints, $langActivityMaxPointsInPeriod, $langActivityMaxPointsTimePeriod, $langPollFillText;

    $result = Database::get()->queryArray("SELECT resource FROM points_game_criterion WHERE points_game = ?d
                                            AND resource IS NULL
                                            AND criterion_type = 'recurring'
                                            AND activity_type = '" . ForumEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_FORUM . "", $points_game_id);

    if (count($result) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {
        $tool_content .= "<form action=index.php?course=$course_code method='post'>" .
                "<input type='hidden' name='points_game_id' value='$points_game_id'>" .
                "<input type='hidden' name='forum' value='1'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: 45%;'>&nbsp;$langTitle</th>" .
                "<th style='width: 10%;'>$langPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsInPeriod</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsTimePeriod</th>" .
                "</tr></thead>";

        $tool_content .= "<tr>
                            <td style='width: 45%'>$langForumParticipation</td>
                            <td style='width: 10%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='points' value='' required></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion_time_period' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='time_period_in_days' value=''></td>
                        </tr>";

        $tool_content .= "
                    </table></div>
                <div class='text-end mt-3'>
                    <input class='btn submitAdminBtn' type='submit' name='add_rec_forum' value='$langAddModulesButton'>
                </div></form>";
    }
    
}

function display_wiki_rec_act_form($points_game_id) {
    global $tool_content, $langResourceAlreadyAdded, $langPoints, $langAddModulesButton,  $course_code, $langWikiCreateWiki, $langTitle,
        $langActivityMaxPoints, $langActivityMaxPointsInPeriod, $langActivityMaxPointsTimePeriod, $langPollFillText;

    $result = Database::get()->queryArray("SELECT resource FROM points_game_criterion WHERE points_game = ?d
                                            AND resource IS NULL
                                            AND criterion_type = 'recurring'
                                            AND activity_type = '" . WikiEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_WIKI . "", $points_game_id);

    if (count($result) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {

        $tool_content .= "<form action=index.php?course=$course_code method='post'>" .
                "<input type='hidden' name='points_game_id' value='$points_game_id'>" .
                "<input type='hidden' name='wiki' value='1'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: 45%;'>&nbsp;$langTitle</th>" .
                "<th style='width: 10%;'>$langPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPoints</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsInPeriod</th>" .
                "<th style='width: 15%;'>$langActivityMaxPointsTimePeriod</th>" .
                "</tr></thead>";

        $tool_content .= "<tr>
                            <td style='width: 45%'>$langWikiCreateWiki</td>
                            <td style='width: 10%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='points' value='' required></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='max_points_from_criterion_time_period' value=''></td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='number' min='1' step='1' name='time_period_in_days' value=''></td>
                        </tr>";

        $tool_content .= "
                    </table></div>
                <div class='text-end mt-3'>
                    <input class='btn submitAdminBtn' type='submit' name='add_rec_wiki' value='$langAddModulesButton'>
                </div></form>";

    }
}

function display_modification_rec_activity($points_game_id, $activity_id) {
    global $tool_content, $course_code, $langModify, $langPoints, $langActivityMaxPoints, $langActivityMaxPointsInPeriod,
        $langActivityMaxPointsTimePeriod, $langUsedCertRes;

    if (resource_usage('points_game', $activity_id)) { // check if a resource has been used by user
        Session::flash('message',$langUsedCertRes);
        Session::flash('alert-class', 'alert-warning');
        redirect_to_home_page("modules/progress/index.php?course=$course_code&points_game_id=$points_game_id");
    } else {
        $data = Database::get()->querySingle("SELECT * FROM points_game_criterion
            WHERE id = ?d AND points_game = ?d", $activity_id, $points_game_id);

        if($data) {
            $tool_content .= "<div class='d-lg-flex gap-4 mt-4'>
                        <div class='flex-grow-1'><form action=index.php?course=$course_code method='post'><div class='form-wrapper form-edit rounded'>";
            $tool_content .= "<input type='hidden' name='points_game_id' value='$points_game_id'>";
            $tool_content .= "<input type='hidden' name='activity_id' value='$activity_id'>";
            $tool_content .= "<div class='form-group mt-3'>";
            $tool_content .= "<label for='name' class='col-sm-5 control-label-notes'>$langPoints:</label>";
            $tool_content .= "<span class='col-sm-2'><input class='form-control mt-3' type='number' min='1' step='1' name='points' value='$data->points' required></span>";
            $tool_content .= "<label for='name' class='col-sm-5 control-label-notes'>$langActivityMaxPoints:</label>";
            $tool_content .= "<span class='col-sm-2'><input class='form-control mt-3' type='number' min='1' step='1' name='maxpoints' value='$data->max_points_from_criterion'></span>";
            $tool_content .= "<label for='name' class='col-sm-5 control-label-notes'>$langActivityMaxPointsInPeriod:</label>";
            $tool_content .= "<span class='col-sm-2'><input class='form-control mt-3' type='number' min='1' step='1' name='maxpointsinperiod' value='$data->max_points_from_criterion_time_period'></span>";
            $tool_content .= "<label for='name' class='col-sm-5 control-label-notes'>$langActivityMaxPointsTimePeriod:</label>";
            $tool_content .= "<span class='col-sm-2'><input class='form-control mt-3' type='number' min='1' step='1' name='timeperiod' value='$data->time_period_in_days'></span>";
            $tool_content .= "</div>";
            $tool_content .= "<div class='col-sm-5 col-sm-offset-5 mt-3'>";
            $tool_content .= "<input class='btn submitAdminBtn' type='submit' name='mod_points_game_rec_activity' value='$langModify'>";
            $tool_content .= "</div>";
            $tool_content .= "</div></form>
                        </div>";
        }
    }
}

/**
 * @brief display editing form about resource
 * @param type $element_id
 * @param type $element
 * @param type $activity_id
 * @param int $unit_id
 */
function display_modification_activity($element, $element_id, $activity_id, $unit_id = 0): void
{
    global $tool_content, $course_code, $langModify, $langOperator, $langUsedCertRes, $langImgFormsDes, $langPoints, $langValue;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }
    
    if (resource_usage($element, $activity_id)) { // check if a resource has been used by user
        Session::flash('message',$langUsedCertRes);
        Session::flash('alert-class', 'alert-warning');
        if ($unit_id) {
            redirect_to_home_page("modules/units/manage.php?course=$course_code&manage=1&unit_id=$unit_id");
        } else {
            redirect_to_home_page("modules/progress/index.php?course=$course_code&{$element}_id=$element_id");
        }

    } else { // otherwise editing is not allowed
        $points_sql = ($element == 'points_game') ? ', points': '';
        $data = Database::get()->querySingle("SELECT threshold, operator".$points_sql." FROM {$element}_criterion
                                            WHERE id = ?d AND $element = ?d", $activity_id, $element_id);

        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }
        $operators = get_operators();

        $tool_content .= "<div class='d-lg-flex gap-4 mt-4'>
                        <div class='flex-grow-1'><form action=$action method='post'><div class='form-wrapper form-edit rounded'>";
        $tool_content .= "<input type='hidden' name='$element_name' value='$element_id'>";
        $tool_content .= "<input type='hidden' name='activity_id' value='$activity_id'>";
        $tool_content .= "<div class='form-group mt-3'>";
        $tool_content .= "<label for='name' class='col-sm-2 control-label-notes'>$langOperator:</label>";
        $tool_content .= "<span class='col-sm-2'>" . selection($operators, 'cert_operator', $data->operator) . "</span>";
        $tool_content .= "<label for='name' class='col-sm-2 control-label-notes'>$langValue:</label>";
        $tool_content .= "<span class='col-sm-2'><input class='form-control mt-3' type='text' name='cert_threshold' value='$data->threshold'></span>";
        if ($element == 'points_game') {
            $tool_content .= "<label for='name' class='col-sm-1 control-label-notes'>$langPoints:</label>";
            $tool_content .= "<span class='col-sm-2'><input class='form-control mt-3' type='text' name='points' value='$data->points'></span>";
        }
        $tool_content .= "</div>";
        $tool_content .= "<div class='col-sm-5 col-sm-offset-5 mt-3'>";
        $tool_content .= "<input class='btn submitAdminBtn' type='submit' name='mod_cert_activity' value='$langModify'>";
        $tool_content .= "</div>";
        $tool_content .= "</div></form>
        </div><div class='d-none d-lg-block'>
            <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
        </div>
        </div>";
    }
}

/**
 * @brief assignment display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 * @param int $unit_resource_id
 */
function display_available_assignments($element, $element_id, $activity_type, $unit_id = 0, $unit_resource_id = 0) {

    global $course_id, $tool_content, $langNoAssign, $course_code,
           $langTitle, $langGroupWorkDeadline_of_Submission,
           $langAddModulesButton, $langChoice, $langPoints,
           $langOperator, $langGradebookGrade, $urlServer, $langSelect, $langPollFillText;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }
    
    $form_submit_name = 'add_assignment';
    if ($activity_type == AssignmentSubmitEvent::ACTIVITY) {
        $form_submit_name = 'add_assignment_participation';
    }
    $notInSql = "(SELECT resource FROM {$element}_criterion WHERE $element = ?d
                     AND resource != ''
                     AND activity_type = '" . $activity_type . "'
                     AND module = " . MODULE_ID_ASSIGN . ")";

    if ($unit_id) {
        if ($unit_resource_id) {
            $resWorksSql = "SELECT assignment.id, assignment.title, assignment.description, submission_date
                              FROM assignment, unit_resources
                             WHERE assignment.id = unit_resources.res_id
                               AND unit_id = ?d
                               AND unit_resources.id = ?d";
            $result = Database::get()->queryArray("$resWorksSql AND assignment.id NOT IN $notInSql ORDER BY assignment.title", $unit_id, $unit_resource_id, $element_id);
        } else {
            $unitWorksSql = "SELECT assignment.id, assignment.title, assignment.description, submission_date
                               FROM assignment, unit_resources
                              WHERE assignment.id = unit_resources.res_id
                                AND unit_id = ?d
                                AND unit_resources.type = 'work'
                                AND visible = 1";
            $result = Database::get()->queryArray("$unitWorksSql AND assignment.id NOT IN $notInSql ORDER BY assignment.title", $unit_id, $element_id);
        }
    } else {
        $courseWorksSql = "SELECT * FROM assignment WHERE course_id = ?d
                              AND active = 1";
        $result = Database::get()->queryArray("$courseWorksSql AND id NOT IN $notInSql ORDER BY title", $course_id, $element_id);
    }

    if (count($result) == 0) {
        $tool_content .= "<div class='col-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoAssign</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        //compute columns width
        $title_width = 40;
        $deadline_width = 20;
        if ($activity_type != AssignmentEvent::ACTIVITY) {
            $title_width += 12;
            $deadline_width += 10;
        }
        if ($element != 'points_game') {
            $title_width += 8;
            $deadline_width += 4;
        }

        $tool_content .= "<form action=$action method='post'>" .
            "<input type='hidden' name = '$element_name' value='$element_id'>" .
            "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
            "<thead><tr class='list-header'>" .
            "<th style='width: ".$title_width."%;'>$langTitle</th>" .
            "<th style='width: ".$deadline_width."%;'>$langGroupWorkDeadline_of_Submission</th>";
        if ($activity_type == AssignmentEvent::ACTIVITY) {
            $tool_content .= "<th style='width: 10%;'>$langOperator</th>" .
            "<th style='width: 12%;'>$langGradebookGrade</th>";
        }
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 12%;'>$langPoints</th>";
        }
        $tool_content .=
            "<th style='width: 6%;'>$langChoice</th>" .
            "</tr></thead>";
        foreach ($result as $row) {
            $assignment_id = $row->id;
            $description = empty($row->description) ? '' : "<div style='margin-top: 10px;' class='text-muted'>$row->description</div>";
            $tool_content .= "<tr>" .
                "<td style='width: ".$title_width."%;'><a href='{$urlServer}modules/work/index.php?course=$course_code&amp;id=$row->id'>" . q($row->title) . "</a>$description</td>" .
                "<td style='width: ".$deadline_width."%;'>" . format_locale_date(strtotime($row->submission_date), 'short') . "</td>";
            if ($activity_type == AssignmentEvent::ACTIVITY) {
                $tool_content .=
                "<td style='width: 8%;'>" . selection(get_operators(), "operator[$assignment_id]") . "</td>" .
                "<td style='width: 12%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='threshold[$assignment_id]' value=''></td>";
            }
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 12%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points[$assignment_id]' value=''></td>";
            }
            $tool_content .=
                "<td style='width: 6%;'><label class='label-container' aria-label='$langSelect'><input name='assignment[]' value='$assignment_id' type='checkbox'><span class='checkmark'></span></label></td>" .
                "</tr>";
        }
        $tool_content .= "</table></div>
                          <div class='text-end mt-3'>
                            <input class='btn submitAdminBtn' type='submit' name='$form_submit_name' value='$langAddModulesButton'>
                          </div></form>";
    }
}


/**
 * @brief exercises display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 * @param int $unit_resource_id
 */
function display_available_exercises($element, $element_id, $unit_id = 0, $unit_resource_id = 0): void
{

    global $course_id, $course_code, $tool_content, $urlServer, $langExercices,
            $langNoExercises, $langChoice, $langAddModulesButton, $langPoints,
            $langOperator, $langGradebookGrade, $langSelect, $langPollFillText;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }

    if ($unit_id) {
        if ($unit_resource_id) {
            $result = Database::get()->queryArray("SELECT exercise.id, exercise.title, exercise.description, exercise.active
                                            FROM exercise, unit_resources
                                            WHERE exercise.id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.id = ?d"
                                            , $unit_id, $unit_resource_id);
        } else {
            $result = Database::get()->queryArray("SELECT exercise.id, exercise.title, exercise.description, exercise.active
                                            FROM exercise, unit_resources
                                            WHERE exercise.id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.type = 'exercise'
                                                AND visible = 1", $unit_id);
        }

    } else {
        $result = Database::get()->queryArray("SELECT * FROM exercise WHERE exercise.course_id = ?d
                                    AND exercise.active = 1
                                    AND exercise.id NOT IN
                                    (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                            AND resource != ''
                                            AND activity_type = '" . ExerciseEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_EXERCISE . ") ORDER BY title", $course_id, $element_id);
    }

    $quizinfo = array();
    foreach ($result as $row) {
        $quizinfo[] = array(
            'id' => $row->id,
            'name' => $row->title,
            'comment' => $row->description,
            'visibility' => $row->active);
    }
    if (count($quizinfo) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoExercises</span></div></div>";
    } else {
        $action = $unit_id ? "manage.php?course=$course_code&manage=1&unit_id=$unit_id" : "index.php?course=$course_code";

        $title_width = 60;
        if ($element != 'points_game') {
            $title_width += 10;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width: 100%;'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;' class='text-start ps-2'>$langExercices</th>" .
                "<th style='width: 10%;'>$langOperator</th>" .
                "<th style='width: 10%;'>$langGradebookGrade</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 10%;'>$langPoints</th>";
        }
        $tool_content .= "<th style='width: 10%;'>$langChoice</th>" .
                "</tr></thead>";
        foreach ($quizinfo as $entry) {
            $exercise_id = $entry['id'];
            $comments = empty($entry['comment']) ? '' : "<div style='margin-top: 10px;' class='text-muted'>". $entry['comment']. "</div>";
            $tool_content .= "<tr>";
            $tool_content .= "<td style='width: ".$title_width."%;'><a href='{$urlServer}modules/exercise/exercise_submit.php?course=$course_code&amp;exerciseId=$exercise_id'>" . q($entry['name']) . "</a>" . $comments . "</td>";
            $tool_content .= "<td style='width: 10%;'>". selection(get_operators(), "operator[$exercise_id]") . "</td>";
            $tool_content .= "<td style='width: 10%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='threshold[$exercise_id]' value=''></td>";
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 10%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points[$exercise_id]' value=''></td>";
            }
            $tool_content .= "<td style='width: 10%;'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='exercise[]' value='$exercise_id'><span class='checkmark'></span></label></td>";
            $tool_content .= "</tr>";
        }
        $tool_content .= "</table></div><div class='text-end mt-3'>";
        $tool_content .= "<input class='btn submitAdminBtn' type='submit' name='add_exercise' value='$langAddModulesButton'></div>
        </form>";
    }
}

/**
 * @brief document display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 */
function display_available_documents($element, $element_id, $unit_id = 0, $unit_resource_id = 0) {

    global $webDir, $tool_content,
            $langDirectory, $langUp, $langName, $langSize,
            $langDate, $langAddModulesButton, $langChoice, $langPollFillText,
            $langNoDocuments, $course_code, $group_sql, $langSelect, $langPoints;

    require_once 'modules/document/doc_init.php';
    require_once 'include/lib/mediaresource.factory.php';
    require_once 'include/lib/fileManageLib.inc.php';
    require_once 'include/lib/fileDisplayLib.inc.php';
    require_once 'include/lib/multimediahelper.class.php';

    doc_init();

    $common_docs = false;
    $basedir = $webDir . '/courses/' . $course_code . '/document';
    $path = get_dir_path('path');
    $dir_param = get_dir_path('dir');
    $dir_setter = $dir_param ? ('&amp;dir=' . $dir_param) : '';
    $dir_html = $dir_param ? "<input type='hidden' name='dir' value='$dir_param'>" : '';

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }

    if ($unit_id) {
        if ($unit_resource_id) {
            $result = Database::get()->queryArray("SELECT document.id, course_id, path, filename, format, document.title, extra_path, date_modified, document. visible, copyrighted, comment, IF(document.title = '', filename, document.title) AS sort_key
                                            FROM document, unit_resources
                                            WHERE document.id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.id = ?d"
                                            , $unit_id, $unit_resource_id);
        } else {
            $result = Database::get()->queryArray("SELECT document.id, course_id, path, filename, format, document.title, extra_path, date_modified, document. visible, copyrighted, comment, IF(document.title = '', filename, document.title) AS sort_key
                                            FROM document, unit_resources
                                            WHERE document.id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.type = 'doc'
                                                AND unit_resources.visible = 1", $unit_id);
        }

    } else {
        $result = Database::get()->queryArray("SELECT id, course_id, path, filename, format, title, extra_path, date_modified, visible, copyrighted, comment, IF(title = '', filename, title) AS sort_key FROM document
                                     WHERE $group_sql AND visible = 1 AND
                                          path LIKE ?s AND
                                          path NOT LIKE ?s AND id NOT IN
                                        (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                            AND resource!='' AND activity_type = '" . ViewingEvent::DOCUMENT_ACTIVITY . "' AND module = " . MODULE_ID_DOCS . ")
                                ORDER BY sort_key COLLATE utf8mb4_general_ci",
            "$path/%", "$path/%/%", $element_id);
    }



    $fileinfo = array();
    $urlbase = $_SERVER['SCRIPT_NAME'] . "?course=$course_code&amp;$element_name=$element_id&amp;add=true&amp;act=document$dir_setter&amp;type=doc&amp;path=";

    foreach ($result as $row) {
        $fullpath = $basedir . $row->path;
        if ($row->extra_path) {
            $size = 0;
        } else {
            $size = file_exists($fullpath)? filesize($fullpath): 0;
        }
        $fileinfo[] = array(
            'id' => $row->id,
            'is_dir' => is_dir($fullpath),
            'size' => $size,
            'title' => $row->title,
            'name' => htmlspecialchars($row->filename),
            'format' => $row->format,
            'path' => $row->path,
            'visible' => $row->visible,
            'comment' => $row->comment,
            'copyrighted' => $row->copyrighted,
            'date' => $row->date_modified,
            'object' => MediaResourceFactory::initFromDocument($row));
    }

    if (count($fileinfo) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoDocuments</span></div></div>";
    } else {
        if (!empty($path)) {
            $dirname = Database::get()->querySingle("SELECT filename FROM document WHERE $group_sql AND path = ?s", $path);
            $parentpath = dirname($path);
            $dirname =  htmlspecialchars($dirname->filename);
            $parentlink = $urlbase . $parentpath;
            $parenthtml = "<span class='float-end'><a class='text-nowrap' href='$parentlink'>$langUp " .
                    icon('fa-level-up') . "</a></span>";
            $colspan = 4;
        }
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 50;
        if ($element != 'points_game') {
            $title_width += 15;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>";
        if( !empty($path)) {
        $tool_content .=
                "<tr>" .
                "<th colspan='$colspan'><div>$langDirectory: $dirname</div></th><th>$parenthtml</th>" .
                "</tr>" ;
        }
        $tool_content .=
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>$langName</th>" .
                "<th style='width: 10%;'>$langSize</th>" .
                "<th style='width: 15%;'>$langDate</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 15%;'>$langPoints</th>";
        }
        $tool_content .="<th style='width: 10%;'>$langChoice</th>" .
                "</tr></thead>";
        $counter = 0;
        foreach (array(true, false) as $is_dir) {
            foreach ($fileinfo as $entry) {
                if ($entry['is_dir'] != $is_dir) {
                    continue;
                }
                $dir = $entry['path'];
                if ($is_dir) {
                    $image = 'fa-folder-open';
                    $file_url = $urlbase . $dir;
                    $link_text = $entry['name'];

                    $link_href = "<a href='$file_url'>$link_text</a>";
                } else {
                    $image = choose_image('.' . $entry['format']);
                    $file_url = file_url($entry['path'], $entry['name'], $common_docs ? 'common' : $course_code);

                    $dObj = $entry['object'];
                    $dObj->setAccessURL($file_url);
                    $dObj->setPlayURL(file_playurl($entry['path'], $entry['name'], $common_docs ? 'common' : $course_code));

                    $link_href = MultimediaHelper::chooseMediaAhref($dObj);
                }
                if ($entry['visible'] == 'i') {
                    $vis = 'invisible';
                } else {
                    $vis = '';
                }
                $tool_content .= "<tr class='$vis'>";
                $tool_content .= "<td style='width: ".$title_width."%;'>" . icon($image, '')."&nbsp;&nbsp;&nbsp;$link_href";

                /* * * comments ** */
                if (!empty($entry['comment'])) {
                    $tool_content .= "<div style='margin-top: 10px;' class='comment'>" .
                            standard_text_escape($entry['comment']) .
                            "</div>";
                }
                $tool_content .= "</td>";
                if ($is_dir) {
                    // skip display of date and time for directories
                    $tool_content .= "<td style='width: 10%;'>&nbsp;</td><td style='width: 15%;'>&nbsp;</td>";
                } else {
                    $size = format_file_size($entry['size']);
                    $date = format_locale_date(strtotime($entry['date']), 'short', false);
                    $tool_content .= "<td style='width: 10%;'>$size</td><td style='width: 15%;'>$date</td>";
                }
                if ($element == 'points_game') {
                    $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points[$entry[id]]' value=''></td>";
                }
                $tool_content .= "<td style='width: 10%;'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='document[]' value='$entry[id]' /><span class='checkmark'></span></label></td>";
                $tool_content .= "</tr>";
                $counter++;
            }
        }
        $tool_content .= "</table></div>";
        $tool_content .= "<div class='text-end mt-3'>";
        $tool_content .= "<input class='btn submitAdminBtn' type='submit' name='add_document' value='$langAddModulesButton' /></div>$dir_html</form>";
    }
}


/**
 * @brief blog display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 */
function display_available_blogs($element, $element_id, $unit_id = 0) {

    global $tool_content, $langAddModulesButton, $langNumOfBlogs,
           $course_code, $langTitle, $langValue, $langResourceAlreadyAdded,
           $langChoice, $langOperator, $langSelect, $langPollFillText, $langPoints;

    $pg_sql = "";
    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
        $pg_sql = " AND criterion_type = 'onetime'";
    }

    $res = Database::get()->queryArray("SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                        AND resource IS NULL".
                                        $pg_sql."
                                        AND activity_type = '" . BlogEvent::ACTIVITY . "'
                                        AND module = " . MODULE_ID_BLOG, $element_id);

    if (count($res) > 0) {
        $tool_content .= "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 60;
        if ($element != 'points_game') {
            $title_width += 10;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>$langTitle</th>" .
                "<th style='width: 10%;'>$langOperator</th>" .
                "<th style='width: 10%;'>$langValue</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 10%;'>$langPoints</th>";;
        }
        $tool_content .= "<th style='width: 10%;'>$langChoice</th>" .
                "</tr></thead>";

            $tool_content .= "<tr>" .
                    "<td style='width: ".$title_width."%;'>$langNumOfBlogs</td>" .
                    "<td style='width: 10%;'>". selection(get_operators(), "operator") . "</td>".
                    "<td style='width: 10%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='threshold' value=''></td>";
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 10%;'><input aria-label='$langPollFillText' class='form-control' type='text' name='points' value=''></td>";
            }
            $tool_content .= "<td style='width: 10%;'><label style='max-width: 80px;' class='label-container' aria-label='$langSelect'><input name='blog' value='1' type='checkbox'><span class='checkmark'></span></label></td>" .
                    "</tr>";

        $tool_content .= "</table></div>" .
                "<div class='text-end mt-3'><input class='btn submitAdminBtn' type='submit' name='add_blog' value='$langAddModulesButton'></div></th></form>";
    }
}

/**
 * @brief blog comment display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 */
function display_available_blogcomments($element, $element_id, $unit_id = 0) {

    global $tool_content, $langAddModulesButton, $langBlogEmpty,
           $urlServer, $course_code, $langTitle, $langValue, $langPoints,
           $langChoice, $langDate, $course_id, $langOperator, $langSelect, $langPollFillText;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }

    $result = Database::get()->queryArray("SELECT * FROM blog_post WHERE course_id = ?d AND id NOT IN
                                (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                    AND resource != ''
                                    AND activity_type = '" . CommentEvent::BLOG_ACTIVITY . "'
                                    AND module = " . MODULE_ID_COMMENTS . ")
                                ORDER BY title", $course_id, $element_id);

    if (count($result) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langBlogEmpty</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 40;
        $date_width = 20;
        if ($element != 'points_game') {
            $title_width += 8;
            $date_width += 4;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>$langTitle</th>" .
                "<th style='width: ".$date_width."%;'>$langDate</th>" .
                "<th style='width: 10%;'>$langOperator</th>" .
                "<th style='width: 12%;'>$langValue</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 12%;'>$langPoints</th>";
        }
        $tool_content .= "<th style='width: 6%;'>$langChoice</th>" .
                "</tr></thead>";
        foreach ($result as $row) {
            $blog_id = $row->id;
            $tool_content .= "<tr>" .
                    "<td style='width: ".$title_width."%;'><a href='{$urlServer}modules/blog/index.php?course=$course_code&amp;action=showPost&amp;pId=$blog_id#comments-title'>" . q($row->title) . "</a></td>" .
                    "<td style='width: ".$date_width."%;'>" . format_locale_date(strtotime($row->time), 'short') . "</td>
                    <td style='width: 10%;'>". selection(get_operators(), "operator[$blog_id]") . "</td>".
                    "<td style='width: 12%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='threshold[$blog_id]' value=''></td>";
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 12%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points[$blog_id]' value=''></td>";
            }
            $tool_content .= "<td style='width: 6%;'><label class='label-container' aria-label='$langSelect'><input name='blogcomment[]' value='$blog_id' type='checkbox'><span class='checkmark'></span></label></td>" .
                    "</tr>";
        }
        $tool_content .= "</table></div>" .
                "<div class='text-end mt-3'><input class='btn submitAdminBtn' type='submit' name='add_blogcomment' value='$langAddModulesButton'></div></th></form>";
    }
}


function display_available_coursecomments($element, $element_id, $unit_id = 0) {
// TODO: implement for unit completion as well
    global $tool_content;

    $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>....Προς υλοποίηση....</span></div></div>";

    return $tool_content;
}

/**
 * @brief number of forums display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 */
function display_available_forums($element, $element_id, $unit_id = 0) {

    global $tool_content, $langAddModulesButton, $langNumInForum,
           $course_code, $langTitle, $langValue, $langResourceAlreadyAdded,
           $langChoice, $langOperator, $langSelect, $langPollFillText, $langPoints;

    $pg_sql = "";
    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
        $pg_sql = " AND criterion_type = 'onetime'";
    }

    $res = Database::get()->queryArray("SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                            AND resource IS NULL".
                                            $pg_sql."
                                            AND activity_type = '" . ForumEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_FORUM . "", $element_id);

    if (count($res) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {

        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 50;
        if ($element != 'points_game') {
            $title_width += 15;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>$langTitle</th>" .
                "<th style='width: 10%;'>$langOperator</th>" .
                "<th style='width: 15%;'>$langValue</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 15%;'>$langPoints</th>";
        }
        $tool_content .= "<th style='width: 10%;'>$langChoice</th>" .
                "</tr></thead>";

            $tool_content .= "<tr>" .
                    "<td style='width: ".$title_width."%;'>$langNumInForum</td>" .
                    "<td style='width: 10%;'>". selection(get_operators(), "operator") . "</td>".
                    "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='threshold' value=''></td>";
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points' value=''></td>";
            }
            $tool_content .= "<td style='width: 10%;'><label class='label-container' aria-label='$langSelect'><input name='forum' value='1' type='checkbox'><span class='checkmark'></span></label></td>" .
                    "</tr>";

        $tool_content .= "</table></div>" .
                "<div class='text-end mt-3'><input class='btn submitAdminBtn' type='submit' name='add_forum' value='$langAddModulesButton'></div></th></form>";
    }

}
/**
 * @brief forum topic display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 * @param int $unit_resource_id
 */
function display_available_forumtopics($element, $element_id, $unit_id = 0, $unit_resource_id = 0) {

    global $tool_content, $urlServer, $course_id,
           $langAddModulesButton, $langChoice, $langNoForumTopic, $langPoints,
           $langTopics, $course_code, $langOperator, $langValue, $langSelect, $langPollFillText;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }
    
    if ($unit_id) {
        if ($unit_resource_id) {
            $result = Database::get()->queryArray("SELECT forum_topic.id, forum_topic.title, topic_time, forum_id
                                            FROM forum_topic, unit_resources
                                            WHERE forum_topic.id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.id = ?d"
                                            , $unit_id, $unit_resource_id);
        } else {
            $result = Database::get()->queryArray("SELECT forum_topic.id, forum_topic.title, topic_time, forum_id
                                            FROM forum_topic, unit_resources
                                            WHERE forum_topic.id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.type = 'topic'
                                                AND visible = 1", $unit_id);
        }

    } else {
        $result = Database::get()->queryArray("SELECT ft.* FROM forum_topic ft JOIN forum f ON (f.id = ft.forum_id) WHERE f.course_id = ?d
                                        AND ft.id NOT IN
                                        (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                            AND resource != ''
                                            AND activity_type = '" . ForumTopicEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_FORUM . ")", $course_id, $element_id);
    }

    $topicinfo = array();
    foreach ($result as $topicrow) {
        $topicinfo[] = array(
            'topic_id' => $topicrow->id,
            'topic_title' => $topicrow->title,
            'topic_time' => $topicrow->topic_time,
            'forum_id' => $topicrow->forum_id);
    }

    if (count($topicinfo) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoForumTopic</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 50;
        if ($element != 'points_game') {
            $title_width += 15;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>$langTopics</th>" .
                "<th style='width: 10%;'>$langOperator</th>" .
                "<th style='width: 15%;'>$langValue</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 15%;'>$langPoints</th>";
        }
        $tool_content .= "<th style='width: 10%;'>$langChoice</th>" .
                "</tr></thead>";

        foreach ($topicinfo as $topicentry) {
            $topic_id = $topicentry['topic_id'];
            $forum_id = $topicentry['forum_id'];
            $tool_content .= "<tr>";
            $tool_content .= "<td style='width: ".$title_width."%;'>&nbsp;".icon('fa-comments')."&nbsp;&nbsp;<a href='{$urlServer}modules/forum/viewtopic.php?course=$course_code&amp;topic=$topic_id&amp;forum=$forum_id'>" . q($topicentry['topic_title']) . "</a></td>";
            $tool_content .= "<td style='width: 10%;'>". selection(get_operators(), "operator[$topic_id]") . "</td>";
            $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='threshold[$topic_id]' value=''></td>";
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points[$topic_id]' value=''></td>";
            }
            $tool_content .= "<td style='width: 10%;'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='forumtopic[]' value='$topic_id'><span class='checkmark'></span></label></td>";
            $tool_content .= "</tr>";
        }
        $tool_content .= "</table></div>";
        $tool_content .= "<div class='text-end mt-3'>
                            <input class='btn submitAdminBtn' type='submit' name='add_forumtopic' value='$langAddModulesButton'>
                        </div></form>";
    }
}

/**
 * @brief learning paths display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 * @param int $unit_resource_id
 */
function display_available_lps($element, $element_id, $activity_type, int $unit_id = 0, $unit_resource_id = 0) {

    global $course_id, $course_code, $urlServer, $tool_content,
           $langNoLearningPath, $langLearningPaths, $langPercentage, $langHours,
           $langChoice, $langAddModulesButton, $langOperator, $langSelect, $langPollFillText;

    $element_name = ($element == 'certificate') ? 'certificate_id' : 'badge_id';
    $threshold_col_title = $langPercentage;
    $form_submit_name = 'add_lp';
    $show_threshold = true;
    if ($activity_type == LearningPathDurationEvent::ACTIVITY) {
        $threshold_col_title = $langHours;
        $form_submit_name = 'add_lpduration';
    } elseif ($activity_type == LearningPathProgressMeasureEvent::ACTIVITY) {
        $form_submit_name = 'add_lpprogressmeasure';
    } elseif ($activity_type == LearningPathLessonStatusEvent::ACTIVITY) {
        $form_submit_name = 'add_lplessonstatus';
        $show_threshold = false;
    }

    if ($unit_id) {
        if ($unit_resource_id) {
            $result = Database::get()->queryArray("SELECT learnPath_id, name, comment, `rank`
                                        FROM lp_learnPath, unit_resources
                                            WHERE learnPath_id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.id = ?d",
                                            $unit_id, $unit_resource_id);
        } else {
            $result = Database::get()->queryArray("SELECT learnPath_id, name, comment, `rank`
                                        FROM lp_learnPath, unit_resources
                                            WHERE learnPath_id = unit_resources.res_id
                                                AND unit_id = ?d
                                                AND unit_resources.type = 'lp'
                                                AND unit_resources.visible = 1", $unit_id);
        }

    } else {
        $result = Database::get()->queryArray("SELECT * FROM lp_learnPath WHERE lp_learnPath.course_id = ?d
                                            AND lp_learnPath.visible = 1
                                            AND lp_learnPath.learnPath_id NOT IN
                                        (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                                    AND resource!=''
                                                    AND activity_type = '" . $activity_type . "'
                                                    AND module = " . MODULE_ID_LP . ")", $course_id, $element_id);
    }


    $lpinfo = array();
    foreach ($result as $row) {
        $lpinfo[] = array(
            'id' => $row->learnPath_id,
            'name' => $row->name,
            'comment' => $row->comment,
            'rank' => $row->rank);
    }

    if (count($lpinfo) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoLearningPath</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }
        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default'>" .
                "<thead><tr class='list-header'>" .
                "<th>$langLearningPaths</th>" .
                ($show_threshold ? "<th style='width:5px;'>$langOperator</th>" .
                "<th style='width:50px;'>$threshold_col_title</th>" : '') .
                "<th style='width:10px;'>$langChoice</th>" .
                "</tr></thead>";

        foreach ($lpinfo as $entry) {
            $m_id = Database::get()->querySingle("SELECT module_id FROM lp_rel_learnPath_module WHERE learnPath_id = ?d
                                                    AND `rank` = (SELECT MIN(`rank`) FROM lp_rel_learnPath_module WHERE learnPath_id = ?d)",
                                                $entry['id'], $entry['id']);
            if (($m_id) and $m_id->module_id > 0) {
                $lp_id = $entry['id'];
                $comments = empty($entry['comment']) ? '' : "<div style='margin-top: 10px;' class='text-muted'>". $entry['comment']. "</div>";
                $tool_content .= "<tr>";
                $tool_content .= "<td>&nbsp;".icon('fa-timeline')."&nbsp;&nbsp;<a href='{$urlServer}modules/learnPath/viewer.php?course=$course_code&amp;path_id=$lp_id&amp;module_id=$m_id->module_id'>" . q($entry['name']) . "</a>" . $comments . "</td>";
                if ($show_threshold) {
                    $tool_content .= "<td>". selection(get_operators(), "operator[$lp_id]") . "</td>";
                    $tool_content .= "<td><input aria-label='$langPollFillText' class='form-control' type='text' name='threshold[$lp_id]' value=''></td>";
                }
                $tool_content .= "<td><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='lp[]' value='$lp_id'><span class='checkmark'></span></label></td>";
                $tool_content .= "</tr>";
            }
        }
        $tool_content .= "</table></div>";
        $tool_content .= "<div class='text-end mt-3'>";
        $tool_content .= "<input class='btn submitAdminBtn' type='submit' name='$form_submit_name' value='$langAddModulesButton'></div></form>";
    }
}

function display_available_ratings($element, $element_id) {
    global $tool_content;
    $tool_content .= '..Still working on this...';
    return $tool_content;
}


/**
 * @brief multimedia display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 * @param int $unit_resource_id
 */
function display_available_multimedia($element, $element_id, $unit_id = 0, $unit_resource_id = 0) {

    require_once 'include/lib/mediaresource.factory.php';
    require_once 'include/lib/multimediahelper.class.php';

    global $tool_content, $themeimg, $course_id,
            $langTitle, $langDate, $langChoice, $langPoints, $langPollFillText,
            $langAddModulesButton, $langNoVideo, $course_code, $langSelect, $langOpenNewTab;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }
    $video_found = FALSE;
    $cnt1 = Database::get()->querySingle("SELECT COUNT(*) AS cnt FROM video WHERE course_id = ?d", $course_id)->cnt;
    $cnt2 = Database::get()->querySingle("SELECT COUNT(*) AS cnt FROM videolink WHERE course_id = ?d", $course_id)->cnt;
    $count = $cnt1 + $cnt2;
    if ($count > 0) {
        $video_found = TRUE;

        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 60;
        if ($element != 'points_game') {
            $title_width += 15;
        }

        $tool_content .= "<form action=$action method='post'>" .
                         "<input type='hidden' name='$element_name' value='$element_id'>";
        $tool_content .= "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>";
        $tool_content .= "<thead><tr class='list-header'>" .
                         "<th style='width: ".$title_width."%;' class='text-start ps-2'>&nbsp;$langTitle</th>" .
                         "<th style='width: 15%;'>$langDate</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 15%;' class='text-start ps-2'>&nbsp;$langPoints</th>";
        }
        $tool_content .= "<th style='width: 10%;'>$langChoice</th>" .
                         "</tr></thead>";

        foreach (array('video', 'videolink') as $table) {
            if ($unit_id > 0) {
                if ($table == 'video') {
                    $sql_extra = ' ,path';
                } else {
                    $sql_extra = '';
                }
                if ($unit_resource_id) {
                    $result = Database::get()->queryArray("SELECT $table.id, $table.title, description, url, $table.date $sql_extra
                                    FROM $table, unit_resources
                                    WHERE $table.id = unit_resources.res_id
                                    AND unit_id = ?d
                                    AND unit_resources.id = ?d",
                        $unit_id, $unit_resource_id);
                } else {
                    $result = Database::get()->queryArray("SELECT $table.id, $table.title, description, url, $table.date $sql_extra
                                    FROM $table, unit_resources
                                    WHERE $table.id = unit_resources.res_id
                                    AND unit_id = ?d
                                    AND unit_resources.type = ?s
                                    AND unit_resources.visible = 1",
                        $unit_id, $table);
                }

            } else {
                $result = Database::get()->queryArray("SELECT * FROM $table WHERE (category IS NULL OR category = 0)
                                                        AND course_id = ?d
                                                        AND visible = 1
                                                        AND id NOT IN
                                                (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                                    AND resource!=''
                                                    AND activity_type IN ('" . ViewingEvent::VIDEO_ACTIVITY . "', '" . ViewingEvent::VIDEOLINK_ACTIVITY . "') AND module = ". MODULE_ID_VIDEO . ")", $course_id, $element_id);
            }

            foreach ($result as $row) {
                $row->course_id = $course_id;
                $description = empty($row->description) ? '' : "<div style='margin-top: 10px;' class='text-muted'>". q($row->description). "</div>";
                if ($table == 'video') {
                    $vObj = MediaResourceFactory::initFromVideo($row);
                    $videolink = MultimediaHelper::chooseMediaAhref($vObj);
                } else {
                    $vObj = MediaResourceFactory::initFromVideoLink($row);
                    $videolink = MultimediaHelper::chooseMedialinkAhref($vObj);
                }
                $tool_content .= "<tr>".
                    "<td style='width: ".$title_width."%;'>&nbsp;".icon('fa-film')."&nbsp;&nbsp;" . $videolink . $description . "</td>".
                    "<td style='width: 15%;'>" . format_locale_date(strtotime($row->date), 'short', false) . "</td>";
                if ($element == 'points_game') {
                    $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points_video[$table:$row->id]' value=''></td>";
                }
                $tool_content .= "<td style='width: 15%;'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='video[]' value='$table:$row->id'><span class='checkmark'></span></label></td>" .
                    "</tr>";
            }
        }

        $sql = Database::get()->queryArray("SELECT * FROM video_category WHERE course_id = ?d ORDER BY name", $course_id);
        if ($sql) {
            foreach ($sql as $videocat) {
                $description = empty($videocat->description) ? '' : "<div style='margin-top: 10px;' class='text-muted'>". standard_text_escape($videocat->description). "</div>";
                $tool_content .= "<tr>";
                $tool_content .= "<td style='width: ".$title_width."%;'>".icon('fa-folder-o')."&nbsp;&nbsp;" . q($videocat->name) . $description . "</td>";
                $tool_content .= "<td style='width: 15%;'>&nbsp;</td>";
                if ($element == 'points_game') {
                    $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points_videocatlink[$videocat->id]' value=''></td>";
                }
                $tool_content .= "<td style='width: 10%;' align='center'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='videocatlink[]' value='$videocat->id'><span class='checkmark'></span></label></td>";
                $tool_content .= "</tr>";
                foreach (array('video', 'videolink') as $table) {
                    $sql2 = Database::get()->queryArray("SELECT * FROM $table WHERE category = ?d
                                                        AND visible = 1
                                                        AND id NOT IN
                                                    (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                                        AND resource!=''
                                                        AND activity_type IN ('" . ViewingEvent::VIDEO_ACTIVITY . "', '" . ViewingEvent::VIDEOLINK_ACTIVITY . "') AND module = " . MODULE_ID_VIDEO . ")", $videocat->id, $element_id);
                    foreach ($sql2 as $linkvideocat) {
                        $linkvideocat_description = empty($linkvideocat->description) ? '' : "<div style='margin-top: 10px;' class='text-muted'>". standard_text_escape($linkvideocat->description). "</div>";
                        $tool_content .= "<tr>";
                        $tool_content .= "<td style='width: ".$title_width."%;'>&nbsp;&nbsp;&nbsp;&nbsp;" . icon('fa-film') . "&nbsp;&nbsp;<a href='" . q($linkvideocat->url) . "' target='_blank' aria-label='$langOpenNewTab'>" .
                                q(($linkvideocat->title == '')? $linkvideocat->url: $linkvideocat->title) . "</a>" . $linkvideocat_description . "</td>";
                        $tool_content .= "<td style='width: 15%;'>" . format_locale_date(strtotime($linkvideocat->date), 'short', false) . "</td>";
                        if ($element == 'points_game') {
                            $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points_video[$table:$linkvideocat->id]' value=''></td>";
                        }
                        $tool_content .= "<td style='width: 10%;'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='video[]' value='$table:$linkvideocat->id'><span class='checkmark'></span></label></td>";
                        $tool_content .= "</tr>";
                    }
                }
            }
        }
        $tool_content .= "</table></div>"
                . "<div class='text-end mt-3'>"
                . "<input class='btn submitAdminBtn' type='submit' name='add_multimedia' value='".q($langAddModulesButton)."'>&nbsp;&nbsp;"
                . "</div>"
                . "</form>";
    }
    if (!$video_found) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoVideo</span></div></div>";
    }
}


/**
 * @brief ebook display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 * @param int $unit_resource_id
 */
function display_available_ebooks($element, $element_id, $unit_id = 0, $unit_resource_id = 0) {

  global $course_id, $course_code, $tool_content, $urlServer,
    $langAddModulesButton, $langChoice, $langNoEBook,
    $langEBook, $langSelect, $langOpenNewTab, $langPoints, $langPollFillText;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }

    if ($unit_id) {
        if ($unit_resource_id) {
            $result = Database::get()->queryArray("SELECT ebook.id, ebook.title
                                            FROM ebook, unit_resources
                                            WHERE ebook.id = unit_resources.res_id
                                            AND unit_id = ?d
                                            AND unit_resources.id = ?d"
                                        , $unit_id, $unit_resource_id);
        } else {
            $result = Database::get()->queryArray("SELECT ebook.id, ebook.title
                                        FROM ebook, unit_resources
                                        WHERE ebook.id = unit_resources.res_id
                                        AND unit_id = ?d
                                        AND unit_resources.type = 'ebook'
                                        AND unit_resources.visible = 1", $unit_id);
        }

    } else {
        $result = Database::get()->queryArray("SELECT * FROM ebook WHERE ebook.course_id = ?d
                                                AND ebook.visible = 1
                                                AND ebook.id NOT IN
                                        (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                        AND resource!='' AND activity_type = '" . ViewingEvent::EBOOK_ACTIVITY . "' AND module = " . MODULE_ID_EBOOK . ")", $course_id, $element_id);
    }

    if (count($result) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoEBook</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 70;
        if ($element == 'points_game') {
            $title_width += 15;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>&nbsp;$langEBook</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 15%;'>$langPoints</th>";
        }
        $tool_content .= "<th style='width: 15%;'>$langChoice</th>" .
                "</tr></thead>";
        foreach ($result as $catrow) {
            $tool_content .= "<tr>";
            $tool_content .= "<td style='width: ".$title_width."%;' class='bold'>".icon('fa-book')."&nbsp;&nbsp;" .
                    q($catrow->title) . "</td>";
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points_ebook[$catrow->id]' value=''></td>";
            }
            $tool_content .= "<td style='width: 15%;'>
            <label class='label-container' aria-label='$langSelect'><input type='checkbox' name='ebook[]' value='$catrow->id' /><span class='checkmark'></span></label>
                            <input type='hidden' name='ebook_title[$catrow->id]'
                               value='" . q($catrow->title) . "'></td>";
            $tool_content .= "</tr>";
            $q = Database::get()->queryArray("SELECT ebook_section.id AS sid,
                                    ebook_section.public_id AS psid,
                                    ebook_section.title AS section_title,
                                    ebook_subsection.id AS ssid,
                                    ebook_subsection.public_id AS pssid,
                                    ebook_subsection.title AS subsection_title,
                                    document.path,
                                    document.filename
                                    FROM ebook, ebook_section, ebook_subsection, document
                                    WHERE ebook.id = ?d AND
                                        ebook.course_id = ?d AND
                                        ebook_section.ebook_id = ebook.id AND
                                        ebook_section.id = ebook_subsection.section_id AND
                                        document.id = ebook_subsection.file_id AND
                                        document.course_id = ?d AND
                                        document.subsystem = " . EBOOK . "
                                        ORDER BY CONVERT(psid, UNSIGNED), psid,
                                                 CONVERT(pssid, UNSIGNED), pssid", $catrow->id, $course_id, $course_id);

            $ebook_url_base = "{$urlServer}modules/ebook/show.php?$course_code/$catrow->id/";
            $old_sid = false;
            foreach ($q as $row) {
                $sid = $row->sid;
                $unit_parameter = 'unit=' . $sid;
                $ssid = $row->ssid;
                $display_id = $sid . ',' . $ssid;
                $surl = $ebook_url_base . $display_id . '/' . $unit_parameter;
                if ($old_sid != $sid) {
                    $tool_content .= "<tr>
                                    <td style='width: ".$title_width."%;' class='section'>".icon('fa-link')."&nbsp;&nbsp;
                                        " . q($row->section_title) . "</td>";
                                    if ($element == 'points_game') {
                                        $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points_section[$sid]' value=''></td>";
                                    }
                                    $tool_content .= "<td style='width: 15%;' align='center'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='section[]' value='$sid' /><span class='checkmark'></span></label>
                                        <input type='hidden' name='section_title[$sid]'
                                               value='" . q($row->section_title) . "'></td></tr>";
                }
                $tool_content .= "<tr>
                                <td style='width: ".$title_width."%;' class='subsection'>".icon('fa-link')."&nbsp;&nbsp;
                                <a href='" . q($surl) . "' target='_blank' aria-label='$langOpenNewTab'>" . q($row->subsection_title) . "</a></td>";
                if ($element == 'points_game') {
                    $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points_subsection[$ssid]' value=''></td>";
                }
                $tool_content .= "<td style='width: 15%;' align='center'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='subsection[]' value='$ssid' /><span class='checkmark'></span></label>
                                   <input type='hidden' name='subsection_title[$ssid]'
                                          value='" . q($row->subsection_title) . "'></td>
                            </tr>";
                $old_sid = $sid;
            }
        }
        $tool_content .=
                "</table></div>
                <div class='text-end mt-3'>
                <input class='btn submitAdminBtn' type='submit' name='add_ebook' value='$langAddModulesButton' /></div></form>";
    }
}


/**
 * @brief poll display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 * @param int $unit_resource_id
 */
function display_available_polls($element, $element_id, $unit_id = 0, int $unit_resource_id = 0): void
{

    global $course_id, $course_code, $urlServer, $tool_content, $langPoints, $langPollFillText,
            $langPollNone, $langQuestionnaire, $langChoice, $langAddModulesButton, $langSelect;

    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
    }

    if ($unit_id) {
        if ($unit_resource_id) {
            $result = Database::get()->queryArray("SELECT poll.pid, name, description FROM poll, unit_resources
                                            WHERE poll.pid = unit_resources.res_id
                                                AND poll.active = 1
                                                AND poll.end_date >= ". DBHelper::timeAfter() . "
                                                AND unit_id = ?d
                                                AND unit_resources.id = ?d"
                                            , $unit_id, $unit_resource_id);
        } else {
            $result = Database::get()->queryArray("SELECT poll.pid, name, description FROM poll, unit_resources
                                            WHERE poll.pid = unit_resources.res_id
                                                AND poll.active = 1
                                                AND poll.end_date >= ". DBHelper::timeAfter() . "
                                                AND unit_id = ?d
                                                AND unit_resources.type = 'poll'
                                                AND visible = 1", $unit_id);
        }

    } else {
        $result = Database::get()->queryArray("SELECT * FROM poll WHERE poll.course_id = ?d
                                    AND poll.active = 1
                                    AND poll.end_date >= ". DBHelper::timeAfter() . "
                                    AND poll.pid NOT IN
                                (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                    AND resource != '' AND activity_type = '" . ViewingEvent::QUESTIONNAIRE_ACTIVITY . "' AND module = " . MODULE_ID_QUESTIONNAIRE . ")",
            $course_id, $element_id);
    }

    $pollinfo = array();
    foreach ($result as $row) {
        $pollinfo[] = array(
            'id' => $row->pid,
            'title' => $row->name,
            'description' => $row->description);
    }
    if (count($pollinfo) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langPollNone</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 70;
        if ($element != 'points_game') {
            $title_width += 15;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>$langQuestionnaire</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 15%;'>$langPoints</th>";
        }
        $tool_content .= "<th style='width: 15%;'>$langChoice</th>" .
                "</tr></thead>";
        foreach ($pollinfo as $entry) {
            $description = empty($entry['description']) ? '' : "<div style='margin-top: 10px;' class='text-muted'>". $entry['description']. "</div>";
            $tool_content .= "<tr>";
            $tool_content .= "<td style='width: ".$title_width."%;'>&nbsp;".icon('fa-question-circle')."&nbsp;&nbsp;<a href='{$urlServer}modules/questionnaire/pollresults.php?course=$course_code&amp;pid=$entry[id]'>" . q($entry['title']) . "</a>" . $description ."</td>";
            if ($element == 'points_game') {
                $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points[".$entry['id']."]' value=''></td>";
            }
            $tool_content .= "<td style='width: 15%;'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='poll[]' value='$entry[id]'><span class='checkmark'></span></label></td>";
            $tool_content .= "</tr>";
        }
        $tool_content .= "</table></div>";
        $tool_content .= "<div class='text-end mt-3'>";
        $tool_content .= "<input class='btn submitAdminBtn' type='submit' name='add_poll' value='$langAddModulesButton'></div></form>";
    }
}

/**
 * @brief wiki display form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 */
function display_available_wiki($element, $element_id, $unit_id = 0): void
{

    global $tool_content, $langResourceAlreadyAdded, $langPoints,
    $langAddModulesButton, $langChoice, $langTitle, $langWikiPages,
    $course_code, $langOperator, $langValue, $langSelect, $langPollFillText;

    $pg_sql = "";
    if ($element == 'certificate') {
        $element_name = 'certificate_id';
    } elseif ($element == 'badge') {
        $element_name = 'badge_id';
    } else {
        $element_name = 'points_game_id';
        $pg_sql = " AND criterion_type = 'onetime'";
    }

    $result = Database::get()->queryArray("SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                            AND resource IS NULL".
                                            $pg_sql."
                                            AND activity_type = '" . WikiEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_WIKI . "", $element_id);

    if (count($result) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $title_width = 50;
        if ($element != 'points_game') {
            $title_width += 15;
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default' style='table-layout: fixed; width:100%'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width: ".$title_width."%;'>&nbsp;$langTitle</th>" .
                "<th style='width: 10%;'>$langOperator</th>" .
                "<th style='width: 15%;'>$langValue</th>";
        if ($element == 'points_game') {
            $tool_content .= "<th style='width: 15%;'>$langPoints</th>";
        }
        $tool_content .= "<th style='width: 10%;'>$langChoice</th>" .
                "</tr></thead>";

        $tool_content .= "<tr>
                            <td style='width: ".$title_width."%;'>$langWikiPages</td>
                            <td style='width: 10%;'>". selection(get_operators(), "operator") . "</td>
                            <td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='threshold' value=''></td>";
        if ($element == 'points_game') {
            $tool_content .= "<td style='width: 15%;'><input style='max-width: 80px;' aria-label='$langPollFillText' class='form-control' type='text' name='points' value=''></td>";
        }
        $tool_content .= "<td style='width: 10%;'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='wiki' value='1'><span class='checkmark'></span></label></td>
                        </tr>";

        $tool_content .= "
                    </table></div>
                <div class='text-end mt-3'>
                    <input class='btn submitAdminBtn' type='submit' name='add_wiki' value='$langAddModulesButton'>
                </div></form>";
    }
}

/**
 * @brief display course participation form
 * @param type $element
 * @param type $element_id
 * @param int $unit_id
 */
function display_available_participation($element, $element_id, $unit_id = 0): void
{

    global $tool_content, $course_code, $langHours,
           $langTitle, $langChoice, $langAddModulesButton,
           $langOperator, $langCourseParticipation, $langResourceAlreadyAdded, $langSelect, $langPollFillText;

    $element_name = ($element == 'certificate')? 'certificate_id' : 'badge_id';

    $result = Database::get()->queryArray("SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                            AND resource IS NULL
                                            AND activity_type = '" . CourseParticipationEvent::ACTIVITY . "'", $element_id);

    if (count($result) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }

        $tool_content .= "<form action=$action method='post'>" .
                "<input type='hidden' name='$element_name' value='$element_id'>" .
                "<div class='table-responsive'><table class='table-default'>" .
                "<thead><tr class='list-header'>" .
                "<th style='width:70%;'>$langTitle</th>" .
                "<th style='width:5px;'>$langOperator</th>" .
                "<th style='width:30px;'>$langHours</th>" .
                "<th style='width:20px;'>$langChoice</th>" .
                "</tr></thead>";

        $tool_content .= "<tr>
                            <td>$langCourseParticipation</td>
                            <td>". selection(get_operators(), "operator") . "</td>
                            <td><input aria-label='$langPollFillText' class='form-control' type='text' name='threshold' value=''></td>
                            <td align='center'><label class='label-container' aria-label='$langSelect'><input type='checkbox' name='participation' value='1'><span class='checkmark'></span></label></td>
                        </tr>";

        $tool_content .= "
                    </table></div>
                <div class='text-end mt-3'>
                    <input class='btn submitAdminBtn' type='submit' name='add_participation' value='$langAddModulesButton'>
                </div></form>";
    }
}

/**
 * @brief gradebooks display form
 * @param type $element
 * @param int $unit_id
 */
function display_available_gradebooks($element, $element_id, $unit_id = 0): void
{

    global $course_id, $tool_content, $langNoGradeBooks, $course_code, $urlServer,
           $langAvailableGradebooks, $langStart, $langFinish, $langChoice,
           $langAddModulesButton, $langOperator, $langGradebookGrade, $langSelect, $langPollFillText;

    $element_name = ($element == 'certificate')? 'certificate_id' : 'badge_id';

    $result = Database::get()->queryArray("SELECT * FROM gradebook WHERE course_id = ?d
                                    AND active = 1
                                    AND end_date > " . DBHelper::timeAfter() . "
                                    AND id NOT IN
                                    (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                        AND resource != ''
                                        AND activity_type = '" . GradebookEvent::ACTIVITY . "'
                                        AND module = " . MODULE_ID_GRADEBOOK . ")
                                    ORDER BY title", $course_id, $element_id);

    if (count($result) == 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoGradeBooks</span></div></div>";
    } else {

        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }
        $tool_content .= "<form action=$action method='post'>" .
            "<input type='hidden' name = '$element_name' value='$element_id'>" .
            "<div class='table-responsive'><table class='table-default'>" .
            "<thead><tr class='list-header'>" .
            "<th>$langAvailableGradebooks</th>" .
            "<th style='width:160px;'>$langStart</th>" .
            "<th style='width:160px;'>$langFinish</th>" .
            "<th style='width:5px;'>$langOperator</th>" .
            "<th style='width:50px;'>$langGradebookGrade</th>" .
            "<th style='width:10px;'>$langChoice</th>" .
            "</tr></thead>";

        foreach ($result as $row) {
            $gradebook_id = $row->id;
            $start_date = DateTime::createFromFormat('Y-m-d H:i:s', $row->start_date)->format('d/m/Y H:i');
            $end_date = DateTime::createFromFormat('Y-m-d H:i:s', $row->end_date)->format('d/m/Y H:i');
            $tool_content .= "<tr>" .
                "<td><a href ='{$urlServer}modules/gradebook/index.php?course=$course_code&amp;gradebook_id=" . getIndirectReference($gradebook_id) . "'>" . q($row->title) . "</a></td>" .
                "<td>" . $start_date . "</td>" .
                "<td>" . $end_date . "</td>" .
                "<td>". selection(get_operators(), "operator[$gradebook_id]") . "</td>".
                "<td><input aria-label='$langPollFillText' class='form-control' type='text' name='threshold[$gradebook_id]' value=''></td>" .
                "<td><label class='label-container' aria-label='$langSelect'><input name='gradebook[]' value='$gradebook_id' type='checkbox'><span class='checkmark'></span></label></td>" .
                "</tr>";
        }

        $tool_content .= "</table></div>" .
            "<div class='text-end mt-3'><input class='btn submitAdminBtn' type='submit' name='add_gradebook' value='$langAddModulesButton'></div></th></form>";
    }
}

/**
 * @brief Course Completion grade display form
 * @param $element
 * @param $element_id
 * @param int $unit_id
 */
function display_available_coursecompletiongrade($element, $element_id, $unit_id = 0): void
{

    global $tool_content, $langAddModulesButton, $langCourseCompletion,
           $course_code, $langTitle, $langValue, $langResourceAlreadyAdded,
           $langChoice, $langPercentage, $langSelect, $langPollFillText;

    $element_name = ($element == 'certificate')? 'certificate_id' : 'badge_id';

    $res = Database::get()->queryArray("SELECT id FROM {$element}_criterion WHERE $element = ?d
                                            AND resource IS NULL
                                            AND activity_type = '" . CourseCompletionEvent::ACTIVITY . "'
                                            AND module = " . MODULE_ID_PROGRESS, $element_id);

    if (count($res) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceAlreadyAdded</span></div></div>";
    } else {
        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }
        $tool_content .= "<form action=$action method='post'>" .
            "<input type='hidden' name='$element_name' value='$element_id'>" .
            "<div class='table-responsive'><table class='table-default'>" .
            "<thead><tr class='list-header'>" .
            "<th style='width:70%;'>&nbsp;$langTitle</th>" .
            "<th style='width:5px;'>$langValue</th>" .
            "<th style='width:30px;'>$langPercentage</th>" .
            "<th style='width:20px;'>$langChoice</th>" .
            "</tr></thead>";

        $tool_content .= "<tr>" .
            "<td>" . $langCourseCompletion . "</td>" .
            "<td>". selection(get_operators(), "operator") . "</td>".
            "<td><input aria-label='$langPollFillText' class='form-control' type='text' name='threshold' value=''></td>" .
            "<td><label class='label-container' aria-label='$langSelect'><input name='" . CourseCompletionEvent::ACTIVITY . "' value='1' type='checkbox'><span class='checkmark'></span></label></td>" .
            "</tr>";

        $tool_content .= "</table></div>" .
            "<div class='text-end mt-3'><input class='btn submitAdminBtn' type='submit' name='add_coursecompletiongrade' value='$langAddModulesButton'></div></th></form>";
    }
}

/**
 * @brief gradebooks display form
 * @param string $element
 * @param int $element_id
 * @param int $unit_id
 */
function display_available_attendances($element, $element_id, $unit_id = 0): void
{

    global $course_id, $tool_content, $langNoAttendances, $course_code, $urlServer,
           $langAvailableAttendances, $langStart, $langFinish, $langChoice,
           $langAddModulesButton, $langOperator, $langAttendanceAbsences, $langPollFillText;

    $element_name = ($element == 'certificate')? 'certificate_id' : 'badge_id';

    $result = Database::get()->queryArray("SELECT * FROM attendance WHERE course_id = ?d
                                    AND active = 1
                                    AND end_date > " . DBHelper::timeAfter() . "
                                    AND id NOT IN
                                    (SELECT resource FROM {$element}_criterion WHERE $element = ?d
                                        AND resource != ''
                                        AND activity_type = '" . AttendanceEvent::ACTIVITY . "'
                                        AND module = " . MODULE_ID_ATTENDANCE . ")
                                    ORDER BY title", $course_id, $element_id);

    if (count($result) == 0) {
        $tool_content .= "<div class='alert alert-warning'>$langNoAttendances</div>";
    } else {

        if ($unit_id) {
            $action = "manage.php?course=$course_code&manage=1&unit_id=$unit_id";
        } else {
            $action = "index.php?course=$course_code";
        }
        $tool_content .= "<form action=$action method='post'>" .
            "<input type='hidden' name = '$element_name' value='$element_id'>" .
            "<table class='table-default'>" .
            "<tr class='list-header'>" .
            "<th class='text-left'>$langAvailableAttendances</th>" .
            "<th style='width:160px;'>$langStart</th>" .
            "<th style='width:160px;'>$langFinish</th>" .
            "<th style='width:5px;'>$langOperator</th>" .
            "<th style='width:50px;'>$langAttendanceAbsences</th>" .
            "<th style='width:10px;' class='text-center'>$langChoice</th>" .
            "</tr>";

        foreach ($result as $row) {
            $attendance_id = $row->id;
            $start_date = DateTime::createFromFormat('Y-m-d H:i:s', $row->start_date)->format('d/m/Y H:i');
            $end_date = DateTime::createFromFormat('Y-m-d H:i:s', $row->end_date)->format('d/m/Y H:i');
            $tool_content .= "<tr>" .
                "<td><a href ='{$urlServer}modules/attendance/index.php?course=$course_code&amp;attendance_id=$attendance_id'>" . q($row->title) . "</a></td>" .
                "<td class='text-center'>" . $start_date . "</td>" .
                "<td class='text-center'>" . $end_date . "</td>" .
                "<td>". selection(get_operators(), "operator[$attendance_id]") . "</td>".
                "<td class='text-center'><input aria-label='$langPollFillText' class='form-control' style='width:50px;' type='text' name='threshold[$attendance_id]' value=''></td>" .
                "<td class='text-center'><input name='attendance[]' value='$attendance_id' type='checkbox'></td>" .
                "</tr>";
        }

        $tool_content .= "</table>" .
            "<div align='right'><input class='btn btn-primary' type='submit' name='add_attendance' value='$langAddModulesButton'></div></th></form>";
    }
}


/**
 * @brief display points game settings
 * @param type $element
 * @param type $element_id
 */
function display_points_game_settings($element_id): void
{
    global $tool_content, $head_content, $course_id, $course_code, $langEditChange,
           $langLeaderboard, $langLeaderboardAnonymization,
           $is_editor, $langPointsGameLevels, $langPointsGameLevelRequiredPoints,
           $langIsActive, $langTypeInactive, $langPoints, $langLevel, $langForNextLevel, $langCompletion,
           $langStart, $uid, $urlServer, $langActive, $langInactive, $langInProgress, $langHasExpired, 
           $langHasNotStarted, $langStatus, $langProgressTowardsLevel, $langCurrentLevel, $langMyRank, $langMyPoints;

    $data = Database::get()->querySingle("SELECT title, description, active, starts, expires, config
                            FROM points_game WHERE id = ?d AND course_id = ?d", $element_id, $course_id);
    $levels = Database::get()->queryArray("SELECT * FROM points_game_levels WHERE points_game=?d ORDER BY required_points ASC", $element_id);

    $title = $data->title;
    $description = $data->description;
    $start_date = date_format(date_create_from_format('Y-m-d H:i:s', $data->starts), 'd/m/Y');
    $end_date = date_format(date_create_from_format('Y-m-d H:i:s', $data->expires), 'd/m/Y');
    $config = json_decode($data->config, TRUE);

    $status_game = '';
    $current_time = date('Y-m-d H:i:s', strtotime('now'));
    if ($data->active) {
        $status_game .= "<span class='badge Primary-600-bg'>$langActive</span>";
        if ($current_time >= $data->starts && $current_time <= $data->expires) {
            $status_game .= "<span class='d-flex align-items-center gap-1'>
                                $langInProgress
                                <div style='width: 12px; height:12px;' class='spinner-grow text-success' role='status'></div>
                                <div style='width: 12px; height:12px;' class='spinner-grow text-danger' role='status'></div>
                                <div style='width: 12px; height:12px;' class='spinner-grow text-warning' role='status'></div>
                                <div style='width: 12px; height:12px;' class='spinner-grow text-info' role='status'></div>
                            </span>";
        } elseif ($current_time < $data->starts) {
            $status_game .= "<span class='badge Warning-200-bg'>$langHasNotStarted</span>";
        } elseif ($current_time > $data->expires) {
            $status_game .= "<span class='badge Accent-200-bg'>$langHasExpired</span>";
        }
    } else {
        $status_game .= "<span class='badge Accent-200-bg'>$langInactive</span>";
    }

    $enable_leaderboard = !empty($config['enable_leaderboard']);
    $anonymize_leaderboard = !empty($config['anonymize_leaderboard']);
    $lb_badge   = $enable_leaderboard
        ? "<span class='badge-outline-success' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:11px;font-weight:600;background:transparent;white-space:nowrap;'>$langIsActive</span>"
        : "<span class='badge-outline-danger' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:11px;font-weight:600;background:transparent;white-space:nowrap;'>$langTypeInactive</span>";
    $anon_badge = $anonymize_leaderboard
        ? "<span class='badge-outline-success' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:11px;font-weight:600;background:transparent;white-space:nowrap;'>$langIsActive</span>"
        : "<span class='badge-outline-danger' style='display:inline-block;padding:2px 10px;border-radius:20px;font-size:11px;font-weight:600;background:transparent;white-space:nowrap;'>$langTypeInactive</span>";

    $edit_btn = $is_editor ? "
        <div class='accordion-header-btn' onclick='event.stopPropagation()'>
            <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;points_game_id=$element_id&amp;edit=1' class='btn submitAdminBtn gap-2'>
                <span class='fa fa-pencil'></span><span class='hidden-xs'>$langEditChange</span>
            </a>
        </div>" : '';

    $card1_col = $is_editor ? 'col-12' : 'col-md-6';

    $tool_content .= "
    <div class='col-12'>
        $edit_btn
        <div class='row g-3'>";

    // ---- CARD 1: Game Info ----
    $desc_html = !empty($description) ? "<p class='secondary-title' style='font-size:14px; margin-bottom:16px;'>".q($description)."</p>" : '';
    $tool_content .= "
                        <div class='$card1_col'>
                            <div class='card rounded-3 h-100'>
                                <div class='card-body p-4'>
                                    <div class='d-flex align-items-start gap-3 mb-3'>
                                        <div style='width:44px;height:44px;background:#3b82f6;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:20px;flex-shrink:0;'>
                                            <i class='fa fa-puzzle-piece'></i>
                                        </div>
                                        <div>
                                            <div class='fw-bold text-heading-h3' style='font-size:17px;'>".q($title)."</div>
                                            <div class='text-muted' style='font-size:13px;'>$start_date &ndash; $end_date</div>
                                        </div>
                                    </div>
                                    $desc_html
                                    <div class='d-flex align-items-center gap-1 flex-wrap mt-3'>
                                        $status_game
                                    </div>
                                    <div class='d-flex align-items-center gap-2 mt-3 flex-wrap'>
                                        <span class='secondary-title' style='font-size:13px; font-weight: bold;'>$langLeaderboard:</span>
                                        $lb_badge
                                    </div>
                                    <div class='d-flex align-items-center gap-2 mt-3 flex-wrap'>
                                        <span class='secondary-title' style='font-size:13px; font-weight: bold;'>$langLeaderboardAnonymization:</span>
                                        $anon_badge
                                    </div>
                                </div>
                            </div>
                        </div>";

    // ---- CARD 2: User Ranking (students only) ----
    if (!$is_editor) {
        $user_progress = PointsGame::getNextLevelInfo($uid, $element_id);
        $current_points = $user_progress['current_points'];
        $pct = $user_progress['progress_percentage'] ?? 0;


        // level icon
        $arrLevels = [];
        $pointslevels = Database::get()->queryArray("SELECT * FROM points_game_levels WHERE points_game = ?d ORDER BY required_points ASC", $element_id);
        if (count($pointslevels) > 0) {
            $level_colors = ['#14b8a6','#6366f1','#7c3aed','#ef4444','#f97316','#f59e0b','#10b981','#8b5cf6'];
            $lc_idx = 0;
            foreach ($pointslevels as $level) {
                $lc = $level_colors[$lc_idx % count($level_colors)];
                $lc_idx++;
                $lvl_icon_filename = null;
                if (!empty($level->icon)) {
                    $lbi = Database::get()->querySingle("SELECT filename FROM badge_icon WHERE id = ?d", $level->icon);
                    if ($lbi) {
                        $lvl_icon_filename = $lbi->filename;
                    }
                }
                $arrLevels[] = [
                    'level_title'    => $level->friendly_name,
                    'level_point'    => $level->required_points,
                    'level_color'    => $lc,
                    'icon_filename'  => $lvl_icon_filename,
                ];
            }
        }
        $levelCounter = 0;
        $bgLevelStar = '#9fa0a4';
        $currentLevelIconFilename = null;
        if (count($arrLevels) > 0) {
            foreach ($arrLevels as $l) {
                $isLast = !isset($arrLevels[$levelCounter + 1]);
                $inRange = $isLast
                    ? $current_points >= $l['level_point']
                    : ($current_points >= $l['level_point'] && $current_points < $arrLevels[$levelCounter + 1]['level_point']);
                if ($inRange) {
                    $bgLevelStar = $l['level_color'];
                    $currentLevelIconFilename = $l['icon_filename'];
                    break;
                }
                $levelCounter++;
            }
            // No level reached yet — fall back to the first level's icon
            if ($currentLevelIconFilename === null) {
                $currentLevelIconFilename = $arrLevels[0]['icon_filename'];
            }
        }

        if (!empty($user_progress['current_level_title'])) {
            $current_level_title = $user_progress['current_level_title'];
        } else {
            $qualifying = Database::get()->querySingle(
                "SELECT friendly_name FROM points_game_levels
                 WHERE points_game = ?d AND required_points <= ?d
                 ORDER BY required_points DESC LIMIT 1",
                $element_id, $current_points);
            if ($qualifying) {
                $current_level_title = $qualifying->friendly_name;
            } else {
                $first_level = Database::get()->querySingle(
                    "SELECT friendly_name FROM points_game_levels
                     WHERE points_game = ?d
                     ORDER BY required_points ASC LIMIT 1",
                    $element_id);
                $current_level_title = $first_level ? $first_level->friendly_name : $langStart;
                $current_level_title = "-";
            }
        }

        // Find exact leaderboard position using the same sort as the leaderboard
        $ranked_users = Database::get()->queryArray(
            "SELECT u.id FROM course_user cu
             JOIN user u ON u.id = cu.user_id
             LEFT JOIN user_points_game_points upp ON upp.user = u.id AND upp.points_game = ?d
             WHERE cu.course_id = ?d AND cu.status != 1 AND cu.editor = 0 AND cu.course_reviewer = 0
             ORDER BY
                 CASE WHEN upp.total_points IS NULL OR upp.total_points = 0 THEN 1 ELSE 0 END,
                 upp.total_points DESC,
                 u.surname ASC, u.givenname ASC",
            $element_id, $course_id);
        $user_rank = 1;
        foreach ($ranked_users as $i => $row) {
            if ($row->id == $uid) { $user_rank = $i + 1; break; }
        }

        if (is_null($user_progress['next_level_id'])) {
            $points_display = "$current_points";
            $progress_label = $langCompletion;
            $progress_footer = '';
        } else {
            $pts_needed = $user_progress['points_needed_for_next'] ?? 0;
            $next_level_req = $current_points + $pts_needed;
            $points_display = "$current_points/$next_level_req";
            $next_title = htmlspecialchars($user_progress['next_level_title']);
            $progress_label = "$langProgressTowardsLevel $next_title";
            $progress_footer = "
                <span class='pg-progress-text'>$pts_needed $langPoints $langForNextLevel</span>
                <span class='pg-progress-pct'>{$pct}%</span>";
        }

        $tool_content .= "
                        <div class='col-md-6'>
                            <div class='card rounded-3 h-100'>
                                <div class='card-body p-4'>
                                    <div class='d-flex align-items-center gap-3 mb-4 flex-wrap'>";
        if ($currentLevelIconFilename) {
            $tool_content .= "
                                        <img src='" . $urlServer . BADGE_TEMPLATE_PATH . q($currentLevelIconFilename) . "' style='width:54px;height:54px;object-fit:contain;flex-shrink:0;border-radius:12px;' alt='" . q($current_level_title) . "'>";
        } else {
            $tool_content .= "
                                        <div class='lb-level-badge-star' style='background: $bgLevelStar; width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:20px;flex-shrink:0;'>
                                            <i class='fa fa-star'></i>
                                        </div>";
        }
        $tool_content .= "
                                        <div class='d-flex flex-grow-1 align-items-center flex-wrap gap-2'>
                                            <div class='flex-fill text-center pg-stat-col'>
                                                <div class='pg-stat-label'>".$langCurrentLevel."</div>
                                                <div class='pg-stat-val'>".q($current_level_title)."</div>
                                            </div>
                                            <div class='vr mx-1 d-none d-sm-block' style='height:36px;'></div>
                                            <div class='flex-fill text-center pg-stat-col'>
                                                <div class='pg-stat-label'>Η θέση μου</div>
                                                <div class='pg-stat-val'>#$user_rank</div>
                                            </div>
                                            <div class='vr mx-1 d-none d-sm-block' style='height:36px;'></div>
                                            <div class='flex-fill text-center pg-stat-col'>
                                                <div class='pg-stat-label'>Οι πόντοι μου</div>
                                                <div class='pg-stat-val'>$points_display</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class='pg-progress-label'>$progress_label</div>
                                    <div class='pg-progress-bar-outer mt-1'>
                                        <div class='pg-progress-bar-inner' style='width:{$pct}%'></div>
                                    </div>
                                    <div class='d-flex justify-content-between mt-2'>
                                        $progress_footer
                                    </div>
                                </div>
                            </div>
                        </div>";
    }

    $tool_content .= "
                    </div>"; // end row g-3 (cards 1+2)

    // ---- CARD 3: Levels ----
    if (count($levels) > 0) {
        $level_colors = ['#14b8a6','#6366f1','#7c3aed','#ef4444','#f97316','#f59e0b','#10b981','#8b5cf6'];
        $tool_content .= "
                    <div class='row mt-3'>
                        <div class='col-12'>
                            <div class='card rounded-3'>
                                <div class='card-body p-4'>
                                    <h2 class='text-heading-h3 mb-3'>$langPointsGameLevels</h2>
                                    <div class='d-flex flex-wrap gap-3'>";
        $lc_idx = 0;
        foreach ($levels as $level) {
            $lc = $level_colors[$lc_idx % count($level_colors)];
            $lc_idx++;
            if (!empty($level->icon)) {
                $lbi = Database::get()->querySingle("SELECT filename FROM badge_icon WHERE id = ?d", $level->icon);
                $lvl_img = $lbi
                    ? "<img src='" . $urlServer . BADGE_TEMPLATE_PATH . q($lbi->filename) . "' class='pg-lvl-icon' style='background:transparent;object-fit:contain;' alt='" . q($level->friendly_name) . "'>"
                    : "<div class='pg-lvl-icon' style='background:$lc;'><i class='fa fa-star'></i></div>";
            } else {
                $lvl_img = "<div class='pg-lvl-icon' style='background:$lc;'><i class='fa fa-star'></i></div>";
            }
            $tool_content .= "
                                        <div class='text-center' style='min-width:70px;'>
                                            $lvl_img
                                            <div class='pg-lvl-name'>" . htmlspecialchars($level->friendly_name) . "</div>
                                            <div class='pg-lvl-pts'>{$level->required_points} $langPoints</div>
                                        </div>";
        }
        $tool_content .= "
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>";
    }

    $tool_content .= "
    </div>"; // end col-12
}

/**
 * @brief display badge / certificate settings with Accordion and consistent Button design
 * @param type $element
 * @param type $element_id
 */
function display_settings($element, $element_id, $unit_id = 0): void
{
    global $tool_content, $course_id, $course_code, $urlServer,
           $langpublisher, $langEditChange, $is_editor;

    $field = ($element == 'certificate') ? 'template' : 'icon';

    $data = Database::get()->querySingle("SELECT issuer, $field, title, description, message, active, bundle
                            FROM $element WHERE id = ?d AND course_id = ?d AND unit_id = ?d", $element_id, $course_id, $unit_id);

    $bundle = $data->bundle;
    $issuer = $data->issuer;
    $title = $data->title;
    $description = $data->description;

    if ($bundle != -1) {
        if ($element == 'badge') {
            $badge_details = get_badge_icon($data->icon);
            $badge_icon = $badge_details[key($badge_details)];
            $img_html = "<img src='" . $urlServer . BADGE_TEMPLATE_PATH . q($badge_icon) . "' style='width:80px;height:auto;'>";
        } else {
            $thumbnail_filename = certificate_thumbnails($data->template);
            $img_html = "<a href='$_SERVER[SCRIPT_NAME]?course_code=$course_code&certificate_id=$element_id&preview=1' target=_blank>
                            <img src='{$thumbnail_filename}' style='width:25%;height:auto;border-radius:6px;box-shadow:0 2px 12px rgba(0,0,0,0.10);'>
                        </a>";
        }

        $desc_html   = !empty($description) ? "<div style='font-size:14px;margin-top:6px;'>" . q($description) . "</div>" : '';
        $issuer_html = !empty($issuer)       ? "<div style='font-size:13px;margin-top:6px;'><span style='font-weight:600;'>$langpublisher:</span> " . q($issuer) . "</div>" : '';

        $edit_btn = $is_editor ? "
            <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;{$element}_id=$element_id&amp;edit=1' class='btn submitAdminBtn btn-sm gap-2' style='flex-shrink:0;'>
                <span class='fa fa-pencil'></span><span class='hidden-xs'>$langEditChange</span>
            </a>" : '';

        if ($element == 'certificate') {
            $tool_content .= "
                <div class='col-12 mt-4'>
                    <div class='card rounded-3'>
                        <div class='card-body p-4'>                                            
                            <div class='d-flex justify-content-between align-items-start gap-3'>
                                <h3>$title</h3>
                                $edit_btn
                            </div>
                            $desc_html
                            $issuer_html
                            " . (!empty($img_html) ? "<div style='text-align:center;margin-bottom:20px;'>$img_html</div>" : '') . "                        
                        </div>
                    </div>
                </div>";
        } else {
            $tool_content .= "
                <div class='col-12 mt-4'>
                    <div class='card rounded-3'>
                        <div class='card-body p-4'>
                            <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                                <div style='flex-shrink:0;width:80px;display:flex;align-items:center;justify-content:center;'>$img_html</div>
                                <div style='flex-grow:1;'>
                                    <div class='d-flex justify-content-between align-items-start gap-3'>
                                        <div style='font-size:18px;font-weight:700;'>$title</div>
                                        $edit_btn
                                    </div>
                                    $desc_html
                                    $issuer_html
                                </div>
                            </div>
                        </div>
                    </div>
                </div>";
        }
    }
}


/**
 * @brief add / edit points game settings
 * @param type $points_game_id
 */
function points_game_settings($points_game_id = 0) {
    global $tool_content, $head_content, $course_id, $course_code, $langAdd,
        $langPointsGameLevelName, $langPointsGameLevelRequiredPoints,
        $language, $langTitle, $langDescription, $langSubmit, $langPointsGameLevels, $langSettingSelect,
        $langInsert, $langStartDate, $langEndDate, $langLeaderboard, $langLeaderboardAnonymization, $langDelete, $langImgFormsDes,
        $langIcon, $urlServer, $langSelect, $langCancel, $langSearch, $langClose, $langPreview, $langAllCategories;

    // Build level badge icon data for the picker
    $lbi_rows = Database::get()->queryArray(
        "SELECT bi.id, bi.name, bi.filename, bic.name as cat_name
         FROM badge_icon bi
         JOIN badge_icon_category bic ON bic.id = bi.category
         WHERE bi.filename LIKE 'levels\_badge\_%'
         ORDER BY bic.id, bi.id"
    );
    $icon_opts_html = "<option value=''>—</option>";
    $level_badge_filenames = [];
    $current_cat = null;
    foreach ($lbi_rows as $lbi) {
        $cat = getSerializedMessage($lbi->cat_name);
        if ($cat !== $current_cat) {
            if ($current_cat !== null) {
                $icon_opts_html .= "</optgroup>";
            }
            $icon_opts_html .= "<optgroup label='" . htmlspecialchars($cat) . "'>";
            $current_cat = $cat;
        }
        $iname = htmlspecialchars(getSerializedMessage($lbi->name));
        $icon_opts_html .= "<option value='{$lbi->id}'>$iname</option>";
        $level_badge_filenames[$lbi->id] = $lbi->filename;
    }
    if ($current_cat !== null) {
        $icon_opts_html .= "</optgroup>";
    }
    $icon_filenames_js = json_encode($level_badge_filenames);
    $badge_base_url = $urlServer . BADGE_TEMPLATE_PATH;
    $icon_opts_js   = json_encode($icon_opts_html);

    load_js('bootstrap-datetimepicker');

    $head_content .= "<script type='text/javascript'>
        $(function() {
            $('#startdatepicker').datetimepicker({
                format: 'dd-mm-yyyy hh:ii',
                pickerPosition: 'bottom-right',
                language: '".$language."',
                autoclose: true
            });
            $('#enddatepicker').datetimepicker({
                format: 'dd-mm-yyyy hh:ii',
                pickerPosition: 'bottom-right',
                language: '".$language."',
                autoclose: true
            });
        });

        $(function() {
            $('#enable_leaderboard').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#anonymize_area').show();
                } else {
                    $('#anonymize_area').hide();
                    $('#anonymize_leaderboard').prop('checked', false);
                }
            });
        });

        var levelIconFilenames = $icon_filenames_js;
        var levelIconBaseUrl   = " . json_encode($badge_base_url) . ";

        $(function() {
            \$(document).on('click', '#addLevel', function() {
                \$('#levels_table tbody').append(
                    '<tr>'+
                    '<td class=\'form-group\'>'+
                    '<input aria-label=\'$langPointsGameLevelName\' type=\'text\' name=\'level_item_name[]\' class=\'form-control\' value=\'\' required>'+
                    '</td>'+
                    '<td class=\'form-group\'>'+
                    '<input aria-label=\'$langPointsGameLevelRequiredPoints\' type=\'number\' name=\'level_item_req_points[]\' class=\'form-control\' value=\'\' min=\'0\' required>'+
                    '</td>'+
                    '<td class=\'form-group\'>'+
                    '<div class=\'d-flex gap-2 align-items-baseline\'>'+
                    '<img class=\'level-icon-preview select-icon-btn\' src=\'\' style=\'width:32px;height:32px;object-fit:contain;display:none;cursor:pointer;\' title=\'' + ('".q($langSelect)."') + '\'>'+
                    '<input type=\'hidden\' name=\'level_item_icon[]\' class=\'level-icon-hidden\' value=\'\'>'+
                    '<button type=\'button\' class=\'btn btn-default select-icon-btn\'><i class=\'fa-solid fa-image\'></i><span class=\'ms-1\'>' + ('".q($langSelect)."') + '</span></button>'+
                    '</div></td>'+
                    '<td class=\'text-center\'>'+
                    '<a href=\'#\' aria-label=\'$langDelete\' class=\'removeLevel\'><span class=\'fa-solid fa-xmark\' style=\'color:red\'></span></a>'+
                    '</td>'+
                    '</tr>'
                );
            });

            $('#levels_table').on('click', '.removeLevel', function (e) {
                e.preventDefault();
                $(this).closest('tr').remove();
            });
        });
    </script>";

    if ($points_game_id > 0) { //edit
        $data = Database::get()->querySingle("SELECT * FROM points_game WHERE id = ?d AND course_id = ?d", $points_game_id, $course_id);
        $levels = Database::get()->queryArray("SELECT * FROM points_game_levels WHERE points_game=?d ORDER BY required_points ASC", $points_game_id);
        $title = $data->title;
        $description = $data->description;
        $startdate = date_format(date_create_from_format('Y-m-d H:i:s', $data->starts), 'd-m-Y H:i');
        $enddate = date_format(date_create_from_format('Y-m-d H:i:s', $data->expires), 'd-m-Y H:i');
        $points_game_hidden = "<input type='hidden' name='points_game_id' value='$points_game_id'>";
        $name = 'edit_points_game';
        $config = json_decode($data->config, true);
        $enable_leaderboard = !empty($config['enable_leaderboard']);
        $anonymize_leaderboard  = !empty($config['anonymize_leaderboard']);
        $enable_checked = $enable_leaderboard ? 'checked' : '';
        $display_anon = $enable_leaderboard ? '' : 'style="display:none;"';
        $anon_checked   = $anonymize_leaderboard ? 'checked' : '';

        $check_levels = Database::get()->querySingle("SELECT count(id) as cnt FROM user_points_game_points WHERE points_game = ?d AND current_level IS NOT NULL", $points_game_id);
        $levels_used = $check_levels->cnt > 0 ? true : false; 
    } else { //new
        $title = '';
        $description = '';
        $startdate = '';
        $enddate = '';
        $points_game_hidden = '';
        $name = 'newPointsGame';
        $enable_checked = '';
        $anon_checked   = '';
        $display_anon = 'style="display:none;"';
    }

    $tool_content .= "
    <div class='d-lg-flex gap-4 mt-4'>
        <div class='flex-grow-1'>
            <div class='form-wrapper form-edit rounded'>
                <form class='form-horizontal' role='form' method='post' action='$_SERVER[SCRIPT_NAME]?course=$course_code'>
                    <div class='form-group'>
                        <label for='title' class='col-sm-6 control-label-notes'>$langTitle</label>
                        <div class='col-sm-12'>
                            <input id='title' class='form-control' type='text' placeholder='$langTitle' name='title' value='".q($title)."' required>
                        </div>
                    </div>
                    <div class='form-group mt-4'>
                        <label for='description' class='col-sm-6 control-label-notes'>$langDescription</label>
                        <div class='col-sm-12'>
                            <textarea id='description' class='form-control' name='description' rows='6'>".q($description)."</textarea>
                        </div>
                    </div>

                    <div class='form-group mt-4'>
                        <label for='startdatepicker' class='col-sm-12 control-label-notes'>$langStartDate:</label>
                        <div class='col-sm-12'>
                        <div class='input-group'>
                            <span class='add-on2'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                            <input class='form-control mt-0' name='startdatepicker' id='startdatepicker' type='text' value='$startdate' required>
                        </div>
                        </div>
                        <label for='enddatepicker' class='col-sm-12 control-label-notes mt-4'>$langEndDate:</label>
                        <div class='col-sm-12'>
                        <div class='input-group'>
                            <span class='add-on2'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                            <input class='form-control mt-0' name='enddatepicker' id='enddatepicker' type='text' value='$enddate' required>
                        </div>
                        </div>
                    </div>
                    <div class='form-group mt-4'>                    
                        <div class='col-sm-12 mb-3'>

                            <div class='checkbox'>
                                <label class='label-container' for='enable_leaderboard'>
                                    <input type='checkbox' name='enable_leaderboard' id='enable_leaderboard' value='1' $enable_checked>
                                    <span class='checkmark'></span>
                                    $langLeaderboard
                                </label>
                            </div>

                        </div>
                        <div class='col-sm-12 mb-3' id='anonymize_area' $display_anon>

                            <div class='checkbox'>
                                <label class='label-container' for='anonymize_leaderboard'>
                                    <input type='checkbox' name='anonymize_leaderboard' id='anonymize_leaderboard' value='1' $anon_checked>
                                    <span class='checkmark'></span>
                                    $langLeaderboardAnonymization
                                </label>
                            </div>

                        </div>
                    </div>
                    $points_game_hidden";

                    //Game levels
                    if ($points_game_id > 0) {
                        $tool_content .= "
                            <div class='form-group mt-4'>
                                <div class='col-sm-12 control-label-notes'>$langPointsGameLevels:</div>
                                <div class='col-sm-12'>
                                    <div class='table-responsive mt-0'>
                                        <table class='table-default' id='levels_table'>
                                            <thead>
                                                <tr>
                                                    <th style='width:45%'>$langPointsGameLevelName</th>
                                                    <th style='width:30%'>$langPointsGameLevelRequiredPoints</th>
                                                    <th style='width:20%'>$langIcon</th>
                                                    <th class='text-center option-btn-cell' style='width:5%' aria-label='$langSettingSelect'>" . icon('fa-gears') . "</th>
                                                </tr>
                                            </thead>
                                            <tbody>";
                                            $attr = "required";
                                            if ($levels_used) {
                                                $attr = "disabled";
                                            }
                                            $level_i = 1;
                                            foreach ($levels as $level) {
                                                $sel_icon = (int)($level->icon ?? 0);
                                                $attr_hidden = str_replace("required", "", $attr);
                                                $icon_preview_src = ($sel_icon && isset($level_badge_filenames[$sel_icon])) ? $badge_base_url . $level_badge_filenames[$sel_icon] : '';
                                                $icon_preview_style = $icon_preview_src ? 'width:32px;height:32px;object-fit:contain;' : 'width:32px;height:32px;object-fit:contain;display:none;';
                                                $tool_content .= "<tr>
                                                    <td class='form-group'>
                                                        <input aria-label='$langPointsGameLevelName' type='text' name='level_item_name[]' class='form-control' value='".q($level->friendly_name)."' $attr>
                                                    </td>
                                                    <td class='form-group'>
                                                        <input aria-label='$langPointsGameLevelRequiredPoints' type='number' name='level_item_req_points[]' class='form-control' value='".$level->required_points."' min='0' $attr>
                                                    </td>
                                                    <td class='form-group'>
                                                        <div class='d-flex gap-2 align-items-baseline'>
                                                            <img class='level-icon-preview select-icon-btn' src='$icon_preview_src' style='$icon_preview_style cursor:pointer;' title='" . $langSelect . "'>
                                                            <input type='hidden' name='level_item_icon[]' class='level-icon-hidden' value='$sel_icon' $attr_hidden>
                                                            <button type='button' class='btn btn-default select-icon-btn' $attr style='" . ($sel_icon ? "display:none;" : "") . "'><i class='fa-solid fa-image'></i><span class='ms-1'>" . $langSelect . "</span></button>
                                                        </div>
                                                    </td>";
                                                    if ($level_i == 1 || $levels_used) {
                                                        $tool_content .= "<td class='text-center'>
                                                        </td>";
                                                    } else {
                                                        $tool_content .= "<td class='text-center'>
                                                            <a href='#' aria-label='$langDelete' class='removeLevel'><span class='fa-solid fa-xmark' style='color:red;'></span></a>
                                                        </td>";
                                                    }
                                                $tool_content .= "</tr>";
                                                $level_i ++;
                                            }
                        $tool_content .= "</tbody>
                                        </table>
                                    </div>
                                </div>";
                        if (!$levels_used) {
                            $tool_content .= "<div class='col-12 mt-5 d-flex justify-content-center'>
                                    <a class='btn submitAdminBtn' id='addLevel'>$langAdd</a>
                                </div>";
                        }
                        $tool_content .= "</div>";
                    } else {
                        $tool_content .= "
                            <div class='form-group mt-4'>
                                <div class='col-sm-12 control-label-notes'>$langPointsGameLevels:</div>
                                <div class='col-sm-12'>
                                    <div class='table-responsive mt-0'>
                                        <table class='table-default' id='levels_table'>
                                            <thead>
                                                <tr>
                                                    <th style='width:45%'>$langPointsGameLevelName</th>
                                                    <th style='width:30%'>$langPointsGameLevelRequiredPoints</th>
                                                    <th style='width:20%'>$langIcon</th>
                                                    <th class='text-center option-btn-cell' style='width:5%' aria-label='$langSettingSelect'>" . icon('fa-gears') . "</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class='form-group'>
                                                        <input aria-label='$langPointsGameLevelName' type='text' name='level_item_name[]' class='form-control' value='' required>
                                                    </td>
                                                    <td class='form-group'>
                                                        <input aria-label='$langPointsGameLevelRequiredPoints' type='number' name='level_item_req_points[]' class='form-control' value='' min='0' required>
                                                    </td>
                                                    <td class='form-group'>
                                                        <div class='d-flex gap-2 align-items-baseline'>
                                                            <img class='level-icon-preview select-icon-btn' src='' style='width:32px;height:32px;object-fit:contain;display:none;cursor:pointer;' title='" . $langSelect . "'>
                                                            <input type='hidden' name='level_item_icon[]' class='level-icon-hidden' value=''>
                                                            <button type='button' class='btn btn-default select-icon-btn'><i class='fa-solid fa-image'></i><span class='ms-1'>" . $langSelect . "</span></button>
                                                        </div>
                                                    </td>
                                                    <td class='text-center'>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class='col-12 mt-5 d-flex justify-content-center'>
                                    <a class='btn submitAdminBtn' id='addLevel'>$langAdd</a>
                                </div>
                            </div>";
                    }

                    $tool_content .= "<div class='form-group mt-5'>
                        <div class='col-12 d-flex justify-content-end align-items-center'>


                            ".form_buttons(array(
                                array(
                                        'class' => 'submitAdminBtn',
                                        'text' => $langSubmit,
                                        'name' => $name,
                                        'value'=> $langInsert
                                ),
                                array(
                                    'class' => 'cancelAdminBtn ms-1',
                                    'href' => "$_SERVER[SCRIPT_NAME]?course=$course_code"
                                    )
                                ))."



                        </div>
                    </div>
                </form>
            </div>
        </div>
        <div class='d-none d-lg-block'>
            <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
        </div>
    </div>";

    $modal_content = "";
    $cats = get_badge_categories();
    $icon_cats = get_badge_icon_categories();
    $badges = get_badge_icons();
    $filenames = get_badge_filenames();
    
    $modal_content .= "
    <div class='modal fade' id='iconSelectionModal' tabindex='-1' role='dialog' aria-hidden='true'>
        <div class='modal-dialog modal-lg' role='document'>
            <div class='modal-content'>
                <div class='modal-header'>
                    <h5 class='modal-title'>" . $langIcon . "</h5>
                    <button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='".$langClose."'></button>
                </div>
                <div class='modal-body'>
                    <div id='icon_grid_modal' class='border rounded p-2'>
                        <div class='row p-2'>
                            <div class='d-flex align-items-center flex-row border-bottom pb-3'>
                                <img id='modal_selected_badge_preview' src='' alt='".$langPreview."' style='max-height: 40px; display: none;'>
                                <span id='modal_selected_badge_name' class='ms-2 fw-bold text-primary'></span>
                            </div>
                        </div>
                        <div class='row mb-3'>
                            <div class='col-md-6 mb-2 mb-md-0'>
                                <input type='text' id='modalBadgeSearch' class='form-control' placeholder='" . $langSearch . "'>
                            </div>
                            <div class='col-md-6'>
                                <select id='modalBadgeCategoryFilter' class='form-select form-control'>
                                    <option value=''>".$langAllCategories."</option>";
                                    foreach ($cats as $cid => $cname) {
                                        $modal_content .= "<option value='$cid'>" . q($cname) . "</option>";
                                    }
                        $modal_content .= "  </select>
                            </div>
                        </div>
                        <div class='row m-0' style='height: 300px; overflow-y: auto;'>";
                        
                        foreach ($badges as $id => $badgeName) {
                            $imgPath = $urlServer . "courses/user_progress_data/badge_templates/" . $filenames[$id];
                            $cat_id = isset($icon_cats[$id]) ? $icon_cats[$id] : '';
                            $modal_content .= "
                            <div class='col-4 col-md-fifth text-center mb-3 badge-icon-container' data-category='$cat_id'>
                                <label class='d-block border p-2 rounded cursor-pointer badge-icon-label border-transparent' style='cursor: pointer; height: 100%; transition: all 0.2s;'>
                                    <input type='radio' name='modal_icon_selection' value='$id' class='d-none badge-icon-radio'>
                                    <img src='$imgPath' alt='".q($badgeName)."' style='max-width: 100%; height: auto; max-height: 60px;'>
                                    <div class='mt-2 small fw-bold badge-name'>".q($badgeName)."</div>
                                </label>
                            </div>";
                        }
                    $modal_content .= "</div>
                    </div>
                </div>
                <div class='modal-footer'>
                    <button type='button' class='btn btn-secondary' data-bs-dismiss='modal'>" . $langCancel . "</button>
                    <button type='button' class='btn submitAdminBtn' id='saveIconSelection'>" . $langSelect . "</button>
                </div>
            </div>
        </div>
    </div>
    <style>
        .border-transparent { border-color: transparent !important; }
        @media (min-width: 768px) {
            #iconSelectionModal .col-md-fifth { width: 20%; flex: 0 0 20%; max-width: 20%; }
        }
    </style>
    <script>
        let currentIconBtn = null;
        let currentIconHidden = null;
        let currentIconImg = null;
        let lastSelectedCategory = null;

        $(document).ready(function() {
            $(document).on('click', '.select-icon-btn', function(e) {
                e.preventDefault();
                currentIconBtn = $(this);
                let parentDiv = currentIconBtn.closest('.d-flex');
                currentIconHidden = parentDiv.find('.level-icon-hidden');
                currentIconImg = parentDiv.find('.level-icon-preview');
                
                let currentVal = currentIconHidden.val();
                
                // Reset modal selections
                $('#iconSelectionModal .badge-icon-radio').prop('checked', false);
                $('#iconSelectionModal .badge-icon-label').removeClass('border-primary').addClass('border-transparent');
                
                if (currentVal) {
                    let radio = $('#iconSelectionModal .badge-icon-radio[value=\"'+currentVal+'\"]');
                    if (radio.length) {
                        radio.prop('checked', true);
                        radio.closest('.badge-icon-label').removeClass('border-transparent').addClass('border-primary');
                    }
                }
                
                // Apply last selected category filter if available
                if (lastSelectedCategory !== null) {
                    $('#modalBadgeCategoryFilter').val(lastSelectedCategory);
                } else {
                    $('#modalBadgeCategoryFilter').val('');
                }
                
                updateModalSelectedPreview();
                filterModalIcons();
                
                $('#iconSelectionModal').modal('show');
            });

            function updateModalSelectedPreview() {
                let selectedLabel = $('#iconSelectionModal .badge-icon-radio:checked').closest('.badge-icon-label');
                if (selectedLabel.length) {
                    let imgSrc = selectedLabel.find('img').attr('src');
                    let badgeName = selectedLabel.find('.badge-name').text();
                    $('#modal_selected_badge_preview').attr('src', imgSrc).show();
                    $('#modal_selected_badge_name').text(badgeName);
                } else {
                    $('#modal_selected_badge_preview').hide();
                    $('#modal_selected_badge_name').text('');
                }
            }

            $('#iconSelectionModal').on('change', '.badge-icon-radio', function() {
                $('#iconSelectionModal .badge-icon-label').removeClass('border-primary').addClass('border-transparent');
                $(this).closest('.badge-icon-label').removeClass('border-transparent').addClass('border-primary');
                updateModalSelectedPreview();
            });

            $('#saveIconSelection').on('click', function() {
                let selectedRadio = $('#iconSelectionModal .badge-icon-radio:checked');
                if (selectedRadio.length && currentIconHidden) {
                    let val = selectedRadio.val();
                    let imgSrc = selectedRadio.siblings('img').attr('src');
                    let badgeName = selectedRadio.siblings('.badge-name').text();
                    
                    let cat = selectedRadio.closest('.badge-icon-container').data('category');
                    if (cat !== undefined && cat !== '') {
                        lastSelectedCategory = cat;
                    }
                    
                    currentIconHidden.val(val);
                    currentIconImg.attr('src', imgSrc).show();
                    currentIconBtn.closest('.d-flex').find('button').hide();
                    
                    let nameInput = currentIconBtn.closest('tr').find('input[name=\"level_item_name[]\"]');
                    if (nameInput.length && badgeName) {
                        nameInput.val(badgeName);
                    }
                }
                $('#iconSelectionModal').modal('hide');
            });

            function filterModalIcons() {
                let term = $('#modalBadgeSearch').val().toLowerCase();
                let cat = $('#modalBadgeCategoryFilter').val();
                $('#iconSelectionModal .badge-icon-container').each(function() {
                    let text = $(this).find('.badge-name').text().toLowerCase();
                    let itemCat = $(this).data('category');
                    let matchText = term === '' || text.indexOf(term) !== -1;
                    let matchCat = cat === '' || itemCat == cat;
                    if (matchText && matchCat) {
                        $(this).show();
                    } else {
                        $(this).hide();
                    }
                });
            }

            $('#modalBadgeSearch').on('keyup', filterModalIcons);
            $('#modalBadgeCategoryFilter').on('change', filterModalIcons);
        });
    </script>
    ";
    
    $tool_content .= $modal_content;
}


/**
 * @brief add / edit certificate / badge settings
 * @param type $element
 * @param type $element_id
 */
function certificate_settings($element, $element_id = 0) {

    global $tool_content, $head_content, $course_code,
           $langTemplate, $course_id, $language, $langMessage,
           $langTitle, $langSubmit, $langInsert, $langCertDeadlineHelp,
           $langDescription, $langpublisher, $langIcon, $langCertificateDeadline,
           $urlServer, $langImgFormsDes, $langSelect, $langSearch, $langClose,
           $langAllowBadgeExport, $langAllowBadgeExportHelp, $langLogo, $urlAppend, $langDelete, 
           $webDir, $langChooseTemplate, $langSelectedTemplate,
           $langSignature, $langSignatureDraw, $langSignatureUpload, $langSignatureClear,
           $langSignatureDrawHelp, $langSignatureUploadHelp, $langRequiredFields,
           $langCertFormBasic, $langCertFormBasicHelp, $langCertFormTemplateHelp, $langCertFormTemplateChoose,
           $langCertFormNoTemplate, $langCertFormLogos, $langCertFormLogosHelp, $langCertLogoMain,
           $langCertLogoExternal, $langCertLogoFooter, $langCertFormContent, $langCertFormContentHelp,
           $langCertFormOptionalDoc, $langCertFormIssuer, $langCertFormValidity, $langCertFormSetDeadline,
           $langCertMessagePrefix, $langCertMessagePrefixHelp,
           $langCertListTitleHelp, $langCertTemplateTitle, $langCertTemplateTitleHelp,
           $langCertType, $langCertTypeHelp, $langCertTypeCertificate, $langCertTypeAttestation,
           $langCertTypeCustom, $langCertTypeCustomHelp, $langCertTypeCertificateDesc, $langCertTypeAttestationDesc,
           $langCertCustomNote, $langCertFormText, $langCertFormTextHelp, $langCertFormSignatureHelp,
           $langCertFormOptionalDocHelp, $langCertIssuerHelp, $langCertFormIssuerSignature, $langPreview, $langAllCategories;

    load_js('bootstrap-datetimepicker');
    // load_js('select2');

    $head_content .= "
    <script src='{$urlAppend}js/signature/signature.js'></script>
    <script type='text/javascript'>
        $(function() {

            $('#enddatepicker').datetimepicker({
                format: 'dd-mm-yyyy hh:ii',
                pickerPosition: 'bottom-right',
                language: '".$language."',
                autoclose: true
            });

            $('#enablecertdeadline').change(function() {
                var enabled = $(this).prop('checked');
                $('#enddatepicker').prop('disabled', !enabled);
                $('#cert_deadline_row').toggleClass('d-none', !enabled);
            });

            // document type: ready-made designs only get the student name
            $('.cert-type-radio').on('change', function() {
                var isCustom = $(this).val() === '" . CERT_TYPE_CUSTOM . "';
                $('.cert-pdf-only').toggleClass('d-none', isCustom);
                $('#cert_custom_note').toggleClass('d-none', !isCustom);
                $('#message_prefix_intro').text($(this).data('intro'));
                if (!isCustom) {
                    // the signature pad sizes itself on resize; it had no size while hidden
                    window.dispatchEvent(new Event('resize'));
                }
            });

            // message characters counter
            $('#message_id').on('input', function() {
                $('#message_counter').text($(this).val().length);
            });

            // preview of the selected certificate logos
            $('.cert-logo-input').on('change', function() {
                var previewId = $(this).data('preview');
                var file = this.files && this.files[0];
                var img = $('#' + previewId + '_preview');
                if (file && /^image\//.test(file.type)) {
                    img.attr('src', URL.createObjectURL(file)).removeClass('d-none');
                    $('#' + previewId + '_placeholder').addClass('d-none');
                } else {
                    img.removeAttr('src').addClass('d-none');
                    $('#' + previewId + '_placeholder').removeClass('d-none');
                }
            });

            // if ($('#selectWithIcon').length > 0) {

            //     let urlServer = $('#urlServer').val();
            //     let select2Data;
            //     let certImage = {};

            //     if ($('#certificate_hidden').length > 0) {
            //         let data = JSON.parse($('#certificate_hidden').val());
                    
            //         let requests = Object.keys(data).map(key => {
            //             return $.ajax({
            //                         url: 'ajax_certificate.php',
            //                         type: 'POST',
            //                         dataType: 'json',
            //                         data: {
            //                             certificate_id: key
            //                         }
            //                     }).then(response => {
            //                         if (response.success) {
            //                             certImage[key] = response.result;
            //                         }
            //                     });
            //         });

            //         Promise.all(requests).then(() => {
            //             select2Data = Object.keys(data).map(key => ({
            //                 id: key,
            //                 text: data[key],
            //                 image: certImage[key]
            //             }));
            //             $('#selectWithIcon').select2({
            //                 data: select2Data,
            //                 templateResult: formatOption,
            //             });
            //             let imgPath = certImage[$('#selectWithIcon').val()];
            //             $('#selected_icon').attr('src', imgPath);
            //         });
            //     }

            //     if ($('#badge_hidden').length > 0) {
            //         let data = JSON.parse($('#badge_hidden').val());
            //         let filenames = JSON.parse($('#badge_filenames_hidden').val());
            //         select2Data = Object.keys(data).map(key => ({
            //             id: key,
            //             text: data[key],
            //             image: urlServer + 'courses/user_progress_data/badge_templates/' + filenames[key],
            //             width: 48
            //         }));
            //         $('#selectWithIcon').select2({
            //             data: select2Data,
            //             templateResult: formatOption,
            //         });
            //         let imgPath = urlServer + 'courses/user_progress_data/badge_templates/' + filenames[$('#selectWithIcon').val()];
            //         $('#selected_icon').attr('src', imgPath);
            //         $('#selected_icon').attr('width', 48);
            //     }

            //     function formatOption(option) {
            //         let dareturn = '<span><img ' + (option.width ? 'width=' + option.width : '') + ' src=' + option.image + ' /> ' + option.text + '</span>';
            //         return $(dareturn);
            //     }

            //     $('#selectWithIcon').on('change', function (e) {
            //         let dataType = $(this).data('type');
            //         if (dataType == 'certificate') {
            //             let imgPath = certImage[$('#selectWithIcon').val()];
            //             $('#selected_icon').attr('src', imgPath);
            //         } else if (dataType === 'badge') {
            //             let filenames = JSON.parse($('#badge_filenames_hidden').val());
            //             let imgPath = urlServer + 'courses/user_progress_data/badge_templates/' + filenames[$('#selectWithIcon').val()];
            //             $('#selected_icon').attr('src', imgPath);
            //         }
            //     });

            // }

            $('.chooseCertificate').on('click', function () {
                const modalCerts = document.getElementById('openCertificateTemplate');
                const modalC = bootstrap.Modal.getOrCreateInstance(modalCerts);
                var certID = $(this).attr('id');

                document.querySelectorAll('.cardCert').forEach(div => {
                    div.classList.remove('cart_certificate_selected');
                });
                $('#card_certificate_'+certID).addClass('cart_certificate_selected');

                $('#selected_certificate_template').val(certID);
                
                $.ajax({
                    url: 'ajax_certificate.php',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        certificate_id: certID
                    }
                }).then(response => {
                    if (response.success) {
                        $('#selected_certificate_img').attr('src', response.result).removeClass('d-none');
                        $('#selected_certificate_empty').addClass('d-none');
                        modalC.hide();
                    }
                });
            });

        });
    </script>";

    $is_certificate = ($element == 'certificate');
    $current_signature_html = '';
    $selected_cert_img_src = '';
    // certificate logos: [input name, input id, label, current filename, delete url parameter]
    $cert_logos = [
        ['cert_logo', 'filename_id', $langCertLogoMain, '', 'del_cert_logo'],
        ['cert_external_logo', 'filename_external_id', $langCertLogoExternal, '', 'del_cert_external_logo'],
        ['cert_logo_footer', 'filename_footer_id', $langCertLogoFooter, '', 'del_cert_logo_footer'],
    ];
    if ($element_id > 0) {      // edit
        $field = $is_certificate ? 'template' : 'icon';
        $allow_export_field = ($element == 'badge') ? ', allow_export' : '';
        $optional_text_field = ($element == 'certificate') ? 'optional_text, template_title, cert_type,' : '';
        $data = Database::get()->querySingle("SELECT issuer, $field, title, description, $optional_text_field message, active, bundle, expires $allow_export_field
                                FROM $element WHERE id = ?d AND course_id = ?d", $element_id, $course_id);

        if ($is_certificate) {
            $certSignature = Database::get()->querySingle("SELECT `signature` FROM $element WHERE id = ?d AND course_id = ?d", $element_id, $course_id)->signature ?? null;
            if (!empty($certSignature)) {
                // the stored file is encrypted: decrypt it and embed it inline (no URL to the file)
                $signature_png = read_cert_signature($course_code, $certSignature);
                $signature_img_html = ($signature_png !== false)
                    ? "<img class='cert-current-signature' src='data:image/png;base64," . base64_encode($signature_png) . "' alt='" . q($langSignature) . "'>"
                    : '';
                $current_signature_html = "
                    <div class='cert-current-item mb-3'>
                        $signature_img_html
                        <a class='btn deleteAdminBtn' href='{$urlAppend}modules/progress/index.php?course={$course_code}&cert_id={$element_id}&del_cert_signature=1&token=$_SESSION[csrf_token]'>$langDelete</a>
                    </div>";
            }
            $cert_logos[0][3] = Database::get()->querySingle("SELECT `logo` FROM $element WHERE id = ?d", $element_id)->logo;
            $cert_logos[1][3] = Database::get()->querySingle("SELECT `logo_ex` FROM $element WHERE id = ?d", $element_id)->logo_ex;
            $cert_logos[2][3] = Database::get()->querySingle("SELECT `logo_footer` FROM $element WHERE id = ?d", $element_id)->logo_footer;

            $q = Database::get()->querySingle("SELECT ct.filename,c.template FROM certificate_template ct
                                               JOIN certificate c ON ct.id = c.template
                                               AND c.id = ?d
                                               AND c.course_id = ?d", $element_id, $course_id);

            if ($q) {
                $selected_template_id = $q->template;
                if (str_contains($q->filename, '/')) { // new way
                    $certpathtmp = getFilenames(true, $q->template, 'thumbnail');
                    $selected_cert_img_src = parse_url($certpathtmp, PHP_URL_PATH);
                } else { // old way
                    $selected_cert_img_src = $urlAppend . "courses/user_progress_data/cert_templates/" . str_replace('.html', '_thumbnail.png', $q->filename);
                }
            }
        }

        $issuer = $data->issuer ?? '';
        $template = $data->$field ?? '';
        $title = $data->title ?? '';
        $description = $data->description ?? '';
        $message = $data->message ?? '';
        $optional_text = $data->optional_text ?? '';
        $template_title = $data->template_title ?? '';
        $cert_type = normalize_cert_type($data->cert_type ?? CERT_TYPE_CERTIFICATE);
        $cert_id = $is_certificate ? "<input type='hidden' name='certificate_id' value='$element_id'>" : "<input type='hidden' name='badge_id' value='$element_id'>";
        $name = 'edit_element';
        if ($data->expires != null) {
            $certdeadline = date_format(date_create_from_format('Y-m-d H:i:s', $data->expires), 'd-m-Y H:i');
            $check_certdeadline = " checked";
        } else {
            $certdeadline = '';
            $check_certdeadline = '';
        }
        // Set allow_export checkbox state (only for badges, not certificates)
        if ($element == 'badge') {
            $check_allow_export = ($data->allow_export == 1) ? " checked" : "";
        } else {
            $check_allow_export = "";
        }
    } else {        // add
        //$issuer = q(get_config('institution'));
        $issuer = '';
        $template = '';
        $title = '';
        $description = '';
        $message = $optional_text = '';
        $template_title = '';
        $cert_type = CERT_TYPE_CERTIFICATE;
        $cert_id = '';
        $name = $is_certificate ? 'newCertificate' : 'newBadge';
        $certdeadline = '';
        $check_certdeadline = '';
        // Default: allow export for new badges
        $check_allow_export = ($element == 'badge') ? " checked" : "";
    }
    if (!isset($selected_template_id)) {
        $selected_template_id = 0;
    }
    $deadline_hidden = $check_certdeadline ? '' : ' d-none';
    $deadline_disabled = $check_certdeadline ? '' : ' disabled';

    // helper: section header (icon, title, help text)
    $section_header = function ($icon, $heading, $help = '') {
        $help_html = $help ? "<p class='help-block mb-0'>$help</p>" : '';
        return "
            <div class='cert-form-section-header'>
                <span class='cert-form-section-icon' aria-hidden='true'><i class='fa-solid $icon'></i></span>
                <div>
                    <h3 class='text-heading-h4 mb-0 pt-1'>$heading</h3>
                    $help_html
                </div>
            </div>";
    };

    $tool_content .= "<div class='d-lg-flex gap-4 mt-4'>
    <div class='flex-grow-1'><div class='form-wrapper form-edit rounded cert-form'>
            <form class='form-horizontal' role='form' method='post' action='$_SERVER[SCRIPT_NAME]?course=$course_code' onsubmit=\"return checkrequired(this, 'antitle');\" enctype='multipart/form-data'>
                <p class='help-block mb-3'>$langRequiredFields</p>";

    if ($is_certificate) {
        // document type: how the certificate is made (sets the intro phrase, or a ready-made design)
        $cert_type_options = [
            CERT_TYPE_CERTIFICATE => ['fa-award', $langCertTypeCertificate, $langCertTypeCertificateDesc],
            CERT_TYPE_ATTESTATION => ['fa-file-signature', $langCertTypeAttestation, $langCertTypeAttestationDesc],
            CERT_TYPE_CUSTOM => ['fa-image', $langCertTypeCustom, $langCertTypeCustomHelp],
        ];
        $tool_content .= "
                <section class='cert-form-section'>
                    " . $section_header('fa-shapes', $langCertType, $langCertTypeHelp) . "
                    <div class='row row-cols-1 row-cols-md-3 g-3' role='radiogroup' aria-label='" . q($langCertType) . "'>";
        foreach ($cert_type_options as $type_value => [$type_icon, $type_label, $type_desc]) {
            $type_checked = ($cert_type == $type_value) ? ' checked' : '';
            $type_intro = ($type_value == CERT_TYPE_CUSTOM) ? '' : get_cert_intro($type_value);
            $tool_content .= "
                        <div class='col'>
                            <label class='cert-type-card'>
                                <input type='radio' name='cert_type' value='$type_value' class='cert-type-radio visually-hidden' data-intro='" . q($type_intro) . "'$type_checked>
                                <span class='cert-type-card-icon' aria-hidden='true'><i class='fa-solid $type_icon'></i></span>
                                <span class='cert-type-card-title'>" . q($type_label) . "</span>
                                <span class='cert-type-card-desc'>" . q($type_desc) . "</span>
                            </label>
                        </div>";
        }
        $tool_content .= "
                    </div>
                </section>";
    }

    $tool_content .= "
                <section class='cert-form-section'>
                    " . $section_header('fa-circle-info', $langCertFormBasic, $langCertFormBasicHelp) . "
                    <div class='form-group'>
                        <label for='title' class='col-sm-12 control-label-notes'>$langTitle <span class='Accent-200-cl'>(*)</span></label>
                        <div class='col-sm-12'>
                            <input id='title' class='form-control' type='text' placeholder='$langTitle' name='title' value='" . q($title) . "' required" . ($is_certificate ? " aria-describedby='title_help'" : "") . ">
                            " . ($is_certificate ? "<span class='help-block' id='title_help'>$langCertListTitleHelp</span>" : "") . "
                        </div>
                    </div>
                    <div class='form-group mt-4'>
                        <label for='description' class='col-sm-12 control-label-notes'>$langDescription</label>
                        <div class='col-sm-12'>
                            <textarea id='description' class='form-control' name='description' rows='3'>" . q($description) . "</textarea>
                            <span class='help-block' id='title_help'>$langCertListTitleHelp</span>
                        </div>
                    </div>
                </section>

                <section class='cert-form-section'>";
                    if ($is_certificate) {
                        $tool_content .= $section_header('fa-palette', $langTemplate, $langCertFormTemplateHelp);
                    } else {
                        $tool_content .= $section_header('fa-award', $langIcon);
                    }
                    $tool_content .= "
                    <div class='form-group'>
                        <div class='col-sm-12'>";
                            if ($element == 'badge') {
                                $tool_content .= "<style>
                                    .border-transparent { border-color: transparent !important; }
                                    @media (min-width: 768px) {
                                        .col-md-fifth { width: 20%; flex: 0 0 20%; max-width: 20%; }
                                    }
                                </style>";
                                $tool_content .= "<div id='icon_grid' class='border rounded p-2'>";

                                $cats = get_badge_categories();
                                $icon_cats = get_badge_icon_categories();

                                $tool_content .= "
                                <div class='row p-2'>
                                    <div class='d-flex align-items-center flex-row border-bottom pb-3'>
                                        <img id='selected_badge_preview' src='' alt='".$langPreview."' style='max-height: 40px; display: none;'>
                                        <span id='selected_badge_name' class='ms-2 fw-bold text-primary'></span>
                                    </div>
                                </div>
                                <div class='row mb-3'>
                                    <div class='col-md-6 mb-2 mb-md-0'>
                                        <input type='text' id='badgeSearch' class='form-control' placeholder='" . $langSearch . "'>
                                    </div>
                                    <div class='col-md-6'>
                                        <select id='badgeCategoryFilter' class='form-select form-control'>
                                            <option value=''>".$langAllCategories."</option>";
                                            foreach ($cats as $cid => $cname) {
                                                $tool_content .= "<option value='$cid'>" . q($cname) . "</option>";
                                            }
                                $tool_content .= "  </select>
                                    </div>
                                </div>
                                <div class='row m-0' style='height: 300px; overflow-y: auto;'>";

                                $badges = get_badge_icons();
                                $filenames = get_badge_filenames();
                                $first = true;
                                foreach ($badges as $id => $badgeName) {
                                    $imgPath = $urlServer . "courses/user_progress_data/badge_templates/" . $filenames[$id];
                                    $checked = ($template == $id || ($template == '' && $first)) ? "checked" : "";
                                    $first = false;
                                    $activeClass = $checked ? "border-primary" : "border-transparent";
                                    $cat_id = isset($icon_cats[$id]) ? $icon_cats[$id] : '';
                                    $tool_content .= "
                                    <div class='col-4 col-md-fifth text-center mb-3 badge-icon-container' data-category='$cat_id'>
                                        <label class='d-block border p-2 rounded cursor-pointer badge-icon-label $activeClass' style='cursor: pointer; height: 100%; transition: all 0.2s;'>
                                            <input type='radio' name='template' value='$id' class='d-none badge-icon-radio' $checked>
                                            <img src='$imgPath' alt='".q($badgeName)."' style='max-width: 100%; height: auto; max-height: 60px;'>
                                            <div class='mt-2 small fw-bold badge-name'>".q($badgeName)."</div>
                                        </label>
                                    </div>";
                                }
                                $tool_content .= "</div>"; // close inner scrollable div
                                $tool_content .= "</div>"; // close #icon_grid
                                $tool_content .= "<script>
                                    $(document).ready(function() {
                                        function updateSelectedPreview() {
                                            let selectedLabel = $('.badge-icon-radio:checked').closest('.badge-icon-label');
                                            if (selectedLabel.length) {
                                                let imgSrc = selectedLabel.find('img').attr('src');
                                                let badgeName = selectedLabel.find('.badge-name').text();
                                                $('#selected_badge_preview').attr('src', imgSrc).show();
                                                $('#selected_badge_name').text(badgeName);
                                            }
                                        }

                                        $('.badge-icon-radio').on('change', function() {
                                            $('.badge-icon-label').removeClass('border-primary').addClass('border-transparent');
                                            $(this).closest('.badge-icon-label').removeClass('border-transparent').addClass('border-primary');
                                            updateSelectedPreview();
                                        });

                                        updateSelectedPreview();

                                        function filterIcons() {
                                            let term = $('#badgeSearch').val().toLowerCase();
                                            let cat = $('#badgeCategoryFilter').val();
                                            $('.badge-icon-container').each(function() {
                                                let name = $(this).find('.badge-name').text().toLowerCase();
                                                let iconCat = $(this).data('category').toString();
                                                let matchName = name.includes(term);
                                                let matchCat = (cat === '' || cat === iconCat);

                                                if (matchName && matchCat) {
                                                    $(this).removeClass('d-none');
                                                } else {
                                                    $(this).addClass('d-none');
                                                }
                                            });
                                        }

                                        $('#badgeSearch').on('keyup', filterIcons);
                                        $('#badgeCategoryFilter').on('change', filterIcons);
                                    });
                                </script>";
                            } else {
                                $cert_body = '';
                                $cert_body .= "<div class='row row-cols-lg-3 row-cols-md-2 row-cols-1 g-3'>";
                                foreach(get_certificate_templates() as $certId => $cert_name) {
                                    $q = Database::get()->querySingle("SELECT `filename` FROM certificate_template WHERE id = ?d", $certId);
                                    if ($q) {
                                        $borderSelectedCert = ($selected_template_id == $certId) ? 'cart_certificate_selected' : '';
                                        $cert_body .= "<div class='col'><div class='card cardCert $borderSelectedCert h-100' id='card_certificate_{$certId}'>";
                                        if (str_contains($q->filename, '/')) { // new way
                                            $cert_path_tmp = getFilenames(true, $certId, 'thumbnail');
                                            $cert_path = parse_url($cert_path_tmp, PHP_URL_PATH);
                                        } else { // old way
                                            $cert_path = $urlAppend . "courses/user_progress_data/cert_templates/" . str_replace('.html', '_thumbnail.png', $q->filename);
                                        }
                                        $cert_body .= "<img src='{$cert_path}' class='card-img-top cert-template-thumb' alt='" . q($cert_name) . "'>";
                                        $cert_body .= "<div class='card-body d-flex flex-column gap-2'>
                                                           <p class='TextBold mb-0'>" . q($cert_name) . "</p>
                                                           <button type='button' class='btn submitAdminBtnDefault chooseCertificate mt-auto' id='{$certId}'>$langSelect</button>
                                                       </div>";
                                        $cert_body .= "</div></div>";
                                    }
                                }
                                $cert_body .= "</div>";

                                $has_template = !empty($selected_cert_img_src);
                                $tool_content .= "<input id='selected_certificate_template' type='hidden' name='template' value='{$selected_template_id}'>";
                                $tool_content .= "
                                    <div class='row g-3 align-items-center'>
                                        <div class='col-md-5'>
                                            <div class='cert-template-preview'>
                                                <img id='selected_certificate_img' src='" . q($selected_cert_img_src) . "' alt='$langSelectedTemplate' class='" . ($has_template ? '' : 'd-none') . "'>
                                                <div id='selected_certificate_empty' class='cert-template-empty" . ($has_template ? ' d-none' : '') . "'>
                                                    <i class='fa-regular fa-image fa-2x mb-2' aria-hidden='true'></i>
                                                    <span>$langCertFormNoTemplate</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class='col-md-7'>
                                            <p class='control-label-notes mb-2'>$langSelectedTemplate</p>
                                            <p class='help-block'>$langCertFormTemplateChoose</p>
                                            <a class='btn submitAdminBtn d-inline-flex gap-2' href='#openCertificateTemplate' data-bs-toggle='modal'>
                                                <i class='fa-solid fa-table-cells-large' aria-hidden='true'></i> $langChooseTemplate
                                            </a>
                                        </div>
                                    </div>
                                ";
                                $tool_content .= "
                                    <div class='modal fade' id='openCertificateTemplate' data-bs-backdrop='static' data-bs-keyboard='false' tabindex='-1' aria-labelledby='openCertificateTemplateLabel' aria-hidden='true'>
                                        <div class='modal-dialog modal-xl modal-dialog-scrollable'>
                                            <div class='modal-content'>
                                                <div class='modal-header'>
                                                    <h5 class='modal-title' id='openCertificateTemplateLabel'>$langChooseTemplate</h5>
                                                    <button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='".$langClose."'></button>
                                                </div>
                                                <div class='modal-body'>
                                                    $cert_body
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                ";

                            }
                            $tool_content .= "<input id='urlServer' type='hidden' value='".$urlServer."'>";

                        $tool_content .= "</div>
                    </div>
                </section>";

                $issuer_group = "
                    <div class='form-group'>
                        <label for='issuer_id' class='col-sm-12 control-label-notes'>$langpublisher</label>
                        <div class='col-sm-12'>
                            <input id='issuer_id' class='form-control' type='text' name='issuer' value='" . q($issuer) . "'" . ($is_certificate ? " aria-describedby='issuer_help'" : "") . ">
                            " . ($is_certificate ? "<span class='help-block' id='issuer_help'>$langCertIssuerHelp</span>" : "") . "
                        </div>
                    </div>";

                // message: for certificates it follows the intro phrase of the selected type
                $message_group = "
                    <div class='form-group" . ($is_certificate ? " mt-4" : "") . "'>
                        <label for='message_id' class='col-sm-12 control-label-notes'>$langMessage</label>
                        <div class='col-sm-12'>";
                if ($is_certificate) {
                    $current_intro = ($cert_type == CERT_TYPE_CUSTOM) ? '' : get_cert_intro($cert_type);
                    $message_group .= "
                            <div class='form-text mt-0 mb-2' id='message_prefix_help'>
                                <div class='fst-italic'><span id='message_prefix_intro'>" . q($current_intro) . "</span> $langCertMessagePrefix</div>
                                <div>$langCertMessagePrefixHelp</div>
                            </div>";
                }
                $message_group .= "
                            <textarea" . ($is_certificate ? " aria-describedby='message_prefix_help'" : "") . " id='message_id' class='form-control' name='message' rows='3' maxlength='1200'>" . q($message) . "</textarea>
                            <div class='help-block text-end'><span id='message_counter'>" . mb_strlen($message) . "</span>/1200</div>
                        </div>
                    </div>";

                if ($is_certificate) {
                    // fields printed on the certificate itself: not used by ready-made designs,
                    // which only get the student name (values are kept, just hidden)
                    $is_custom = ($cert_type == CERT_TYPE_CUSTOM);
                    $tool_content .= "
                <div id='cert_custom_note' class='alert alert-info d-flex gap-3 align-items-start" . ($is_custom ? '' : ' d-none') . "' role='status'>
                    <i class='fa-solid fa-circle-info fa-lg mt-1' aria-hidden='true'></i>
                    <span>$langCertCustomNote</span>
                </div>
                <div id='cert_pdf_fields' class='cert-pdf-only" . ($is_custom ? " d-none" : '') . "'>
                <section class='cert-form-section'>
                    " . $section_header('fa-file-lines', $langCertFormText, $langCertFormTextHelp) . "
                    <div class='form-group'>
                        <label for='template_title' class='col-sm-12 control-label-notes'>$langCertTemplateTitle</label>
                        <div class='col-sm-12'>
                            <input id='template_title' class='form-control' type='text' name='template_title' maxlength='255' value='" . q($template_title) . "' aria-describedby='template_title_help'>
                            <span class='help-block' id='template_title_help'>$langCertTemplateTitleHelp</span>
                        </div>
                    </div>
                    $message_group
                </section>

                <section class='cert-form-section'>
                    " . $section_header('fa-images', $langCertFormLogos, $langCertFormLogosHelp) . "
                    <div class='row row-cols-1 row-cols-md-3 g-3'>";
                    foreach ($cert_logos as [$logo_input, $logo_id, $logo_label, $logo_file, $logo_del_param]) {
                        $tool_content .= "
                        <div class='col'>
                            <div class='cert-logo-tile'>
                                <label for='$logo_id' class='control-label-notes mb-0'>$logo_label</label>";
                        if (!empty($logo_file)) {
                            $tool_content .= "
                                <div class='cert-logo-preview'>
                                    <img src='{$urlAppend}courses/{$course_code}/cert_logo/" . q($logo_file) . "' alt='" . q($logo_label) . "'>
                                </div>
                                <a class='btn deleteAdminBtn' href='{$urlAppend}modules/progress/index.php?course={$course_code}&cert_id={$element_id}&{$logo_del_param}=" . urlencode($logo_file) . "&token=$_SESSION[csrf_token]'>$langDelete</a>";
                        } else {
                            $tool_content .= "
                                <div class='cert-logo-preview'>
                                    <img id='{$logo_id}_preview' class='d-none' alt='" . q($logo_label) . "'>
                                    <i id='{$logo_id}_placeholder' class='fa-regular fa-image fa-2x' aria-hidden='true'></i>
                                </div>
                                <input id='$logo_id' class='form-control cert-logo-input' type='file' name='$logo_input' accept='image/*' data-preview='{$logo_id}'>";
                        }
                        $tool_content .= "
                            </div>
                        </div>";
                    }
                    $tool_content .= "
                    </div>
                </section>
                </div>

                <section id='cert_issuer_section' class='cert-form-section cert-pdf-only" . ($is_custom ? " d-none" : '') . "'>
                    " . $section_header('fa-signature', $langCertFormIssuerSignature) . "
                    $issuer_group
                    <div id='cert_signature_group' class='form-group mt-4'>
                        <p class='col-sm-12 control-label-notes mb-0'>$langSignature</p>
                        <span class='help-block d-block mb-2'>$langCertFormSignatureHelp</span>
                        $current_signature_html
                        <ul class='nav nav-tabs' role='tablist'>
                            <li class='nav-item' role='presentation'>
                                <button class='nav-link active' id='sigDrawTab' data-bs-toggle='tab' data-bs-target='#sigDrawPane' type='button' role='tab' aria-controls='sigDrawPane' aria-selected='true'>$langSignatureDraw</button>
                            </li>
                            <li class='nav-item' role='presentation'>
                                <button class='nav-link' id='sigUploadTab' data-bs-toggle='tab' data-bs-target='#sigUploadPane' type='button' role='tab' aria-controls='sigUploadPane' aria-selected='false'>$langSignatureUpload</button>
                            </li>
                        </ul>
                        <div class='tab-content pt-3'>
                            <div class='tab-pane fade show active' id='sigDrawPane' role='tabpanel' aria-labelledby='sigDrawTab'>
                                <canvas class='cert-signature-canvas' id='signatureCanva'></canvas>
                                <input type='hidden' name='signature' id='signatureData'>
                                <div class='d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2'>
                                    <span class='help-block'>$langSignatureDrawHelp</span>
                                    <button type='button' id='clearSignature' class='btn cancelAdminBtn'><i class='fa-solid fa-eraser me-1' aria-hidden='true'></i>$langSignatureClear</button>
                                </div>
                            </div>
                            <div class='tab-pane fade' id='sigUploadPane' role='tabpanel' aria-labelledby='sigUploadTab'>
                                <input type='file' class='form-control' id='signatureFile' name='signature_file' accept='image/png,image/jpeg'>
                                <img id='signatureFilePreview' alt='' class='d-none mt-2 cert-current-signature'>
                                <span class='help-block d-block mt-2'>$langSignatureUploadHelp</span>
                            </div>
                        </div>
                    </div>
                </section>

                <section class='cert-form-section'>
                    " . $section_header('fa-paperclip', $langCertFormOptionalDoc, $langCertFormOptionalDocHelp) . "
                    <div class='form-group'>
                        <label for='optional_text' class='visually-hidden'>$langCertFormOptionalDoc</label>
                        <div class='col-sm-12'>
                            " . rich_text_editor('optional_text', 4, 20, $optional_text, options: array('id' => 'optional_text')) . "
                        </div>
                    </div>
                </section>";
                } else {
                    $tool_content .= "
                <section class='cert-form-section'>
                    " . $section_header('fa-file-lines', $langCertFormContent, $langCertFormContentHelp) . "
                    $message_group
                </section>

                <section class='cert-form-section'>
                    " . $section_header('fa-signature', $langCertFormIssuer) . "
                    $issuer_group
                </section>";
                }

                $tool_content .= "
                <section class='cert-form-section'>
                    " . $section_header('fa-calendar-days', $langCertFormValidity) . "
                    <div class='form-group'>
                        <div class='col-sm-12'>
                            <div class='checkbox'>
                                <label class='label-container'>
                                    <input type='checkbox' id='enablecertdeadline' name='enablecertdeadline' value='1' $check_certdeadline>
                                    <span class='checkmark'></span>
                                    $langCertFormSetDeadline
                                </label>
                            </div>
                            <span class='help-block'>$langCertDeadlineHelp</span>
                        </div>
                    </div>
                    <div id='cert_deadline_row' class='form-group mt-3$deadline_hidden'>
                        <label for='enddatepicker' class='col-sm-12 control-label-notes'>$langCertificateDeadline</label>
                        <div class='col-sm-12 col-md-6'>
                            <div class='input-group'>
                                <span class='add-on2'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                                <input class='form-control mt-0' name='enddatepicker' id='enddatepicker' type='text' value='$certdeadline' autocomplete='off'$deadline_disabled>
                            </div>
                        </div>
                    </div>";

                // Add allow_export toggle only for badges (not certificates)
                if ($element == 'badge') {
                    $tool_content .= "
                    <div class='form-group mt-4'>
                        <div class='col-sm-12'>
                            <div class='checkbox'>
                                <label class='label-container'>
                                    <input type='checkbox' id='allow_badge_export' name='allow_badge_export' value='1' $check_allow_export>
                                    <span class='checkmark'></span>
                                    $langAllowBadgeExport
                                </label>
                            </div>
                            <span class='help-block'>&nbsp;&nbsp;&nbsp;<i class='fa fa-share fa-rotate-270'></i>$langAllowBadgeExportHelp</span>
                        </div>
                    </div>";
                }

                $tool_content .= "
                </section>
                $cert_id";
                $tool_content .= "<div class='form-group mt-4'>
                    <div class='col-12 d-flex justify-content-end align-items-center'>
                           ".form_buttons(array(
                            array(
                                    'class' => 'submitAdminBtn',
                                    'text' => $langSubmit,
                                    'name' => $name,
                                    'value'=> $langInsert
                            ),
                            array(
                                'class' => 'cancelAdminBtn ms-1',
                                'href' => "$_SERVER[SCRIPT_NAME]?course=$course_code"
                                )
                            ))."
                    </div>
                </div>
            </form>
        </div></div><div class='d-none d-lg-block'>
        <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
    </div>
    </div>";
}


/**
 * @brief student view certificates / badges / course completion
 */
function student_view_progress() {

    global $uid, $course_id, $urlServer, $tool_content, $langNoCertBadge,
            $langBadges, $course_code, $langCertificates, $langPrintVers,
           $langCourseCompletion, $head_content, $langPointsGames, $langPoints;

    require_once 'Game.php';
    require_once 'PointsGame.php';

    // check for completeness in order to refresh user data
    Game::checkCompleteness($uid, $course_id);
    $found = false;

    $course_completion_id = is_course_completion_active(); // is course completion active?
    if (isset($course_completion_id) and $course_completion_id > 0) {
        $found = true;

        $percentage = get_cert_percentage_completion('badge', $course_completion_id) . "%";
    	$percentage_num = intval($percentage);

        $tool_content .= "
                <div class='col-12'>
                    <div class='card px-lg-4 py-lg-3'>
                        <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                            <h2 class='text-heading-h3'>$langCourseCompletion</h2>
                        </div>
                        <div class='card-body'>
                            <div class='res-table-wrapper'>
                                <div class='row p-2 res-table-row border-0'>
                                    <div class='col-md-4 col-12 d-flex justify-content-center align-items-center'>
                                        <i class='fa fa-trophy fa-4x' aria-hidden='true'></i>
                                    </div>
                                    <div class='col-md-4 col-12 d-flex justify-content-center align-items-center mt-md-0 mt-3'>
                                        <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&badge_id=$course_completion_id&u=$uid'>$langCourseCompletion</a>
                                    </div>
                                    <div class='col-md-4 col-12  mt-md-0 mt-3'>

                                        <div class='progress progress-line'>
                                            <div class='progress-line-bar' role='progressbar' style='width: $percentage_num%;' aria-valuenow='$percentage_num' aria-valuemin='0' aria-valuemax='100'>$percentage</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>";
    }


    $iter = array('certificate', 'badge');
    foreach ($iter as $key) {
        ${'game_'.$key} = array();
    }
    // populate with data
    foreach ($iter as $key) {
        $gameQ = "SELECT a.*, b.title,"
                . " b.description, b.issuer, b.active, b.created, b.id"
                . " FROM user_{$key} a "
                . " JOIN {$key} b ON (a.{$key} = b.id) "
                . " WHERE a.user = ?d "
                . "AND b.course_id = ?d "
                . "AND b.active = 1 "
                . "AND b.bundle != -1 "
                . "AND (b.expires IS NULL OR b.expires > NOW())";
        $sql = Database::get()->queryArray($gameQ, $uid, $course_id);
        foreach ($sql as $game) {
                ${'game_'.$key}[] = $game;
            }
        }
        // display badges
        if (count($game_badge) > 0) {
            $found = true;

            $tool_content .= "
                    <div class='col-12 mt-4'>
                        <div class='card px-lg-4 py-lg-3'>
                            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                                <h2 class='text-heading-h3'>$langBadges</h2>
                            </div>
                            <div class='card-body'>";

            foreach ($game_badge as $key => $badge) {
                // badge icon
                $badge_filename = Database::get()->querySingle("SELECT filename FROM badge_icon WHERE id =
                                                         (SELECT icon FROM badge WHERE id = ?d)", $badge->id)->filename;

                $faded = ($badge->completed != 1) ? "faded" : '';
                if ($badge->total_criteria) {
                    $badge_percentage_num = round($badge->completed_criteria / $badge->total_criteria * 100, 0);
                } else {
                    $badge_percentage_num = 0;
                }
                $badge_percentage = $badge_percentage_num . '%';

                $tool_content .= "<div class='res-table-wrapper'>
                                    <div class='row res-table-row border-0 p-3'>
                                        <div class='col-md-4 col-12 d-flex justify-content-center align-items-center'>
                                            <img class = '$faded center-block' style='max-height: 60px;' class='img-responsive block-center' src='$urlServer" . BADGE_TEMPLATE_PATH . "$badge_filename'>
                                        </div>";
                                //     $tool_content .= "
                                //         <div class='col-sm-9'>
                                //         <a href='index.php?course=$course_code&amp;badge_id=$badge->badge&amp;u=$badge->user' style='display: block; width: 100%'>" . ellipsize($badge->title, 40) . "</a>
                                //             <div class='progress' style='margin-top: 15px; margin-bottom: 15px;'>
                                //                 <p class='progress-bar active from-control-static pt-2' role='progressbar'
                                //                         aria-valuenow='" . str_replace('%','',$badge_percentage) . "'
                                //                         aria-valuemin='0' aria-valuemax='100' style='min-width: 2em; width: $badge_percentage;'>$badge_percentage
                                //                 </p>
                                //             </div>
                                //         </div>
                                //     </div>
                                // </div>";
                                $tool_content .= "
                                        <div class='col-md-4 col-12 d-flex justify-content-center align-items-center mt-md-0 mt-3'>
                                            <a href='index.php?course=$course_code&amp;badge_id=$badge->badge&amp;u=$badge->user'>" . ellipsize($badge->title, 40) . "</a>
                                        </div>
                                        <div class='col-md-4 col-12 mt-md-0 mt-3'>
                                            <div class='progress progress-line'>
                                                <div class='progress-line-bar' role='progressbar' style='width: $badge_percentage;' aria-valuenow='$badge_percentage_num' aria-valuemin='0' aria-valuemax='100'>$badge_percentage</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>";
            }
            $tool_content .= "</div></div></div>";
        }

        // display certificates
        if (count($game_certificate) > 0) {
            $found = true;

            $tool_content .= "
                    <div class='col-12 mt-4'>
                        <div class='card px-lg-4 py-lg-3'>
                            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                                <h2 class='text-heading-h3'>$langCertificates</h2>
                            </div>
                            <div class='card-body'>";


            foreach ($game_certificate as $key => $certificate) {
                if ($certificate->completed == 1) {
                    $dateAssigned = format_locale_date(strtotime($certificate->assigned), null, false);
                } else {
                    $dateAssigned = '';
                }

                $tool_content .= "<div class='res-table-wrapper'>";
                $tool_content .= "<div class='col-12'>";
                $tool_content .= "<a style='display:inline-block; width: 100%' href='index.php?course=$course_code&amp;certificate_id=$certificate->certificate&amp;u=$certificate->user'>";
                $tool_content .= "<div class='col-12 certificate_panel border-card m-auto d-block p-3'>
                        <div class='text-heading-h4 text-center'>$certificate->title</div>
                        <div class='row'>
                            <div class='col-sm-12 certificate_panel_date text-success text-center'>$dateAssigned</div>
                            <div class='col-sm-12 certificate_panel_issuer text-center'>$certificate->issuer</div>
                        </div>";
                if ($certificate->completed == 1) {
                    $tool_content .= "</a>";
                    $tool_content .= "<div class='col-12 certificate_panel_viewdetails text-center'>";
                    $tool_content .= "&nbsp;&nbsp;<a href='index.php?course=$course_code&amp;certificate_id=$certificate->certificate&amp;u=$certificate->user&amp;p=1'>$langPrintVers</a>";
                    $tool_content .= "</div>";
                    $tool_content .= "<div class='col-12 certificate_panel_state text-center'>
                        <i class='fa fa-check-circle fa-inverse state_success'></i>
                    </div>
                    <div class='col-sm-12 d-flex justify-content-center ertificate_panel_badge mt-3'>
                        <img src='" . $urlServer . "resources/img/game/badge.png' width='100' height='100'>
                    </div>";
                    $tool_content .= "</div>";
                } else {
                    $score = round($certificate->completed_criteria / $certificate->total_criteria * 100, 0);
                    $angle = round($certificate->completed_criteria / $certificate->total_criteria * 360, 2);
                    if(get_config('theme_options_id') > 0){
                        $tool_content .= "<div class='mt-3 ms-auto me-auto' role='progressbar' aria-valuenow='{$score}' aria-valuemin='0' aria-valuemax='100' style='--value: {$angle}; --size: 9rem;'></div>";
                    }else{
                        $tool_content .= "<div id='progress_circle' class='mt-3 ms-auto me-auto' data-progress='$score' style='--progress: {$angle}deg;'>$score%</div>";
                    }
                    $tool_content .= "</div></a>";
                }
                $tool_content .= "</div>";
                $tool_content .= "</div>";
            }
            $tool_content .= "</div></div></div>";
        }

        //display points games
        $points_games = array();
        $pointsgamesq = Database::get()->queryArray("SELECT * FROM points_game WHERE course_id = ?d AND active = ?d", $course_id, 1);
        foreach ($pointsgamesq as $pg) {
            $points_games[] = $pg; 
        }

        if (count($points_games) > 0) {
            $found = true;

            $tool_content .= "
                    <div class='col-12 mt-4'>
                        <div class='card px-lg-4 py-lg-3'>
                            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                                <h2 class='text-heading-h3'>$langPointsGames</h2>
                            </div>
                            <div class='card-body'>";

            foreach ($points_games as $points_game) {
                $user_progress = PointsGame::getNextLevelInfo($uid,$points_game->id);
                $current_level = !is_null($user_progress['current_level_id']) ? q($user_progress['current_level_title']) : '-';
                $next_level = !is_null($user_progress['next_level_id']) ? q($user_progress['next_level_title']) : '-';
                $tool_content .= "<div class='res-table-wrapper'>
                                    <div class='row res-table-row border-0 p-3'>
                                        <div class='col-md-4 col-12 d-flex justify-content-center align-items-center'>
                                            $current_level
                                        </div>
                                        <div class='col-md-4 col-12 d-flex justify-content-center align-items-center mt-md-0 mt-3'>
                                            <a href='index.php?course=$course_code&amp;points_game_id=$points_game->id&amp;u=$uid'>" . q(ellipsize($points_game->title, 40)) . "</a>
                                        </div>
                                        <div class='col-md-4 col-12 mt-md-0 mt-3'>
                                            <div class='small fw-semibold text-primary text-center'>
                                            <a href='index.php?course=$course_code&amp;points_game_id=$points_game->id&amp;u=$uid'>".$user_progress['current_points']." ".$langPoints."</a>
                                            </div>
                                            <div class='progress progress-line'>
                                                <div class='progress-line-bar' role='progressbar' style='width: ".$user_progress['progress_percentage']."%' aria-valuenow='".$user_progress['progress_percentage']."' aria-valuemin='0' aria-valuemax='100'>".$user_progress['progress_percentage']."%</div>
                                            </div>
                                            <div class='d-flex justify-content-between small text-muted mb-1'>
                                                <span>$current_level</span>
                                                <span>$next_level</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>";
            }

            $tool_content .= "</div></div></div>";
        }

    if (!$found) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langNoCertBadge</span></div></div>";
    }
}

/**
 * Display leaderboard accordion for a points game
 */
function display_leaderboard_accordion($points_game_id): void
{
    global $tool_content, $head_content, $course_code, $course_id, $langNoUserList, $langLevel,
           $langLeaderboard, $langCompletion, $is_editor, $uid, $langAnonymous,
           $langForNextLevel, $langPoints, $urlAppend, $urlServer;

    $anon = false;
    if (!$is_editor) {
        $pg_config = Database::get()->querySingle("SELECT config FROM points_game WHERE id = ?d", $points_game_id);
        $config = json_decode($pg_config->config, TRUE);
        $enable_leaderboard = !empty($config['enable_leaderboard']);
        $anonymize_leaderboard = !empty($config['anonymize_leaderboard']);

        if (!$enable_leaderboard) {
            return;
        }
        if ($anonymize_leaderboard) {
            $anon = true;
        }
    }

    $sql = Database::get()->queryArray("SELECT u.id, u.username, u.surname, u.givenname, COALESCE(upp.total_points, 0) AS total_points
                                        FROM course_user cu
                                        JOIN user u ON u.id = cu.user_id
                                        LEFT JOIN user_points_game_points upp
                                            ON upp.user = u.id
                                            AND upp.points_game = ?d
                                        WHERE cu.course_id = ?d AND cu.status != 1 AND cu.editor = 0 AND cu.course_reviewer = 0
                                        ORDER BY
                                            CASE
                                                WHEN upp.total_points IS NULL OR upp.total_points = 0 THEN 1
                                                ELSE 0
                                            END,
                                            upp.total_points DESC,
                                            u.surname ASC,
                                            u.givenname ASC", $points_game_id, $course_id);


    $arrLevelColors = [];
    $firstLevelIconFilename = null;
    $pointslevels = Database::get()->queryArray("SELECT * FROM points_game_levels WHERE points_game = ?d ORDER BY required_points ASC", $points_game_id);
    if (count($pointslevels) > 0) {
        $level_colors = ['#14b8a6','#6366f1','#7c3aed','#ef4444','#f97316','#f59e0b','#10b981','#8b5cf6'];
        $lc_idx = 0;
        foreach ($pointslevels as $level) {
            $lc = $level_colors[$lc_idx % count($level_colors)];
            $lvl_icon_fn = null;
            if (!empty($level->icon)) {
                $lbi = Database::get()->querySingle("SELECT filename FROM badge_icon WHERE id = ?d", $level->icon);
                if ($lbi) { $lvl_icon_fn = $lbi->filename; }
            }
            $arrLevelColors[] = [
                'level_title'    => $level->friendly_name,
                'level_point'    => $level->required_points,
                'level_color'    => $lc,
                'icon_filename'  => $lvl_icon_fn,
            ];
            if ($lc_idx === 0) { $firstLevelIconFilename = $lvl_icon_fn; }
            $lc_idx++;
        }
    }
    
    $tool_content .= "
        <div class='card rounded-3 mt-4'>
            <div class='card-body p-4'>
                <h2 class='text-heading-h3 mb-3'>$langLeaderboard</h2>";

    if (count($sql) > 0) {
        $avatar_colors = ['#2563eb','#7c3aed','#db2777','#ea580c','#16a34a','#0891b2','#b45309','#0e7490','#6d28d9','#059669'];

        $list_id = "lb-list-$points_game_id";
        $pagination_id = "lb-pagination-$points_game_id";
        $page_size = 10;

        $tool_content .= "<div class='lb-list' id='$list_id'>";

        $cnt = 1;
        foreach ($sql as $user_data) {
            $page = (int)ceil($cnt / $page_size);
            $is_current_user = (!$is_editor && $user_data->id == $uid);
            $row_class = $is_current_user ? 'lb-row lb-current-user' : 'lb-row';

            if ($anon && $user_data->id != $uid) {
                $initials = '?';
                $username_display = $langAnonymous;
            } else {
                $initials = mb_strtoupper(mb_substr($user_data->givenname, 0, 1)) . mb_strtoupper(mb_substr($user_data->surname, 0, 1));
                $token = token_generate($user_data->id, true);
                $profile_url = "{$urlAppend}main/profile/display_profile.php?id={$user_data->id}&amp;token=$token";
                $username_display = "<a href='$profile_url' class='lb-username-link'>" . q($user_data->username) . "</a>";
            }
            $av_color = $avatar_colors[$user_data->id % count($avatar_colors)];

            $user_progress = PointsGame::getNextLevelInfo($user_data->id, $points_game_id);
            $current_points = $user_progress['current_points'];
            $level_num = $user_progress['current_level_num'] ?? null;
            //$level_text = ($level_num !== null ? "$langLevel $level_num" : '-');
            $level_text = (($level_num !== null && !empty($user_progress['current_level_title'])) ? $user_progress['current_level_title'] : '-');
            $pct = $user_progress['progress_percentage'] ?? 0;

            if (is_null($user_progress['next_level_id'])) {
                $progress_footer_html = "<div class='lb-progress-footer'><span class='lb-progress-text-val'>$langCompletion</span></div>";
            } else {
                $pts_needed = $user_progress['points_needed_for_next'] ?? 0;
                $pct_display = $pct . '%';
                $progress_footer_html = "<div class='lb-progress-footer'>
                    <span class='lb-progress-text-val'>$pts_needed $langPoints $langForNextLevel</span>
                    <span class='lb-progress-pct'>$pct_display</span>
                </div>";
            }

            if ($current_points > 0 && ($is_editor || $user_data->id == $uid)) {
                $points_html = "<a class='fs-6 TextBold' href='index.php?course=$course_code&amp;points_game_id=$points_game_id&amp;u=$user_data->id'>$current_points</a>";
            } else {
                $points_html = $current_points > 0 ? $current_points : '0';
            }

            $levelCounter = 0;
            $bgLevelStar = '#9fa0a4';
            $userLevelIconFilename = null;
            if (count($arrLevelColors) > 0) {
                foreach ($arrLevelColors as $l) {
                    if (isset($arrLevelColors[$levelCounter + 1]) && $current_points >= $l['level_point'] && $current_points < $arrLevelColors[$levelCounter + 1]['level_point']) {
                        $bgLevelStar = $l['level_color'];
                        $userLevelIconFilename = $l['icon_filename'];
                        break;
                    }
                    if (!isset($arrLevelColors[$levelCounter + 1]) && $current_points >= $l['level_point']) {
                        $bgLevelStar = $l['level_color'];
                        $userLevelIconFilename = $l['icon_filename'];
                        break;
                    }
                    $levelCounter++;
                }
                // No level reached yet — show first level's icon as target
                if ($userLevelIconFilename === null) {
                    $userLevelIconFilename = $firstLevelIconFilename;
                }
            }

            if ($userLevelIconFilename) {
                $badge_html = "<img src='" . $urlServer . BADGE_TEMPLATE_PATH . q($userLevelIconFilename) . "' class='lb-level-badge-star' style='background:transparent;object-fit:contain;' alt='" . q($level_text) . "'>";
            } else {
                $badge_html = "<div class='lb-level-badge-star' style='background: $bgLevelStar;'><i class='fa fa-star'></i></div>";
            }

            $tool_content .= "
            <div class='$row_class' data-lb-page='$page'>
                <div class='lb-rank'>#$cnt</div>
                <div class='lb-avatar-wrap'>
                    <div class='lb-avatar' style='background:$av_color;'>$initials</div>
                    <span class='lb-username'>$username_display</span>
                </div>
                <div class='lb-level-wrap'>
                    $badge_html
                    <span class='lb-level-text'>".q($level_text)."</span>
                </div>
                <div class='lb-points-wrap'>
                    <div class='lb-points-val'>$points_html</div>
                    <div class='lb-points-label'>$langPoints</div>
                </div>
                <div class='lb-progress-wrap'>
                    <div class='lb-progress-bar-outer'>
                        <div class='lb-progress-bar-inner' style='width:{$pct}%'></div>
                    </div>
                    $progress_footer_html
                </div>
            </div>";
            $cnt++;
        }

        $total = $cnt - 1;
        $total_pages = (int)ceil($total / $page_size);

        $tool_content .= "</div>"; // lb-list

        if ($total_pages > 1) {
            $tool_content .= "<div class='lb-pagination' id='$pagination_id'>";
            for ($p = 1; $p <= $total_pages; $p++) {
                $active = $p === 1 ? ' lb-page-active' : '';
                $tool_content .= "<button class='lb-page-btn$active' onclick='lbGoToPage(\"$list_id\",\"$pagination_id\",$p)'>$p</button>";
            }
            $tool_content .= "</div>";
        }

        $tool_content .= "<script>
        function lbGoToPage(listId, paginationId, page) {
            document.querySelectorAll('#' + listId + ' [data-lb-page]').forEach(function(r) {
                r.style.display = (parseInt(r.dataset.lbPage) === page) ? '' : 'none';
            });
            document.querySelectorAll('#' + paginationId + ' .lb-page-btn').forEach(function(b, i) {
                b.classList.toggle('lb-page-active', i + 1 === page);
            });
        }
        (function() {
            document.querySelectorAll('#$list_id [data-lb-page]').forEach(function(r) {
                if (parseInt(r.dataset.lbPage) !== 1) r.style.display = 'none';
            });
        })();
        </script>";

    } else {
        $tool_content .= "<div class='alert alert-info mt-2'><i class='fa-solid fa-circle-info fa-lg'></i>&nbsp;<span>$langNoUserList</span></div>";
    }

    $tool_content .= "
            </div>
        </div>";
}

/**
 * @brief display users points game progress
 * @param type $points_game_id
 */
function display_users_points_game_progress ($points_game_id): void
{
    global $tool_content, $course_code, $course_id, $langNoUserList, $langSurnameName, $langID, $langProgress, $is_editor, $uid, $langAnonymous, $langPoints;

    $anon = false;
    if (!$is_editor) {
        $pg_config = Database::get()->querySingle("SELECT config FROM points_game WHERE id = ?d", $points_game_id);
        $config = json_decode($pg_config->config, TRUE);
        $enable_leaderboard = !empty($config['enable_leaderboard']);
        $anonymize_leaderboard  = !empty($config['anonymize_leaderboard']);
        
        if (!$enable_leaderboard) {
            return;
        }

        if ($anonymize_leaderboard) {
            $anon = true;
        }
    }

    $sql = Database::get()->queryArray("SELECT u.id, u.surname, u.givenname, COALESCE(upp.total_points, 0) AS total_points
                                        FROM course_user cu
                                        JOIN user u ON u.id = cu.user_id
                                        LEFT JOIN user_points_game_points upp
                                            ON upp.user = u.id
                                            AND upp.points_game = ?d
                                        WHERE cu.course_id = ?d AND cu.status != 1 AND cu.editor = 0 AND cu.course_reviewer = 0
                                        ORDER BY
                                            CASE
                                                WHEN upp.total_points IS NULL OR upp.total_points = 0 THEN 1
                                                ELSE 0
                                            END,
                                            upp.total_points DESC,
                                            u.surname ASC,
                                            u.givenname ASC", $points_game_id, $course_id);
    if (count($sql) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='table-responsive'><table class='table-default custom_list_order'>";
            $tool_content .= "<thead>
                        <tr class='list-header'>
                          <th class='count-col'>$langID</th>
                          <th>$langSurnameName</th>
                          <th class='text-center'>$langProgress</th>
                        </tr>
                    </thead>
                    <tbody>";
        $cnt = 1;
        foreach ($sql as $user_data) {
            $info = '-';
            if ($user_data->total_points > 0) {
                $user_progress = PointsGame::getNextLevelInfo($user_data->id,$points_game_id);
                if ($user_progress['current_points'] > 0) {
                    if ($is_editor || $user_data->id == $uid) {
                        $points_str = "<a href='index.php?course=$course_code&amp;points_game_id=$points_game_id&amp;u=$user_data->id'>".$user_progress['current_points']." ".$langPoints."</a>";
                    } else {
                        $points_str = $user_progress['current_points']." ".$langPoints;
                    }
                } else {
                    $points_str = $user_progress['current_points']." ".$langPoints;
                }
                $current_level = !is_null($user_progress['current_level_id']) ? q($user_progress['current_level_title']) : '-';
                $next_level = !is_null($user_progress['next_level_id']) ? q($user_progress['next_level_title']) : '-';
                $info = "<div class='res-table-wrapper'>
                                    <div class='row res-table-row border-0'>
                                        <div style='width: 100%;'>
                                            <div class='fw-semibold text-primary text-center'>
                                                $points_str
                                            </div>
                                            <div class='progress progress-line'>
                                                <div class='progress-line-bar' role='progressbar' style='width: ".$user_progress['progress_percentage']."%' aria-valuenow='".$user_progress['progress_percentage']."' aria-valuemin='0' aria-valuemax='100'>".$user_progress['progress_percentage']."%</div>
                                            </div>
                                            <div class='d-flex justify-content-between small text-muted mb-1'>
                                                <span>$current_level</span>
                                                <span>$next_level</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>";
            }


            if ($anon && $user_data->id != $uid) {
                $user_info = $langAnonymous;
            } else {
                $user_info = display_user($user_data->id);
            }

            $tool_content .= "<tr>
                <td>". $cnt++ . "</td>
                <td>" . $user_info ."</td>
                <td class='text-center'>".$info."</td></tr>";
        }
        $tool_content .= "</tbody></table></div></div>";
    } else {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langNoUserList</span></div></div>";
    }
    
}

/**
 * @brief display users' progress (teacher view)
 * @param type $element
 * @param type $element_id
 */
function display_users_progress($element, $element_id): void
{

    global $tool_content, $head_content, $course_id, $langNoCertificateUsers,  $langUsersS,
           $langAmShort, $langProgress, $langUsersCertResults, $langCompletion,
           $urlAppend, $course_code, $active_tab;

    if ($element == 'certificate') {
        $sql = Database::get()->queryArray("SELECT user.surname, user.givenname, user.am, user, completed, completed_criteria, total_criteria, assigned
                                            FROM user_certificate
                                            JOIN course_user ON user_certificate.user=course_user.user_id
                                             JOIN user ON user.id = user_certificate.user
                                                AND course_user.status = " .USER_STUDENT . "
                                                AND editor = 0
                                                AND course_reviewer = 0
                                                AND reviewer = 0
                                                AND course_id = ?d
                                                AND certificate = ?d
                                            ORDER BY user.surname, user.givenname
                                            ASC", $course_id, $element_id);
        $certified_users = Database::get()->querySingle("SELECT COUNT(*) AS t FROM user_certificate
                                            JOIN course_user ON user_certificate.user=course_user.user_id
                                                AND status = " .USER_STUDENT . "
                                                AND editor = 0
                                                AND course_reviewer = 0
                                                AND reviewer = 0
                                                AND course_id = ?d
                                                AND completed = 1
                                                AND certificate = ?d", $course_id,$element_id)->t;
        $param_name = 'certificate_id';
    } else {
        $sql = Database::get()->queryArray("SELECT user.surname, user.givenname, user.am, user, completed, completed_criteria, total_criteria, assigned
                                            FROM user_badge
                                            JOIN course_user ON user_badge.user=course_user.user_id
                                            JOIN user ON user.id = user_badge.user
                                                AND course_user. status = " .USER_STUDENT . "
                                                AND editor = 0
                                                AND course_reviewer = 0
                                                AND reviewer = 0
                                                AND course_id = ?d
                                                AND badge = ?d
                                            ORDER BY user.surname, user.givenname
                                            ASC", $course_id, $element_id);
        $certified_users = Database::get()->querySingle("SELECT COUNT(*) AS t FROM user_badge
                                            JOIN course_user ON user_badge.user=course_user.user_id
                                                AND status = " .USER_STUDENT . "
                                                AND editor = 0
                                                AND course_reviewer = 0
                                                AND reviewer = 0
                                                AND course_id = ?d
                                                AND completed = 1
                                                AND badge = ?d", $course_id, $element_id)->t;
        $param_name = 'badge_id';
    }
    $all_users = Database::get()->querySingle("SELECT COUNT(*) AS total FROM course_user
                                        WHERE status = " .USER_STUDENT . "
                                            AND editor = 0
                                            AND course_reviewer = 0
                                            AND reviewer = 0
                                            AND course_id = ?d", $course_id)->total;


    $avatar_colors = ['#2563eb','#7c3aed','#db2777','#ea580c','#16a34a','#0891b2','#b45309','#0e7490','#6d28d9','#059669'];

    if (count($sql) > 0) {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langUsersCertResults $certified_users / $all_users $langUsersS.</span></div></div>";
        $tool_content .= "<div class='col-sm-12'><div class='up-lb-list'>";

        $cnt = 1;
        foreach ($sql as $user_data) {
            $pct = $user_data->total_criteria
                ? round($user_data->completed_criteria / $user_data->total_criteria * 100, 0)
                : 0;

            $initials = mb_strtoupper(mb_substr($user_data->givenname ?? '', 0, 1)) .
                        mb_strtoupper(mb_substr($user_data->surname ?? '', 0, 1));
            $av_color = $avatar_colors[$user_data->user % count($avatar_colors)];
            $fullname = q($user_data->surname) . ' ' . q($user_data->givenname);
            $token = token_generate($user_data->user, true);
            $profile_url = "{$urlAppend}main/profile/display_profile.php?id={$user_data->user}&amp;token=$token";
            $name_display = "<a href='$profile_url' class='up-lb-username-link'>$fullname</a>";
            $am_html = $user_data->am ? "<div style='font-size:11px;color:#9ca3af;'>$langAmShort: " . q($user_data->am) . "</div>" : '';

            if ($user_data->completed == 1) {
                $date_text = !is_null($user_data->assigned)
                    ? format_locale_date(strtotime($user_data->assigned), 'short')
                    : '';
                $progress_col = "
                    <div class='d-flex align-items-center gap-2'>
                        <i class='fa fa-check-circle Success-200-cl' style='font-size:20px;'></i>
                        <span class='Success-200-cl' style='font-size:13px; font-weight:600;'>$langCompletion</span>
                        " . ($date_text ? "<span style='font-size:12px; color:#6b7280;'>($date_text)</span>" : '') . "
                    </div>";
            } else {
                $progress_col = "
                    <div class='up-lb-bar-outer'>
                        <div class='up-lb-bar-inner' style='width:{$pct}%'></div>
                    </div>
                    <div class='up-lb-bar-footer'>
                        <span class='up-lb-bar-label'>$langProgress</span>
                        <span class='up-lb-bar-pct'>{$pct}%</span>
                    </div>";
            }

            $tool_content .= "
            <div class='up-lb-row'>
                <div class='up-lb-rank'>#$cnt</div>
                <div class='up-lb-avatar-wrap'>
                    <div class='up-lb-avatar' style='background:$av_color;'>$initials</div>
                    <div>
                        $name_display
                        $am_html
                    </div>
                </div>
                <div class='up-lb-progress-wrap'>
                    <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&$param_name=$element_id&u=$user_data->user&tab=$active_tab'>$progress_col</a>
                </div>
            </div>";
            $cnt++;
        }
        $tool_content .= "</div></div>";
    } else {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langNoCertificateUsers</span></div></div>";
    }
}


function get_activity_style($activity_type) {
    $styles = [
        'exercise'               => ['color' => '#2563eb', 'icon' => 'fa-pencil-alt'],
        'assignment'             => ['color' => '#16a34a', 'icon' => 'fa-file-alt'],
        'assignment-submit'      => ['color' => '#16a34a', 'icon' => 'fa-upload'],
        'learning path'          => ['color' => '#7c3aed', 'icon' => 'fa-road'],
        'learning path duration' => ['color' => '#7c3aed', 'icon' => 'fa-clock'],
        'document'               => ['color' => '#ea580c', 'icon' => 'fa-file'],
        'video'                  => ['color' => '#9333ea', 'icon' => 'fa-film'],
        'videolink'              => ['color' => '#9333ea', 'icon' => 'fa-link'],
        'ebook'                  => ['color' => '#0891b2', 'icon' => 'fa-book'],
        'questionnaire'          => ['color' => '#d97706', 'icon' => 'fa-question-circle'],
        'wiki'                   => ['color' => '#475569', 'icon' => 'fa-file-text'],
        'forum'                  => ['color' => '#b45309', 'icon' => 'fa-comments'],
        'forumtopic'             => ['color' => '#b45309', 'icon' => 'fa-comment'],
        'blog'                   => ['color' => '#db2777', 'icon' => 'fa-rss'],
        'blogpost'               => ['color' => '#db2777', 'icon' => 'fa-comment'],
        'course'                 => ['color' => '#6d28d9', 'icon' => 'fa-graduation-cap'],
        'gradebook'              => ['color' => '#dc2626', 'icon' => 'fa-star'],
        'courseparticipation'    => ['color' => '#0e7490', 'icon' => 'fa-clock-o'],
        'coursecompletiongrade'  => ['color' => '#059669', 'icon' => 'fa-certificate'],
        'attendance'             => ['color' => '#4b5563', 'icon' => 'fa-calendar-check-o'],
    ];
    return $styles[$activity_type] ?? ['color' => '#6b7280', 'icon' => 'fa-check'];
}

/**
 * @brief detailed view of user progress in various subsystems
 * @param type $element
 * @param type $element_id
 * @param type $user_id
 */
function display_user_progress_details($element, $element_id, $user_id): void
{

    global $tool_content, $langNoUserActivity, $langCriteria, $langpublisher, $langTotalPercentCompleteness,
           $langCertAddress, $langRubricCrit, $langCompleted, $langSurveyNotStarted, $head_content,
           $urlServer, $webDir, $course_code, $is_editor;

    $element_title = get_cert_title($element, $element_id);
    $resource_data = array();
    $bundle = Database::get()->querySingle("SELECT bundle FROM $element WHERE id = ?d", $element_id)->bundle;
    // certificate
    if ($element == 'certificate') {
        $cert_public_link = '';
        // create public link if user has completed certificate and there is cert identifier
        if (has_certificate_completed($user_id, $element, $element_id) and get_cert_identifier($element_id, $user_id) != null) {
            $cert_public_link = "<div class='pn-info-title-sct title-default'>$langCertAddress:</div>
                                <div class='pn-info-text-sct'>" . certificate_link($element_id, $user_id) . "</div>";
        }
        $sql = Database::get()->queryArray("SELECT certificate_criterion, activity_type, threshold, operator FROM user_certificate_criterion JOIN certificate_criterion
                                                            ON user_certificate_criterion.certificate_criterion = certificate_criterion.id
                                                                AND certificate_criterion.certificate = ?d
                                                                AND user = ?d", $element_id, $user_id);
        // incomplete user resources
        $sql2 = Database::get()->queryArray("SELECT id, activity_type, threshold, operator FROM certificate_criterion WHERE certificate = ?d
                                                    AND id NOT IN
                                            (SELECT certificate_criterion FROM user_certificate_criterion JOIN certificate_criterion
                                                ON user_certificate_criterion.certificate_criterion = certificate_criterion.id
                                                AND certificate_criterion.certificate = ?d AND user = ?d)", $element_id, $element_id, $user_id);
        // completed user resources
        $sql3 = "SELECT completed, completed_criteria, total_criteria FROM user_certificate WHERE certificate = ?d AND user = ?d";
    } else { // badge
        $cert_public_link = '';
        $sql = Database::get()->queryArray("SELECT badge_criterion, activity_type, threshold, operator FROM user_badge_criterion JOIN badge_criterion
                                                            ON user_badge_criterion.badge_criterion = badge_criterion.id
                                                                AND badge_criterion.badge = ?d
                                                                AND user = ?d", $element_id, $user_id);
        // incomplete user resources
        $sql2 = Database::get()->queryArray("SELECT id, activity_type, threshold, operator FROM badge_criterion WHERE badge = ?d
                                                    AND id NOT IN
                                            (SELECT badge_criterion FROM user_badge_criterion JOIN badge_criterion
                                                ON user_badge_criterion.badge_criterion = badge_criterion.id
                                                AND badge_criterion.badge = ?d AND user = ?d)", $element_id, $element_id, $user_id);
        $sql3 = "SELECT completed, completed_criteria, total_criteria FROM user_badge WHERE badge = ?d AND user = ?d";
    }
	$user_data = Database::get()->querySingle($sql3, $element_id, $user_id);
    if (count($sql) == 0) {
        $tool_content .= "<div class='col-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoUserActivity</span></div></div>";
    }

    // Get element image
    $img_html = '';
    if ($element == 'badge') {
        $badge_data = Database::get()->querySingle("SELECT icon FROM badge WHERE id = ?d", $element_id);
        if ($badge_data && $badge_data->icon) {
            $badge_icon_details = get_badge_icon($badge_data->icon);
            $badge_icon_filename = $badge_icon_details[key($badge_icon_details)];
            $img_html = "<img alt='".key($badge_icon_details)."' src='" . $urlServer . BADGE_TEMPLATE_PATH . q($badge_icon_filename) . "' style='width:80px;height:auto;'>";
        }
    } else {
        $cert_data = Database::get()->querySingle("SELECT template FROM certificate WHERE id = ?d", $element_id);
        if ($cert_data) {
            $template_details   = get_certificate_template($cert_data->template);
            $template_name      = key($template_details);
            $template_filename  = $template_details[$template_name];
            $thumbnail_filename = preg_replace('/.html/', '_thumbnail.png', $template_filename);
            if (file_exists($webDir . CERT_TEMPLATE_PATH . $thumbnail_filename)) {
                $fq = Database::get()->querySingle("SELECT id, `filename` FROM certificate_template WHERE id = ?d", $cert_data->template);
                if (str_contains($fq->filename, '/')) { // new way
                    $cert_thumbnail_url =getFilenames(true, $fq->id, 'thumbnail');
                } else { // old way
                    $cert_thumbnail_url = $urlServer . CERT_TEMPLATE_PATH . q($thumbnail_filename);
                }
                if ($is_editor) {
                    $img_html = "<img alt='$template_name' src='$cert_thumbnail_url' style='width:25%;height:auto;border-radius:6px;box-shadow:0 2px 12px rgba(0,0,0,0.10);'>";
                } else {
                    $img_html = "<a href='$_SERVER[SCRIPT_NAME]?course=$course_code&certificate_id=$element_id&u=$user_id&p=1' target='_blank'>
                                <img alt='$template_name' src='$cert_thumbnail_url' style='width:25%;height:auto;border-radius:6px;box-shadow:0 2px 12px rgba(0,0,0,0.10);'>
                             </a>";
                }

            }
        }
    }

    // Compute percentage for donut
    $completed_num = $user_data ? (int)$user_data->completed_criteria : 0;
    $total_num     = $user_data ? (int)$user_data->total_criteria : 0;
    $pct = $total_num > 0 ? round($completed_num / $total_num * 100, 0) : 0;

    // Donut SVG
    $circ = round(2 * M_PI * 35, 2);
    $dash = round($pct / 100 * $circ, 2);
    $donut_svg = "
        <svg width='90' height='90' viewBox='0 0 90 90'>
            <circle cx='45' cy='45' r='35' fill='none' stroke='#e5e7eb' stroke-width='8'/>
            <circle cx='45' cy='45' r='35' fill='none' stroke='#2563eb' stroke-width='8'
                stroke-dasharray='{$dash} {$circ}' stroke-dashoffset='0'
                transform='rotate(-90 45 45)'/>
        </svg>";

    // Info card elements
    $cert_desc   = get_cert_desc($element, $element_id);
    $desc_html   = !empty($cert_desc) ? "<div class='text_muted_cl' style='font-size:14px;margin-top:6px;'>" . $cert_desc . "</div>" : '';
    $issuer_html = '';
    if ($bundle != -1) {
        $issuer = get_cert_issuer($element, $element_id);
        if (!empty($issuer)) {
            $issuer_html = "<div class='text_muted_cl' style='font-size:13px;margin-top:6px;'><span style='font-weight:600;'>$langpublisher:</span> " . q($issuer) . "</div>";
        }
    }
    $cert_link_html = !empty($cert_public_link) ? "<div style='margin-top:8px;font-size:13px;'>$cert_public_link</div>" : '';

    // Card 1: Info with image
    if ($element == 'certificate') {
        // Certificate: full-width preview image, then info below
        $tool_content .= "
        <div class='col-12 mt-4'>
            <div class='card rounded-3'>
                <div class='card-body p-4'>                     
                    <div style='font-size:18px;font-weight:700;'>$element_title</div>
                    $desc_html
                    $issuer_html " . (!empty($img_html) ? "<div style='text-align:center;margin-bottom:20px;'>$img_html</div>" : '') . "
                    $cert_link_html
                </div>
            </div>
        </div>";
    } else {
        // Badge: compact icon on the left
        $tool_content .= "
        <div class='col-12 mt-4'>
            <div class='card rounded-3'>
                <div class='card-body p-4'>
                    <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                        <div style='flex-shrink:0;width:80px;display:flex;align-items:center;justify-content:center;'>
                            $img_html
                        </div>
                        <div>
                            <div style='font-size:18px;font-weight:700;'>$element_title</div>
                            $desc_html
                            $issuer_html
                            $cert_link_html                        
                        </div>
                    </div>
                </div>
            </div>
        </div>";
    }

    // Card 2: Progress donut summary
    $tool_content .= "
        <div class='col-12 mt-3'>
            <div class='card rounded-3'>
                <div class='card-body p-4'>
                    <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                        <div class='cc-donut-wrap'>$donut_svg<div class='cc-donut-pct'>{$pct}%</div></div>
                        <div>
                            <div class='default-dark-text' style='font-size:17px;font-weight:700;margin-bottom:4px;'>$langTotalPercentCompleteness</div>
                            <div class='text_muted_cl' style='font-size:13px;'>$completed_num / $total_num $langCriteria</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>";

	$tool_content .= "
        <div class='col-12 mt-3'>
            <div class='card rounded-3'>
                <div class='card-body p-4'>
                    <h2 class='text-heading-h3 mb-3'>$langCriteria</h2>
                    <div class='row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3'>";
    // completed criteria
	foreach ($sql as $user_criterion) {
        if ($element == 'badge') {
            $resource_data = get_resource_details($element, $user_criterion->badge_criterion);
        } else {
            $resource_data = get_resource_details($element, $user_criterion->certificate_criterion);
        }
        $activity_style = get_activity_style($user_criterion->activity_type);
        $activity_title = q($resource_data['title']);
        $activity_type_label = q($resource_data['type']);
        if (!empty($user_criterion->operator) && $user_criterion->activity_type != AssignmentSubmitEvent::ACTIVITY) {
            $op = get_operators();
            $criteria_text = "$langRubricCrit: " . $op[$user_criterion->operator] . " " . $user_criterion->threshold;
        } else {
            $criteria_text = "";
        }
        $criteria_html = $criteria_text ? "<div class='progress-activity-criteria'>$criteria_text</div>" : "";
        $act_url = $resource_data['url'] ?? null;
        $act_link_open  = $act_url ? "<a class='progress-activity-card-link' href='{$urlServer}{$act_url}' style='display:block;text-decoration:none;color:inherit;height:100%;'>" : '';
        $act_link_close = $act_url ? "</a>" : '';
		$tool_content .= "
            <div class='col'>
                {$act_link_open}<div class='progress-activity-card'>
                    <div class='d-flex align-items-center gap-3 mb-2'>
                        <div class='progress-activity-icon' style='background:{$activity_style['color']};'>
                            <i class='fa {$activity_style['icon']}'></i>
                        </div>
                        <span class='progress-activity-type-label'>$activity_type_label</span>
                    </div>
                    <div class='progress-activity-name'>$activity_title</div>
                    $criteria_html
                    <div class='progress-activity-status status-completed'>
                        <i class='fa fa-check-circle'></i> $langCompleted
                    </div>
                </div>{$act_link_close}
            </div>";
	}
    // uncompleted criteria
	foreach ($sql2 as $user_criterion) {
		$resource_data = get_resource_details($element, $user_criterion->id);
        $activity_style = get_activity_style($user_criterion->activity_type);
        $activity_title = q($resource_data['title']);
        $activity_type_label = q($resource_data['type']);
        if (!empty($user_criterion->operator) && $user_criterion->activity_type != AssignmentSubmitEvent::ACTIVITY) {
            $op = get_operators();
            $criteria_text = "$langRubricCrit: " . $op[$user_criterion->operator] . " " . $user_criterion->threshold;
        } else {
            $criteria_text = "";
        }
        $criteria_html = $criteria_text ? "<div class='progress-activity-criteria'>$criteria_text</div>" : "";
        $act_url = $resource_data['url'] ?? null;
        $act_link_open  = $act_url ? "<a class='progress-activity-card-link' href='{$urlServer}{$act_url}' style='display:block;text-decoration:none;color:inherit;height:100%;'>" : '';
        $act_link_close = $act_url ? "</a>" : '';
		$tool_content .= "
            <div class='col'>
                {$act_link_open}<div class='progress-activity-card'>
                    <div class='d-flex align-items-center gap-3 mb-2'>
                        <div class='progress-activity-icon' style='background:{$activity_style['color']};'>
                            <i class='fa {$activity_style['icon']}'></i>
                        </div>
                        <span class='progress-activity-type-label'>$activity_type_label</span>
                    </div>
                    <div class='progress-activity-name'>$activity_title</div>
                    $criteria_html
                    <div class='progress-activity-status status-not-started'>
                        <i class='fa fa-clock-o'></i> $langSurveyNotStarted
                    </div>
                </div>{$act_link_close}
            </div>";
	}

	$tool_content .= "
                    </div>
                </div>
            </div>
        </div>";
}

/**
 * @brief return the list of activities that offered points to a user during a points game
 * @param type $user_id
 * @param type $points_game_id
 * @return array
 */
function points_game_get_user_activity ($user_id, $points_game_id) {
    $res = Database::get()->queryArray("SELECT upgc.created, upgc.points_awarded, pgc.activity_type, pgc.module, pgc.criterion_type 
                            FROM user_points_game_criterion AS upgc, points_game_criterion AS pgc 
                            WHERE upgc.points_game_criterion = pgc.id AND pgc.points_game = ?d AND upgc.user = ?d
                            ORDER BY upgc.created ASC", $points_game_id, $user_id);
    return $res;

}

/**
 * @brief return an array of operators
 * @return type
 */
function get_operators() {

    return array('gt' => '>',
                 'get' => '>=',
                 'lt' => '<',
                 'let' => '<=',
                 'eq' => '=',
                 'neq' => '!=');
}


/**
 * @brief return array with criteria having operators
 * @return type
 */
function criteria_with_operators() {

    return array(AssignmentEvent::ACTIVITY,
                 ExerciseEvent::ACTIVITY,
                 LearningPathEvent::ACTIVITY,
                 LearningPathDurationEvent::ACTIVITY,
                 LearningPathProgressMeasureEvent::ACTIVITY,
                 WikiEvent::ACTIVITY,
                 ForumEvent::ACTIVITY,
                 ForumTopicEvent::ACTIVITY,
                 BlogEvent::ACTIVITY,
                 CommentEvent::BLOG_ACTIVITY,
                 GradebookEvent::ACTIVITY,
                 CourseCompletionEvent::ACTIVITY,
                 AttendanceEvent::ACTIVITY);
}


function display_user_points_game_details($points_game_id, $user_id) {
    global $tool_content, $langNoUserActivity, $langPoints, $langDescription, $langLevel,
           $langAttendanceActivity, $langRubricCrit, $head_content;

    $sql = Database::get()->queryArray("SELECT * FROM points_game_criterion AS pgc, user_points_game_criterion AS upgc
                                        WHERE upgc.points_game_criterion = pgc.id AND pgc.points_game = ?d AND upgc.user = ?d
                                        ORDER BY upgc.created ASC", $points_game_id, $user_id);

    if (count($sql) == 0) {
        $tool_content .= "<div class='col-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoUserActivity</span></div></div>";
    } else {
        $element_title = get_cert_title("points_game", $points_game_id);
        $user_progress = PointsGame::getNextLevelInfo($user_id, $points_game_id);
        $cert_desc = get_cert_desc("points_game", $points_game_id);
        $tool_content .= "
            <div class='col-12'>
                <div class='card rounded-3 mb-3' style='background-color: #fdfdfd;'>
                    <div class='card-body p-3'>
                        <h2 class='text-heading-h3 mb-3' style='color:#1f2937;'><i class='fa fa-info-circle me-2'></i>".q($element_title)."</h2>
                        <div class='d-flex justify-content-between align-items-center py-2'>
                            <div class='fw-bold' style='color: #4b5563;'><i class='fa-solid fa-star me-2' style='color: #2563eb;'></i>$langPoints</div>
                            <div style='color: #4b5563;'>".$user_progress['current_points']."</div>
                        </div>
                        <hr class='my-0' style='opacity:0.1;'>
                        <div class='d-flex justify-content-between align-items-center py-2'>
                            <div class='fw-bold' style='color: #4b5563;'><i class='fa fa-layer-group me-2' style='color: #2563eb;'></i>$langLevel</div>
                            <div class='lb-star-wrap'><div class='lb-star-icon'></div><span class='lb-star-num'>".($user_progress['current_level_num'] ?? '')."</span></div>
                        </div>";
                        if (!empty($cert_desc)) {
                            $tool_content .= "
                        <hr class='my-0' style='opacity:0.1;'>
                        <div class='py-2'>
                            <div class='fw-bold mb-1' style='color: #4b5563;'><i class='fa-regular fa-file-lines me-2' style='color: #2563eb;'></i>$langDescription</div>
                            <div style='color: #4b5563;'>".q($cert_desc)."</div>
                        </div>";
                        }
        $tool_content .= "
                    </div>
                </div>
            </div>";

        $head_content .= "<style>
            .progress-activity-card {
                border: 1px solid #e5e7eb;
                border-radius: 10px;
                padding: 18px;
                background: #fff;
                height: 100%;
                display: flex;
                flex-direction: column;
                box-shadow: 0 1px 3px rgba(0,0,0,0.07);
                transition: box-shadow 0.2s;
            }
            .progress-activity-card-link:hover .progress-activity-card { box-shadow: 0 4px 16px rgba(0,0,0,0.11); transform: translateY(-1px); }
            .progress-activity-icon {
                width: 44px;
                height: 44px;
                border-radius: 10px;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                color: #fff;
                font-size: 20px;
            }
            .progress-activity-type-label {
                font-size: 12px;
                font-weight: 700;
                color: #9ca3af;
                text-transform: uppercase;
                letter-spacing: 0.06em;
            }
            .progress-activity-name {
                font-size: 15px;
                font-weight: 600;
                color: #1f2937;
                margin: 10px 0 4px;
                flex-grow: 1;
            }
            .progress-activity-criteria { font-size: 13px; color: #6b7280; margin-bottom: 12px; }
            .progress-activity-status {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                padding: 5px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 600;
                margin-top: auto;
                align-self: flex-start;
            }
            .status-completed { border: 1.5px solid #16a34a; color: #16a34a; background: transparent; }
            .progress-activity-criterion-type { font-size: 11px; color: #d1d5db; font-weight: 500; }
            .progress-activity-date { font-size: 11px; color: #9ca3af; }
        </style>";

        $tool_content .= "
        <div class='col-12 mt-4'>
            <div class='card px-lg-4 py-lg-3'>
                <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                    <h2 class='text-heading-h3'>$langAttendanceActivity</h2>
                </div>
                <div class='card-body'>
                    <div class='row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 mt-1'>";
                    foreach ($sql as $user_criterion) {
                        $resource_data = get_resource_details("points_game", $user_criterion->points_game_criterion);
                        $activity_style = get_activity_style($user_criterion->activity_type);
                        $activity_title = q($resource_data['title']);
                        $activity_type_label = q($resource_data['type']);

                        if ($user_criterion->criterion_type == 'onetime'
                            && !empty($user_criterion->operator)
                            && $user_criterion->activity_type != AssignmentSubmitEvent::ACTIVITY) {
                            $op = get_operators();
                            $op_content = $op[$user_criterion->operator];
                            $threshold = $user_criterion->threshold;
                            if (($int = (int)$threshold) == $threshold) {
                                $threshold = $int;
                            }
                            $criteria_text = "$langRubricCrit: $op_content $threshold";
                        } else {
                            $criteria_text = "";
                        }
                        $criteria_html = $criteria_text ? "<div class='progress-activity-criteria'>$criteria_text</div>" : "";
                        $date_str = format_locale_date(strtotime($user_criterion->created));
                        $points_awarded = $user_criterion->points_awarded;

                        $tool_content .= "
                            <div class='col'>
                                <div class='progress-activity-card'>
                                    <div class='d-flex align-items-center gap-3 mb-2'>
                                        <div class='progress-activity-icon' style='background:{$activity_style['color']};'>
                                            <i class='fa {$activity_style['icon']}'></i>
                                        </div>
                                        <span class='progress-activity-type-label'>$activity_type_label</span>
                                    </div>
                                    <div class='progress-activity-name'>$activity_title</div>
                                    $criteria_html
                                    <div class='d-flex justify-content-between align-items-center mt-auto pt-2'>
                                        <div class='progress-activity-status status-completed'>
                                            <i class='fa fa-check-circle'></i> +$points_awarded $langPoints
                                        </div>
                                        <div class='progress-activity-date'>
                                            <i class='fa fa-calendar-o'></i> $date_str
                                        </div>
                                    </div>
                                </div>
                            </div>";
                    }
        $tool_content .= "
                    </div>
                </div>
            </div>
        </div>";
    }
}
