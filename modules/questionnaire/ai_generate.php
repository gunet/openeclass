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
 * @file ai_generate.php
 * @brief Create a questionnaire with AI: from a description of its purpose and
 * subject, by converting an existing form, or as a feedback survey on course material
 */

$require_current_course = true;
$require_editor = true;
$require_help = true;
$helpTopic = 'questionnaire';

require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/services/AIQuestionnaireService.php';

$toolName = $langQuestionnaire;
$pageName = $langAICreateQuestionnaire;
$navigation[] = array('url' => "index.php?course=$course_code", 'name' => $langQuestionnaire);

$aiService = new AIQuestionnaireService($course_id, $uid);
if (!$aiService->isEnabledForCourse(AI_MODULE_QUESTIONNAIRE)) {
    Session::Messages($langAINotAvailable, 'alert-warning');
    redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST) and (!isset($_POST['token']) || !validate_csrf_token($_POST['token']))) csrf_token_error();
    // A file over post_max_size makes PHP drop the whole request body
    if (empty($_POST) and !empty($_SERVER['CONTENT_LENGTH'])) {
        Session::Messages($langFileSizeExceeded, 'alert-danger');
    } elseif (isset($_POST['generate'])) {
        try {
            $mode = in_array($_POST['mode'] ?? '', [AIQuestionnaireService::MODE_FORM, AIQuestionnaireService::MODE_FEEDBACK])
                ? $_POST['mode'] : AIQuestionnaireService::MODE_DESCRIPTION;
            $source = $mode === AIQuestionnaireService::MODE_DESCRIPTION ? 'text' : ($_POST['source'] ?? 'text');
            $options = [
                'question_count' => intval($_POST['question_count'] ?? 10),
                'language' => $language
            ];

            $questionnaire = null;
            if ($source === 'upload' or $source === 'document') {
                if ($source === 'upload') {
                    $file = AIDocumentService::getUploadedFile($_FILES['document_file'] ?? []);
                } else {
                    $file = AIDocumentService::getCourseDocumentFile($course_id, $course_code, intval($_POST['document_id'] ?? 0));
                    if (!$file) {
                        throw new Exception($langAIDocumentNotFound);
                    }
                }
                $pages = in_array($file->extension, ['pdf', 'pptx']) ? trim($_POST['pages'] ?? '') : '';
                $result = $aiService->generateQuestionnaireFromDocument($mode, $file, $pages, $options);
                $questionnaire = $result['questionnaire'];
                if (!empty($result['read_as_file'])) {
                    Session::Messages($langAIDocumentReadAsFile, 'alert-info');
                } elseif ($result['truncated']) {
                    Session::Messages(sprintf(in_array($file->extension, ['pdf', 'pptx']) ? $langAIDocumentTruncated : $langAIDocumentTruncatedNoPages,
                        number_format($result['text_length'])), 'alert-warning');
                }
            } elseif (trim($_POST['content'] ?? '') === '') {
                Session::Messages($langContentRequired, 'alert-danger');
            } else {
                $questionnaire = $aiService->generateQuestionnaire($mode, AIDocumentService::limitText($_POST['content']), $options);
            }

            if ($questionnaire) {
                $_SESSION['ai_generated_questionnaire'][$course_id] = $questionnaire;
                Session::Messages(sprintf($langAIQuestionnaireGenerated, count($questionnaire['questions'])), 'alert-success');
            }
        } catch (Exception $e) {
            Session::Messages($langAIGenerationError . ': ' . $e->getMessage(), 'alert-danger');
        }
    } elseif (isset($_POST['save']) and isset($_SESSION['ai_generated_questionnaire'][$course_id])) {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            $title = $_SESSION['ai_generated_questionnaire'][$course_id]['title'] ?: $langAICreateQuestionnaire;
        }
        $pid = $aiService->saveQuestionnaire($_SESSION['ai_generated_questionnaire'][$course_id], mb_substr($title, 0, 255));
        unset($_SESSION['ai_generated_questionnaire'][$course_id]);
        Session::Messages($langAIQuestionnaireSaved, 'alert-success');
        redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
    }
}

if (isset($_GET['new'])) {
    unset($_SESSION['ai_generated_questionnaire'][$course_id]);
}

$mode = $_POST['mode'] ?? AIQuestionnaireService::MODE_DESCRIPTION;
$source = in_array($_POST['source'] ?? '', ['upload', 'document']) ? $_POST['source'] : 'text';
$questionCount = intval($_POST['question_count'] ?? 10);
$courseDocuments = AIDocumentService::getCourseDocuments($course_id);
$providerInfo = $aiService->getProviderInfo(AI_MODULE_QUESTIONNAIRE);

