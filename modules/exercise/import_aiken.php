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

require_once 'AikenParser/Contracts/Arrayable.php';
require_once 'AikenParser/AikenParser.php';
require_once 'AikenParser/Distractor.php';
require_once 'AikenParser/DistractorCollection.php';
require_once 'AikenParser/TestItem.php';
require_once 'AikenParser/TestItemCollection.php';

require_once 'question.class.php';
require_once 'answer.class.php';

$require_editor = TRUE;
$require_current_course = TRUE;
$require_help = TRUE;
$helpTopic = 'exercises';
$helpSubTopic = 'import_aiken';

use Aiken\Parser\AikenParser;

$toolName = $langImportAiken;

load_js('bootstrap-slider');

$head_content .= "<script>
    $(function() {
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
    });
</script> ";


$html = $quiz = '';
$weight = 1;


// question difficulty
$objQuestion = new Question();
$difficulty = $objQuestion->selectDifficulty();
$category = $objQuestion->selectCategory();
// question categories
$q_cats = Database::get()->queryArray("SELECT * FROM exercise_question_cats WHERE course_id = ?d ORDER BY question_cat_name", $course_id);
$options = "<option value='0'>-- $langQuestionWithoutCat --</option>";
foreach ($q_cats as $q_cat) {
    $selected = '';
    if (isset($_POST['validate']) && $_POST['category'] == $q_cat->question_cat_id) {
        $selected = 'selected';
    }
    $options .= "<option value='{$q_cat->question_cat_id}' $selected>" . q($q_cat->question_cat_name) . "</option>";
}

if (isset($_POST['validate'])) {
    $quiz = $_POST['quiz'];
    $weight = $_POST['weight'];
    $category = $_POST['category'];
    $difficulty = $_POST['difficulty'];
    $aiken = new AikenParser();
    $aiken->setQuiz($quiz);
    try {
        $itemCollection = $aiken->buildTestItemCollection($weight);
        $html = $itemCollection->toHTML();
    } catch (\Throwable $e) {
        $html = "<h4>$langDelTitle</h4>";
        $html .= $aiken->getWarnings();
        $html .= "<h4>$langErrors</h4>";
        $html .= $e->getMessage();
    }
} else if (isset($_POST['aiken_import'])) {
    $quiz = html_entity_decode($_POST['quiz'], ENT_QUOTES);
    $weight = $_POST['weight'];
    $category = $_POST['category'];
    $difficulty = $_POST['difficulty'];
    $aiken = new AikenParser();
    $aiken->setQuiz($quiz);
    try {
        $itemCollection = $aiken->buildTestItemCollection($weight, $category, $difficulty);
        $res = $itemCollection->toArray();
        importToQuestionPool($res);
        Session::flash('message', $langImportWithSuccess);
        Session::flash('alert-class', 'alert-success');
        redirect_to_home_page("modules/exercise/question_pool.php?course=$course_code");
    } catch (\Throwable $e) {
        $html = "<h4>$langDelTitle</h4>";
        $html .= $aiken->getWarnings();
        $html .= "<h4>$langErrors</h4>";
        $html = $e->getMessage();
    }
}

$tool_content .= "
    <div class='alert alert-info'>
        <i class='fa-solid fa-circle-info fa-lg'></i>
        <span>$langAikenFormatNote<span>
    </div>
    <div class='alert alert-info'>
        <i class='fa-solid fa-circle-info fa-lg'></i>
        <span>$langAikenFormatExplain</span>
    </div> 
    <div class='d-lg-flex gap-4 mt-4'>
        <div class='flex-grow-1'>
            <h2 class='text-heading-h3'>$langExercises</h2>
            <div class='form-wrapper form-edit rounded mt-0'>
                <form class='form-horizontal' name='myform' method='post' role='form' action=''>
                    <div class='form-group'>
                        <div class='col-12'>
                            <textarea name='quiz' rows='45' style='width:100%; height:calc(100vh - 300px);' placeholder='$langAikenFormatExample'>$quiz</textarea>
                        </div>
                    </div>
                    <div class='form-group mt-4'>
                        <div class='col-12'>                            
                            <label for='weight_id' class='col-12 control-label-notes mb-1'>$langGradePerQuestion:</label>
                            <input id='weight_id' class='form-control' type='number' style='width:70px' step='0.01' name='weight' value='$weight'>
                            <span class='help-block'>($langAikenWithNoGrades)</span>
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
                    
                    <div class='form-group mt-4'>
                        <div class='col-12'>
                            <input class='submitAdminBtn' type='submit' name='validate' value='$langCheck'>
                        </div>
                    </div>
                    
                </form>
            </div>
        </div>
        <div class='d-none d-lg-block'>
            <img class='form-image-modules' src='". get_form_image() . "' alt='$langImgFormsDes'>
        </div>
    </div>
    <div class='d-lg-flex gap-4 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3 p-3 w-100'>
            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                <h2 class='text-heading-h3'>$langCheckResults</h2>
            </div>
            <div class='card-body'>
                <div class='form-wrapper form-edit rounded'>
                    <div class='form-group'>
                        <form class='form-horizontal' role='form' name='myform' method='post' action=''>
                            <div class='form-group'>
                                <div>
                                    $html
                                </div>
                            </div>                                    
                            <div class='form-group mt-4'>
                                <div class='col-12'>
                                    <input class='submitAdminBtn' type='submit' name='aiken_import' value='$langImport'>
                                </div>
                            </div>
                            <input type='hidden' name='quiz' value='" . htmlentities($quiz, ENT_QUOTES) . "'>
                            <input type='hidden' name='weight' value='$weight'>
                            <input type='hidden' name='difficulty' value='$difficulty'>
                            <input type='hidden' name='category' value='$category'>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
";


/**
 * @brief import questions in question pool
 * @param $data
 * @return void
 */
function importToQuestionPool($data): void
{
    foreach ($data as $question_data) { // question
        $q = new Question();
        $q->updateTitle($question_data['question']);
        $q->updateType(UNIQUE_ANSWER);
        $q->updateWeighting($question_data['score']);
        $q->updateCategory($question_data['category']);
        $q->updateDifficulty($question_data['difficulty']);
        $q->save();
        $qid = $q->selectId();
        $position = 0;
        foreach ($question_data['answers'] as $answer_data) { // answers
            $position++;
            $a = new Answer($qid);
            $right_answer = ($answer_data['isCorrect'] == 'yes') ? 1 : 0;
            $a->createAnswer($answer_data['answer'], $right_answer, '', $answer_data['weighting'], $position);
            $a->save();
        }
    }
}
