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
 * @file ai_scorm_generate.php
 * @brief Create a SCORM 1.2 or 2004 package from a PDF or PowerPoint document with AI
 * (see AIScormGeneratorService), to import as a learning path or download.
 *
 * The work in progress is kept in the session, in $_SESSION['ai_scorm'][$course_id]:
 * - no work: choice of the document and the options -> outline
 * - step 'outline': the teacher corrects the outline -> units
 * - step 'units': the units are written one by one with AJAX requests, then the
 *   package is made and imported or downloaded
 */

$require_current_course = true;
$require_editor = true;
$require_help = true;
$helpTopic = 'learningpath';

require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/services/AIScormGeneratorService.php';
require_once 'include/lib/forcedownload.php';

$toolName = $langLearningPaths;
$pageName = $langAIScormGenerator;
$navigation[] = array('url' => "{$urlAppend}modules/learnPath/index.php?course=$course_code", 'name' => $langLearningPaths);

// Relative to the directory of the page (modules/ai)
$selfUrl = "ai_scorm_generate.php?course=$course_code";

$aiService = new AIScormGeneratorService($course_id, $uid);
if (!$aiService->isEnabledForCourse(AI_MODULE_SCORM_GENERATOR)) {
    Session::Messages($langAINotAvailable, 'alert-warning');
    redirect_to_home_page("modules/learnPath/index.php?course=$course_code");
}

if (isset($_GET['new'])) {
    unset($_SESSION['ai_scorm'][$course_id]);
    redirect_to_home_page("modules/ai/$selfUrl");
}

$state = $_SESSION['ai_scorm'][$course_id] ?? null;
$allWritten = $state && !array_filter($state['units'], function ($unit) {
    return empty($unit['content']);
});

// ---- Write a unit (AJAX) ----
if (isset($_POST['generate_unit'])) {
    header('Content-Type: application/json; charset=utf-8');
    $index = filter_var($_POST['index'] ?? null, FILTER_VALIDATE_INT);
    if (!isset($_POST['token']) or !validate_csrf_token($_POST['token'])
            or ($state['step'] ?? '') !== 'units' or $index === false or !isset($state['units'][$index])) {
        echo json_encode(['success' => false, 'error' => $langAIScormExpired]);
        exit;
    }
    $unit = &$_SESSION['ai_scorm'][$course_id]['units'][$index];
    if (empty($unit['content'])) {
        try {
            $unit['content'] = $aiService->generateUnit($unit, $state['pages'], $state['title'], $state['question_count'], $state['language']);
            $unit['error'] = null;
        } catch (Exception $e) {
            $unit['error'] = $e->getMessage();
        }
    }
    echo json_encode(['success' => !empty($unit['content']), 'error' => $unit['error'] ?? '']);
    exit;
}

