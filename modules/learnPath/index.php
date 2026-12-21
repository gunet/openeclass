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
 *  @file index.php
 *  @author Thanos Kyritsis <atkyritsis@upnet.gr>
 *  based on Claroline version 1.7 licensed under GPL
 *        copyright (c) 2001, 2006 Universite catholique de Louvain (UCL)
 *
 *        original file: learningPathList Revision: 1.56
 *
 *  Claroline authors: Piraux Sebastien <pir@cerdecam.be>
 *                     Lederer Guillaume <led@cerdecam.be>
 *  @description: This file displays the list of all learning paths available
 *                for the course.
 *
 *                Display :
 *                  - Name of tool
 *                  - Introduction text for learning paths
 *                  - (admin of course) link to create new empty learning path
 *                  - (admin of course) link to import (upload) a learning path
 *                  - list of available learning paths
 *                  - (student) only visible learning paths
 *                  - (student) the % of progression into each learning path
 *                  - (admin of course) all learning paths with
 *                  - modify, delete, statistics, visibility and order, options
 */
$require_current_course = TRUE;
$require_help = TRUE;
$helpTopic = "learningpath";

require_once '../../include/baseTheme.php';
require_once 'include/lib/learnPathLib.inc.php';
require_once 'include/lib/fileManageLib.inc.php';
require_once 'include/lib/fileUploadLib.inc.php';
require_once 'modules/admin/modalconfirmation.php';

/* * ** The following is added for statistics purposes ** */
require_once 'include/action.php';
$action = new action();
$action->record(MODULE_ID_LP);
/* * *********************************** */
require_once 'include/log.class.php';
require_once 'include/lib/ai/services/AIService.php';

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_POST['toReorder'])) {
        reorder_table('lp_learnPath', 'course_id', $course_id, $_POST['toReorder'],
            isset($_POST['prevReorder'])? $_POST['prevReorder']: null,
            'learnPath_id', 'rank');
    }
    exit();
}

$style = '';

if (!add_units_navigation(TRUE)) {
    $toolName = $langLearningPaths;
}

/**
 * @brief what the export of a learning path leaves out of its exercises
 * @param int $pathId
 * @return array StandaloneQuizBuilder::analyze() results that have issues, in the order of the path
 */
function lp_export_preflight(int $pathId): array {
    global $course_id;

    require_once 'modules/exercise/StandaloneQuizBuilder.php';

    // the exercise modules the export converts
    $sql = 'SELECT A.`path`
            FROM `lp_rel_learnPath_module` AS LPM
            LEFT JOIN `lp_module` AS M
                   ON LPM.`module_id` = M.`module_id`
            LEFT JOIN `lp_asset` AS A
                   ON M.`startAsset_id` = A.`asset_id`
            WHERE LPM.`learnPath_id` = ?d
            AND M.`course_id` = ?d
            AND M.`contentType` = ?s
            ORDER BY LPM.`parent`, LPM.`rank`';
    $analyzed = [];
    $result = [];
    foreach (Database::get()->queryArray($sql, $pathId, $course_id, CTEXERCISE_) as $module) {
        $exerciseId = intval($module->path);
        if (isset($analyzed[$exerciseId])) {
            continue;
        }
        $analyzed[$exerciseId] = true;
        $analysis = StandaloneQuizBuilder::analyze($exerciseId);
        if ($analysis and $analysis['issues']) {
            $result[] = $analysis;
        }
    }
    return $result;
}

/**
 * @brief dialog listing what the export of a learning path leaves out, with a link that exports anyway
 * @param array $exercises lp_export_preflight() result
 * @param string $confirmUrl export URL that skips the check
 * @return string HTML
 */
function lp_export_preflight_dialog(array $exercises, string $confirmUrl): string {
    global $course_code, $langLpExportCheckIntro, $langLpExportUnsupportedQuestions,
           $langLpExportMalformedQuestions, $langLpExportNoGradable, $langLpExportRandomCriteria,
           $langLpExportRandomSubset, $langLpExportCertainty, $langLpExportDownloadAnyway, $langBack;

    $questionList = function (array $questions): string {
        $typeLegend = new Question();
        $html = '<ul class="mb-0">';
        foreach ($questions as $question) {
            $html .= '<li>' . q($question['title']) . ' (' . q($typeLegend->selectTypeLegend($question['type'])) . ')</li>';
        }
        return $html . '</ul>';
    };

    $html = "<div class='col-12'><p>$langLpExportCheckIntro</p>";
    foreach ($exercises as $exercise) {
        $warnings = $notices = '';
        foreach ($exercise['issues'] as $issue) {
            switch ($issue['code']) {
                case 'unsupported_type':
                    $text = $langLpExportUnsupportedQuestions . $questionList($issue['questions']);
                    break;
                case 'malformed':
                    $text = $langLpExportMalformedQuestions . $questionList($issue['questions']);
                    break;
                case 'no_gradable':
                    $text = $langLpExportNoGradable;
                    break;
                case 'random_criteria':
                    $text = sprintf($langLpExportRandomCriteria, $issue['questions']);
                    break;
                case 'random_subset':
                    $text = sprintf($langLpExportRandomSubset, $issue['shown'], $issue['total']);
                    break;
                case 'certainty':
                    $text = $langLpExportCertainty;
                    break;
                default:
                    continue 2;
            }
            if ($issue['level'] == 'warning') {
                $warnings .= "<div class='mb-1'>$text</div>";
            } else {
                $notices .= "<div class='mb-1'>$text</div>";
            }
        }
        $html .= "<h3 class='mt-4'>" . q($exercise['title']) . "</h3>";
        if ($warnings) {
            $html .= "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><div>$warnings</div></div>";
        }
        if ($notices) {
            $html .= "<div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><div>$notices</div></div>";
        }
    }
    $html .= "<div class='d-flex flex-wrap gap-2 mt-4'>
                <a class='btn submitAdminBtn' href='$confirmUrl'>$langLpExportDownloadAnyway</a>
                <a class='btn cancelAdminBtn' href='index.php?course=$course_code'>$langBack</a>
              </div></div>";
    return $html;
}

