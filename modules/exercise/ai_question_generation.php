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
 * @file ai_question_generation.php
 * @brief AI-powered question generation interface for exercises
 */

require_once 'exercise.class.php';
require_once 'question.class.php';
require_once 'answer.class.php';
require_once 'exercise.lib.php';

$require_editor = TRUE;
$require_current_course = TRUE;
$require_help = true;
$helpTopic = 'exercises';
$helpSubTopic = 'ai_question_generation';

include '../../include/baseTheme.php';

// AI service and exercise setup AFTER baseTheme
require_once 'include/lib/ai/services/AIQuestionBankService.php';
require_once 'include/lib/ai/services/AIDocumentService.php';

// Get exercise ID if provided
$exerciseId = isset($_GET['exerciseId']) ? intval($_GET['exerciseId']) : 0;
$exercise = null;
if ($exerciseId > 0) {
    $exercise = new Exercise();
    $exercise->read($exerciseId);
}

$toolName = $langQuestionPool;
$pageName = $langAIQuestionGeneration;
$navigation[] = array("url" => "question_pool.php?course=$course_code", "name" => $langQuestionPool);

// Initialize AI service
$aiService = new AIQuestionBankService($course_id, $uid);

// Check if AI is available
if (!$aiService->isAvailable()) {
    Session::Messages($langAINotAvailable, 'alert-warning');
    redirect_to_home_page("modules/exercise/index.php?course=$course_code");
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST) and (!isset($_POST['token']) || !validate_csrf_token($_POST['token']))) csrf_token_error();
    // A file over post_max_size makes PHP drop the whole request body
    if (empty($_POST) and !empty($_SERVER['CONTENT_LENGTH'])) {
        Session::Messages($langFileSizeExceeded, 'alert-danger');
    } elseif (isset($_POST['generate_questions'])) {
        try {
            $source = $_POST['source'] ?? 'text';
            $content = $_POST['content'] ?? '';
            $questionCount = intval($_POST['question_count'] ?? 5);
            $difficulty = $_POST['difficulty'] ?? 'medium';
            $questionTypes = $_POST['question_types'] ?? ['multiple_choice'];

            $options = [
                'question_count' => $questionCount,
                'difficulty' => $difficulty,
                'question_types' => $questionTypes,
                'language' => $language === 'el' ? 'el' : 'en'
            ];

            $questions = null;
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
                $result = $aiService->generateQuestionsFromDocument($file, $pages, $options);
                $questions = $result['questions'];
                if (!empty($result['read_as_file'])) {
                    Session::Messages($langAIDocumentReadAsFile, 'alert-info');
                } elseif ($result['truncated']) {
                    Session::Messages(sprintf(in_array($file->extension, ['pdf', 'pptx']) ? $langAIDocumentTruncated : $langAIDocumentTruncatedNoPages,
                        number_format($result['text_length'])), 'alert-warning');
                }
            } elseif (trim($content) === '') {
                Session::Messages($langContentRequired, 'alert-danger');
            } else {
                $questions = $aiService->generateQuestionsForBank($content, $options);
            }

            if ($questions !== null) {
                if (!empty($questions)) {
                    $_SESSION['ai_generated_questions'][$course_id] = $questions;
                    Session::Messages(sprintf($langQuestionsGenerated ?? '%d questions generated successfully', count($questions)), 'alert-success');
                } else {
                    Session::Messages($langNoQuestionsGenerated, 'alert-warning');
                }
            }
        } catch (Exception $e) {
            Session::Messages($langAIGenerationError . $e->getMessage(), 'alert-danger');
        }
    } elseif (isset($_POST['save_questions']) || isset($_POST['add_to_exercise'])) {
        // Save selected questions to question bank or add to exercise
        $selectedQuestions = $_POST['selected_questions'] ?? [];
        $categoryId = intval($_POST['category_id'] ?? 0);
        $addToExercise = isset($_POST['add_to_exercise']);

        if (!empty($selectedQuestions) && isset($_SESSION['ai_generated_questions'][$course_id])) {
            $questionsToSave = [];
            foreach ($selectedQuestions as $index) {
                if (isset($_SESSION['ai_generated_questions'][$course_id][$index])) {
                    $questionsToSave[] = $_SESSION['ai_generated_questions'][$course_id][$index];
                }
            }

            if (!empty($questionsToSave)) {
                try {
                    if ($addToExercise && $exerciseId > 0) {
                        // Add questions directly to the exercise
                        $result = $aiService->saveQuestionsToExercise($questionsToSave, $exerciseId, $categoryId);
                        Session::Messages(sprintf($langQuestionsAddedToExercise ?? '%d questions added to exercise', count($result['saved'])), 'alert-success');
                    } else {
                        // Save to question bank only
                        $result = $aiService->saveQuestionsToBank($questionsToSave, $categoryId);
                        Session::Messages(sprintf($langQuestionsSaved ?? '%d questions saved to question bank', count($result['saved'])), 'alert-success');
                    }
                    // Clear generated questions from the session
                    unset($_SESSION['ai_generated_questions'][$course_id]);
                } catch (Exception $e) {
                    Session::Messages($langSaveError . $e->getMessage(), 'alert-danger');
                }
            }
        }
    }
}

