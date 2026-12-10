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

/* ===========================================================================
  learningPath.php
  @authors list: Thanos Kyritsis <atkyritsis@upnet.gr>

  based on Claroline version 1.7 licensed under GPL
  copyright (c) 2001, 2006 Universite catholique de Louvain (UCL)

  original file: learningPath.php Revision: 1.30

  Claroline authors: Piraux Sebastien <pir@cerdecam.be>
  Lederer Guillaume <led@cerdecam.be>
  ==============================================================================
  @Description: This script displays the contents of a learning path to
  a user and his progress. If the user is anonymous the
  progress is not displayed at all.

  @Comments:
  ==============================================================================
 */

$require_current_course = TRUE;

require_once '../../include/baseTheme.php';
require_once 'include/lib/learnPathLib.inc.php';
require_once 'include/lib/fileDisplayLib.inc.php';

/* * ** The following is added for statistics purposes ** */
require_once 'include/action.php';
$action = new action();
$action->record(MODULE_ID_LP);
/* * *********************************** */

if (isset($_GET['unit'])) {
    $unit = $_SESSION['unit'] = intval($_GET['unit']);
}

if (isset($_GET['path_id'])) {
    $path_id = $_SESSION['path_id'] = intval($_GET['path_id']);
} elseif ((!isset($_SESSION['path_id']) || $_SESSION['path_id'] == '')) {
    // if path id not set, redirect user to the list of learning paths
    header("Location: ./index.php?course=$course_code");
    exit();
}

$lp = Database::get()->querySingle("SELECT name, visible FROM lp_learnPath WHERE learnPath_id = ?d AND `course_id` = ?d", $_SESSION['path_id'], $course_id);
$toolName = $langTracking;
if (!add_units_navigation(true)) {
    $navigation[] = array("url" => "index.php?course=$course_code", "name" => $langLearningPaths);
}