// Before an export, tell the teacher what the package leaves out of the path's exercises
$lpExportHeld = false;
if (isset($_GET['cmd']) and in_array($_GET['cmd'], ['export', 'export12', 'exportIMSCP'], true) and isset($_GET['path_id']) and is_numeric($_GET['path_id']) and $is_editor and !isset($_GET['confirm'])) {
    $lpExportIssues = lp_export_preflight(intval($_GET['path_id']));
    if ($lpExportIssues) {
        $lpExportFormats = ['export' => $langExport2004, 'export12' => $langExport12, 'exportIMSCP' => $langExportIMSCP];
        $navigation[] = array('url' => "index.php?course=$course_code", 'name' => $langLearningPaths);
        $pageName = $lpExportFormats[$_GET['cmd']];
        $dialogBox = lp_export_preflight_dialog($lpExportIssues, "index.php?course=$course_code&amp;cmd=$_GET[cmd]&amp;path_id=" . intval($_GET['path_id']) . '&amp;confirm=1');
        $style = 'caution';
        $lpExportHeld = true;
    }
}

if (isset($_GET['cmd']) and $_GET['cmd'] == 'export' and isset($_GET['path_id']) and is_numeric($_GET['path_id']) and $is_editor and !$lpExportHeld) {

    require_once "include/scormExport.inc.php";

    $scorm = new ScormExport(intval($_GET['path_id']));
    if (!$scorm->export()) {
        $dialogBox = '<b>' . $langScormErrorExport . '</b><br />' . "\n" . '<ul>' . "\n";
        foreach ($scorm->getError() as $error) {
            $dialogBox .= '<li>' . $error . '</li>' . "\n";
        }
        $dialogBox .= '<ul>' . "\n";
    }
} // endif $cmd == export

if (isset($_GET['cmd']) and $_GET['cmd'] == 'export12' and isset($_GET['path_id']) and is_numeric($_GET['path_id']) and $is_editor and !$lpExportHeld) {

    require_once "include/scormExport12.inc.php";

    $scorm = new ScormExport(intval($_GET['path_id']));
    if (!$scorm->export()) {
        $dialogBox = '<b>' . $langScormErrorExport . '</b><br />' . "\n" . '<ul>' . "\n";
        foreach ($scorm->getError() as $error) {
            $dialogBox .= '<li>' . $error . '</li>' . "\n";
        }
        $dialogBox .= '<ul>' . "\n";
    }
} // endif $cmd == export12

if (isset($_GET['cmd']) and $_GET['cmd'] == 'exportIMSCP'
        and isset($_GET['path_id']) and is_numeric($_GET['path_id']) and $is_editor and !$lpExportHeld) {

    require_once "include/IMSCPExport.inc.php";

    $imscp = new IMSCPExport(intval($_GET['path_id']), $language);
    if (!$imscp->export()) {
        $dialogBox = '<b>' . $langScormErrorExport . '</b><br />' . "\n" . '<ul>' . "\n";
        foreach ($imscp->getError() as $error) {
            $dialogBox .= '<li>' . $error . '</li>' . "\n";
        }
        $dialogBox .= '<ul>' . "\n";
    }
}