// ---- Form submissions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST) and (!isset($_POST['token']) || !validate_csrf_token($_POST['token']))) csrf_token_error();

    try {
        if (empty($_POST) and !empty($_SERVER['CONTENT_LENGTH'])) {
            // A file over post_max_size makes PHP drop the whole request body
            throw new Exception($langFileSizeExceeded);

        } elseif (isset($_POST['create_outline'])) {
            if (($_POST['source'] ?? '') === 'document') {
                $file = AIDocumentService::getCourseDocumentFile($course_id, $course_code, intval($_POST['document_id'] ?? 0));
                if (!$file) {
                    throw new Exception($langAIDocumentNotFound);
                }
            } else {
                $file = AIDocumentService::getUploadedFile($_FILES['document_file'] ?? []);
            }
            $source = AIScormGeneratorService::extractPages($file);
            $unitCount = intval($_POST['unit_count'] ?? 0) ?: null;
            $outline = $aiService->generateOutline($source['pages'], $unitCount, $language);
            $title = $outline['title'] ?: AIScormGeneratorService::cleanText(pathinfo($file->filename, PATHINFO_FILENAME), AIScormGeneratorService::MAX_TITLE_LENGTH);

            $_SESSION['ai_scorm'][$course_id] = [
                'step' => 'outline',
                'filename' => AIScormGeneratorService::cleanText($file->filename, 255),
                'language' => $language,
                'pages' => $source['pages'],
                'truncated' => $source['truncated'],
                'question_count' => max(0, min(AIScormGeneratorService::MAX_QUESTIONS, intval($_POST['question_count'] ?? 0))),
                'title' => $title,
                'description' => $outline['description'],
                'units' => $outline['units']
            ];

        } elseif (!$state) {
            throw new Exception($langAIScormExpired);

        } elseif (isset($_POST['save_outline']) and $state['step'] === 'outline') {
            $units = [];
            foreach ($state['units'] as $i => $unit) {
                if (empty($_POST['unit_keep'][$i])) {
                    continue;
                }
                $title = AIScormGeneratorService::cleanText($_POST['unit_title'][$i] ?? '', AIScormGeneratorService::MAX_TITLE_LENGTH);
                $objectives = $_POST['unit_objectives'][$i] ?? '';
                $objectives = AIScormGeneratorService::cleanList(preg_split('/\R/u', is_string($objectives) ? $objectives : ''),
                    AIScormGeneratorService::MAX_OBJECTIVES, AIScormGeneratorService::MAX_OBJECTIVE_LENGTH);
                if ($title !== '' and ($title !== $unit['title'] or $objectives !== $unit['objectives'])) {
                    // A changed unit must be written again
                    $unit = ['title' => $title, 'objectives' => $objectives, 'content' => null, 'error' => null] + $unit;
                }
                $units[] = $unit;
            }
            if (!$units) {
                throw new Exception($langAIScormNoUnitsLeft);
            }
            $title = AIScormGeneratorService::cleanText($_POST['title'] ?? '', AIScormGeneratorService::MAX_TITLE_LENGTH);
            $_SESSION['ai_scorm'][$course_id] = [
                'step' => 'units',
                'title' => $title ?: $state['title'],
                'description' => AIScormGeneratorService::cleanText($_POST['description'] ?? '', AIScormGeneratorService::MAX_DESCRIPTION_LENGTH),
                'units' => $units
            ] + $state;

        } elseif (isset($_POST['edit_outline']) and $state['step'] === 'units') {
            $_SESSION['ai_scorm'][$course_id]['step'] = 'outline';

        } elseif ((isset($_POST['import']) or isset($_POST['download'])) and $state['step'] === 'units') {
            if (!$allWritten) {
                throw new Exception($langAIScormNotAllUnits);
            }
            $version = isset(AIScormGeneratorService::SCORM_VERSIONS[$_POST['version'] ?? '']) ? $_POST['version'] : '2004';
            try {
                $packageDir = AIScormGeneratorService::buildPackage($version, $state['title'], $state['units'], $state['language']);
            } catch (Exception $e) {
                error_log("AI SCORM package error - Course: $course_id: " . $e->getMessage());
                throw new Exception($langAIScormCreateFailed);
            }
            if (isset($_POST['download'])) {
                // The work is kept, so the package can also be imported or made again
                $name = preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $state['title']) ?: 'scorm';
                send_file_to_client(AIScormGeneratorService::zipPackage($packageDir), mb_substr($name, 0, 80) . '.zip', 'attachment', true, true);
                exit;
            }
            $pathId = $aiService->importPackage($packageDir, $state['title'], $state['description'], $state['units']);
            unset($_SESSION['ai_scorm'][$course_id]);
            Session::Messages($langAIScormCreated, 'alert-success');
            redirect_to_home_page("modules/learnPath/learningPathAdmin.php?course=$course_code&path_id=$pathId");
        }
    } catch (Exception $e) {
        Session::Messages($e->getMessage(), 'alert-danger');
    }
    redirect_to_home_page("modules/ai/$selfUrl");
}

// ---- Page ----
$providerInfo = $aiService->getProviderInfo(AI_MODULE_SCORM_GENERATOR);
$tool_content .= action_bar(array(
    array('title' => $langBack,
        'url' => "{$urlAppend}modules/learnPath/index.php?course=$course_code",
        'icon' => 'fa-reply',
        'level' => 'primary')));