// permissions (only for the view-mode, there is nothing to edit here )
if ($is_editor) {
    // if the fct return true it means that user is a course manager and than view mode is set to COURSE_ADMIN
    header("Location: {$urlAppend}modules/learningPath/learningPathAdmin.php?course=$course_code&path_id=" . $_SESSION['path_id']);
    exit();
} else {
    if ($lp->visible == 0) {
        // if the learning path is invisible, don't allow users in it
        header("Location: ./index.php?course=$course_code");
        exit();
    }

    // check for blocked learning path
    $lps = Database::get()->querySingle("SELECT `learnPath_id`, `rank` FROM lp_learnPath
        WHERE learnPath_id = ?d AND course_id = $course_id ORDER BY `rank`", $_SESSION['path_id']);
    $lpaths = Database::get()->queryArray("SELECT `learnPath_id`, `lock` FROM lp_learnPath WHERE course_id = ?d AND `rank` < ?d", $course_id, $lps->rank);
    foreach ($lpaths as $lp) {
        if ($lp->lock == 'CLOSE') {
            $prog = get_learnPath_progress($lp->learnPath_id, $_SESSION['uid']);
            if ($prog != 0 and !isset($unit)) {
               header("Location: ./index.php?course=$course_code");
            }
        }
    }
}

// main page
if ($uid) {
    $uidCheckString = "AND UMP.`user_id` = " . intval($uid);
    // list($bestAttempt, $bestProgress) = get_learnPath_bestAttempt_progress($_SESSION['path_id'], $uid);
    // $uidCheckString .= " AND UMP.`attempt` = " . intval($bestAttempt);
} else { // anonymous
    $uidCheckString = "AND UMP.`user_id` IS NULL ";
}

$sql = "SELECT
    MAX(LPM.`learnPath_module_id`) as learnPath_module_id,
    MAX(LPM.`parent`) as parent,
    MAX(LPM.`lock`) as `lock`,
    MAX(M.`module_id`) as module_id,
    MAX(M.`contentType`) as contentType,
    MAX(M.`name`) as name,
    MAX(UMP.`lesson_status`) as lesson_status,
    MAX(UMP.`raw`) as raw,
    MAX(UMP.`scoreMax`) as scoreMax,
    MAX(UMP.`credit`) as credit,
    MAX(A.`path`) as path
        FROM (`lp_module` AS M,
    `lp_rel_learnPath_module` AS LPM)
     LEFT JOIN `lp_user_module_progress` AS UMP
             ON UMP.`learnPath_module_id` = LPM.`learnPath_module_id`
             " . $uidCheckString . "
     LEFT JOIN `lp_asset` AS A
            ON M.`startAsset_id` = A.`asset_id`
          WHERE LPM.`module_id` = M.`module_id`
            AND LPM.`learnPath_id` = ?d
            AND LPM.`visible` = 1
            AND LPM.`module_id` = M.`module_id`
            AND M.`course_id` = ?d
       GROUP BY LPM.`module_id`
       ORDER BY MIN(LPM.`rank`)";

$fetchedList = Database::get()->queryArray($sql, $_SESSION['path_id'], $course_id);

if (isset($_GET['unit'])) {
    $tool_content .= action_bar(array(
        array('title' => $langBack,
            'url' => "index.php?course=$course_code&id=$_GET[unit]",
            'icon' => 'fa-reply',
            'level' => 'primary'
        )
    ),false);
}

if (count($fetchedList) == 0) {
    $tool_content .= "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoModule</span></div>";
    add_units_navigation();
    draw($tool_content, 2);
    exit();
}

$extendedList = array();
$modar = array();
foreach ($fetchedList as $module) {
    $modar['learnPath_module_id'] = $module->learnPath_module_id;
    $modar['parent'] = $module->parent;
    $modar['lock'] = $module->lock;
    $modar['module_id'] = $module->module_id;
    $modar['contentType'] = $module->contentType;
    if (empty($module->name) and $module->contentType == 'LINK') {
        $modar['name'] = $module->path;
    } else {
        $modar['name'] = $module->name;
    }
    $modar['lesson_status'] = $module->lesson_status;
    $modar['raw'] = $module->raw;
    $modar['scoreMax'] = $module->scoreMax;
    $modar['credit'] = $module->credit;
    $modar['path'] = $module->path;
    $extendedList[] = $modar;
}

// build the array of modules
// build_element_list return a multi-level array, where children is an array with all nested modules
// build_display_element_list return an 1-level array where children is the deep of the module
$flatElementList = build_display_element_list(build_element_list($extendedList, 'parent', 'learnPath_module_id'));

$is_blocked = false;
$first_blocked = false;
$moduleNb = 0;

// look for maxDeep
$maxDeep = 1; // used to compute colspan of <td> cells
for ($i = 0; $i < sizeof($flatElementList); $i++) {
    if ($flatElementList[$i]['children'] > $maxDeep) {
        $maxDeep = $flatElementList[$i]['children'];
    }
}

/* ================================================================
  OUTPUT STARTS HERE
  ================================================================ */
// learning path title and comments
$tool_content .= "<div class='card panelCard card-default px-lg-4 py-lg-3'>";
$tool_content .= display_learn_path_title($path_id);
$tool_content .= "</div>";
// --------------------------- module table header --------------------------
$tool_content .= "<div class='table-responsive'>";
$tool_content .= "<table class='table-default'>";
$tool_content .= "<thead><tr class='list-header'><th colspan='" . ($maxDeep + 2) . "'><div class='align-left'><strong>" . $langLearningPathStructure . "</strong></div></th>";

// show only progress column for authenticated users
if ($uid) {
    $tool_content .= "<th>$langTotalTimeSpent</th>
                      <th>$langProgress</th>
                      <th>$langScore</th>";
}

$tool_content .= "</tr></thead>";

// ------------------ module table list display -----------------------------------
// Per-module stats for the current user, across all attempts:
// time is the sum over all attempts, progress and score from best attempt.
$moduleStats = [];
if ($uid) {
    $umpRows = Database::get()->queryArray("SELECT UMP.`learnPath_module_id`, UMP.`total_time`, UMP.`raw`,
                UMP.`scoreMax`, UMP.`lesson_status`, UMP.`progress_measure`, M.`contentType`
           FROM `lp_user_module_progress` AS UMP
           JOIN `lp_rel_learnPath_module` AS LPM ON LPM.`learnPath_module_id` = UMP.`learnPath_module_id`
           JOIN `lp_module` AS M ON M.`module_id` = LPM.`module_id`
          WHERE UMP.`user_id` = ?d
            AND LPM.`learnPath_id` = ?d", $uid, $_SESSION['path_id']);
    foreach ($umpRows as $row) {
        $id = $row->learnPath_module_id;
        if (!isset($moduleStats[$id])) {
            $moduleStats[$id] = ['seconds' => 0, 'progress' => 0, 'score' => null];
        }
        $moduleStats[$id]['seconds'] += scormTimeToSeconds($row->total_time);

        // a row's progress: the highest of progress_measure, score ratio, and SCORM completion
        $progress = 0;
        if (!is_null($row->progress_measure)) {
            $progress = $row->progress_measure * 100;
        }
        if ($row->scoreMax > 0) {
            $ratio = max(0, round($row->raw / $row->scoreMax * 100));
            $progress = max($progress, $ratio);
            $moduleStats[$id]['score'] = max($moduleStats[$id]['score'] ?? 0, $ratio);
        }
        if ($row->contentType == CTSCORM_ && $row->scoreMax <= 0 && in_array($row->lesson_status, ['COMPLETED', 'PASSED'])) {
            $progress = 100;
        }
        $moduleStats[$id]['progress'] = max($moduleStats[$id]['progress'], min(100, round($progress)));
    }
}

foreach ($flatElementList as $module) {

    // display the current module name (and link if allowed)
    $spacingString = "";
    for ($i = 0; $i < $module['children']; $i++) {
        $spacingString .= "<td width='5'>&nbsp;</td>";
    }
    $colspan = ($maxDeep - $module['children'] + 1)+1;
    $tool_content .= "<tr>" . $spacingString . "
      <td colspan='" . $colspan . "'>";

    //-- if chapter head
    if ($module['contentType'] == CTLABEL_) {
        $tool_content .= '<strong>' . htmlspecialchars($module['name']) . '</strong>' . "";
    }
    //-- if user can access module
    elseif (!$is_blocked) {
        if ($module['contentType'] == CTEXERCISE_) {
            $moduleImg = 'fa-square-pen';
        } else if ($module['contentType'] == CTLINK_) {
            $moduleImg = "fa-link";
        } else if ($module['contentType'] == CTCOURSE_DESCRIPTION_) {
            $moduleImg = "fa-info-circle";
        } else if ($module['contentType'] == CTMEDIA_ || $module['contentType'] == CTMEDIALINK_) {
            $moduleImg = "fa-film";
        } else {
            $moduleImg = choose_image(basename($module['path']));
        }

        $contentType_alt = selectAlt($module['contentType']);
        $tool_content .= "<span>" . icon($moduleImg, $contentType_alt) . "</span>&nbsp;";
        if (isset($_GET['unit'])) {
            $tool_content .= "<a href='../units/view.php?course=$course_code&amp;res_type=lp&amp;unit=$unit&amp;path_id=" . intval($_SESSION['path_id']) . "&amp;module_id=$module[module_id]'>" . q($module['name']) . "</a>";
        } else {
            $tool_content .= "<a href='viewer.php?course=$course_code&amp;path_id=" . intval($_SESSION['path_id']) . "&amp;module_id=$module[module_id]'>" . q($module['name']) . "</a>";
        }

        // a module ALLOW access to the following modules if
        // document module : credit == CREDIT || lesson_status == 'completed'
        // exercise module : credit == CREDIT || lesson_status == 'passed'
        // scorm module : credit == CREDIT || lesson_status == 'passed'|'completed'

        if (($module['lock'] == 'CLOSE')
            and ($module['credit'] != 'CREDIT'
            or ($module['lesson_status'] != 'COMPLETED' and $module['lesson_status'] != 'PASSED')))
            {
                $is_blocked = true; // the following modules will be unlinked
            }
    } else { //-- user is blocked by previous module, don't display link
        if ($module['contentType'] == CTEXERCISE_) {
            $moduleImg = 'fa-square-pen';
        } else if ($module['contentType'] == CTLINK_) {
            $moduleImg = "fa-link";
        } else if ($module['contentType'] == CTCOURSE_DESCRIPTION_) {
            $moduleImg = "fa-info-circle";
        } else if ($module['contentType'] == CTMEDIA_ || $module['contentType'] == CTMEDIALINK_) {
            $moduleImg = "fa-film";
        } else {
            $moduleImg = choose_image(basename($module['path']));
        }

        $tool_content .= "<span>" . icon($moduleImg, $contentType_alt) . "</span>" . q($module['name']);
    }

    $path_id = intval($_SESSION['path_id']);
    if (isset($_GET['unit'])) {
        $detailsUrl = $urlAppend . "modules/units/view.php?course=$course_code&amp;res_type=lp_details&amp;path_id=$path_id&amp;unit=$unit";
    } else {
        $detailsUrl = "detailsUserPath.php?course=$course_code&amp;uInfo=$uid&amp;path_id=$path_id";
    }
    $tool_content .= "<span class='ps-2'><a href='$detailsUrl'><span class='fa fa-line-chart' data-bs-toggle='tooltip' data-bs-placement='top' title='$langDetails'></span></a></span>";
    $tool_content .= "</td>";

    if ($uid && ($module['contentType'] != CTLABEL_)) {
        // display actions for current module (taking into consideration blocked modules)
//        if (!$is_blocked || !$first_blocked) {
//            $tool_content .= "<td width='18'><a href=\"module.php?course=$course_code&amp;module_id=" . $module['module_id'] . "\">" . icon('fa-line-chart', $langLearningObjectData) . "</a></td>";
//        } else {
//            $tool_content .= "<td></td>";
//        }
//        if ($is_blocked) {
//            $first_blocked = true;
//        }

        // display this module's own time, progress and score
        $stats = $moduleStats[$module['learnPath_module_id']] ?? null;
        if ($stats) {
            $tool_content .= "<td>" . seconds_to_scorm_time($stats['seconds']) . "</td>";
            $tool_content .= "<td>" . ($stats['progress'] > 0 ? disp_progress_bar($stats['progress'], 1) : '-') . "</td>";
            $tool_content .= "<td>" . (is_null($stats['score']) ? '-' : $stats['score'] . '%') . "</td>";
        } else { // never visited
            $tool_content .= "<td>-</td><td>-</td><td>-</td>";
        }
    }
    elseif ($uid && $module['contentType'] == CTLABEL_) {
        $tool_content .= '<td>&nbsp;</td>';
    }
    if ($module['contentType'] != CTLABEL_) {
        $moduleNb++; // increment number of modules used to compute global progression except if the module is a title
    }
    $tool_content .= "</tr>";
}


if ($uid && $moduleNb > 0) {
    // path totals, computed once (using the same source as the learning paths list and the reports)
    list($lpProgress, $lpTotalTime, $lpTotalStarted, $lpTotalAccessed, $lpTotalStatus, $lpAttemptsNb, $lpScore, $lpScoreMax) = get_learnPath_progress_details($_SESSION['path_id'], $uid);
    $lpDisplay = format_lp_progress_display($lpAttemptsNb, $lpTotalTime, $lpProgress, $lpScore, $lpScoreMax);
    $globalTime = ($lpTotalTime === "00:00:00") ? "" : $lpTotalTime;

    $tool_content .= "<tr><td class='px-2' colspan='" . ($maxDeep + 2) . "'><strong>$langTotal</strong></td>
                          <td>" . q($globalTime) . "</td>
                          <td>" . disp_progress_bar(round($lpProgress), 1) . "</td>
                          <td>" . $lpDisplay['score'] . "</td>
                      </tr>";
}
$tool_content .= "</table></div>";
draw($tool_content, 2);