$tool_content .= "
    <div class='col-12'>
        <div class='d-lg-flex gap-4 mt-4'>
            <div class='flex-grow-1'>
                <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
                    <div class='card-header border-0'>
                        <h2 class='text-heading-h3'>$langAICreateQuestionnaire</h2>
                    </div>
                    <div class='card-body'>
                        <div class='alert alert-info'>
                            <i class='fa-solid fa-circle-info fa-lg'></i>
                            <span>
                                $langAIQuestionnaireInfo
                                <br><br><small><strong>$langProvider:</strong> " . q($providerInfo['name']) . "</small>
                            </span>
                        </div>
                        <form method='post' class='form-horizontal' enctype='multipart/form-data' action='ai_generate.php?course=$course_code'>
                            " . generate_csrf_token_form_field() . "
                            <div class='form-group mt-4'>
                                <div class='col-sm-12 control-label-notes'>$langAIQuestionnaireMode</div>
                                <div class='col-sm-12'>";

foreach ([AIQuestionnaireService::MODE_DESCRIPTION => $langAIQuestionnaireFromDescription,
          AIQuestionnaireService::MODE_FORM => $langAIQuestionnaireFromForm,
          AIQuestionnaireService::MODE_FEEDBACK => $langAIQuestionnaireFeedback] as $value => $label) {
    $checked = $mode === $value ? ' checked' : '';
    $tool_content .= "
                                    <div class='radio mb-2'>
                                        <label>
                                            <input type='radio' name='mode' value='$value'$checked> $label
                                        </label>
                                    </div>";
}

$tool_content .= "
                                </div>
                            </div>

                            <div class='form-group mt-4 ai-mode ai-mode-form ai-mode-feedback'>
                                <div class='col-sm-12 control-label-notes'>$langAIQuestionSource</div>
                                <div class='col-sm-12'>";

foreach (['text' => $langText, 'upload' => $langUploadFile, 'document' => $langAISourceCourseDocument] as $value => $label) {
    $checked = $source === $value ? ' checked' : '';
    $tool_content .= "
                                    <div class='radio mb-2'>
                                        <label>
                                            <input type='radio' name='source' value='$value'$checked> $label
                                        </label>
                                    </div>";
}

$documentOptions = '';
foreach ($courseDocuments as $doc) {
    $selected = (intval($_POST['document_id'] ?? 0) === intval($doc->id)) ? ' selected' : '';
    $documentOptions .= "<option value='$doc->id'$selected>" . q($doc->filename) . "</option>";
}

$tool_content .= "
                                </div>
                            </div>

                            <div class='form-group mt-4 ai-source ai-source-text'>
                                <label for='ai-content' class='col-sm-12 control-label-notes'>
                                    <span class='ai-mode ai-mode-description'>$langAIQuestionnairePurpose</span>
                                    <span class='ai-mode ai-mode-form'>$langAIQuestionnaireFormText</span>
                                    <span class='ai-mode ai-mode-feedback'>$langContent</span>
                                    <span class='asterisk'>*</span>
                                </label>
                                <div class='col-sm-12'>
                                    <textarea id='ai-content' name='content' class='form-control' rows='8'>" . q($_POST['content'] ?? '') . "</textarea>
                                    <small class='help-block ai-mode ai-mode-description'>$langAIQuestionnairePurposeHelp</small>
                                </div>
                            </div>

                            <div class='form-group mt-4 ai-source ai-source-upload'>
                                <label for='ai-document-file' class='col-sm-12 control-label-notes'>$langUploadFile <span class='asterisk'>*</span></label>
                                <div class='col-sm-12'>
                                    <input id='ai-document-file' type='file' name='document_file' class='form-control' accept='.pdf,.docx,.pptx,.txt'>
                                    <small class='help-block'>" . sprintf($langAIDocumentFileHelp, format_bytesize(AIDocumentService::getMaxFileSize() / 1024, 0)) . "</small>
                                </div>
                            </div>

                            <div class='form-group mt-4 ai-source ai-source-document'>
                                <label for='ai-document-id' class='col-sm-12 control-label-notes'>$langAISourceCourseDocument <span class='asterisk'>*</span></label>
                                <div class='col-sm-12'>" .
                                    ($courseDocuments
                                        ? "<select id='ai-document-id' name='document_id' class='form-select'>$documentOptions</select>"
                                        : "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langAINoCourseDocuments</span></div>") . "
                                </div>
                            </div>

                            <div class='form-group mt-4 ai-source ai-source-upload ai-source-document'>
                                <label for='ai-pages' class='col-sm-12 control-label-notes'>$langPages</label>
                                <div class='col-sm-12'>
                                    <input id='ai-pages' type='text' name='pages' class='form-control' value='" . q($_POST['pages'] ?? '') . "'>
                                    <small class='help-block'>$langAIDocumentPagesHelp</small>
                                </div>
                            </div>

                            <div class='form-group mt-4 ai-mode ai-mode-description ai-mode-feedback'>
                                <label for='ai-question-count' class='col-sm-12 control-label-notes'>$langQuestionCount</label>
                                <div class='col-sm-12'>
                                    <select id='ai-question-count' name='question_count' class='form-select'>";