if ($is_editor) {
    $head_content .= "<script type='text/javascript'>
          function confirmation (name)
          {
              if (confirm('" . clean_str_for_javascript($langConfirmDelete) . "' + name + '. ' + '" . $langModuleStillInPool . "'))
                  {return true;}
              else
                  {return false;}
          }
          </script>";
    $head_content .= "<script type='text/javascript'>
          function scormConfirmation (name)
          {
              if (confirm('" . clean_str_for_javascript($langAreYouSureToDeleteScorm) . "' + name + ''))
                  {return true;}
              else
                  {return false;}
          }
          </script>";

    if (isset($_REQUEST['cmd'])) {
        // execution of commands
        switch ($_REQUEST['cmd']) {
            // DELETE COMMAND
            case "delete" :
                if (!resource_belongs_to_progress_data(MODULE_ID_LP, $_GET['del_path_id'])) {
                    $lp_name = deleteLearningPath($_GET['del_path_id']);
                    Log::record($course_id, MODULE_ID_LP, LOG_DELETE, array('name' => $lp_name));
                    Session::flash('message',$langLearnPathDeleted);
                    Session::flash('alert-class', 'alert-success');
                    redirect_to_home_page('modules/learnPath/index.php?course=' . $course_code);
                } else {
                    $tool_content .= "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceBelongsToCert</span></div>";
                }
                break;
            // ACCESSIBILITY COMMAND
            case "mkBlock" :
            case "mkUnblock" :
                $blocking = ($_REQUEST['cmd'] == "mkBlock") ? 'CLOSE' : 'OPEN';
                Database::get()->query("UPDATE `lp_learnPath` SET `lock` = ?s
                    WHERE `learnPath_id` = ?d
                    AND `lock` != ?s
                    AND `course_id` = ?d", $blocking, $_GET['cmdid'], $blocking, $course_id);
                break;
            // VISIBILITY COMMAND
            case "mkVisibl" :
            case "mkInvisibl" :
                $visibility = ($_REQUEST['cmd'] == "mkVisibl") ? 1 : 0;
                if (($_REQUEST['cmd'] == "mkInvisibl") and resource_belongs_to_progress_data(MODULE_ID_LP, $_GET['visibility_path_id'])) {
                    $tool_content .= "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langResourceBelongsToCert</span></div>";
                } else {
                    Database::get()->query("UPDATE `lp_learnPath`
                        SET `visible` = ?d
                        WHERE `learnPath_id` = ?d
                        AND `visible` != ?d
                        AND `course_id` = ?d", $visibility, $_GET['visibility_path_id'], $visibility, $course_id);
                }
                break;
            // CREATE COMMAND
            case "create" :
                // create form sent
                if (isset($_POST["newPathName"]) && $_POST["newPathName"] != "") {
                    // check if name already exists
                    $num = Database::get()->querySingle("SELECT COUNT(`name`) AS count FROM `lp_learnPath`
                        WHERE `name` = ?s
                        AND `course_id` = ?d", $_POST['newPathName'], $course_id)->count;
                    if ($num == 0) { // "name" doesn't already exist
                        // determine the default order of this Learning path
                        $order = 1 + intval(Database::get()->querySingle("SELECT MAX(`rank`) AS max FROM `lp_learnPath` WHERE `course_id` = ?d", $course_id)->max);
                        // create new learning path
                        $lp_id = Database::get()->query("INSERT INTO `lp_learnPath` (`course_id`, `name`, `comment`, `visible`, `rank`)
                            VALUES (?d, ?s, ?s, 1, ?d)", $course_id, $_POST['newPathName'], $_POST['newComment'], $order)->lastInsertID;
                        Log::record($course_id, MODULE_ID_LP, LOG_INSERT, array('id' => $lp_id,
                            'name' => $_POST['newPathName'],
                            'comment' => $_POST['newComment']));
                    } else {
                        $navigation[] = array("url" => "index.php?course=$course_code", "name" => $langLearningPaths);
                        $pageName = $langCreateNewLearningPath;
                        // display error message
                        $dialogBox = "
                        <div class='col-12 mt-3'>
                           <div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langErrorNameAlreadyExists</span></div>
                        </div>";
                        $style = "caution";
                        $dialogBox .= "

                         <div class='col-12'>
                        <div class='form-wrapper form-edit rounded'><form class='form-horizontal' role='form' action='$_SERVER[SCRIPT_NAME]?course=$course_code' method='POST'>

                        <div class='form-group'>
                            <label for='newPathName' class='col-sm-6 control-label-notes'>$langName</label>
                            <div class='col-sm-12'>
                              <input name='newPathName' type='text' class='form-control' id='newPathName'>
                            </div>
                        </div>



                        <div class='form-group mt-4'>
                            <label for='newComment' class='col-sm-6 control-label-notes'>$langDescription</label>
                            <div class='col-sm-12'>
                              <input name='newComment' type='text' class='form-control' id='newComment'>
                            </div>
                        </div>



                        <div class='form-group mt-5'>
                            <div class='col-12 d-flex justify-content-end align-items-center'>
                              <input type='hidden' name='cmd' value='create'>".
                                    form_buttons(array(
                                        array(
                                            'class' => 'submitAdminBtn',
                                            'text' => $langSubmit,
                                            'value' => $langCreate
                                        ),
                                        array(
                                            'class' => 'cancelAdminBtn ms-1',
                                            'href' => "index.php?course=$course_code",
                                        )
                                    ))
                                    ."</div>
                            </div>
                        </form></div></div>";
                    }
                } else { // create form requested
                    $navigation[] = array("url" => "index.php?course=$course_code", "name" => $langLearningPaths);
                    $pageName = $langCreateNewLearningPath;
                    $dialogBox = "<div class='d-lg-flex gap-4 mt-4'>
                        <div class='flex-grow-1'>

                            <div class='form-wrapper form-edit rounded'><form class='form-horizontal' role='form' action='$_SERVER[SCRIPT_NAME]?course=$course_code' method='POST'>

                                <div class='form-group'>
                                    <label for='newPathName' class='col-sm-6 control-label-notes'>$langName <span class='asterisk Accent-200-cl'>(*)</span></label>
                                    <div class='col-sm-12'>
                                    <input name='newPathName' placeholder='$langName' type='text' class='form-control' id='newPathName'>
                                    </div>
                                </div>

                                <div class='form-group mt-4'>
                                    <label for='newComment' class='col-sm-6 control-label-notes'>$langDescription</label>
                                    <div class='col-sm-12'>
                                        <textarea class='form-control' name='newComment' id='newComment' rows='3' placeholder='$langDescription'></textarea>
                                    </div>
                                </div>

                                <div class='form-group mt-5'>
                                    <div class='col-12 d-flex justify-content-end align-items-center'>
                                    <input type='hidden' name='cmd' value='create'>
                                        "
                                            .
                                                form_buttons(array(
                                                    array(
                                                        'class' => 'submitAdminBtn',
                                                        'text' => $langSubmit,
                                                        'value' => $langCreate
                                                    ),
                                                    array(
                                                        'class' => 'cancelAdminBtn ms-1',
                                                        'href' => "index.php?course=$course_code",
                                                    )
                                                ))
                                                .
                                        "

                                    </div>
                                </div>
                            </form>
                        </div></div><div class='d-none d-lg-block'>
                            <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
                        </div>
                    </div>";
                }
                break;
            default:
                break;
        } // end of switch
    } // end of if(isset)
} // end of if


load_js('sortable/Sortable.min.js');
$head_content .= "
    <script>
        $(document).ready(function(){
            if ($('#tosort').length > 0) {
                Sortable.create(tosort,{
                    handle: '.fa-arrows',
                    animation: 150,
                    onEnd: function (evt) {
    
                    var itemEl = $(evt.item);
    
                    var idReorder = itemEl.attr('data-id');
                    var prevIdReorder = itemEl.prev().attr('data-id');
    
                    $.ajax({
                      type: 'post',
                      dataType: 'text',
                      data: {
                              toReorder: idReorder,
                              prevReorder: prevIdReorder,
                            }
                        });
                    }
                });
            }            

            let confirmLpCleanAttemptHref;

            $('#confirmLpCleanAttemptDialog').modal({
                show: false,
                keyboard: false,
                backdrop: 'static'
            });

            $('#confirmLpCleanAttemptDialog').on('show.bs.modal', function (event) {
              confirmLpCleanAttemptHref = $(event.relatedTarget).data('href');
            });

            $('#confirmLpCleanAttemptCancel').click(function() {
                $('#confirmLpCleanAttemptDialog').modal('hide');
            });

            $('#confirmLpCleanAttemptOk').click(function() {
                $('#confirmLpCleanAttemptDialog').modal('hide');
                window.location.href = confirmLpCleanAttemptHref;
            });
        });
    </script>
";

// Display links to create and import a learning path
if ($is_editor) {
    if (isset($dialogBox)) {
        $tool_content .= disp_message_box($dialogBox, $style) . "<br />";
        draw($tool_content, 2, null, $head_content);
        exit;
    } else {
        $action_bar = action_bar(array(
                    array('title' => $langInsert,
                        'url' => "importLearningPath.php?course=$course_code",
                        'icon' => 'fa-upload',
                        'level' => 'primary-label',
                        'button-class' => 'btn-success',
                        'text-class' => 'uploadBTN'),
                    array('title' => $langCreate,
                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;cmd=create",
                        'icon' => 'fa-plus-circle',
                        'level' => 'secondary',
                        'button-class' => 'btn-success'),
                    array('title' => $langAIScormGenerate,
                        'url' => "{$urlAppend}modules/ai/ai_scorm_generate.php?course=$course_code",
                        'icon' => 'fa-magic',
                        'level' => 'primary-label',
                        'button-class' => 'btn-info',
                        'show' => (new AIService($course_id, $uid))->isEnabledForCourse(AI_MODULE_SCORM_GENERATOR)),
                    array('title' => $langTrackAllPathExplanation,
                        'url' => "detailsAll.php?course=$course_code",
                        'icon' => 'fa-line-chart',
                        'level' => 'secondary'),
                    array('title' => $langTrackAllPathExplanationAnalysis,
                        'url' => "detailsAllAnalysis.php?course=$course_code",
                        'icon' => 'fa-line-chart',
                        'level' => 'secondary'),
                    array('title' => $langLearningObjectsInUse,
                        'url' => "modules_pool.php?course=$course_code",
                        'icon' => 'fa-book',
                        'level' => 'secondary')));
        $tool_content .= $action_bar;
    }
} else if ($is_course_reviewer) {
    $action_bar = action_bar(array(
                        array('title' => $langTrackAllPathExplanation,
                            'url' => "detailsAll.php?course=$course_code",
                            'icon' => 'fa-line-chart',
                            'level' => 'primary-label',
                            'button-class' => 'btn-success'),
                        array('title' => $langTrackAllPathExplanationAnalysis,
                            'url' => "detailsAllAnalysis.php?course=$course_code",
                            'icon' => 'fa-line-chart',
                            'level' => 'primary-label',
                            'button-class' => 'btn-success')
                    ));
    $tool_content .= $action_bar;
}

$head_content .= "<link href='" . $urlAppend . "js/bundle/uppy.min.css' rel='stylesheet' />";
$tool_content .= "
    <script>
        let isUppyLoaded = false;
        let uploadErrorMessage = '';

        function renderUploadNotice(message, type) {
            let container = document.getElementById('lpUploadNotices');
            if (!container) {
                return;
            }
            container.innerHTML = '';
            if (!message) {
                return;
            }
            let alert = document.createElement('div');
            alert.className = 'alert alert-' + type;
            let icon = document.createElement('i');
            icon.className = type === 'success' ? 'fa-solid fa-circle-check fa-lg' : 'fa-solid fa-circle-xmark fa-lg';
            let text = document.createElement('span');
            text.style.whiteSpace = 'pre-line';
            text.textContent = message;
            alert.appendChild(icon);
            alert.appendChild(text);
            container.appendChild(alert);
        }

        async function loadUppy() {
            try {
                const { Uppy, Dashboard, XHRUpload, English, French, German, Italian, Spanish, Greek } = await import('" . $urlAppend . "js/bundle/uppy.js');

                const locale_map = {
                  'de': German,
                  'el': Greek,
                  'en': English,
                  'es': Spanish,
                  'fr': French,
                  'it': Italian,
                }

                const uppy = new Uppy({
                    autoProceed: false,
                    restrictions: {
                        maxFileSize: " . parseSize(ini_get('upload_max_filesize')) . ",
                        maxTotalFileSize: " . fileUploadMaxSize() . ",
                        allowedFileTypes: ['.zip'],
                        maxNumberOfFiles: 1
                    }
                })

                uppy.use(Dashboard, {
                    target: '#uppy',
                    inline: true,
                    showProgressDetails: true,
                    proudlyDisplayPoweredByUppy: false,
                    height: 500,
                    thumbnailWidth: 100,
                    locale: locale_map['" . $language . "'] || English,
                })

                let uploadPath = '" . $urlAppend . "modules/learnPath/importLearningPath.php?course=" . $course_code . "';

                let replaceIdInput = document.querySelector('input[name=\"replace_id\"]');
                let replaceId = replaceIdInput ? replaceIdInput.value : '';

                uppy.setMeta({
                    uploadPath: uploadPath,
                    token: '" . $_SESSION['csrf_token'] . "',
                    replace_id: replaceId 
                });

                uppy.use(XHRUpload, {
                    endpoint: '" . $urlAppend . "modules/learnPath/importLearningPath.php?course=" . $course_code . "',
                    formData: true,
                    fieldName: 'uploadedPackage', 
                    method: 'POST',
                    headers: {

                    },
                    allowedMetaFields: [
                        'XHRUpload',
                        'uploadPath',
                        'token',
                        'replace_id' 
                    ],
                    shouldRetry: () => false,
                    // on a failed response the body is discarded, so keep the message the server sent
                    onAfterResponse: (xhr) => {
                        if (xhr.status >= 200 && xhr.status < 300) {
                            return;
                        }
                        try {
                            uploadErrorMessage = JSON.parse(xhr.responseText).message || '';
                        } catch (e) {
                            uploadErrorMessage = '';
                        }
                    }
                })

                uppy.setMeta({
                    uploadPath: '" . $urlAppend . "modules/learnPath/importLearningPath.php?course=" . $course_code . "',
                    XHRUpload: true,
                });

                uppy.on('file-added', (file) => {
                  //  console.log('File added:', file)
                })

                uppy.on('upload-error', (file, error) => {
                    renderUploadNotice(uploadErrorMessage || error.message, 'danger');
                })

                uppy.on('complete', (result) => {
                    if (result.failed.length > 0) {
                        // the reason is already rendered by upload-error, stay here to allow a retry
                        return;
                    }
                    // the server queued the success message as a flash, the target page renders it
                    window.location.href = '" . documentBackLink('') . "';
                })
                
                isUppyLoaded = true;
                
            } catch (error) {
                console.log(error);
                isUppyLoaded = false;
            }
        }

        $(document).ready(function(){
            loadUppy();

            $('.uploadBTN').on('click', function(event) {
                event.preventDefault();
                if (!isUppyLoaded) {
                    console.log('Uppy not loaded');
                } else {
                    $('.drag_and_drop_container').toggleClass('d-none');
                }
            });
        });
    </script>
";

$tool_content .= "<div class='col-12' id='lpUploadNotices'></div>";
$tool_content .= "<div class='col-12 drag_and_drop_container d-none mb-3'><div id='uppy'></div></div>";

// check if there are learning paths available
$l = Database::get()->querySingle("SELECT COUNT(*) AS count FROM `lp_learnPath` WHERE `course_id` = ?d", $course_id)->count;
if ($l == 0) {
    $tool_content .= "
                      <div class='col-12'>
                        <div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoLearningPath</span></div>
                      </div>";
    draw($tool_content, 2, null, $head_content);
    exit();
}


$tool_content .= "
<div class='table-responsive'>
    <table class='table-default'>
    <thead class='list-header'>
    <tr>
      <th>$langLearningPaths</th>
      <th>$langType</th>";

if ($is_editor) {
    // Titles for teachers
    $tool_content .= "<th aria-label='$langSettingSelect'></th>";
} elseif ($uid) {
    // display progression only if user is not teacher && not anonymous
    $tool_content .= "<th>$langTotalTimeSpent</th>
                      <th>$langProgress</></th>
                      <th>$langScore</></th>";
}
// close title line
$tool_content .= "</tr></thead><tbody id='tosort'>";

// display invisible learning paths only if user is courseAdmin
if ($is_editor) {
    $visibility = "";
} else {
    $visibility = " AND LP.`visible` = 1 ";
}
// check if user is anonymous
if ($uid) {
    $uidCheckString = "AND UMP.`user_id` = " . intval($uid);
} else { // anonymous
    $uidCheckString = "AND UMP.`user_id` IS NULL ";
}

// list available learning paths
$sql = "SELECT MIN(LP.name) AS name, MIN(LP.comment) AS lp_comment,
               MIN(UMP.`raw`) AS minRaw,
               MIN(LP.`lock`) AS `lock`, MIN(LP.visible) AS visible,
               MIN(LP.learnPath_id) AS learnPath_id,
               MAX(UMP.`suspend_data`) AS suspend_data
           FROM `lp_learnPath` AS LP
     LEFT JOIN `lp_rel_learnPath_module` AS LPM
            ON LPM.`learnPath_id` = LP.`learnPath_id`
     LEFT JOIN `lp_user_module_progress` AS UMP
            ON UMP.`learnPath_module_id` = LPM.`learnPath_module_id`
            $uidCheckString
         WHERE 1=1
             $visibility
         AND LP.`course_id` = ?d
      GROUP BY LP.`learnPath_id`, LP.`course_id`
      ORDER BY LP.`rank`";

$result = Database::get()->queryArray($sql, $course_id);

// used to know if the down array (for order) has to be displayed
$LPNumber = count($result);

$iterator = 1;

$is_blocked = false;
$allow = false;
$ind = 0;
$globaltime = "00:00:00";
$total_lpProgress = 0;
foreach ($result as $list) { // while ... learning path list
    if ($list->visible == 0) {
        if ($is_editor) {
            $style = " class='not_visible'";
        } else {
            continue; // skip the display of this file
        }
    } else {
        $style = '';
    }

    $tool_content .= "<tr " . $style . " data-id='$list->learnPath_id'>";
    //Display current learning path name
    if (!$is_blocked) {
        // locate 1st module of current learning path
        $modulessql = "SELECT M.`module_id`, M.`contentType`
                FROM (`lp_module` AS M,
                      `lp_rel_learnPath_module` AS LPM)
                WHERE M.`module_id` = LPM.`module_id`
                  AND LPM.`learnPath_id` = ?d
                  AND M.`contentType` <> ?s
                  AND M.`course_id` = ?d
                ORDER BY LPM.`rank` ASC";
        $resultmodules = Database::get()->queryArray($modulessql, $list->learnPath_id, CTLABEL_, $course_id);

        $susp_button = "";
        if ($list->suspend_data) {
            $susp_button = "<span class='ps-2'>
                    <a data-href='viewer.php?course=$course_code&amp;path_id=" . $list->learnPath_id . "&amp;module_id=" . $resultmodules[0]->module_id . "&amp;cleanattempt=on' data-bs-toggle='modal' data-bs-target='#confirmLpCleanAttemptDialog'>
                    <span class='fa fa-repeat' data-bs-toggle='tooltip' data-bs-placement='top' title='$langLearningPathCleanAttempt'></span></a>
                    </span>";
        }

        if(!$is_editor) { // student
            $play_button = "<span class='ps-2'><a href='learningPath.php?course=".$course_code."&amp;path_id=".$list->learnPath_id."'><span class='fa fa-line-chart' data-bs-toggle='tooltip' data-bs-placement='top' title='$langLearningPathData'></span></a></span>";
            if (count($resultmodules) > 0) { // If there are modules
                $play_url = "<a href='viewer.php?course=$course_code&amp;path_id=" . $list->learnPath_id . "&amp;module_id=" . $resultmodules[0]->module_id . "'>" . htmlspecialchars($list->name) . "</a>";
            } else { // If there are no modules
                $play_url = htmlspecialchars($list->name);
            }
        } else { //  admin
            $play_button = "";
            if (count($resultmodules) > 0) { // If there are modules
                $play_url = "<a href='viewer.php?course=$course_code&amp;path_id=" . $list->learnPath_id . "&amp;module_id=" . $resultmodules[0]->module_id . "'>" . htmlspecialchars($list->name) . "</a>";
            } else {
                $play_url = htmlspecialchars($list->name);
            }
        }

        $tool_content .= "<td><div><strong>$play_url</strong>$play_button$susp_button";
        $tool_content .= "
                    </div>
                <div class='mt-2'><p>" . q($list->lp_comment) . "<p></div>
            </td><td>" . (((count($resultmodules) > 0) && $resultmodules[0]->contentType === "SCORM") ? $langAltScorm : $langLearnPath) . "</td>";


        // --------------TEST IF FOLLOWING PATH MUST BE BLOCKED------------------
        // ---------------------(MUST BE OPTIMIZED)------------------------------
        // step 1. find the last visible module of the current learning path in DB

        $blocksql = "SELECT `learnPath_module_id`
                     FROM `lp_rel_learnPath_module`
                     WHERE `learnPath_id` = ?d
                     AND `visible` = 1
                     ORDER BY `rank` DESC
                     LIMIT 1";
        $resultblock = Database::get()->queryArray($blocksql, $list->learnPath_id);

        // step 2. see if there is a user progression in db concerning this module of the current learning path
        $number = count($resultblock);
        if ($number != 0) {
            $listblock = $resultblock[0];
            $blocksql2 = "SELECT `credit`
                          FROM `lp_user_module_progress`
                          WHERE `learnPath_module_id`= ?d
                          AND `learnPath_id` = ?d
                          AND `user_id` = ?d";
            $resultblock2 = Database::get()->queryArray($blocksql2, $listblock->learnPath_module_id, $list->learnPath_id, $uid);
            $moduleNumber = count($resultblock2);
        } else {
            $moduleNumber = 0;
        }

        //2.1 no progression found in DB
            if (($moduleNumber == 0) && ( isset($result[$ind]) && ($result[$ind]->lock == 'CLOSE'))) {
                //must block next path because last module of this path never tried!
                if ($uid) {
                    $is_blocked = true;
                } else { // anonymous : don't display the modules that are unreachable
                    $iterator++; // trick to avoid having the "no modules" msg to be displayed
                    break;
                }
            }

            //2.2. deal with progression found in DB if at leats one module in this path
            if ($moduleNumber != 0) {
                $listblock2 = $resultblock2[0];
                if (($listblock2->credit == "NO-CREDIT") && (isset($result[$ind]) && $result[$ind]->lock == 'CLOSE')) {
                    //must block next path because last module of this path not credited yet!
                    if ($uid) {
                        $is_blocked = true;
                    } else { // anonymous : don't display the modules that are unreachable
                        break;
                    }
                }
            }

    } else {  //else of !$is_blocked condition , we have already been blocked before, so we continue beeing blocked : we don't display any links to next paths any longer
        if (!$is_editor) {
            $tool_content .= "<td><a href='javascript:void(0)' class='restrict_learn_path' data-bs-toggle='modal' data-bs-target='#restrictlp'>".htmlspecialchars($list->name)."</a>"/* .$list['minRaw'] */ . "<span class='float-end'><i class='fa fa-minus-circle' style='font-size:20px';></i></span></td>";
        } else { // if is editor he can access the learning path even if it is restricted
            $tool_content .= "<td><a href='learningPath.php?course=".$course_code."&amp;path_id=".$list->learnPath_id."'>" . htmlspecialchars($list->name) . "</a><span class='float-end'><i class='fa fa-minus-circle' style='font-size:20px';></i>&nbsp;&nbsp;$play_button</span></td>";
        }
    }

    // DISPLAY ADMIN LINK-----------------------------------------------------------
    if ($is_editor) {
        // 5 administration columns
        // LOCK link

        $is_real_dir = is_dir(realpath($webDir . "/courses/" . $course_code . "/scormPackages/path_" . $list->learnPath_id));

        $lp_menu = array(
            array('title' => $langEditChange,
                'url' => "learningPathAdmin.php?course=$course_code&amp;path_id=" . $list->learnPath_id,
                'icon' => 'fa-edit'),
            array('title' => !$list->visible == 0 ? $langViewHide : $langViewShow,
                'url' => !$list->visible == 0 ? $_SERVER['SCRIPT_NAME'] . "?course=$course_code&amp;cmd=mkInvisibl&amp;visibility_path_id=" . $list->learnPath_id : $_SERVER['SCRIPT_NAME'] . "?course=$course_code&amp;cmd=mkVisibl&amp;visibility_path_id=" . $list->learnPath_id,
                'icon' => !$list->visible == 0 ? 'fa-eye-slash' : 'fa-eye'),
            array('title' => $list->lock == 'OPEN' ? $langBlock : $langNoBlock,
                'url' => $list->lock == 'OPEN' ? $_SERVER['SCRIPT_NAME'] . "?course=$course_code&amp;cmd=mkBlock&amp;cmdid=" . $list->learnPath_id : $_SERVER['SCRIPT_NAME'] . "?course=$course_code&amp;cmd=mkUnblock&amp;cmdid=" . $list->learnPath_id,
                'icon' => $list->lock == 'OPEN' ? 'fa-minus-circle' : 'fa-play-circle',
                'show' => !($ind == 1)),
            array('title' => $langTracking,
                'url' => "details.php?course=$course_code&amp;path_id=" . $list->learnPath_id,
                'icon' => 'fa-line-chart'),
            array('title' => $langExport2004,
                'url' => $_SERVER['SCRIPT_NAME'] . '?course=' . $course_code . '&amp;cmd=export&amp;path_id=' . $list->learnPath_id,
                'icon' => 'fa-download'),
            array('title' => $langExport12,
                'url' => $_SERVER['SCRIPT_NAME'] . '?course=' . $course_code . '&amp;cmd=export12&amp;path_id=' . $list->learnPath_id,
                'icon' => 'fa-download'),
            array('title' => $langExportIMSCP,
                'url' => $_SERVER['SCRIPT_NAME'] . '?course=' . $course_code . '&amp;cmd=exportIMSCP&amp;path_id=' . $list->learnPath_id,
                'icon' => 'fa-download')
        );

        if ($is_real_dir) {
            $lp_menu[] =
                array('title' => $langReplace,
                    'url' => "importLearningPath.php?course=" . $course_code . "&amp;replace_id=" . $list->learnPath_id,
                    'icon' => 'fa-xmark',
                    'confirm' => ($langAreYouSureToReplaceScorm . " \"" . $list->name) . "\"",
                    'confirm_title' => $langConfirmReplace,
                    'confirm_button' => $langReplace
                );
        }

        $lp_menu[] =
            array('title' => $langDelete,
                'url' => $_SERVER['SCRIPT_NAME'] . "?course=$course_code&amp;cmd=delete&amp;del_path_id=" . $list->learnPath_id,
                'icon' => 'fa-xmark',
                'class' => 'delete',
                'confirm' => $is_real_dir ? ($langAreYouSureToDeleteScorm . " \"" . $list->name) . "\"" : $langDelete);

        $tool_content .= "<td class='option-btn-cell text-end'>
                            <div class='d-flex justify-content-end align-items-center gap-2'>
                                <div class='reorder-btn'>
                                    <span class='fa fa-arrows' style='cursor: pointer;'></span>
                                </div>
                                <div>" .
                                    action_button($lp_menu) .
                                "</div>
                            </div>
                        </td>";
    } elseif ($uid) {
        list($lpProgress, $lpTotalTime, $lpTotalStarted, $lpTotalAccessed, $lpTotalStatus, $lpAttemptsNb, $lpScore, $lpScoreMax) = get_learnPath_progress_details($list->learnPath_id, $uid);
        $total_lpProgress += $lpProgress;
        // time
        if (!empty($lpTotalTime)) {
            $globaltime = addScormTime($globaltime, $lpTotalTime);
        }
        $lpDisplay = format_lp_progress_display($lpAttemptsNb, $lpTotalTime, $lpProgress, $lpScore, $lpScoreMax);

        $tool_content .= "<td style='width: 15%;'>" . $lpDisplay['time'] . "</td>";
        $tool_content .= "<td style='width: 15%;'>" . $lpDisplay['progress_html'] . "</td>";
        $tool_content .= "<td>" . $lpDisplay['score'] . "</td>";
    }

    $tool_content .= "</tr>";
    $iterator++;
    $ind++;
} // end while

if (!$is_editor && $iterator != 1 && $uid) {
    if ($globaltime === "00:00:00") {
        $globaltime = "";
    }
    // add a blank line between module progression and global progression
    $total = round($total_lpProgress / ($iterator - 1));
    $tool_content .= "
    <tr>
      <td class='text-start'><strong>$langTotal</strong>:</td>
      <td></td>
      <td class='text-start'><strong>$globaltime</strong:</td>
      <td>" . (($total <= 0) ? "-" : disp_progress_bar($total, 1)) . "</td>
      <td></td>
    </tr>";
}
$tool_content .= "</tbody></table></div>";
$tool_content .= "<div class='modal fade' id='restrictlp' tabindex='-1' role='dialog' aria-hidden='true'>
  <div class='modal-dialog'>
    <div class='modal-content'>
      <div class='modal-body'>".
        $langRestrictedLPath
      ."</div>
      <div class='modal-footer'>
        <button type='button' class='btn cancelAdminBtn' data-bs-dismiss='modal'>Close</button>
      </div>
    </div>
  </div>
</div>";
$tool_content .= modalConfirmation('confirmLpCleanAttemptDialog', 'confirmLpCleanAttemptLabel', $langConfirmLpCleanAttemptTitle, $langConfirmLpCleanAttemptBody, 'confirmLpCleanAttemptCancel', 'confirmLpCleanAttemptOk');

draw($tool_content, 2, null, $head_content);