$info = $langAIScormInfo;
if ($state) {
    $pageNumbers = array_keys($state['pages']);
    $info = q(sprintf($langAIScormSourceSummary, $state['filename'], count($pageNumbers)));
    if ($state['truncated']) {
        $info .= '<br>' . q(sprintf($langAIScormTruncated, max($pageNumbers)));
    }
}
$tool_content .= "
    <div class='col-12 mt-4'>
        <div class='alert alert-info'>
            <i class='fa-solid fa-circle-info fa-lg'></i>
            <span>$info<br><small><strong>$langProvider:</strong> " . q($providerInfo['name']) . "</small></span>
        </div>" .
        ($state ? "
        <div class='d-flex justify-content-end'>
            <a class='btn submitAdminBtn' href='$selfUrl&amp;new=1' onclick='return confirm(" . q(json_encode($langAIScormStartOverConfirm)) . ");'>
                <i class='fa-solid fa-rotate-left'></i> $langAIScormStartOver
            </a>
        </div>" : '') . "
    </div>";

if (!$state) {

    // ---- Step 1: document and options ----
    $documentOptions = '';
    foreach (AIDocumentService::getCourseDocuments($course_id) as $doc) {
        if (in_array(strtolower($doc->format), AIScormGeneratorService::SOURCE_EXTENSIONS, true)) {
            $documentOptions .= "<option value='" . intval($doc->id) . "'>" . q($doc->filename) . "</option>";
        }
    }
    $unitOptions = "<option value='0'>$langAIScormUnitCountAuto</option>";
    foreach (range(1, AIScormGeneratorService::MAX_UNITS) as $i) {
        $unitOptions .= "<option value='$i'>$i</option>";
    }
    $questionOptions = '';
    foreach (range(0, AIScormGeneratorService::MAX_QUESTIONS) as $i) {
        $selected = $i === AIScormGeneratorService::DEFAULT_QUESTIONS ? ' selected' : '';
        $questionOptions .= "<option value='$i'$selected>$i</option>";
    }

    $tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3'>
            <div class='card-body'>
                <form id='ai-scorm-form' method='post' enctype='multipart/form-data' action='$selfUrl'>
                    " . generate_csrf_token_form_field() . "
                    <div class='form-group'>
                        <div class='control-label-notes mb-2'>$langAIQuestionSource</div>
                        <div class='radio mb-1'><label><input type='radio' name='source' value='upload' checked> $langUploadFile</label></div>
                        <div class='radio mb-2'><label><input type='radio' name='source' value='document'> $langAISourceCourseDocument</label></div>
                    </div>
                    <div class='form-group mt-3 ai-source ai-source-upload'>
                        <label for='ai-document-file' class='control-label-notes'>$langUploadFile</label>
                        <input id='ai-document-file' type='file' name='document_file' class='form-control' accept='.pdf,.pptx'>
                        <small class='help-block'>" . sprintf($langAIScormFileHelp, format_bytesize(AIDocumentService::getMaxFileSize() / 1024, 0)) . "</small>
                    </div>
                    <div class='form-group mt-3 ai-source ai-source-document'>
                        <label for='ai-document-id' class='control-label-notes'>$langAISourceCourseDocument</label>" .
                        ($documentOptions
                            ? "<select id='ai-document-id' name='document_id' class='form-select'>$documentOptions</select>"
                            : "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langAIScormNoCourseDocuments</span></div>") . "
                    </div>
                    <div class='row'>
                        <div class='form-group mt-3 col-md-6'>
                            <label for='ai-unit-count' class='control-label-notes'>$langAIScormUnitCount</label>
                            <select id='ai-unit-count' name='unit_count' class='form-select'>$unitOptions</select>
                        </div>
                        <div class='form-group mt-3 col-md-6'>
                            <label for='ai-question-count' class='control-label-notes'>$langAIScormQuestionsPerUnit</label>
                            <select id='ai-question-count' name='question_count' class='form-select'>$questionOptions</select>
                        </div>
                    </div>
                    <div class='mt-4 d-flex justify-content-end align-items-center gap-2'>
                        <span class='spinner-border spinner-border-sm' role='status' hidden></span>
                        <button type='submit' name='create_outline' class='btn submitAdminBtn'>$langAIScormCreateOutline</button>
                    </div>
                </form>
            </div>
        </div>
    </div>";

    $head_content .= "
    <script>
        $(function() {
            $('input[name=\"source\"]').change(function() {
                $('.ai-source').hide();
                $('.ai-source-' + $('input[name=\"source\"]:checked').val()).show();
            }).first().change();
            // The outline takes a while: show it is working and prevent double submission
            $('#ai-scorm-form').on('submit', function() {
                var form = $(this);
                setTimeout(function() {
                    form.find('button[type=submit]').prop('disabled', true);
                    form.find('.spinner-border').prop('hidden', false);
                }, 0);
            });
        });
    </script>";

} elseif ($state['step'] === 'outline') {

    // ---- Step 2: outline ----
    $rows = '';
    foreach ($state['units'] as $i => $unit) {
        $rows .= "
            <div class='card mb-3'>
                <div class='card-body'>
                    <div class='d-flex justify-content-between flex-wrap gap-2'>
                        <div class='checkbox'>
                            <label class='label-container'>
                                <input type='checkbox' name='unit_keep[$i]' value='1' checked><span class='checkmark'></span> <strong>$langUnitsTitle&nbsp;" . ($i + 1) . "</strong>
                            </label>
                        </div>
                        <small class='text-muted'>$langPages " . intval($unit['first_page']) . "&ndash;" . intval($unit['last_page']) . "</small>
                    </div>
                    <label for='ai-unit-title-$i' class='control-label-notes mt-3'>$langTitle</label>
                    <input id='ai-unit-title-$i' type='text' name='unit_title[$i]' class='form-control' required value='" . q($unit['title']) . "'>
                    <label for='ai-unit-objectives-$i' class='control-label-notes mt-3'>$langAIScormObjectives</label>
                    <textarea id='ai-unit-objectives-$i' name='unit_objectives[$i]' class='form-control' rows='3'>" . q(implode("\n", $unit['objectives'])) . "</textarea>
                </div>
            </div>";
    }

    $tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3'>
            <div class='card-header border-0'><h2 class='text-heading-h3'>$langAIScormOutline</h2></div>
            <div class='card-body'>
                <p>$langAIScormOutlineInfo</p>
                <form method='post' action='$selfUrl'>
                    " . generate_csrf_token_form_field() . "
                    <label for='ai-title' class='control-label-notes mt-3'>$langTitle</label>
                    <input id='ai-title' type='text' name='title' class='form-control' value='" . q($state['title']) . "'>
                    <label for='ai-description' class='control-label-notes mt-3'>$langDescription</label>
                    <textarea id='ai-description' name='description' class='form-control mb-4' rows='2'>" . q($state['description']) . "</textarea>
                    $rows
                    <div class='mt-4 d-flex justify-content-end'>
                        <button type='submit' name='save_outline' class='btn submitAdminBtn'>$langAIScormGenerateUnits</button>
                    </div>
                </form>
            </div>
        </div>
    </div>";

} else {

    // ---- Step 3: units, then the learning path ----
    $rows = '';
    foreach ($state['units'] as $i => $unit) {
        if (!empty($unit['content'])) {
            $status = 'done';
            $statusHtml = "<span class='badge bg-success'><i class='fa-solid fa-check'></i></span> <small>" .
                q(sprintf($langAIScormQuestionsCount, count($unit['content']['questions']))) . "</small>";
        } elseif (!empty($unit['error'])) {
            $status = 'failed';
            $statusHtml = "<span class='badge bg-danger'>$langAIScormUnitFailed</span> <small class='text-danger'>" . q($unit['error']) . "</small>";
        } else {
            $status = 'pending';
            $statusHtml = "<small class='text-muted'>$langAIScormPending</small>";
        }
        $rows .= "
            <li class='element list-group-item d-flex justify-content-between align-items-center gap-2 ai-scorm-unit' data-index='$i' data-status='$status'>
                <div><strong>" . ($i + 1) . '. ' . q($unit['title']) . "</strong><div class='ai-scorm-status'>$statusHtml</div></div>
                <button type='button' class='btn btn-sm btn-outline-primary ai-scorm-retry'" . ($status === 'failed' ? '' : ' hidden') . ">$langAIScormRetry</button>
            </li>";
    }

    $tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3'>
            <div class='card-header border-0'><h2 class='text-heading-h3'>" . q($state['title']) . "</h2></div>
            <div class='card-body'>
                <p id='ai-scorm-progress' class='small text-muted' aria-live='polite'></p>
                <ul class='list-group mb-4'>$rows</ul>" .
                ($allWritten ? "<div class='alert alert-success'><i class='fa-solid fa-circle-check fa-lg'></i><span>$langAIScormUnitsReady</span></div>" : '') . "
                <form method='post' action='$selfUrl' class='d-flex justify-content-end align-items-end gap-2 flex-wrap'>
                    " . generate_csrf_token_form_field() . "
                    <button type='submit' name='edit_outline' class='btn btn-outline-secondary me-auto'><i class='fa-solid fa-pen'></i> $langAIScormOutline</button>" .
                    ($allWritten ? "
                    <div>
                        <label for='ai-version' class='control-label-notes'>$langAIScormVersion</label>
                        <select id='ai-version' name='version' class='form-select'>
                            <option value='2004'>SCORM 2004</option>
                            <option value='1.2'>SCORM 1.2</option>
                        </select>
                    </div>
                    <button type='submit' name='download' class='btn btn-outline-secondary'><i class='fa-solid fa-download'></i> $langAIScormDownload</button>
                    <button type='submit' name='import' class='btn submitAdminBtn'><i class='fa-solid fa-file-import'></i> $langAIScormImport</button>" : '') . "
                </form>
            </div>
        </div>
    </div>";

    $strings = json_encode(['generating' => $langAIScormGenerating, 'failed' => $langAIScormUnitFailed,
        'pending' => $langAIScormPending, 'expired' => $langAIScormExpired],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

    $head_content .= "
    <script>
        $(function() {
            var strings = $strings;
            var token = $('input[name=\"token\"]').first().val();
            var total = $('.ai-scorm-unit').length;
            var running = false, written = false;

            function setStatus(unit, status, message) {
                unit.attr('data-status', status);
                var box = unit.find('.ai-scorm-status').empty();
                if (status === 'running') {
                    box.html('<span class=\"spinner-border spinner-border-sm\" role=\"status\"></span>');
                } else if (status === 'done') {
                    box.html('<span><i class=\"fa-solid fa-check text-success pe-2\"></i></span>');
                } else if (status === 'failed') {
                    $('<span class=\"badge bg-danger\"></span>').text(strings.failed).appendTo(box);
                    $('<small class=\"text-danger ms-1\"></small>').text(message).appendTo(box);
                } else {
                    $('<small class=\"text-muted\"></small>').text(strings.pending).appendTo(box);
                }
                unit.find('.ai-scorm-retry').prop('hidden', status !== 'failed');
            }

            // Write the pending units one at a time. Reload when a unit was written here and
            // all are written, to show the next step (a page that loads with all units written doesn't reload).
            function next() {
                var unit = $('.ai-scorm-unit[data-status=\"pending\"]').first();
                if (!unit.length) {
                    running = false;
                    $('#ai-scorm-progress').text('');
                    if (written && $('.ai-scorm-unit[data-status=\"done\"]').length === total) {
                        window.location.reload();
                    }
                    return;
                }
                running = true;
                var index = parseInt(unit.data('index'), 10);
                setStatus(unit, 'running');
                $('#ai-scorm-progress').text(strings.generating.replace('%d', index + 1).replace('%d', total));
                $.post(" . json_encode($selfUrl) . ", { generate_unit: 1, index: index, token: token }, null, 'json')
                    .done(function(response) {
                        if (response.success) {
                            written = true;
                            setStatus(unit, 'done');
                        } else {
                            setStatus(unit, 'failed', response.error || strings.failed);
                        }
                    })
                    .fail(function() {
                        setStatus(unit, 'failed', strings.expired);
                    })
                    .always(next);
            }

            $('.ai-scorm-retry').on('click', function() {
                setStatus($(this).closest('.ai-scorm-unit'), 'pending');
                if (!running) {
                    next();
                }
            });
            next();
        });
    </script>";
}

draw($tool_content, 2, null, $head_content);