// Get available options
$source = in_array($_POST['source'] ?? '', ['upload', 'document']) ? $_POST['source'] : 'text';
$courseDocuments = AIDocumentService::getCourseDocuments($course_id);
$availableQuestionTypes = $aiService->getAvailableQuestionTypes();
$availableDifficulties = $aiService->getAvailableDifficultyLevels();
$providerInfo = $aiService->getProviderInfo(AI_MODULE_QUESTION_POOL);

// Get question categories for save dropdown
// TODO: Replace with actual database query when admin system is ready
$questionCategories = [
    0 => $langDefaultCategory ?? 'Default Category',
    // TODO: Get from database: Database::get()->queryArray("SELECT id, name FROM exercise_question_categories WHERE course_id = ?", [$course_id])
];

$tool_content .= "
    <div class='col-12'>
        <div class='d-lg-flex gap-4 mt-4'>
            <div class='flex-grow-1'>
                <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
                    <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                        <h2 class='text-heading-h3'>$langAIQuestionGeneration" .
                        ($exercise ? " - " . htmlspecialchars($exercise->selectTitle()) : "") . "</h2>
                    </div>
                    <div class='card-body'>
                        <div class='alert alert-info'>
                            <i class='fa-solid fa-circle-info fa-lg'></i> 
                            <span>
                                $langAIQuestionInfo
                                <br><br><small><strong>$langProvider:</strong> {$providerInfo['name']}</small>
                            </span>
                        </div>
                        
                        <form method='post' class='form-horizontal' enctype='multipart/form-data'>
                            " . generate_csrf_token_form_field() . "
                            <div class='form-group mt-4'>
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
                                <label for='ai-content' class='col-sm-12 control-label-notes'>$langContent <span class='asterisk'>*</span></label>
                                <div class='col-sm-12'>
                                    <textarea id='ai-content' name='content' class='form-control' rows='8' placeholder='$langEnterContent'>" . (isset($_POST['content']) ? htmlspecialchars($_POST['content']) : '') . "</textarea>
                                    <small class='help-block'>$langContentHelp</small>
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

                            <div class='form-group mt-4'>
                                <label class='col-sm-12 control-label-notes'>$langQuestionCount</label>
                                <div class='col-sm-12'>
                                    <select name='question_count' class='form-select'>
                                        <option value='3'" . (($_POST['question_count'] ?? 5) == 3 ? ' selected' : '') . ">3</option>
                                        <option value='5'" . (($_POST['question_count'] ?? 5) == 5 ? ' selected' : '') . ">5</option>
                                        <option value='10'" . (($_POST['question_count'] ?? 5) == 10 ? ' selected' : '') . ">10</option>
                                        <option value='15'" . (($_POST['question_count'] ?? 5) == 15 ? ' selected' : '') . ">15</option>
                                        <option value='20'" . (($_POST['question_count'] ?? 5) == 20 ? ' selected' : '') . ">20</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class='form-group mt-4'>
                                <label class='col-sm-12 control-label-notes'>$langQuestionDiffGrade</label>
                                <div class='col-sm-12'>
                                    <select name='difficulty' class='form-select'>";

                            foreach ($availableDifficulties as $value => $label) {
                                $selected = (($_POST['difficulty'] ?? 'medium') === $value) ? ' selected' : '';
                                $tool_content .= "<option value='$value'$selected>$label</option>";
                            }

                            $tool_content .= "
                                    </select>
                                </div>
                            </div>
                            
                            <div class='form-group mt-4'>
                                <label class='col-sm-12 control-label-notes'>" . ($langQuestionTypes ?? 'Question Types') . "</label>
                                <div class='col-sm-12'>";

                        foreach ($availableQuestionTypes as $value => $label) {
                            $checked = (in_array($value, $_POST['question_types'] ?? ['multiple_choice'])) ? ' checked' : '';
                            $tool_content .= "
                                            <div class='checkbox'>
                                                <label class='label-container' aria-label='$langSelect'>
                                                    <input type='checkbox' name='question_types[]' value='$value'$checked> 
                                                    <span class='checkmark'></span>
                                                    $label
                                                </label>
                                            </div>";
                        }

                        $tool_content .= "
                                </div>
                            </div>
                            
                            <div class='form-group mt-5'>
                                <div class='col-12 d-flex justify-content-end align-items-center'>
                                    <button type='submit' name='generate_questions' class='btn submitAdminBtn'>
                                        $langGenerateQuestions
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class='d-none d-lg-block'>
                <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
            </div>
        </div>
    </div>";

