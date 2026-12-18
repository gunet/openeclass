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

load_js('bootstrap-slider');
load_js('tools.js');
load_js('slimselect');

$head_content .= "<script>
$(function() {
    const textarea = $('#questionName');
    if (textarea.length) {
        const adjustHeight = function() {
            $(this).css('height', 'auto').css('height', this.scrollHeight + 'px');
        };
        textarea.on('input', adjustHeight);
        setTimeout(() => {
            textarea.trigger('input');
        }, 100);
    }


    slimSelectFun (
        '#questionCat', 
        '" . js_escape(trans('langSearch')) . "', 
        '" . js_escape(trans('langWelcomeSelect')) . "', 
        '" . js_escape(trans('langSelectAll')) . "', 
        '" . js_escape(trans('langListChoices')) . "'
    );
    var diffArray = ['$langQuestionNotDefined','$langQuestionVeryEasy', '$langQuestionEasy', '$langQuestionModerate', '$langQuestionDifficult', '$langQuestionVeryDifficult']
    $('#questionDifficulty').slider({
        tooltip: 'hide',
    formatter: function(value) {
            $('#questionDifficultyValue').text(diffArray[value]);
            removeLabel();
            addLabel(value);
    }
    });
    $('#questionDifficulty').on('slide', function(slideEvt) {
        $('#questionDifficultyValue').text(diffArray[slideEvt.value]);
        removeLabel();
        addLabel(slideEvt.value);
    });
    function removeLabel() {
        $('#questionDifficultyValue').removeClass(function (index, css) {
            return (css.match (/\blabel-\S+/g) || []).join(' ');
        });
    }
    function addLabel(value) {
        if (value == 0) $('#questionDifficultyValue').addClass('label-default');
        else if(value>0  && value < 3) $('#questionDifficultyValue').addClass('label-success');
        else if (value == 3) $('#questionDifficultyValue').addClass('label-warning');
        else if (value > 3 && value <= 5) $('#questionDifficultyValue').addClass('label-danger');
    }
    $('input[name=answerType]').not('#free_text_selector').click(hideGrade);
    $('input[name=answerType]').not('#fill_in_blanks_selector').click(hideFillInChoices);
    $('input[name=answerType]#free_text_selector').click(showGrade);
    $('input[name=answerType]#fill_in_blanks_selector').click(showFillInChoices);
    $('input[name=fillInBlanksOptions]').change(updateFillInBlanksAnswerTypeValue);
    function hideGrade(){
        $('input[name=questionGrade]').prop('disabled', true).closest('div.form-group').addClass('hide');
    }
    function showGrade(){
        $('input[name=questionGrade]').prop('disabled', false).closest('div.form-group').removeClass('hide');
    }
    function hideCodeExercise(){
        $('#codeExerciseWrapper').addClass('hide');
        $('input[name=code_exercise]').prop('disabled', true);
        $('select[name=code_language]').prop('disabled', true);
    }
    function showCodeExercise(){
        $('#codeExerciseWrapper').removeClass('hide');
        $('input[name=code_exercise]').prop('disabled', false);
        $('select[name=code_language]').prop('disabled', false);
    }
    function toggleCodeLanguage(){
        if ($('input[name=code_exercise]').is(':checked')) {
            $('#codeLanguageWrapper').removeClass('hide');
            $('select[name=code_language]').prop('disabled', false);
        } else {
            $('#codeLanguageWrapper').addClass('hide');
            $('select[name=code_language]').prop('disabled', true);
        }
    }
    function showFillInChoices(){
        $('#fillInBlanksOptions').removeClass('hide');
    }
    function hideFillInChoices(){
        $('#fillInBlanksOptions').addClass('hide');
    }
    function updateFillInBlanksAnswerTypeValue(){
        $('input[name=answerType]#fill_in_blanks_selector').val($(this).val());
    }

    var selectTypeAnswer = document.getElementById('answerTypeSelected');
    var selectedOption = selectTypeAnswer.options[selectTypeAnswer.selectedIndex];
    if (selectedOption.selected && selectedOption.value == 7) {
        $('.fill_in_blank_strict').removeClass('d-none').addClass('d-block');
    } else {
        $('.fill_in_blank_strict').removeClass('d-block').addClass('d-none');
    }
    $('#answerTypeSelected').on('click', function () {
        var selectTypeAnswer = document.getElementById('answerTypeSelected');
        var selectedOption = selectTypeAnswer.options[selectTypeAnswer.selectedIndex];
        if (selectedOption.selected && selectedOption.value == 7) {
            $('.fill_in_blank_strict').removeClass('d-none').addClass('d-block');
            hideGrade();
            hideCodeExercise();
        } else {
            $('.fill_in_blank_strict').removeClass('d-block').addClass('d-none');
            if (selectedOption.selected && (selectedOption.value == 6 || selectedOption.value == 13 || selectedOption.value == 14)) {
                showGrade();
                if (selectedOption.value == 6) {
                    showCodeExercise();
                } else {
                    hideCodeExercise();
                }
            } else {
                hideGrade();
                hideCodeExercise();
            }
        }
    });

    // Handle code exercise checkbox toggle
    $('input[name=code_exercise]').on('change', toggleCodeLanguage);

    $('.deletePicture').on('click', function () {
        var eid = $(this).attr('data-exercise-id');
        var qid = $(this).attr('data-question-id');
        let baseUrl = '{$urlServer}modules/exercise/admin.php?course={$course_code}&exerciseId=' + eid + '&modifyQuestion=' + qid + '&deletePicture=1&" . generate_csrf_token_link_parameter() . "';
        if (confirm('$langConfirmDelete')) {
            window.location.href = baseUrl;
        }
    });

 });