foreach ([5, 10, 15, 20] as $count) {
    $selected = $questionCount === $count ? ' selected' : '';
    $tool_content .= "<option value='$count'$selected>$count</option>";
}

$tool_content .= "
                                    </select>
                                </div>
                            </div>

                            <div class='form-group mt-5'>
                                <div class='col-12 d-flex justify-content-end align-items-center'>
                                    <button type='submit' name='generate' class='btn submitAdminBtn'>$langAIGenerateQuestionnaire</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class='d-none d-lg-block'>
                <img class='form-image-modules' src='" . get_form_image() . "' alt='$langImgFormsDes'>
            </div>
        </div>
    </div>";

if (!empty($_SESSION['ai_generated_questionnaire'][$course_id])) {
    $questionnaire = $_SESSION['ai_generated_questionnaire'][$course_id];
    $aType = array($langUniqueSelect, $langFreeText, $langMultipleSelect, $langLabel.'/'.$langComment, $langScale, $langTable, $langDateAndTime, $langShortAnswer, $langAIUploadFile, $langDateOnly);

    $tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
            <div class='card-header border-0'>
                <h2 class='text-heading-h3'>$langAIGeneratedQuestionnaire</h2>
            </div>
            <div class='card-body'>
                <form method='post' action='ai_generate.php?course=$course_code'>
                    " . generate_csrf_token_form_field() . "
                    <div class='form-group'>
                        <label for='ai-title' class='col-sm-12 control-label-notes'>$langTitle</label>
                        <div class='col-sm-12'>
                            <input id='ai-title' type='text' name='title' class='form-control' value='" . q($questionnaire['title']) . "'>
                        </div>
                    </div>" .
                    ($questionnaire['description'] === '' ? '' : "
                    <div class='form-group mt-4'>
                        <div class='col-sm-12 control-label-notes'>$langDescription</div>
                        <div class='col-sm-12'>" . q($questionnaire['description']) . "</div>
                    </div>") . "
                    <div class='form-group mt-4'>
                        <div class='col-sm-12 control-label-notes'>$langQuestions</div>";

    foreach ($questionnaire['questions'] as $index => $question) {
        $qtype = AIQuestionnaireService::QUESTION_TYPES[$question['type']];
        $tool_content .= "
                        <div class='card border-left-success question-preview my-3'>
                            <div class='card-body'>
                                <p class='mb-1'><small>" . ($index + 1) . ". " . $aType[$qtype - 1] .
                                    ($question['required'] ? " &mdash; $langRequireAnswer" : '') . "</small></p>
                                <p><strong>" . q($question['text']) . "</strong></p>";
        if ($question['options']) {
            $tool_content .= "<ul>";
            foreach ($question['options'] as $option) {
                $tool_content .= "<li>" . q($option) . "</li>";
            }
            $tool_content .= "</ul>";
        }
        if ($question['scale_labels']) {
            $tool_content .= "<p>" . implode(' &middot; ', array_map('q', $question['scale_labels'])) . "</p>";
        }
        $tool_content .= "
                            </div>
                        </div>";
    }

    $tool_content .= "
                    </div>
                    <div class='alert alert-info'>
                        <i class='fa-solid fa-circle-info fa-lg'></i>
                        <span>$langAIQuestionnaireSaveInfo</span>
                    </div>
                    <div class='form-group mt-4 d-flex justify-content-lg-end justify-content-center align-items-center gap-2 flex-wrap'>
                        <button type='submit' name='save' class='btn submitAdminBtn'>$langCreatePoll</button>
                        <a href='ai_generate.php?course=$course_code&amp;new=1' class='btn btn-default'>$langCancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>";
}

$head_content .= "
    <script>
        $(document).ready(function() {
            // Show the inputs of the selected mode and content source
            function showInputs() {
                var mode = $('input[name=\"mode\"]:checked').val();
                var source = mode === 'description' ? 'text' : $('input[name=\"source\"]:checked').val();
                $('.ai-source').hide();
                $('.ai-source-' + source).show();
                $('.ai-mode').hide();
                $('.ai-mode-' + mode).show();
            }
            $('input[name=\"mode\"], input[name=\"source\"]').change(showInputs);
            showInputs();
        });
    </script>";

draw($tool_content, 2, null, $head_content);