// Display generated questions if available
if (!empty($_SESSION['ai_generated_questions'][$course_id])) {
    $questions = $_SESSION['ai_generated_questions'][$course_id];

    $tool_content .= "
        <div class='col-12 mt-4'>
            <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
                <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                    <h2 class='text-heading-h3'>$langGeneratedQuestions: " .  count($questions) . "</h2>
                </div>
                <div class='card-body'>
                    <form method='post'>
                        " . generate_csrf_token_form_field() . "
                        <div class='alert alert-info'>
                            <i class='fa-solid fa-circle-info fa-lg'></i> 
                            <span>
                                $langSelectQuestions
                            </span>
                        </div>";

    foreach ($questions as $index => $question) {
        $objQuestion = new Question();
        $tool_content .= "
                <div class='card border-left-success question-preview my-4'>
                    <div class='card-body'>
                        <div class='checkbox'>
                            <label class='label-container' aria-label='$langSelect'>
                                <input type='checkbox' name='selected_questions[]' value='$index' checked>
                                <span class='checkmark'></span>
                                <strong>$langQuestion " . ($index + 1) . ":</strong>
                                <p>" . $objQuestion->selectTypeLegend($question['question_type']) . "&nbsp;&mdash;&nbsp;" . $objQuestion->selectDifficultyLegend($question['difficulty']) . "</p>               
                            </label>
                        </div>
                        <div class='question-content' style='margin-left: 20px;'>
                            <p><strong>" . htmlspecialchars($question['question_text']) . "</strong></p>";

        if (!empty($question['options'])) {
            $tool_content .= "<ul>";
            foreach ($question['options'] as $option) {
                $tool_content .= "<li>" . htmlspecialchars($option) . "</li>";
            }
            $tool_content .= "</ul>";
        }

        if (!empty($question['correct_answer'])) {
            $tool_content .= "<p><strong>$langCorrectAnswer:</strong> " . htmlspecialchars($question['correct_answer']) . "</p>";
        }

        if (!empty($question['explanation'])) {
            $tool_content .= "<p><strong>$langExplanation:</strong> " . htmlspecialchars($question['explanation']) . "</p>";
        }

        $tool_content .= "
                                </div>
                            </div>
                        </div>";
    }

    $tool_content .= "
                        <div class='form-group'>
                            <label class='form-label'>$langQuestionCategory</label>
                            <select name='category_id' class='form-select'>";

    foreach ($questionCategories as $catId => $catName) {
        $tool_content .= "<option value='$catId'>$catName</option>";
    }

    $tool_content .= "
                            </select>
                        </div>
                        
                            <div class='form-group mt-5 d-flex justify-content-lg-end justify-content-center align-items-center gap-2 flex-wrap'>";

    // Show appropriate save buttons based on context
    if ($exerciseId > 0) {
        $tool_content .= "
                                <button type='submit' name='add_to_exercise' class='btn submitAdminBtn'>
                                    $langAddToExercise
                                </button>
                                <button type='submit' name='save_questions' class='btn successAdminBtn'>
                                    $langSaveToQuestionBank
                                </button>";
    } else {
        $tool_content .= "
                                <button type='submit' name='save_questions' class='btn successAdminBtn'>
                                    $langSaveToQuestionBank
                                </button>";
    }

    $redirectUrl = $exerciseId > 0 ? "ai_question_generation.php?course=$course_code&exerciseId=$exerciseId" : "ai_question_generation.php?course=$course_code";
    $tool_content .= "
                                <a href='$redirectUrl' class='btn btn-default'>
                                    $langGenerateNew
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>";
}

$tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                <h2 class='text-heading-h3'>" . ($langUsageTips ?? 'Usage Tips') . "</h2>
            </div>
            <div class='card-body'>
                <ul>
                    <li>$langTip1</li>
                    <li>$langTip2</li>
                    <li>$langTip3</li>
                    <li>$langTip4</li>
                </ul>
            </div>
        </div>
    </div>";

// Add JavaScript for enhanced interaction
$head_content .= "
    <script>
        $(document).ready(function() {
            // Show the inputs of the selected content source
            function showSource() {
                var source = $('input[name=\"source\"]:checked').val();
                $('.ai-source').hide();
                $('.ai-source-' + source).show();
            }
            $('input[name=\"source\"]').change(showSource);
            showSource();

            // Add select all checkbox if questions exist
            setTimeout(function() {
                var questionCheckboxes = $('input[name=\"selected_questions[]\"]');
                if (questionCheckboxes.length > 0) {
                    $('.panel-success .panel-heading h3').after(
                        '<div class=\"pull-right\"><label><input type=\"checkbox\" id=\"selectAll\" checked> " . ($langSelectAll ?? 'Select All') . "</label></div>'
                    );
                    
                    // Select/deselect all questions functionality
                    $('#selectAll').change(function() {
                        questionCheckboxes.prop('checked', this.checked);
                    });
                    
                    // Update select all checkbox when individual checkboxes change
                    questionCheckboxes.change(function() {
                        var totalCheckboxes = questionCheckboxes.length;
                        var checkedCheckboxes = questionCheckboxes.filter(':checked').length;
                        $('#selectAll').prop('checked', totalCheckboxes === checkedCheckboxes);
                    });
                }
            }, 100);
        });
    </script>";

draw($tool_content, 2, null, $head_content);