</script>
 ";

// Delete image of question
if (isset($_GET['deletePicture']) && isset($_GET['modifyQuestion'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
    $modifyQuestion = intval($_GET['modifyQuestion']);
    // read() checks that the question belongs to the current course
    if ($objQuestion->read($modifyQuestion)) {
        $objQuestion->removePicture();
    }
    redirect_to_home_page("modules/exercise/admin.php?course=$course_code&exerciseId=" . intval($_GET['exerciseId'] ?? 0) . "&modifyQuestion=$modifyQuestion");
}

// the question form has been submitted
if (isset($_POST['submitQuestion'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    $v = new Valitron\Validator($_POST);
    $v->rule('required', array('questionName'));
    $v->labels(array(
        'questionName' => "$langTheField $langQuestion"
    ));
    if ($v->validate()) {
        $questionName = canonicalize_whitespace($_POST['questionName']);
        $questionDescription = purify($_POST['questionDescription']);
        $questionFeedback = purify($_POST['questionFeedback']);
        $answerType = intval($_POST['answerType']);
        if ($answerType == FILL_IN_BLANKS_TOLERANT && isset($_POST['fill_in_blank_strict'])) {
            $answerType = intval($_POST['fill_in_blank_strict']); // strict fill in blanks
        }

        // It requires to be uploaded an image for this type of question
        if (isset($_FILES['imageUpload']) && !is_uploaded_file($_FILES['imageUpload']['tmp_name']) && $answerType == DRAG_AND_DROP_MARKERS) {
            Session::flash('message', $langRequiresImageUploadedForThisType);
            Session::flash('alert-class', 'alert-warning');
            $actionType = $_GET['modifyQuestion'] ? "&modifyQuestion=$_GET[modifyQuestion]" : "&newQuestion=yes";
            redirect_to_home_page("modules/exercise/admin.php?course=$course_code&exerciseId=" . intval($_GET['exerciseId']) . $actionType);
        }

        // no name given
        if (empty($questionName)) {
            $msgErr = $langGiveQuestion;
        }
        if (isset($_GET['modifyQuestion'])) {
            $objQuestion->read($_GET['modifyQuestion']);
        }
        $objQuestion->updateTitle($questionName);

        // If the current question is calculated type
        if ($answerType == CALCULATED) {
            $des = Database::get()->querySingle("SELECT `description` FROM exercise_question WHERE id = ?d", $objQuestion->selectId());
            $arr_des = unserialize($des->description);
            $arrQ = [
                'question_description' => purify($_POST['questionDescription']),
                'arithmetic_expression' => $arr_des['arithmetic_expression'] ?? ''
            ];
            $questionDescription = serialize($arrQ);
        }
        $objQuestion->updateDescription($questionDescription);
        $objQuestion->updateFeedback($questionFeedback);
        $objQuestion->updateType($answerType);
        // fill in blanks: size blanks to their answer. Merged into the existing JSON options.
        if ($answerType == FILL_IN_BLANKS or $answerType == FILL_IN_BLANKS_TOLERANT) {
            $questionOptions = json_decode($objQuestion->selectOptions() ?? '', true) ?: [];
            if (isset($_POST['fill_in_blank_answer_width'])) {
                $questionOptions['blankWidthByAnswer'] = true;
            } else {
                unset($questionOptions['blankWidthByAnswer']);
            }
            $objQuestion->updateOptions($questionOptions ? json_encode($questionOptions) : null);
        }
        $objQuestion->updateDifficulty($_POST['difficulty']);
        $objQuestion->updateCategory($_POST['category']);

        // If grade field set (only in Free text questions)
        if (isset($_POST['questionGrade'])) {
            $objQuestion->updateWeighting(str_replace(',', '.', $_POST['questionGrade']));
        }

        // Save code exercise options (only for Free text questions)
        if ($answerType == FREE_TEXT) {
            $codeOptions = [];
            if (isset($_POST['code_exercise']) && $_POST['code_exercise'] == '1') {
                require_once __DIR__ . '/code_exercise_languages.inc.php';
                $codeOptions['code_exercise'] = true;
                $codeLanguage = $_POST['code_language'] ?? '';
                $codeOptions['code_language'] = isset(code_exercise_languages()[$codeLanguage]) ? $codeLanguage : CODE_EXERCISE_DEFAULT_LANGUAGE;
            } else {
                $codeOptions['code_exercise'] = false;
            }
            $objQuestion->updateOptions(json_encode($codeOptions));
        } else {
            // Clear code exercise options for non-free-text questions
            $objQuestion->updateOptions(null);
        }

        if (isset($_GET['exerciseId'])) {
            $exerciseId = intval($_GET['exerciseId']);
            $objQuestion->save($exerciseId);
        } else {
            $objQuestion->save();
        }
        $questionId = $objQuestion->selectId();
        // upload picture
        if (isset($_FILES['imageUpload']) && is_uploaded_file($_FILES['imageUpload']['tmp_name'])) {
            if ($answerType == DRAG_AND_DROP_MARKERS) {
                $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/svg+xml'];
                $fileType = mime_content_type($_FILES['imageUpload']['tmp_name']);
                if (!in_array($_FILES['imageUpload']['type'], $allowedTypes)) {
                    Session::flash('message', $langRequiresImageUploadedForThisType);
                    Session::flash('alert-class', 'alert-warning');
                    redirect_to_home_page("modules/exercise/admin.php?course=$course_code&exerciseId=" . intval($_GET['exerciseId']) . "&newQuestion=yes");
                }
            }

            require_once 'include/lib/fileUploadLib.inc.php';
            validateUploadedFile($_FILES['imageUpload']['name'], 2);

            $type = $_FILES['imageUpload']['type'];
            if (!$objQuestion->uploadPicture($_FILES['imageUpload']['tmp_name'], $type)) {
                $tool_content .= "<div class='alert alert-danger'><i class='fa-solid fa-circle-xmark fa-lg'></i><span>$langInvalidPicture</span></div>";
            }
        }
        if (isset($exerciseId)) {
            // adds the question ID into the question list of the Exercise object
            if ($objExercise->addToList($questionId)) {
                $objExercise->save();
                $nbrQuestions++;
            }
        }

        // if the answer type is free text (which means it doesn't have predefined answers)
        // redirect to either pool or edit exercise page,
        // else redirect to modify answers page in order to add answers to question
        if ($answerType == FREE_TEXT or $answerType == ORAL or $answerType == UPLOAD_FILE) {
            $redirect_url = (isset($exerciseId)) ? "modules/exercise/admin.php?course=$course_code&exerciseId=$exerciseId&htopic=6" : "modules/exercise/question_pool.php?course=$course_code";
            if ($answerType == FREE_TEXT) {
                require_once 'include/lib/ai/services/AIExerciseEvaluationService.php';
                $aiService = new AIService($course_id, $uid); // Check if AI evaluation is available
                if ($aiService->isEnabledForCourse(AI_MODULE_FREE_TEXT_EVALUATION)) { // redirect to modify answers page to configure answers/AI evaluation
                    if (isset($_GET['modifyQuestion'])) { // existing question
                        $redirect_url = "modules/exercise/admin.php?course=$course_code" . ((isset($exerciseId)) ? "&exerciseId=$exerciseId" : "") . "&modifyAnswers=$questionId&htopic=$answerType";
                    } else { // new question
                        $redirect_url = "modules/exercise/admin.php?course=$course_code" . ((isset($exerciseId)) ? "&exerciseId=$exerciseId" : "") . "&modifyAnswers=$questionId&htopic=$answerType";
                    }
                }
            }
        } else { // all other question types
            if (isset($_GET['modifyQuestion'])) { // existing question
                $redirect_url = "modules/exercise/admin.php?course=$course_code".((isset($exerciseId))? "&exerciseId=$exerciseId" : "")."&modifyAnswers=$questionId";
            } else { // new question
                $redirect_url = "modules/exercise/admin.php?course=$course_code".((isset($exerciseId))? "&exerciseId=$exerciseId" : "")."&modifyAnswers=$questionId&htopic=$answerType";
            }
        }
        redirect_to_home_page($redirect_url);
    } else {
        Session::flashPost()->Messages($langFormErrors)->Errors($v->errors());
        $new_or_modif = isset($_GET['modifyQuestion']) ? "&modifyQuestion=$_GET[modifyQuestion]" : "&newQuestion=yes";
        $exercise_or_pool = isset($_GET['exerciseId']) ? "&exerciseId=$_GET[exerciseId]" : "";
        redirect_to_home_page("modules/exercise/admin.php?course={$course_code}{$exercise_or_pool}{$new_or_modif}");
    }
} else {
    // if we don't come here after having canceled the warning message "used in several exercises"
    if (!isset($buttonBack)) {
        $questionName = $objQuestion->selectTitle();
        $questionDescription = $objQuestion->selectDescription();
        $questionFeedback = $objQuestion->selectFeedback();
        $answerType = $objQuestion->selectType();
        if ($answerType == CALCULATED) {
            $arr_des = unserialize($objQuestion->selectDescription());
            $questionDescription = $arr_des['question_description'];
        }
        $difficulty = $objQuestion->selectDifficulty();
        $category = $objQuestion->selectCategory();
        $questionWeight = $objQuestion->selectWeighting();

        // Load code exercise options
        require_once __DIR__ . '/code_exercise_languages.inc.php';
        $codeLanguage = code_exercise_language($objQuestion->selectOptions());
        $codeExerciseEnabled = $codeLanguage !== null;
    }
}
if (isset($_GET['newQuestion']) || isset($_GET['modifyQuestion'])) {
    $questionId = $objQuestion->selectId();
    // is picture set ?
    $okPicture = file_exists($picturePath . '/quiz-' . $questionId);
    // if there is an error message
    if (!empty($msgErr)) {
        $tool_content .= "<div class='alert alert-danger'><i class='fa-solid fa-circle-xmark fa-lg'></i><span>$msgErr</span></div>\n";
    }

    if (isset($_GET['newQuestion'])) {
        $form_submit_action = "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;" . ((isset($exerciseId)) ? "exerciseId=$exerciseId" : "") . "&amp;newQuestion=" . urlencode($_GET['newQuestion']);
        $link_back = isset($exerciseId) ? "admin.php?course=$course_code&exerciseId=$exerciseId" : "question_pool.php?course=$course_code";

    } else {
        $form_submit_action = "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;" . ((isset($exerciseId)) ? "exerciseId=$exerciseId" : "") . "&amp;modifyQuestion=" . urlencode($_GET['modifyQuestion']);
        $link_back = "admin.php?course=$course_code" . (isset($exerciseId) ? "&exerciseId=$exerciseId" : "") . "&modifyAnswers=$_GET[modifyQuestion]";
    }
    $action_bar = action_bar(array(
        array('title' => $langBack,
            'url' => $link_back,
            'icon' => 'fa-reply',
            'level' => 'primary'
        )
    ));
    $answerType = $objQuestion->selectType();
    $tool_content .= $action_bar;
    $q_cats = Database::get()->queryArray("SELECT * FROM exercise_question_cats WHERE course_id = ?d ORDER BY question_cat_name", $course_id);

    if (Session::has('questionName')) {
        $questionName = Session::get('questionName');
    }
    if (Session::has('questionDescription')) {
        $questionDescription = Session::get('questionDescription');
    }
    if (Session::has('questionFeedback')) {
        $questionFeedback = Session::get('questionFeedback');
    }
    if (Session::has('category')) {
        $category = Session::get('category');
    }
    if (Session::has('difficulty')) {
        $difficulty = Session::get('difficulty');
    }
    if (Session::has('answerType')) {
        $answerType = Session::get('answerType');
    }
    // fill in blanks: are blanks sized to their answer? (JSON in the question's options)
    $questionOptions = json_decode($objQuestion->selectOptions() ?? '', true);
    $blankWidthByAnswer = !empty($questionOptions['blankWidthByAnswer']);
    $options = "<option value='0'>-- $langQuestionWithoutCat --</option>\n";
    foreach ($q_cats as $q_cat) {
        $options .= "<option value='{$q_cat->question_cat_id}' " . (($category == $q_cat->question_cat_id) ? 'selected' : '') . '>' . q($q_cat->question_cat_name) . "</option>\n";
    }
    enableCheckFileSize();

    $qTypesNoStricterMode = array(ORAL => $langOral, UPLOAD_FILE => $langUploadFile);
    $stricterExamMode = $objExercise->getOption('stricterExamRestriction') ? 1: 0;
    if ($stricterExamMode) {
        $qTypesNoStricterMode = [];
    }

    $tool_content .= "
        <div class='d-lg-flex gap-4 mt-4'>
        <div class='flex-grow-1'><div class='form-wrapper form-edit rounded'>
            <form class='form-horizontal' role='form' enctype='multipart/form-data' method='post' action='$form_submit_action'>
            " . generate_csrf_token_form_field() . "
            <fieldset>
            <legend class='mb-0' aria-label='$langForm'></legend>                             
            <div class='row form-group " . (Session::getError('questionName') ? "has-error" : "") . "'>
                <label for='questionName' class='col-12 control-label-notes mb-1'>$langQuestion <span class='asterisk Accent-200-cl'>(*)</span></label>
                <div class='col-12'>
                    <textarea name='questionName' class='form-control auto-expand' id='questionName' rows='1' placeholder='$langQuestion' style='resize: none; overflow: hidden; min-height: 38px;'>" . q($questionName) . "</textarea>
                      <span class='help-block Accent-200-cl'>" . Session::getError('questionName') . "</span>
                </div>
            </div>";
            if (isset($_GET['modifyQuestion'])) {
                $answertype_hidden_input = "<input type='hidden' name='answerType' value='$answerType'>";
                $disabled = "disabled";
            } else {
                $disabled = $answertype_hidden_input = "";
            }

            $tool_content .= "
                <div class='row form-group mt-4'>
                    <div class='col-12 control-label-notes mb-1'>$langAnswerType</div>                        
                        <div class='col-12'>
                            " . selection(
                                [
                                    UNIQUE_ANSWER => $langUniqueSelect,
                                    MULTIPLE_ANSWER => $langMultipleSelect,
                                    TRUE_FALSE => $langTrueFalse,
                                    FILL_IN_BLANKS_TOLERANT => "$langFillBlanks",
                                    FILL_IN_FROM_PREDEFINED_ANSWERS => "$langFillFromSelectedWords",
                                    MATCHING => $langMatching,
                                    ORDERING => $langOrdering,
                                    DRAG_AND_DROP_TEXT => "$langDragAndDropText",
                                    DRAG_AND_DROP_MARKERS => "$langDragAndDropMarkers",
                                    CALCULATED => $langCalculated,
                                    FREE_TEXT => "$langFreeText",
                                    ...$qTypesNoStricterMode
                                ],
                                'answerType',
                                (isset($answerType)) ? ($answerType == FILL_IN_BLANKS ? FILL_IN_BLANKS_TOLERANT : $answerType) : UNIQUE_ANSWER,
                                "id='answerTypeSelected' $disabled"
                            ) . "
                            $answertype_hidden_input
                            <div class='mt-2 checkbox fill_in_blank_strict d-none'>
                                                <label class='label-container' aria-label='$langSettingSelect'>
                                                    <input type='checkbox' name='fill_in_blank_strict' value=".FILL_IN_BLANKS." ". ($answerType == FILL_IN_BLANKS ? 'checked' : '') .">
                                                    <span class='checkmark'></span>$langFillBlanksStrict $langFillBlanksStrictExample
                                                </label>
                                                <label class='label-container' aria-label='$langSettingSelect'>
                                                    <input type='checkbox' name='fill_in_blank_answer_width' value='1' ". ($blankWidthByAnswer ? 'checked' : '') .">
                                                    <span class='checkmark'></span>$langFillBlanksAnswerWidth
                                                </label>
                            </div>
                        </div>
                    </div>";

            $tool_content .= "<div class='row form-group ".(($answerType != FREE_TEXT and $answerType != ORAL and $answerType != UPLOAD_FILE) ? "hide": "")." mt-4'>
                <label for='questionGrade' class='col-12 control-label-notes mb-1'>$langGradebookGrade</label>
                <div class='col-12'>
                  <input name='questionGrade' type='text' class='form-control' id='questionGrade' placeholder='$langGradebookGrade' value='$questionWeight'".(($answerType != 6 and $answerType != 13) ? " disabled": "").">
                </div>
            </div>";

            // Code exercise checkbox and language dropdown (only for FREE_TEXT type 6)
            require_once __DIR__ . '/code_exercise_languages.inc.php';
            $codeExerciseChecked = ($codeExerciseEnabled ?? false) ? 'checked' : '';
            $codeLanguageHide = ($codeExerciseEnabled ?? false) ? '' : 'hide';
            $codeLanguageDisabled = ($codeExerciseEnabled ?? false) ? '' : 'disabled';
            $codeLanguageOptions = [];
            foreach (code_exercise_languages() as $value => $opts) {
                $codeLanguageOptions[$value] = $opts['name'];
            }
            $codeLanguageSelect = selection($codeLanguageOptions, 'code_language', $codeLanguage ?? CODE_EXERCISE_DEFAULT_LANGUAGE, '');

            $tool_content .= "<div id='codeExerciseWrapper' class='row form-group ".(($answerType != FREE_TEXT) ? "hide": "")." mt-4'>
                <div class='col-12'>
                    <div class='checkbox'>
                        <label class='label-container' aria-label='$langSettingSelect'>
                            <input type='checkbox' name='code_exercise' value='1' id='codeExerciseCheck' $codeExerciseChecked ".(($answerType != FREE_TEXT) ? "disabled" : "").">
                            <span class='checkmark'></span>$langCodeExercise
                        </label>
                    </div>
                </div>
            </div>";

            $tool_content .= "<div id='codeLanguageWrapper' class='row form-group $codeLanguageHide mt-4'>
                <label for='code_language' class='col-12 control-label-notes mb-1'>$langCodeExerciseLang</label>
                <div class='col-12'>
                    $codeLanguageSelect
                </div>
            </div>";

            if (!$okPicture) {
                $tool_content .= "
                    <div class='row form-group mt-4'>
                        <label for='imageUpload' class='col-12 control-label-notes mb-1'>$langAddPicture</label>
                        <div class='col-12'>
                            " . fileSizeHidenInput() . "   
                            <input type='file' name='imageUpload' id='imageUpload'>
                        </div>
                    </div>
                ";
            } else {
                $tool_content .= "
                    <div class='row form-group mt-4'>
                        <div class='col-12 d-flex justify-content-start align-items-center gap-2'>
                            <img style='max-height:100px;max-width:150px;' src='../../$picturePath/quiz-$questionId'>
                            <a data-question-id='" . intval($_GET['modifyQuestion'] ?? 0) . "' data-exercise-id='" . intval($_GET['exerciseId'] ?? 0) . "' class='btn deleteAdminBtn deletePicture'>$langDeletePicture</a>
                        </div>
                    </div>
                ";
            }

            $tool_content .= "
                <div class='row form-group mt-4'>
                    <label for='questionDescription' class='col-12 control-label-notes mb-1'>$langQuestionDescription</label>
                    <div class='col-12'>

                      ". rich_text_editor('questionDescription', 4, 50, $questionDescription, options: array('id' => 'questionDescription')) ."
                    </div>
                </div>
                <div class='row form-group mt-4'>
                    <label for='questionCat' class='col-12 control-label-notes mb-1'>$langQuestionCat</label>
                    <div class='col-12'>
                        <select name='category' id='questionCat' class='form-control'>
                            $options
                        </select>
                    </div>
                </div>
                <div class='row form-group mt-4'>
                    <label for='questionDifficulty' class='col-12 control-label-notes mb-1'>$langQuestionDiffGrade</label>
                    <div class='col-12'>
                        <div class='col-sm-2'>
                            <input id='questionDifficulty' name='difficulty' data-slider-id='ex1Slider' type='text' data-slider-min='0' data-slider-max='5' data-slider-step='1' data-slider-value='$difficulty'/>
                        </div>
                        <div class='col-sm-10'>
                            <span id='questionDifficultyValue' class='label label-default'></span>
                        </div>
                    </div>
                </div>                    
                <div class='row form-group mt-4'>
                    <label for='questionFeedback' class='col-12 control-label-notes mb-1'>$langQuestionFeedback</label>
                    <div class='col-12'>
                      ". rich_text_editor('questionFeedback', 4, 50, $questionFeedback, options: array('id' => 'questionFeedback')) ."
                    </div>
                </div>
                <div class='row'>
                    <div class='col-12 mt-5 d-flex justify-content-end align-items-center gap-2'>                                          
                            <input type='submit' class='btn submitAdminBtn' name='submitQuestion' value='$langCreate'>
                            <a href='$link_back' class='btn cancelAdminBtn'>$langCancel</a>                    
                    </div>
                </div>
              </fieldset>
            </form>
            </div></div><div class='d-none d-lg-block'>
                <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
            </div>
        </div>";
}
