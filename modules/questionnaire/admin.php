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

$require_editor = TRUE;
$require_current_course = TRUE;
$require_help = TRUE;
$helpTopic = 'questionnaire';

require_once '../../include/baseTheme.php';
require_once 'include/log.class.php';
require_once 'functions.php';
require_once 'include/lib/ai/services/AITextGeneratorService.php';
require_once 'modules/lti_consumer/lti-functions.php';
require_once 'modules/admin/extconfig/limesurveyapp.php';

load_js('tools.js');

$toolName = $langQuestionnaire;
$navigation[] = array('url' => "index.php?course=$course_code", 'name' => $langQuestionnaire);

if (isset($_REQUEST['pid'])) {
    $pid = intval($_REQUEST['pid']);
    // The poll must belong to the current course (prevents modifying polls of other courses).
    if (!Database::get()->querySingle("SELECT pid FROM poll WHERE pid = ?d AND course_id = ?d", $pid, $course_id)) {
        redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
    }
}

// CSRF protection: every POST request (forms and AJAX) must carry a valid token
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
}

//Identifying ajax request that cancels an active attempt
if(!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    // Delete sub_question for the specific question when its type is table type
    if (isset($_POST['remove_sub_id']) && isset($_POST['q_id'])) {
        $sub_q = intval($_POST['remove_sub_id']);
        $q_id = intval($_POST['q_id']);
        // The question must belong to the current poll.
        if (isset($pid) && Database::get()->querySingle("SELECT pqid FROM poll_question WHERE pqid = ?d AND pid = ?d", $q_id, $pid)) {
            Database::get()->query("DELETE FROM poll_question_answer WHERE pqid = ?d AND sub_question = ?d", $q_id, $sub_q);
        }
        exit();
    }
}

if(!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_POST['assign_type'])) {
        if ($_POST['assign_type'] == 2) {
            $data = Database::get()->queryArray("SELECT name, id FROM `group`
                                WHERE course_id = ?d ORDER BY name", $course_id);
        } elseif ($_POST['assign_type'] == 1) {
            $data = Database::get()->queryArray("SELECT user.id AS id, surname, givenname
                                    FROM user, course_user
                                    WHERE user.id = course_user.user_id
                                        AND course_user.course_id = ?d
                                        AND course_user.status = " . USER_STUDENT . "
                                        AND user.id
                                    ORDER BY surname", $course_id);
        }
        echo json_encode($data);
    }
    if (isset($pid)) {
        if (isset($_POST['toReorder'])) {
            reorder_table('poll_question', 'pid', $pid, $_POST['toReorder'],
                $_POST['prevReorder'] ?? null, 'pqid', 'q_position');
        }
        updatePageBreak($pid);
    }
    exit;
}

if (isset($_POST['submitPoll'])) {
    $v = new Valitron\Validator($_POST);
    $v->rule('required', ['PollName', 'PollStart', 'PollEnd', 'survey_type']);
    $v->rule('date', ['PollStart', 'PollEnd']);
    $v->labels([
        'PollName' => "$langTheField $langTitle",
        'PollStart' => "$langTheField $langTitle",
        'PollEnd' => "$langTheField $langTitle",
        'survey_type' => "$langTheField $langType",
    ]);
    if($v->validate()) {
        $PollName = $_POST['PollName'];
        $PollStart = date('Y-m-d H:i', strtotime($_POST['PollStart']));
        $PollEnd = date('Y-m-d H:i', strtotime($_POST['PollEnd']));
        $PollDescription = purify($_POST['PollDescription']);
        $PollEndMessage = purify($_POST['PollEndMessage']);
        $PollAnonymized = isset($_POST['PollAnonymized']) ? $_POST['PollAnonymized'] : 0;
        $PollShowResults = isset($_POST['PollShowResults']) ? $_POST['PollShowResults'] : 0;
        $MulSubmissions = isset($_POST['MulSubmissions']) ? $_POST['MulSubmissions'] : 0;
        $DefaultAnswer = isset($_POST['DefaultAnswer']) ? $_POST['DefaultAnswer'] : 0;
        $PollAssignToSpecific = isset($_POST['assign_to_specific']) ? intval($_POST['assign_to_specific']) : 0;
        if ($PollAssignToSpecific > 2 or $PollAssignToSpecific < 0) {
            $PollAssignToSpecific = 0;
        }
        $PollAssignees = filter_input(INPUT_POST, 'ingroup', FILTER_VALIDATE_INT, FILTER_REQUIRE_ARRAY);
        $PollSurveyType = intval($_POST['survey_type']);
        if (isset($pid)) {
            // Ο τύπος του ερωτηματολογίου δεν μπορεί να αλλάξει εφόσον υπάρχουν υποβολές από χρήστες ή έχουν προστεθεί ερωτήσεις. 
            // Η μόνη εξαίρεση είναι η εναλλαγή μεταξύ γενικού τύπου και τύπου που επιτρέπουν πολλαπλές υποβολές με διατήρηση ιστορικού,
            // υπό την προϋπόθεση ότι περιέχουν ερωτήσεις αλλά δεν έχουν ακόμη λάβει υποβολές από χρήστες.
            $oldPoll = Database::get()->querySingle("SELECT type FROM poll WHERE pid = ?d AND course_id = ?d", $pid, $course_id);
            if ($oldPoll && $oldPoll->type != $PollSurveyType) {
                $switchableTypes = [POLL_NORMAL, POLL_MULTIPLE_SUBMISSIONS_HISTORY];
                if (pollHasUserAnswers($pid) ||
                    (hasPollQuestions($pid) && (!in_array($oldPoll->type, $switchableTypes) || !in_array($PollSurveyType, $switchableTypes)))) {
                    $PollSurveyType = $oldPoll->type;
                }
            }
        }
        if ($PollSurveyType == POLL_MULTIPLE_SUBMISSIONS_HISTORY) {
            // Πρέπει να είναι ενεργό η πολλαπλή υποβολή αν ο τύπος ερωτηματολογίου είναι με αποθήκευση ιστορικού υποβολών
            $MulSubmissions = 1;
        }
        $lti_template = $_POST['lti_template'] ?? NULL;
        $launchcontainer = $_POST['lti_launchcontainer'] ?? NULL;
        $display_position = (isset($_POST['display_position'])) ? $_POST['display_position'] : 0;
        //$require_answer = (isset($_POST['require_answer'])) ? $_POST['require_answer'] : 0;
        // We have added require answer for a specific question
        $require_answer = 0;

        $msg_gr_arr = [];
        if (isset($_POST['messages']) && isset($_POST['grades'])) {
            foreach ($_POST['messages'] as $key => $val) {
                if (!empty($val)) {
                    $grade = $_POST['grades'][$key] ?? 0;
                    $msg_gr_arr[] = [
                        'message' => purify($val),
                        'grade' => fix_float($grade)
                    ];
                }
            }
        }
        $response = (count($msg_gr_arr) > 0 ? serialize($msg_gr_arr) : null);

        if (isset($pid)) {
            $attempt_counter = Database::get()->querySingle("SELECT COUNT(*) AS `count` FROM poll_user_record WHERE pid = ?d", $pid)->count;
            if ($attempt_counter > 0) {
                $q = Database::get()->query("UPDATE poll SET name = ?s, start_date = ?t, end_date = ?t, description = ?s,
                        end_message = ?s, show_results = ?d, multiple_submissions = ?d, default_answer = ?d, type = ?d, assign_to_specific = ?d, lti_template = ?d, launchcontainer = ?d, display_position = ?d, require_answer = ?d, options = ?s
                        WHERE course_id = ?d AND pid = ?d",
                            $PollName, $PollStart, $PollEnd, $PollDescription, $PollEndMessage, $PollShowResults, $MulSubmissions, $DefaultAnswer,
                            $PollSurveyType, $PollAssignToSpecific, $lti_template, $launchcontainer, $display_position, $require_answer, $response, $course_id, $pid);
            } else {
                $q = Database::get()->query("UPDATE poll SET name = ?s, start_date = ?t, end_date = ?t, description = ?s,
                            end_message = ?s, anonymized = ?d, show_results = ?d, multiple_submissions = ?d, default_answer = ?d, type = ?d, assign_to_specific = ?d, lti_template = ?d, launchcontainer = ?d, display_position = ?d, require_answer = ?d, options = ?s
                        WHERE course_id = ?d AND pid = ?d",
                            $PollName, $PollStart, $PollEnd, $PollDescription, $PollEndMessage, $PollAnonymized, $PollShowResults, $MulSubmissions, $DefaultAnswer,
                            $PollSurveyType, $PollAssignToSpecific, $lti_template, $launchcontainer, $display_position, $require_answer, $response, $course_id, $pid);
                if ($PollSurveyType == POLL_COLLES) {
                    createcolles($pid);
                }   elseif($PollSurveyType == POLL_ATTLS) {
                    createattls($pid);
                }
            }
            if ($q->affectedRows > 0) {
                Log::record($course_id, MODULE_ID_QUESTIONNAIRE, LOG_MODIFY,
                                array('id' => $pid,
                                      'title' => $PollName,
                                      'description' => $PollDescription)
                            );
            }
            Database::get()->query("DELETE FROM poll_to_specific WHERE poll_id = ?d", $pid);
            Session::flash('message',$langPollEdited);
            Session::flash('alert-class', 'alert-success');
        } else {
            $PollActive = 1;
            $pid = Database::get()->query("INSERT INTO poll
                            (course_id, creator_id, name, creation_date, start_date, end_date, active, description, end_message, anonymized, show_results, multiple_submissions, default_answer, type, assign_to_specific, lti_template, launchcontainer, display_position, require_answer, options)
                                VALUES (?d, ?d, ?s, ". DBHelper::timeAfter() . ", ?t, ?t, ?d, ?s, ?s, ?d, ?d, ?d, ?d, ?d, ?d, ?d, ?d, ?d, ?d, ?s)",
                                            $course_id, $uid, $PollName, $PollStart, $PollEnd, $PollActive, $PollDescription, $PollEndMessage, $PollAnonymized, $PollShowResults,
                                            $MulSubmissions, $DefaultAnswer, $PollSurveyType, $PollAssignToSpecific, $lti_template, $launchcontainer ,$display_position, $require_answer, $response)->lastInsertID;

            Log::record($course_id, MODULE_ID_QUESTIONNAIRE, LOG_INSERT,
                            array('id' => $pid,
                                  'title' => $PollName,
                                  'description' => $PollDescription)
                        );

            if ($PollSurveyType == POLL_COLLES) {
                createcolles($pid);
            } elseif ($PollSurveyType == POLL_ATTLS) {
                createattls($pid);
            } elseif ($PollSurveyType == POLL_COURSE_EVALUATION) {
                createEvaluationCourse($pid);
            }
            Session::flash('message',$langPollCreated);
            Session::flash('alert-class', 'alert-success');
        }
        if ($PollAssignToSpecific && !empty($PollAssignees)) {
            if ($PollAssignToSpecific == 1) {
                foreach ($PollAssignees as $assignee_id) {
                    Database::get()->query("INSERT INTO poll_to_specific (user_id, poll_id) VALUES (?d, ?d)", $assignee_id, $pid);
                }
            } else {
                foreach ($PollAssignees as $group_id) {
                    Database::get()->query("INSERT INTO poll_to_specific (group_id, poll_id) VALUES (?d, ?d)", $group_id, $pid);
                }
            }
        }
        redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
    } else {
        // Errors
        Session::flashPost()->Messages($langFormErrors)->Errors($v->errors());
        if (isset($_GET['pid'])) {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid&modifyPoll=yes");
        } else {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&newPoll=yes");
        }
    }
}
if (isset($_POST['submitQuestion'])) {
    $v = new Valitron\Validator($_POST);
    $v->rule('required', 'questionName')->label("$langTheField $langQuestion");
    if (isset($_POST['questionScale']) and $_POST['questionScale']) {
        $v->rule('required', 'questionScale')->label("$langTheField $langScale");
        $v->rule('integer', 'questionScale');
        $v->rule('min', 'questionScale', 1);
        $v->rule('max', 'questionScale', 10);
    }

    if($v->validate()) {
        // The parent answer of a sub-question must belong to a question of the current poll.
        if (isset($_POST['submit_sub_question'])) {
            $subPrAns = intval($_POST['sub_pr_ans'] ?? 0);
            if (!isset($pid) || !Database::get()->querySingle("SELECT pqa.pqaid FROM poll_question_answer pqa
                                                                JOIN poll_question pq ON pq.pqid = pqa.pqid
                                                                WHERE pqa.pqaid = ?d AND pq.pid = ?d", $subPrAns, $pid)) {
                redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
            }
        }
        $qtype = $_POST['answerType'];
        // Labels are rich text (HTML editor): sanitize them. Other question texts are plain text and are escaped on output.
        $question_text = ($qtype == QTYPE_LABEL) ? purify($_POST['questionName']) : $_POST['questionName'];
        $question_description = (isset($_POST['description_question']) && $_POST['description_question'] != '' ? purify($_POST['description_question']) : '');
        $answerScale = (isset($_POST['answersScale']) && $_POST['answersScale'] != '' ? purify($_POST['answersScale']) : '');
        $requireResponse = 0;
        if (isset($_POST['require_response']) and $_POST['require_response'] == 'on') {
            $requireResponse = 1;
        }
        $requireGrade = 0;
        if (isset($_POST['require_grade']) and $_POST['require_grade'] == 'on') {
            $requireGrade = 1;
        }

        if (isset($_GET['modifyQuestion'])) {
            $pqid = intval($_GET['modifyQuestion']);
            $poll = Database::get()->querySingle("SELECT * FROM poll_question WHERE pid = ?d and pqid = ?d", $pid,$pqid);
            if (!$poll) {
                redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
            }
            $query_vars = [$question_text, $qtype, $question_description, $answerScale];
            if (isset($_POST['questionScale'])) {
                $query_columns = ", q_scale = ?d";
                $query_vars[] = $_POST['questionScale'];
            } else {
                $query_columns = '';
            }
            $query_vars[] = $requireResponse;
            $query_vars[] = $requireGrade;
            array_push($query_vars, $pqid, $pid);

            // Redirect if the number of scale is smaller or bigger than answers.
            if (isset($answerScale) && $answerScale != '' && isset($_POST['questionScale'])) {
                $arrAnswerScale = explode('|', $answerScale);
                if (count($arrAnswerScale) != $_POST['questionScale']) {
                    Session::flash('message',$langNumberScaleDiffAnswers);
                    Session::flash('alert-class', 'alert-warning');
                    redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
                }
            }

            Database::get()->query("UPDATE poll_question
                    SET question_text = ?s, qtype = ?d, `description` = ?s, `answer_scale` = ?s $query_columns , require_response = ?d, require_grade = ?d
                    WHERE pqid = ?d AND pid = ?d", $query_vars);
        } else {
            $max_position = Database::get()->querySingle("SELECT MAX(q_position) AS position FROM poll_question WHERE pid = ?d", $pid)->position;
            $max_page = Database::get()->querySingle("SELECT MAX(`page`) AS `maxpage` FROM poll_question WHERE pid = ?d", $pid)->maxpage;
            if (is_null($max_page)) {
                $max_page = 1;
            }
            $query_columns = "pid, question_text, qtype, q_position, description, answer_scale, page, require_response, require_grade";
            $query_values = "?d, ?s, ?d, ?d, ?s, ?s, ?d, ?d, ?d";
            $query_vars = array($pid, $question_text, $qtype, $max_position + 1, $question_description, $answerScale, $max_page, $requireResponse, $requireGrade);
            if (isset($_POST['questionScale'])){
                $query_columns .= ", q_scale";
                $query_values .=", ?d";
                $query_vars[] = $_POST['questionScale'];
            }

            // Redirect if the number of scale is smaller or bigger than answers.
            if (isset($answerScale) && $answerScale != '' && isset($_POST['questionScale'])) {
                $arrAnswerScale = explode('|', $answerScale);
                if (count($arrAnswerScale) != $_POST['questionScale']) {
                    Session::flash('message',$langNumberScaleDiffAnswers);
                    Session::flash('alert-class', 'alert-warning');
                    redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
                }
            }

            $pqid = Database::get()->query("INSERT INTO poll_question
                        ($query_columns)
                        VALUES ($query_values)", $query_vars)->lastInsertID;
        }

        $subQOn = '';
        if (isset($_POST['submit_sub_question'])) {
            $subQOn = "&subQOn=true";
            Database::get()->query("UPDATE poll_question SET has_sub_question = ?d WHERE pqid = ?d", -1, $pqid); // -1 means that the question is sub-question
            Database::get()->query("UPDATE poll_question_answer SET sub_qid = ?d WHERE pqaid = ?d", $pqid, $subPrAns);
            $tmpPqid = Database::get()->querySingle("SELECT pqid FROM poll_question_answer WHERE pqaid = ?d", $subPrAns)->pqid;
            Database::get()->query("UPDATE poll_question_answer SET sub_qid = ?d WHERE pqaid != ?d AND pqid = ?d", 0, $subPrAns, $tmpPqid);
        }

        if ($qtype == QTYPE_FILL || $qtype == QTYPE_LABEL || $qtype == QTYPE_SCALE || $qtype == QTYPE_DATETIME || $qtype == QTYPE_SHORT || $qtype == QTYPE_FILE || $qtype == QTYPE_DATE) {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
        } elseif ($qtype == QTYPE_TABLE) {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid&modifyTableAnswers=$pqid");
        } else {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid&modifyAnswers=$pqid$subQOn");
        }
    } else {
        Session::flashPost()->Messages($langFormErrors)->Errors($v->errors());
        if(isset($_GET['modifyQuestion'])) {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
        } else {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid&newQuestion=yes");
        }
    }
}
if (isset($_POST['submitAnswers'])) {
    $pqid = intval($_GET['modifyAnswers']);
    $question = Database::get()->querySingle("SELECT * FROM poll_question WHERE pid = ?d and pqid = ?d", $pid,$pqid);
    if (!$question) {
        redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
    }

    $is_modified_q = false;
    if (isset($_POST['update_question'])) {
        $is_modified_q = true;
    }

    $qids_arr = [];
    $qids = Database::get()->queryArray("SELECT pqaid FROM poll_question_answer WHERE pqid = ?d", $pqid);
    foreach ($qids as $q) {
        $qids_arr[] = $q->pqaid;
    }

    $total_grade = 0;
    $answers = $_POST['answers'];
    $arr_keys = [];
    foreach ($answers as $key => $answer) {
        $arr_keys[] = $key;
        if ($answer !== '') {
            $grade = is_numeric($_POST['grades'][$key]) ? $_POST['grades'][$key] : 0;
            $total_grade = $total_grade + $grade;
            if (!$is_modified_q or !in_array($key, $qids_arr)) {
                Database::get()->query("INSERT INTO poll_question_answer (pqid, answer_text, `weight`)
                                        VALUES (?d, ?s, ?d)", $pqid, $answer, $grade);
            } else {
                Database::get()->query("UPDATE poll_question_answer SET answer_text = ?s, `weight` = ?d
                                        WHERE pqaid = ?d", $answer, $grade, $key);
            }
        }
    }
    $del_q = array_diff($qids_arr, $arr_keys);
    foreach ($del_q as $q) {
        Database::get()->query("DELETE FROM poll_question_answer WHERE pqaid = ?d", $q);
    }
    if ($question->qtype == QTYPE_SINGLE or $question->qtype == QTYPE_MULTIPLE) {
        Database::get()->query("UPDATE poll_question SET total_weight = ?d WHERE pid = ?d AND pqid = ?d", $total_grade, $pid, $pqid);
    }

    $redirectToSubQuestion = '';
    $hasSubQ = 0;
    if (isset($_POST['add_subquestion']) and $_POST['add_subquestion'] == 'on') {
        $hasSubQ = 1;
        $redirectToSubQuestion = "&qid=$pqid&sub_question=1";
    }
    Database::get()->query("UPDATE poll_question SET has_sub_question = ?d WHERE pid = ?d AND pqid = ?d", $hasSubQ, $pid, $pqid);
    if (isset($_GET['subQOn'])) {
        Database::get()->query("UPDATE poll_question SET has_sub_question = ?d WHERE pqid = ?d", -1, $pqid); // -1 means that the question is sub-question
    }

    redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid$redirectToSubQuestion");
}
if (isset($_GET['deleteQuestion']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pqid = intval($_GET['deleteQuestion']);
    $subQuestionId = Database::get()->querySingle("SELECT sub_qid FROM poll_question_answer WHERE pqid = ?d AND sub_qid > ?d", $pqid, 0)->sub_qid;
    $poll = Database::get()->querySingle("SELECT * FROM poll_question WHERE pid = ?d and pqid = ?d", $pid,$pqid);
    if(!$poll){
        redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
    }
    Database::get()->query("DELETE FROM poll_question_answer WHERE pqid = ?d", $pqid);
    Database::get()->query("DELETE FROM poll_question WHERE pqid = ?d", $pqid);
    if ($subQuestionId) {// delete the sub-question of the main question
        Database::get()->query("DELETE FROM poll_question_answer WHERE pqid = ?d", $subQuestionId);
        Database::get()->query("DELETE FROM poll_question WHERE pqid = ?d", $subQuestionId);
    }

    updatePageBreak($pid);

    redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
}
if (isset($_GET['pid'])) {
    $poll = Database::get()->querySingle("SELECT * FROM poll WHERE course_id = ?d AND pid = ?d", $course_id, $pid);
    if(!$poll){
        redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
    }
    $pageName = $poll->name;
    $attempt_counter = Database::get()->querySingle("SELECT COUNT(*) AS count FROM poll_user_record WHERE pid = ?d", $pid)->count;
    if ($attempt_counter > 0) {
        Session::flash('message',$langThereAreParticipants);
        Session::flash('alert-class', 'alert-warning');
    }
} else {
    if (!isset($_GET['newPoll'])) {
        redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
    }
    $attempt_counter = 0;
}
// question type text array
$aType = array($langUniqueSelect, $langFreeText, $langMultipleSelect, $langLabel.'/'.$langComment, $langScale, $langTable, $langDateAndTime, $langShortAnswer, $langAIUploadFile, $langDateOnly);
// Modify/Create poll form
if (isset($_GET['modifyPoll']) || isset($_GET['newPoll'])) {
    if (isset($_GET['modifyPoll'])) {
        $pageName = $langInfoPoll;
        $navigation[] = array(
            'url' => "admin.php?course=$course_code&amp;pid=$pid",
            'name' => $poll->name
        );
    } else {
        $pageName = $langCreatePoll;
    }
    load_js('bootstrap-datetimepicker');
    $head_content .= "<script type='text/javascript'>
        $(function() {
            $('#PollStart, #PollEnd').datetimepicker({
                format: 'dd-mm-yyyy hh:ii',
                pickerPosition: 'bottom-right',
                language: '".$language."',
                autoclose: true
            });
            $('#assign_button_all').click(hideAssignees);
            $('#assign_button_user, #assign_button_group').click(ajaxAssignees);

            var langPoll = {
                message: '" . js_escape($langMessage) . "',
                grade: '" . js_escape($langGradebookGrade) . "'
            };
            $(poll_grade(langPoll));

            // 'multiple submissions with history' poll type always allows multiple submissions
            function toggleMulSubmissions() {
                if ($('input[name=\"survey_type\"]:checked').val() == '" . POLL_MULTIPLE_SUBMISSIONS_HISTORY . "') {
                    $('#MulSubmissions').prop('checked', true).prop('disabled', true);
                } else {
                    $('#MulSubmissions').prop('disabled', false);
                }
            }
            toggleMulSubmissions();
            $('input[name=\"survey_type\"]').on('change', toggleMulSubmissions);

        });
        function ajaxAssignees()
        {
            $('#assignees_tbl').removeClass('hide');
            var type = $(this).val();
            $.post('',
            {
              assign_type: type,
              token: '{$_SESSION['csrf_token']}'
            },
            function(data,status){
                var index;
                var parsed_data = JSON.parse(data);
                var select_content = '';
                if(type==1){
                    for (index = 0; index < parsed_data.length; ++index) {
                        select_content += '<option value=\"' + parsed_data[index]['id'] + '\">' + q(parsed_data[index]['surname'] + ' ' + parsed_data[index]['givenname']) + '<\/option>';
                    }
                } else {
                    for (index = 0; index < parsed_data.length; ++index) {
                        select_content += '<option value=\"' + parsed_data[index]['id'] + '\">' + q(parsed_data[index]['name']) + '<\/option>';
                    }
                }
                $('#assignee_box').find('option').remove();
                $('#assign_box').find('option').remove().end().append(select_content);
            });
        }
        function hideAssignees()
        {
            $('#assignees_tbl').addClass('hide');
            $('#assignee_box').find('option').remove();
        }
    </script>";

    if (isset($poll) && $poll->assign_to_specific) {
        //preparing options in select boxes for assigning to specific users/groups
        $assignee_options='';
        $unassigned_options='';
        if ($poll->assign_to_specific == 2) {
            $assignees = Database::get()->queryArray("SELECT `group`.id AS id, `group`.name
                                   FROM poll_to_specific, `group`
                                   WHERE `group`.id = poll_to_specific.group_id
                                   AND `group`.course_id = ?d
                                   AND poll_to_specific.poll_id = ?d", $course_id, $poll->pid);
            $all_groups = Database::get()->queryArray("SELECT name, id FROM `group` WHERE course_id = ?d", $course_id);
            foreach ($assignees as $assignee_row) {
                $assignee_options .= "<option value='{$assignee_row->id}'>".q($assignee_row->name)."</option>";
            }
            $unassigned = array_udiff($all_groups, $assignees,
              function ($obj_a, $obj_b) {
                return $obj_a->id - $obj_b->id;
              }
            );
            foreach ($unassigned as $unassigned_row) {
                $unassigned_options .= "<option value='{$unassigned_row->id}'>" . q($unassigned_row->name) . "</option>";
            }

        } else {
            $assignees = Database::get()->queryArray("SELECT user.id AS id, surname, givenname
                                   FROM poll_to_specific, user
                                   WHERE user.id = poll_to_specific.user_id AND poll_to_specific.poll_id = ?d", $poll->pid);
            $all_users = Database::get()->queryArray("SELECT user.id AS id, user.givenname, user.surname
                                    FROM user, course_user
                                    WHERE user.id = course_user.user_id
                                    AND course_user.course_id = ?d AND course_user.status = " . USER_STUDENT . "
                                    AND user.id", $course_id);
            foreach ($assignees as $assignee_row) {
                $assignee_options .= "<option value='{$assignee_row->id}'>" . q($assignee_row->surname . ' ' . $assignee_row->givenname) . "</option>";
            }
            $unassigned = array_udiff($all_users, $assignees,
              function ($obj_a, $obj_b) {
                return $obj_a->id - $obj_b->id;
              }
            );
            foreach ($unassigned as $unassigned_row) {
                $unassigned_options .= "<option value='{$unassigned_row->id}'>" . q($unassigned_row->surname . ' ' . $unassigned_row->givenname) . "</option>";
            }
        }
    }

    $PollName = Session::has('PollName') ? Session::get('PollName') : (isset($poll) ? $poll->name : '');
    $PollDescription = Session::has('PollDescription') ? Session::get('PollDescription') : (isset($poll) ? $poll->description : '');
    $PollEndMessage = Session::has('PollEndMessage') ? Session::get('PollEndMessage') : (isset($poll) ? $poll->end_message : '');
    $PollStart = Session::has('PollStart') ? Session::get('PollStart') : date('d-m-Y H:i', (isset($poll) ? strtotime($poll->start_date) : strtotime('now')));
    $PollEnd = Session::has('PollEnd') ? Session::get('PollEnd') : date('d-m-Y H:i', (isset($poll) ? strtotime($poll->end_date) : strtotime('now +1 year')));
    $PollAssignToSpecific = Session::has('assign_to_specific') ? Session::get('assign_to_specific') : (isset($poll) ? $poll->assign_to_specific : 0);
    $PollAnonymized = Session::has('PollAnonymized') ? Session::get('PollAnonymized') : ($poll->anonymized ?? '');
    $PollShowResults = Session::has('PollShowResults') ? Session::get('PollShowResults') : ($poll->show_results ?? '');
    $MulSubmissions = Session::has('MulSubmissions') ? Session::get('MulSubmissions') : ($poll->multiple_submissions ?? '');
    $DefaultAnswer = Session::has('DefaultAnswer') ? Session::get('DefaultAnswer') : ($poll->default_answer ?? '');
    $PollSurveyType = Session::has('survey_type') ? Session::get('survey_type') : ($poll->type ?? '');

    $link_back = isset($_GET['modifyPoll']) ? "admin.php?course=$course_code&amp;pid=$pid" : "index.php?course=$course_code";
    $pageName = isset($_GET['modifyPoll']) ? "$langEditPoll" : "$langCreatePoll";

    $pollHasSubmissions = false;
    if (isset($_GET['modifyPoll'])) {
        $pollHasSubmissions = pollHasUserAnswers($pid);
    }

    $disabledAssign = '';
    if (isset($pid)) {
        $rec_check = Database::get()->querySingle("SELECT id FROM poll_user_record WHERE pid = ?d AND session_id = ?d", $pid, 0);
        if ($rec_check) {
            $disabledAssign = 'disabled';
        }
    }

    // accordion section header, same design as the assignment / exercise / course forms
    $accordion_item = function ($id, $icon, $title, $info) {
        return "<div class='accordion-item'>
            <h2 class='accordion-header'>
                <button class='accordion-button' type='button' data-bs-toggle='collapse' data-bs-target='#$id'
                        aria-expanded='false' aria-controls='$id'>
                    <span class='accordion-icon'><i class='$icon'></i></span>
                    <span class='accordion-title'>
                        <span class='accordion-title-text'>$title</span>
                        <small class='accordion-subtitle'>$info</small>
                    </span>
                </button>
            </h2>
            <div id='$id' class='accordion-collapse collapse'>
                <div class='accordion-body'>";
    };
    $accordion_item_end = "</div></div></div>";

    $tool_content .= "
    <style>
        #pollAccordion .accordion-button.accordion-button-static { cursor: default; }
        #pollAccordion .accordion-button.accordion-button-static::after { display: none !important; content: none !important; }
    </style>
    <div class='d-lg-flex gap-4 mt-4'>
    <div class='flex-grow-1'>
    <div class='form-wrapper form-edit rounded' style='padding: 0px !important; border: 0px !important; background-color: transparent !important;'>
        <form class='form-horizontal' role='form' action='$_SERVER[SCRIPT_NAME]?course=$course_code".(isset($_GET['modifyPoll']) ? "&amp;pid=$pid&amp;modifyPoll=yes" : "&amp;newPoll=yes")."' method='post'>" . generate_csrf_token_form_field() . "
            <fieldset>
            <legend class='mb-0' aria-label='$langForm'></legend>
            <div class='accordion exercise-accordion' id='pollAccordion'>
            <div class='accordion-item'>
                <h2 class='accordion-header'>
                    <button class='accordion-button accordion-button-static' type='button' tabindex='-1'>
                        <span class='accordion-icon'><i class='fa-solid fa-file-lines'></i></span>
                        <span class='accordion-title'>
                            <span class='accordion-title-text'>$langBasicItems</span>
                            <small class='accordion-subtitle'>$langPollBasicInfo</small>
                        </span>
                    </button>
                </h2>
                <div id='pollBasic' class='accordion-collapse'>
                    <div class='accordion-body'>
            <div class='form-group ".(Session::getError('PollName') ? "has-error" : "")."'>
              <label for='PollName' class='col-sm-12 control-label-notes'>$langTitle <span class='asterisk Accent-200-cl'>(*)</span></label>
              <div class='col-sm-12'>
                <input type='text' class='form-control' id='PollName' name='PollName' placeholder='$langTitle' value='" . q($PollName) . "'>
                <span class='help-block Accent-200-cl'>".Session::getError('PollName')."</span>
              </div>
            </div>

            <div class='form-group mt-4'>
              " . ((new AITextGeneratorService($course_id, $uid))->isEnabledForCourse(AI_MODULE_TEXT_GENERATOR)
                  ? AITextGeneratorService::renderGenerator([
                      'type' => 'poll_description',
                      'titleInput' => 'PollName',
                      'text_editor' => 'PollDescription',
                      'label' => $langDescription,
                      'tooltip' => $langAIGenerateDescription,
                      'info' => $langAITextNotesHelp])
                  : "<label for='PollDescription' class='col-sm-12 control-label-notes'>$langDescription</label>") . "

              <div class='col-sm-12'>
                ".rich_text_editor('PollDescription', 4, 52, $PollDescription, options: array('id' => 'PollDescription'))."
              </div>
            </div>
            $accordion_item_end";
            $tool_content .= $accordion_item('pollType', 'fa-solid fa-list-check', $langPollTypeTitle, $langPollTypeInfo);
            $disabledHistorySwitch = '';
            if (isset($_GET['modifyPoll']) and ($pollHasSubmissions or hasPollQuestions($pid))) {
                $disabled = 'disabled';
                if (!$pollHasSubmissions and in_array($PollSurveyType, [POLL_NORMAL, POLL_MULTIPLE_SUBMISSIONS_HISTORY])) {
                    $disabledHistorySwitch = '';
                } else {
                    $disabledHistorySwitch = 'disabled';
                    $tool_content .= "<input type='hidden' name='survey_type' value='" . intval($PollSurveyType) . "'>";
                }
            } else {
                $disabled = '';
            }
            $tool_content .= "<div class='form-group" . (Session::getError('survey_type') ? ' has-error' : '')."'>
                <div class='col-sm-12 control-label-notes'>$langType</div>
                <div class='col-sm-12'>
                    <div class='radio mb-1'>
                      <label>
                        <input type='radio' id='general_type' name='survey_type' value='0'" . (($PollSurveyType == POLL_NORMAL || (isset($_GET['newPoll']) && $PollSurveyType === '')) ? " checked" : "") . " $disabledHistorySwitch>
                        <span>$langGeneralSurvey </span>
                      </label>
                    </div>
                    <div class='radio mb-1 d-flex justify-content-start align-items-center gap-2'>
                      <label>
                        <input type='radio' id='multiple_history_type' name='survey_type' value='" . POLL_MULTIPLE_SUBMISSIONS_HISTORY . "'" . ($PollSurveyType == POLL_MULTIPLE_SUBMISSIONS_HISTORY ? " checked" : "") . " $disabledHistorySwitch>
                        <span>$langPollMultipleSubmissionsHistory</span>
                      </label>
                      <span class='fa-solid fa-circle-info' data-bs-toggle='tooltip' data-bs-placement='top' title='" . q($langPollMultipleSubmissionsHistoryInfo) . "' style='margin-bottom: 10px;'></span>
                    </div>
                    <div class='radio mb-1'>
                      <label>
                        <input type='radio' id='general_type' class='poll_quick' name='survey_type' value='3'".($PollSurveyType == POLL_QUICK ? " checked" : "")." $disabled>
                        <span>$langQuickSurvey</span>
                      </label>
                    </div>
                    <div class='radio mb-1'>
                      <label>
                        <input type='radio' id='general_type' name='survey_type' value='100'" . ($PollSurveyType == POLL_COURSE_EVALUATION ? " checked" : "") . " $disabled>
                        <span>$langCourseEvaluationSurvey </span>
                      </label>
                    </div>
                    <div class='radio mb-1 d-flex justify-content-start align-items-center gap-2'>
                      <label>
                        <input type='radio' id='colles_type' name='survey_type' value='1'".($PollSurveyType == POLL_COLLES ? " checked" : "")." $disabled>
                        <span>$langCollesSurvey</span>
                      </label>
                      <span class='fa-solid fa-circle-info' data-bs-toggle='tooltip' data-bs-placement='top' title='$colles_desc' style='margin-bottom: 10px;'></span>
                    </div>
                    <div class='radio d-flex justify-content-start align-items-center gap-2'>
                      <label>
                        <input type='radio' id='attls_type' name='survey_type' value='2'".($PollSurveyType == POLL_ATTLS ? " checked" : "")." $disabled>
                        <span>$langATTLSSurvey</span>
                      </label>
                      <span class='fa-solid fa-circle-info' data-bs-toggle='tooltip' data-bs-placement='top' title='$rate_scale' style='margin-bottom: 10px;'></span>";
                    $limesurveyapp = ExtAppManager::getApp(strtolower(LimesurveyApp::NAME));
                    if (is_active_external_lti_app($limesurveyapp, LIMESURVEY_LTI_TYPE, $course_id)) { // lti options
                        $tool_content .= "</div><div class='radio'>
                                      <label>
                                        <input type='radio' id='limesurvey_type' name='survey_type' value='".POLL_LIMESURVEY."'".($PollSurveyType == POLL_LIMESURVEY ? " checked" : "").">
                                        <span>$langLimeSurvey</span>
                                      </label>";
                    }
    $tool_content .= "<span class='help-block'>".Session::getError('survey_type')."</span>
                    </div>
                </div>
            </div>
            <div class='form-group mt-4 display_position ".($PollSurveyType == POLL_QUICK ? "" : "hide")." '>
                <div class='col-sm-12 control-label-notes'>$langShowFront</div>
                <div class='col-sm-12'>
                    <div class='checkbox'>
                        <label class='label-container' aria-label='$langSelect'>
                            <input type='checkbox' name='display_position' id='display_position' value='1'" .
                            ((isset($poll->display_position) && $poll->display_position) ? ' checked' : '') . ">
                            <span class='checkmark'></span>
                            $langYes
                        </label>
                    </div>
                </div>
            </div>";

            // <div class='form-group mt-4'>
            //     <div class='col-sm-12 control-label-notes'>$langQuestions</div>
            //     <div class='col-sm-12'>
            //         <div class='checkbox'>
            //             <label class='label-container' aria-label='$langSelect'>
            //                 <input type='checkbox' name='require_answer' id='require_answer' value='1'" .
            //                 ((isset($poll->require_answer) && $poll->require_answer) ? 'checked' : '') . ">
            //                 <span class='checkmark'></span>
            //                 $langEnableRequiredAnswer
            //             </label>
            //         </div>
            //     </div>
            // </div>

// $tool_content .= "<div class='form-group mt-4 d-flex justify-content-start align-items-center gap-2'>
//                 <label for='addMsg' class='form-label'>$langPollAddMsg:</label>
//                 <input id='addMsg' style='width:30px; height:30px;' class='btn submitAdminBtn' type='submit' name='MoreMessages' value='+'>
//             </div>";

            // $poll_messages = unserialize($poll->options ?? '');
            // if (is_array($poll_messages) && count($poll_messages) > 0) {
            //     foreach ($poll_messages as $opt) {
            //         $_msg = $opt['message'];
            //         $_grade = $opt['grade'];
            //         $tool_content .="
            //         <div class='form-group input-group mt-3'>
            //                 <input type='text' class='form-control mt-0 w-75' name='messages[]' value='$_msg'>
            //                 <input class='form-control mt-0' type='text' name='grades[]' value='$_grade'>
            //                 <div class='form-control-static input-group-text h-40px bg-white input-border-color'>
            //                     " . icon('fa-xmark Accent-200-cl', $langDelete, '#', ' class="del_btn"') . "
            //                 </div>
            //             </div>";
            //     }
            // } else {
            //     $tool_content .="
            //     <div class='form-group input-group mt-3'>
            //                 <input class='form-control mt-0 w-75' type='text' name='messages[]' value='' placeholder='$langMessage'>
            //                 <input class='form-control mt-0' type='text' name='grades[]' value='' placeholder='$langGradebookGrade'>
            //                 <div class='form-control-static input-group-text h-40px bg-white input-border-color'>
            //                     " . icon('fa-xmark Accent-200-cl', $langDelete, '#', ' class="del_btn"') . "
            //                 </div>
            //         </div>
            //     <div class='form-group input-group mt-3'>
            //             <input class='form-control mt-0 w-75' type='text' name='messages[]' value='' placeholder='$langMessage'>
            //             <input class='form-control mt-0' type='text' name='grades[]' value='' placeholder='$langGradebookGrade'>
            //             <div class='form-control-static input-group-text h-40px bg-white input-border-color'>
            //                 " . icon('fa-xmark Accent-200-cl', $langDelete, '#', ' class="del_btn"') . "
            //             </div>
            //         </div>";
            // }

    $head_content .= "<script type='text/javascript'>
            $(document).ready(function(){
                // Open the accordion section that contains a validation error
                const \$errorPanel = $('#pollAccordion .accordion-collapse').has('.has-error').first();
                if (\$errorPanel.length) {
                    \$errorPanel.addClass('show');
                    $('[data-bs-target=\"#' + \$errorPanel.attr('id') + '\"]').attr('aria-expanded', 'true');
                }

                $('input[name=\"survey_type\"]').change(function() {
                  if ($(this).hasClass('poll_quick')) {
                    $('.display_position').removeClass('hide');
                  } else {
                    $('.display_position').addClass('hide');
                  }
                });
            })
    </script>";

    if (is_active_external_lti_app($limesurveyapp, LIMESURVEY_LTI_TYPE, $course_id)) { // lti options
        $lti_templates = Database::get()->queryArray('SELECT * FROM lti_apps WHERE enabled = true AND is_template = true AND type = ?s', LIMESURVEY_LTI_TYPE);
        $lti_template_options = "";
        foreach ($lti_templates as $lti) {
            $lti_template_options .= "<option value='$lti->id'". ((isset($poll) && $poll->lti_template == $lti->id) ? " selected": "") .">$lti->title</option>";
        }
        $lti_hidden = ($PollSurveyType == POLL_LIMESURVEY) ? '' : ' hidden';
        $lti_disabled = ($PollSurveyType == POLL_LIMESURVEY) ? '' : ' disabled';
        $lti_launchcontainer = (isset($poll)) ? $poll->launchcontainer : LTI_LAUNCHCONTAINER_EMBED;
        $tool_content .= "<div class='container-fluid form-group $lti_hidden px-lg-3 py-lg-4 p-3 mt-4' id='lti_label'>
                <h2 class='text-heading-h3'>$langLimesurveyLTIOptions</h2>
                <div class='form-group $lti_hidden'>
                    <label for='lti_templates' class='col-sm-12 control-label-notes'>$langLimesurveyApp:</label>
                    <div class='col-sm-12'>
                      <select name='lti_template' class='form-select' id='lti_templates' $lti_disabled>
                            $lti_template_options
                      </select>
                    </div>
                </div>
            <div class='form-group $lti_hidden mt-4'>
                <label for='lti_launchcontainer' class='col-sm-12 control-label-notes'>$langLTILaunchContainer:</label>
                <div class='col-sm-12'>" . selection(lti_get_containers_selection(), 'lti_launchcontainer', $lti_launchcontainer, 'id="lti_launchcontainer" '.$lti_disabled) . "</div>
            </div>
        </div>";

        $head_content .= "<script type='text/javascript'>
            $(function() {
                $('input[name=survey_type]').on('change', function(e) {
                    let choice = $(this).val();
                    if (choice == ".POLL_LIMESURVEY.") {
                        // lti fields
                        $('#lti_label')
                            .prop('disabled', false)
                            .closest('div.form-group')
                            .removeClass('hidden');
                        $('#lti_templates')
                            .prop('disabled', false)
                            .closest('div.form-group')
                            .removeClass('hidden');
                        $('#lti_launchcontainer')
                            .prop('disabled', false)
                            .closest('div.form-group')
                            .removeClass('hidden');
                    } else {
                        // lti fields
                        $('#lti_label')
                            .prop('disabled', true)
                            .closest('div.form-group')
                            .addClass('hidden');
                        $('#lti_templates')
                            .prop('disabled', true)
                            .closest('div.form-group')
                            .addClass('hidden');
                        $('#lti_launchcontainer')
                            .prop('disabled', true)
                            .closest('div.form-group')
                            .addClass('hidden');
                    }
                });
            });
        </script>";
    }
    $tool_content .= $accordion_item_end;

    $tool_content .= "

            " . $accordion_item('pollDates', 'fa-regular fa-calendar', $langWorkDates, $langPollDatesInfo) . "
            <div class='input-append date form-group".(Session::getError('PollStart') ? " has-error" : "")."' id='startdatepicker' data-date='" . q($PollStart) . "' data-date-format='dd-mm-yyyy'>
                <label for='PollStart' class='col-sm-12 control-label-notes mb-1'>$langStart <span class='asterisk Accent-200-cl'>(*)</span></label>
                <div class='input-group'>
                    <span class='add-on'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                    <input class='form-control mt-0' name='PollStart' id='PollStart' type='text' value='" . q($PollStart) . "'>
                </div>
                <span class='help-block Accent-200-cl'>".Session::getError('PollStart')."</span>
            </div>

            <div class='input-append date form-group".(Session::getError('PollEnd') ? " has-error" : "")." mt-4' id='enddatepicker' data-date='" . q($PollEnd) . "' data-date-format='dd-mm-yyyy'>
                <label for='PollEnd' class='col-sm-12 control-label-notes mb-1'>$langPollEnd <span class='asterisk Accent-200-cl'>(*)</span></label>
                <div class='input-group'>
                    <span class='add-on'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                    <input class='form-control mt-0' name='PollEnd' id='PollEnd' type='text' value='" . q($PollEnd) . "'>
                    <span class='help-block Accent-200-cl'>".Session::getError('PollEnd')."</span>

                </div>
            </div>
            $accordion_item_end

            " . $accordion_item('pollAnswers', 'fa-solid fa-square-poll-vertical', $langPollAnswersResults, $langPollAnswersResultsInfo) . "
            <div class='form-group'>
                <div class='col-sm-12 control-label-notes'>$langResults:</div>
                <div class='col-sm-12'>
                    <div class='checkbox'>
                        <label class='label-container' aria-label='$langSelect'>
                            <input type='checkbox' name='PollAnonymized' id='PollAnonymized' value='1'" .
                        ($PollAnonymized ? ' checked' : '') .
                        ($attempt_counter > 0 ? ' disabled' : '') . ">
                                <span class='checkmark'></span>
                                $langPollAnonymize
                        </label>
                    </div>
                    <div class='checkbox'>
                        <label class='label-container' aria-label='$langSelect'>
                            <input type='checkbox' name='PollShowResults' id='PollShowResults' value='1' ".($PollShowResults ? 'checked' : '').">
                            <span class='checkmark'></span>
                            $langPollShowResults
                        </label>
                    </div>
              </div>
            </div>
            <div class='form-group mt-4'>
                <div class='col-sm-12 control-label-notes'>$langAnswers</div>
                <div class='col-sm-12'>
                    <div class='checkbox'>
                        <label class='label-container' aria-label='$langSelect'>
                            <input type='checkbox' name='MulSubmissions' id='MulSubmissions' value='1'" .
                            ($MulSubmissions ? ' checked' : '') .">
                            <span class='checkmark'></span>
                            $langActivateMulSubmissions
                        </label>
                    </div>
                    <div class='checkbox'>
                        <label class='label-container' aria-label='$langSelect'>
                            <input type='checkbox' name='DefaultAnswer' id='DefaultAnswer' value='1'" .
                            ($DefaultAnswer ? ' checked' : '') . ">
                            <span class='checkmark'></span>
                            $langActivateDefaultAnswer
                        </label>
                    </div>
                </div>
            </div>

            <div class='form-group mt-4'>
              <label for='PollEndMessage' class='col-sm-12 control-label-notes'>$langPollEndMessage</label>
              <div class='col-sm-12'>
                ".rich_text_editor('PollEndMessage', 4, 52, $PollEndMessage, options: array('id' => 'PollEndMessage'))."
              </div>
            </div>
            $accordion_item_end

            " . $accordion_item('pollAssign', 'fa-solid fa-user-group', $langPollAssign, $langPollAssignInfo) . "
            <div class='form-group'>
                <div class='col-sm-12 control-label-notes'>$langWorkAssignTo</div>
                <div class='col-sm-12'>
                    <div class='radio mb-1'>
                      <label>
                        <input type='radio' id='assign_button_all' name='assign_to_specific' value='0'".($PollAssignToSpecific == 0 ? " checked" : "")." $disabledAssign>
                        <span>$langWorkToAllUsers</span>
                      </label>
                    </div>
                    <div class='radio mb-1'>
                      <label>
                        <input type='radio' id='assign_button_user' name='assign_to_specific' value='1'".($PollAssignToSpecific == 1 ? " checked" : "")." $disabledAssign>
                        <span>$langWorkToUser</span>
                      </label>
                    </div>
                    <div class='radio'>
                      <label>
                        <input type='radio' id='assign_button_group' name='assign_to_specific' value='2'".($PollAssignToSpecific == 2 ? " checked" : "")." $disabledAssign>
                        <span>$langWorkToGroup</span>
                      </label>
                    </div>
                </div>
            </div>
            <div class='form-group mt-4'>
                <div class='col-sm-12 col-sm-offset-2'>
                    <div class='table-responsive'>
                        <table id='assignees_tbl' class='table-default".(isset($poll) && in_array($poll->assign_to_specific, [1, 2]) ? '' : ' hide')."'>
                            <tr class='title1 list-header'>
                              <td id='assignees' class='form-label'>$langStudents</td>
                              <td class='text-center form-label'>$langMove</td>
                              <td class='form-label'>$langWorkAssignTo</td>
                            </tr>
                            <tr>
                              <td>
                                <select aria-label='$langStudents' class='form-select h-100 rounded-0' id='assign_box' size='10' multiple>
                                ".((isset($unassigned_options)) ? $unassigned_options : '')."
                                </select>
                              </td>
                              <td class='text-center'>
                                <input class='btn btn-outline-primary h-40px rounded-2' type='button' onClick=\"move('assign_box','assignee_box')\" value='   &gt;&gt;   ' /><br /><input class='btn btn-outline-primary h-40px rounded-2 mt-3' type='button' onClick=\"move('assignee_box','assign_box')\" value='   &lt;&lt;   ' />
                              </td>
                              <td width='40%'>
                                <select aria-label='$langWorkAssignTo' class='form-select h-100 rounded-0' id='assignee_box' name='ingroup[]' size='10' multiple>
                                ".((isset($assignee_options)) ? $assignee_options : '')."
                                </select>
                              </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            $accordion_item_end";
    $tool_content .= "
            </div>
            <div class='form-group mt-5'>
              <div class='col-12 d-flex justify-content-end align-items-center'>".
            form_buttons(array(
                array(
                    'class' => 'submitAdminBtn',
                    'text'  => $langSave,
                    'name'  => 'submitPoll',
                    'value' => (isset($_GET['newPoll']) ? $langCreate : $langModify),
                    'javascript' => "selectAll('assignee_box',true)"
                ),
                array(
                    'class' => 'cancelAdminBtn ms-1',
                    'href' => "index.php?course=$course_code",
                )
            ))
            ."
              </div>
            </div>
            </fieldset>
        </form>
    </div>
    </div>

    <div class='d-none d-lg-block'>
        <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
    </div>
    </div>";
} elseif (isset($_GET['newQuestion']) || isset($_GET['modifyQuestion'])) {
    $navigation[] = array(
        'url' => "admin.php?course=$course_code&amp;pid=$pid",
        'name' => $poll->name
    );
    if (isset($_GET['modifyQuestion'])) {
        $question_id = $_GET['modifyQuestion'];
        $question = Database::get()->querySingle('SELECT * FROM poll_question WHERE pid = ?d AND pqid = ?d', $pid, $question_id);
        if(!$question) {
            redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
        }
        $pageName = $langModify;
        if (($question->qtype != QTYPE_LABEL) and ($question->qtype != QTYPE_FILL) and ($question->qtype != QTYPE_SCALE)
                and ($question->qtype != QTYPE_DATETIME) and ($question->qtype != QTYPE_SHORT) and ($question->qtype != QTYPE_FILE) and ($question->qtype != QTYPE_DATE)) {
            $navigation[] = array(
                'url' => "admin.php?course=$course_code&amp;pid=$pid&amp;modifyAnswers=$question->pqid",
                'name' => $langPollManagement
            );
        }

    } else {
        $pageName = $langNewQu;
    }

    $action_url = "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid".(isset($_GET['modifyQuestion']) ? "&amp;modifyQuestion=$question->pqid" : "&amp;newQuestion=yes");
    $action_url .= isset($_GET['questionType']) ?  '&amp;questionType=label' : '';

    $questionName = Session::has('questionName') ? Session::get('questionName') : (isset($question) ? $question->question_text : '');
    $questionNameError = Session::getError('questionName');
    $questionNameErrorClass = ($questionNameError) ? "has-error" : "";

    $answerType = Session::has('answerType') ? Session::get('answerType') : (isset($question) ? $question->qtype : '');

    $questionScale = Session::has('questionScale') ? Session::get('questionScale') : (isset($question) ? $question->q_scale : 5);
    $questionScaleError = Session::getError('questionScale');
    $questionScaleErrorClass = ($questionScaleError) ? " has-error" : "";
    $questionScaleShowHide = $answerType == QTYPE_SCALE ? "" : " hidden";

    $description_question = (isset($_GET['newQuestion']) ? '' : $question->description);

    $requiredAnswer = 0;
    if (isset($question)) {
        $requiredAnswer = $question->require_response;
    }
    $requiredGrade = 0;
    if (isset($question)) {
        $requiredGrade = $question->require_grade;
    }

    $tool_content .= "
    <div class='d-lg-flex gap-4 mt-4'>
        <div class='flex-grow-1'>
        <div class='form-wrapper form-edit rounded'>
        <form class='form-horizontal' role='form' action='$action_url' method='post'>" . generate_csrf_token_form_field() . "
            <div class='form-group $questionNameErrorClass'>
                <label for='questionName' class='col-sm-12 control-label-notes'>".(isset($_GET['questionType']) ? $langLabel : $langQuestion)." <span class='asterisk Accent-200-cl'>(*)</span></label>
                <div class='col-sm-12'>
                  ".(isset($_GET['questionType']) || isset($question) && $question->qtype == QTYPE_LABEL ? rich_text_editor('questionName', 10, 10, $questionName, options: array('id' => 'questionName')) :"<input type='text' class='form-control' id='questionName' name='questionName' value='".q($questionName)."'>")."
                  <span class='help-block Accent-200-cl'>$questionNameError</span>
                </div>
            </div>
            <div class='form-group mt-4'>
                <label for='description_question' class='col-sm-12 control-label-notes'>$langDescription</label>
                ".rich_text_editor('description_question', 4, 52, $description_question, options: array('id' => 'description_question'))."
            </div>";
    if (isset($_GET['questionType']) || isset($question) && $question->qtype == QTYPE_LABEL) {
        $tool_content .= "<input type='hidden' name='answerType' value='".QTYPE_LABEL."'>";
    } else {
        $head_content .= "<script type='text/javascript'>
        $(function() {
            var gradeOn = $('.answerType').val();
            if (gradeOn == 1 || gradeOn == 3) {
                $('.require_grade_cl').removeClass('d-none').addClass('d-block');
            }
            $('.answerType').change(function() {
                if($(this).val()==5){
                    $('#questionScale').prop('disabled', false);
                    $('#questionScale').closest('div.form-group').removeClass('hidden');
                    $('#answerScale').prop('disabled', false);
                    $('#answerScale').closest('div.form-group').removeClass('hidden');
                    $('.require_answer_cl').removeClass('d-block').addClass('d-none');
                } else {
                    $('#questionScale').prop('disabled', true);
                    $('#questionScale').closest('div.form-group').addClass('hidden');
                    $('#answerScale').prop('disabled', true);
                    $('#answerScale').closest('div.form-group').addClass('hidden');
                    $('.require_answer_cl').removeClass('d-none').addClass('d-block');
                }
                if ($(this).val()==1 || $(this).val()==3) {
                    $('.require_grade_cl').removeClass('d-none').addClass('d-block');
                } else {
                    $('.require_grade_cl').removeClass('d-block').addClass('d-none');
                }
            });
        });
        </script>";

        $questionTypes = [
            array('text' => $aType[QTYPE_SINGLE - 1], 'value' => QTYPE_SINGLE, 'show' => true, 'state' => ($answerType == QTYPE_SINGLE || !isset($question) ? 'selected' : '')),
            array('text' => $aType[QTYPE_MULTIPLE - 1], 'value' => QTYPE_MULTIPLE, 'show' => true, 'state' => ($answerType == QTYPE_MULTIPLE ? 'selected' : '')),
            array('text' => $aType[QTYPE_FILL - 1], 'value' => QTYPE_FILL, 'show' => (!isset($_GET['quickpoll']) ? true : false), 'state' => ($answerType == QTYPE_FILL ? 'selected' : '')),
            array('text' => $aType[QTYPE_SCALE - 1], 'value' => QTYPE_SCALE, 'show' => (!isset($_GET['quickpoll']) ? true : false), 'state' => ($answerType == QTYPE_SCALE ? 'selected' : '')),
            array('text' => $aType[QTYPE_TABLE - 1], 'value' => QTYPE_TABLE, 'show' => (!isset($_GET['quickpoll']) ? true : false), 'state' => ($answerType == QTYPE_TABLE ? 'selected' : '')),
            array('text' => $aType[QTYPE_DATETIME - 1], 'value' => QTYPE_DATETIME, 'show' => (!isset($_GET['quickpoll']) ? true : false), 'state' => ($answerType == QTYPE_DATETIME ? 'selected' : '')),
            array('text' => $aType[QTYPE_DATE - 1], 'value' => QTYPE_DATE, 'show' => (!isset($_GET['quickpoll']) ? true : false), 'state' => ($answerType == QTYPE_DATE ? 'selected' : '')),
            array('text' => $aType[QTYPE_SHORT - 1], 'value' => QTYPE_SHORT, 'show' => (!isset($_GET['quickpoll']) ? true : false), 'state' => ($answerType == QTYPE_SHORT ? 'selected' : '')),
            array('text' => $aType[QTYPE_FILE - 1], 'value' => QTYPE_FILE, 'show' => (!isset($_GET['quickpoll']) ? true : false), 'state' => ($answerType == QTYPE_FILE ? 'selected' : ''))
        ];

        $requireAnswerOn = '';
        if ($answerType == QTYPE_SCALE) {
            $requireAnswerOn = 'd-none';
        }

        $tool_content .= "  <div class='form-group mt-4'>
                                <label class='form-label' for='questionTypeId'>$langType</label>
                                <select id='questionTypeId' class='form-select answerType' name='answerType'>";
                                    foreach ($questionTypes as $type) {
                                        if ($type['show']) {
                                            $tool_content .= "<option value='". $type['value'] ."' " . $type['state'] . ">" . $type['text'] . "</option>";
                                        }
                                    }
        $tool_content .= "      </select>
                            </div>
                            <div class='form-group$questionScaleErrorClass$questionScaleShowHide mt-4'>
                                <label for='questionScale' class='col-sm-12 control-label-notes'>$langMax $langScale (1-10):</label>
                                <div class='col-12'>
                                    <input type='text' class='form-control' name='questionScale' id='questionScale' value='".q($questionScale)."'>
                                    <span class='help-block Accent-200-cl'>$questionScaleError</span>
                                </div>
                            </div>
                            <div class='form-group$questionScaleErrorClass$questionScaleShowHide mt-4'>
                                <div class='alert alert-info'>
                                    <i class='fa-solid fa-circle-info fa-lg'></i>
                                    <span>
                                        $langInfoAddSliderLabels
                                    </span>
                                </div>
                                <input type='text' class='form-control' name='answersScale' id='answerScale' value='".(!empty($question->answer_scale) ? q($question->answer_scale) : '')."'>
                            </div>
                            <div class='form-group mt-4 require_answer_cl $requireAnswerOn'>
                                <div class='checkbox'>
                                    <label class='label-container' aria-label='$langSelect'>
                                        <input type='checkbox' name='require_response' " . ($requiredAnswer ? 'checked' : '') . ">
                                        <span class='checkmark'></span>
                                        $langRequireAnswer
                                    </label>
                                </div>
                            </div>
                            <div class='form-group mt-2 require_grade_cl d-none'>
                                <div class='checkbox'>
                                    <label class='label-container' aria-label='$langSelect'>
                                        <input type='checkbox' name='require_grade' " . ($requiredGrade ? 'checked' : '') . ">
                                        <span class='checkmark'></span>
                                        $langScoreActivation
                                    </label>
                                </div>
                            </div>
                          ";


            // $tool_content .= "
            //     <div class='form-group mt-4'>
            //         <div class='col-sm-12 control-label-notes'>$langType</div>
            //         <div class='col-sm-12'>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_SINGLE."' ".($answerType == QTYPE_SINGLE || !isset($question) ? 'checked' : '').">
            //                 ". $aType[QTYPE_SINGLE - 1] . "
            //               </label>
            //             </div>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_MULTIPLE."' ".($answerType == QTYPE_MULTIPLE ? 'checked' : '').">
            //                 ". $aType[QTYPE_MULTIPLE - 1] . "
            //               </label>
            //             </div>";
            // if (isset($_GET['quickpoll'])) {
            //     $tool_content .= "</div></div>";
            // }
            // else {
            //     $requireAnswerOn = '';
            //     if ($answerType == QTYPE_SCALE) {
            //         $requireAnswerOn = 'd-none';
            //     }
            //     $tool_content .= "
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_FILL."' ".($answerType == QTYPE_FILL ? 'checked' : '').">
            //                 ". $aType[QTYPE_FILL - 1] . "
            //               </label>
            //             </div>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_SCALE."' ".($answerType == QTYPE_SCALE ? 'checked' : '').">
            //                 ". $aType[QTYPE_SCALE - 1] . "
            //               </label>
            //             </div>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_TABLE."' ".($answerType == QTYPE_TABLE ? 'checked' : '').">
            //                 ". $aType[QTYPE_TABLE - 1] . "
            //               </label>
            //             </div>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_DATETIME."' ".($answerType == QTYPE_DATETIME ? 'checked' : '').">
            //                 ". $aType[QTYPE_DATETIME - 1] . "
            //               </label>
            //             </div>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_DATE."' ".($answerType == QTYPE_DATE ? 'checked' : '').">
            //                 ". $aType[QTYPE_DATE - 1] . "
            //               </label>
            //             </div>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_SHORT."' ".($answerType == QTYPE_SHORT ? 'checked' : '').">
            //                 ". $aType[QTYPE_SHORT - 1] . "
            //               </label>
            //             </div>
            //             <div class='radio mb-1'>
            //               <label>
            //                 <input type='radio' name='answerType' class='answerType' value='".QTYPE_FILE."' ".($answerType == QTYPE_FILE ? 'checked' : '').">
            //                 ". $aType[QTYPE_FILE - 1] . "
            //               </label>
            //             </div>
            //         </div>
            //     </div>
            //     <div class='form-group$questionScaleErrorClass$questionScaleShowHide mt-4'>
            //         <label for='questionScale' class='col-sm-12 control-label-notes'>$langMax $langScale (1-10):</label>
            //         <div class='col-12'>
            //             <input type='text' class='form-control' name='questionScale' id='questionScale' value='".q($questionScale)."'>
            //             <span class='help-block Accent-200-cl'>$questionScaleError</span>
            //         </div>
            //     </div>
            //     <div class='form-group$questionScaleErrorClass$questionScaleShowHide mt-4'>
            //         <div class='alert alert-info'>
            //             <i class='fa-solid fa-circle-info fa-lg'></i>
            //             <span>
            //                 $langInfoAddSliderLabels
            //             </span>
            //         </div>
            //         <input type='text' class='form-control' name='answersScale' id='answerScale' value='".(!empty($question->answer_scale) ? q($question->answer_scale) : '')."'>
            //     </div>
            //     <div class='form-group mt-4 require_answer_cl $requireAnswerOn'>
            //         <div class='checkbox'>
            //             <label class='label-container' aria-label='$langSelect'>
            //                 <input type='checkbox' name='require_response' " . ($requiredAnswer ? 'checked' : '') . ">
            //                 <span class='checkmark'></span>
            //                 $langRequireAnswer
            //             </label>
            //         </div>
            //     </div>
            //     <div class='form-group mt-3 require_grade_cl d-none'>
            //         <div class='checkbox'>
            //             <label class='label-container' aria-label='$langSelect'>
            //                 <input type='checkbox' name='require_grade' " . ($requiredGrade ? 'checked' : '') . ">
            //                 <span class='checkmark'></span>
            //                 $langScoreActivation
            //             </label>
            //         </div>
            //     </div>
            //     ";
            // }
    }

    $tool_content .= "
            <div class='form-group mt-5'>
                <div class='col-12 d-flex justify-content-end align-items-center gap-1 flex-wrap'>".
                    form_buttons(array(
                        array(
                            'class' => 'submitAdminBtn',
                            'text'  => $langSave,
                            'name'  => 'submitQuestion',
                            'value' => (isset($_GET['newQuestion']) ? $langCreate : $langModify)
                        ),
                        array(
                            'class' => 'cancelAdminBtn',
                            'href' => "admin.php?course=$course_code&pid=$pid".(isset($_GET['modifyQuestion']) ? "&modifyAnswers=" . intval($_GET['modifyQuestion']) : "")
                        )
                    ))
                ."</div>
            </div>
    </form></div>
    </div>
    <div class='d-none d-lg-block'>
        <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
    </div>
    </div>";

//Modify Answers
} elseif (isset($_GET['modifyAnswers'])) {
    $question_id = $_GET['modifyAnswers'];
    $question = Database::get()->querySingle('SELECT * FROM poll_question WHERE pid = ?d AND pqid = ?d', $pid, $question_id);

    $isSubQuestion = false;
    if ($question->has_sub_question == -1) {
        $isSubQuestion = true;
    }

    // $isEnabledGrade = pollHasGrade($pid);
    $isEnabledGrade = $question->require_grade;

    $head_content .= "
    <script>
        $(function() {
            var langPoll = {
                answer: '" . js_escape($langAnswer) . "',
                grade: '" . js_escape($langScore) . "'
            };
            $(poll_init(langPoll, '".$isSubQuestion."', '".$isEnabledGrade."'));
        });
    </script>";

    $answers = Database::get()->queryArray("SELECT * FROM poll_question_answer
                    WHERE pqid = ?d ORDER BY pqaid", $question->pqid);
    if(!$question || $question->qtype == QTYPE_LABEL || $question->qtype == QTYPE_FILL || $question->qtype == QTYPE_SCALE
        || $question->qtype == QTYPE_DATETIME || $question->qtype == QTYPE_SHORT || $question->qtype == QTYPE_FILE || $question->qtype == QTYPE_DATE) {
        redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
    }
    $navigation[] = array(
        'url' => "admin.php?course=$course_code&amp;pid=$pid",
        'name' => $langPollManagement
    );

    $tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3'>
            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                <h2 class='text-heading-h3'>$langQuestion&nbsp;"
                    . icon('fa-edit fa-lg', $langEditChange, $_SERVER['SCRIPT_NAME']."?course=$course_code&pid=$pid&modifyQuestion=$question->pqid") .
                "</h2>
            </div>
            <div class='card-body'>
                  <p>" . q($question->question_text) . "<br><small class='TextBold'><em>".$aType[$question->qtype - 1]."</em></small></p>
            </div>
        </div>
    </div>";

    $subQOn_ = '';
    if (isset($_GET['subQOn'])) {
        $subQOn_ = "&subQOn=true";
    }

    $tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3'>
            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                <h2 class='text-heading-h3'>$langQuestionAnswers</h2>
            </div>
            <div class='card-body'>
                    <form class='form-horizontal' role='form' action='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;modifyAnswers=$question_id$subQOn_' method='post'>" . generate_csrf_token_form_field() . "
                    <div class='form-group'>
                        <div class='col-12 control-label-notes'>$langPollAddAnswer:</div>
                        <div class='col-12 mt-2'>
                          <input class='btn submitAdminBtn' type='submit' name='MoreAnswers' value='+'>
                        </div>
                    </div><hr><br>";
        if (count($answers) > 0) {
            $tool_content .= "<input type='hidden' name='update_question' value='1'>";
            foreach ($answers as $answer) {
            $tool_content .="
                <div class='form-group input-group mt-3'>
                              <input type='text' class='form-control mt-0 w-75' name='answers[$answer->pqaid]' value='" . q($answer->answer_text) . "' placeholder='$langAnswer'>";
                    if ($isEnabledGrade && !$isSubQuestion) {
            $tool_content .= "<input class='form-control mt-0' type='text' name='grades[$answer->pqaid]' value='$answer->weight' placeholder='$langScore'>";
                    }
            $tool_content .= "<div class='form-control-static input-group-text h-40px bg-transparent input-border-color'>
                                " . icon('fa-xmark Accent-200-cl fs-6', $langDelete, '#', ' class="del_btn"') . "
                              </div>
                </div>";
              }
        } else {
            $tool_content .="
            <div class='form-group input-group mt-3'>
                              <input class='form-control mt-0 w-75' type='text' name='answers[]' value='' placeholder='$langAnswer'>";
                if ($isEnabledGrade && !$isSubQuestion) {
            $tool_content .= "<input class='form-control mt-0' type='text' name='grades[]' value='' placeholder='$langScore'>";
                }
            $tool_content .= "<div class='form-control-static input-group-text h-40px bg-transparent input-border-color'>
                            " . icon('fa-xmark Accent-200-cl fs-6', $langDelete, '#', ' class="del_btn"') . "
                              </div>
            </div>
            <div class='form-group input-group mt-3'>
                            <input class='form-control mt-0 w-75' type='text' name='answers[]' value='' placeholder='$langAnswer'>";
                if ($isEnabledGrade && !$isSubQuestion) {
            $tool_content .= "<input class='form-control mt-0' type='text' name='grades[]' value='' placeholder='$langScore'>";
                    }
        $tool_content .= "<div class='form-control-static input-group-text h-40px bg-transparent input-border-color'>
                        " . icon('fa-xmark Accent-200-cl fs-6', $langDelete, '#', ' class="del_btn"') . "
                    </div>
                </div>";
        }
        // Add subquestion to the specific predefined answer
        if (!isset($_GET['subQOn']) && $question->qtype == QTYPE_SINGLE) {
        $subQuestionChecked = (($question->has_sub_question == 1) ? 'checked' : '');
        $tool_content .= "<div class='input-group mt-4'>
                            <div class='checkbox'>
                                <label class='label-container' aria-label='$langSelect'>
                                    <input type='checkbox' name='add_subquestion' $subQuestionChecked>
                                    <span class='checkmark'></span>
                                    $langAddSubQuestion
                                </label>
                            </div>
                          </div>";
        }


        $tool_content .= "
                    <div class='form-group mt-4'>
                        <div class='col-12 d-flex justify-content-center align-items-center gap-2'>
                            <input class='btn submitAdminBtn' type='submit' name='submitAnswers' value='$langCreate'>
                            <a class='btn cancelAdminBtn' href='admin.php?course=$course_code&amp;pid=$pid'>$langCancel</a>
                        </div>
                    </div>
                    </form>
            </div>
        </div>
    </div>";
// View edit poll page
} elseif (isset($_GET['modifyTableAnswers'])){
    $head_content .= "
    <script>
        $(function() {
            $('.del-answer').on('click', function(e){
                e.preventDefault();
                var sub_q = $(this).attr('data-sub-question');
                var qid = $(this).attr('data-poll-question');
                // Remove it
                var qQuestion = $(this).attr('data-question-clean');
                if (confirm('$langConfirmDelete')) {
                    $.ajax({
                        url: '$_SERVER[SCRIPT_NAME]?course=$course_code&UseCase=1&pid=$pid',
                        method: 'POST',
                        data: {
                            remove_sub_id: sub_q,
                            q_id: qid,
                            token: '{$_SESSION['csrf_token']}'
                        },
                        success: function(data){
                            $('#element_sub_q_'+sub_q).remove();
                            document.querySelectorAll('.element_row_q_'+sub_q).forEach(function(elem) {
                                if (elem) {
                                    elem.remove();
                                }
                            });
                        },
                    });
                }
            });
        });
    </script>";

    $question_id = intval($_GET['modifyTableAnswers']);
    $question = Database::get()->querySingle('SELECT * FROM poll_question WHERE pid = ?d AND pqid = ?d', $pid, $question_id);
    // The question must belong to the current poll.
    if (!$question) {
        redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
    }
    $answers = Database::get()->queryArray("SELECT * FROM poll_question_answer WHERE pqid = ?d ORDER BY pqaid", $question->pqid);

    $navigation[] = array(
        'url' => "admin.php?course=$course_code&amp;pid=$pid",
        'name' => $langPollManagement
    );
    $tool_content .= "
    <div class='col-12 mt-4'>
        <div class='card panelCard card-default px-lg-4 py-lg-3'>
            <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                <h2 class='text-heading-h3'>$langQuestion&nbsp;"
                    . icon('fa-edit fa-lg', $langEditChange, $_SERVER['SCRIPT_NAME']."?course=$course_code&pid=$pid&modifyQuestion=$question->pqid") .
                "</h2>
            </div>
            <div class='card-body'>
                  <p>" . q($question->question_text) . "</p>
            </div>
        </div>
    </div>";

    // Ιnsert rows and columns of a question in db
    if (isset($_POST['submit_dimension'])) {
        if (isset($_POST['table_col_questions']) && $_POST['table_col_questions'] > 0
            && isset($_POST['table_row_questions']) && $_POST['table_row_questions'] > 0) {
                $q_row = $_POST['table_row_questions'];
                $q_column = $_POST['table_col_questions'];

                // Number of columbs should be bigger or same than possible questions in db.
                $countQuestionsAns = database::get()->querySingle("SELECT COUNT(*) as total FROM poll_question_answer
                                                                    WHERE pqid = ?d", $question_id)->total;

                if ($q_column < $countQuestionsAns) {
                    Session::flash('message',$langNumberColumnsSmallerThanQ);
                    Session::flash('alert-class', 'alert-warning');
                } else {
                    database::get()->query("UPDATE poll_question SET q_row = ?d, q_column = ?d
                                        WHERE pid = ?d AND pqid = ?d", $q_row, $q_column, $pid, $question_id);
                    Session::flash('message',$langRowsColumnsInsertd);
                    Session::flash('alert-class', 'alert-success');
                }
        } else {
            Session::flash('message',$langNumberRowColBigger);
            Session::flash('alert-class', 'alert-warning');
        }
        redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid&modifyTableAnswers=$question_id");
    }

    // Insert sub-questions of a question.
    if (isset($_POST['submit_table_questions'])) {
        foreach ($_POST['table_questions'] as $key => $answer) {
            if ($answer !== '') {
                $existsSubQ = Database::get()->querySingle("SELECT pqaid FROM poll_question_answer WHERE pqid = ?d AND sub_question = ?d", $question_id, $key);
                if ($existsSubQ) {
                    Database::get()->query("UPDATE poll_question_answer SET answer_text = ?s
                                            WHERE pqid = ?d AND sub_question = ?d", $answer, $question_id, $key);
                } else {
                    Database::get()->query("INSERT INTO poll_question_answer (pqid, answer_text, sub_question)
                                            VALUES (?d, ?s, ?d)", $question_id, $answer, $key);
                }
            }
        }
        Session::flash('message',$langQuestionsInsertd);
        Session::flash('alert-class', 'alert-success');
        redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
    }

    // Show the table with the questions for editing.
    $q_row = $question->q_row;
    $q_column = $question->q_column;
    $all_questions = Database::get()->queryArray("SELECT answer_text,sub_question FROM poll_question_answer
                                                  WHERE pqid = ?d", $question_id);

    $qAnswers = [];
    if (count($all_questions) > 0) {
        foreach ($all_questions as $q) {
            $all_table_questions[$q->sub_question] = $q->answer_text;
            $qAnswers[] = $q->sub_question;
        }
    } else {
        $all_table_questions = [];
    }

    $tool_content .= "
        <div class='col-12 mt-4'>
            <div class='alert alert-info'>
                <i class='fa-solid fa-circle-info fa-lg'></i>
                <span>
                    $langTableDimension
                    <form method='post' action='".$_SERVER['SCRIPT_NAME']."?course=$course_code&pid=$pid&modifyTableAnswers=$question_id'>" . generate_csrf_token_form_field() . "
                        <div class='d-flex justify-content-start align-items-center gap-3 flex-wrap mt-4'>
                            <div>
                                <label class='control-label-notes' for='col_Table'>$langNumberOfColumns</label>
                                <input type='number' class='form-control' name='table_col_questions' value='$q_column'>
                            </div>
                            <div>
                                <label class='control-label-notes' for='col_Table'>$langNumberOfRows</label>
                                <input type='number' class='form-control' name='table_row_questions' value='$q_row'>
                            </div>
                            <div>
                                <button class='btn successAdminBtn mt-4' type='submit' name='submit_dimension'>$langAddRowsColumns</button>
                            </div>
                        </div>
                    </form>
                </span>
            </div>
        </div>
    ";

    // Create table with rows and columns
    if ($q_row > 0 && $q_column > 0) {
        $colCounter = 0;
        $tool_content .= "
            <div class='col-12 mt-4'>
                <form method='post' action='".$_SERVER['SCRIPT_NAME']."?course=$course_code&pid=$pid&modifyTableAnswers=$question_id'>" . generate_csrf_token_form_field() . "
                    <div class='table-responsive'>
                        <table class='table-default'>
                            <thead><tr>";

                                if (count($all_table_questions) > 0) {
                                    foreach ($all_table_questions as $sub_q => $an_text) {
                                        $colCounter++;
                                        $tool_content .= "
                                            <th id='element_sub_q_{$sub_q}'>
                                                <div style='flex-wrap: nowrap;' class='input-group'>
                                                    <input style='width:200px; margin-top:0px;' type='text' name='table_questions[$sub_q]' class='form-control' placeholder='$langWriteQuestion' value='" . q($an_text) . "' aria-describedby='button-addon-$sub_q'>
                                                    <button style='height:40px;' data-sub-question='$sub_q' data-poll-question='$question_id' class='btn btn-danger del-answer' type='button' id='button-addon-$sub_q'>$langDelete</button>
                                                </div>
                                            </th>";
                                    }
                                }

                                for ($i = 1; $i <= $q_column; $i++) {
                                    if (!in_array($i, $qAnswers) && count($all_table_questions) < $q_column) {
                                        $colCounter++;
                                        $tool_content .= "<th><input style='width:200px; margin-top:0px;' type='text' name='table_questions[$i]' class='form-control' placeholder='$langWriteQuestion'></th>";
                                    }
                                }
            $tool_content .= "</tr></thead>
                                <tbody>";
                                for ($j=0; $j<$q_row; $j++) {
                                    $tool_content .= "<tr>";
                                                        for ($k = 1; $k <= $colCounter; $k++) {
                                                            $tool_content .= "<td class='element_row_q_{$k}'><small>$langUserAnswer</small></td>";
                                                        }
                                    $tool_content .=" </tr>";
                                }
            $tool_content .= "</tbody>
                        </table>
                    </div>
                    <div class='d-flex justify-content-end align-items-center'>
                        <button class='btn submitAdminBtn mt-2' type='submit' name='submit_table_questions'>$langSubmitQuestions</button>
                    </div>
                </form>
            </div>
        ";
    }
} elseif (isset($_GET['sub_question'])) {
    $qid = intval($_GET['qid'] ?? 0);
    // The question must belong to the current poll.
    if (!Database::get()->querySingle("SELECT pqid FROM poll_question WHERE pqid = ?d AND pid = ?d", $qid, $pid)) {
        redirect_to_home_page("modules/questionnaire/admin.php?course=$course_code&pid=$pid");
    }
    $q_answers = Database::get()->queryArray("SELECT * FROM poll_question_answer WHERE pqid = ?d", $qid);
    $newOrEditQ = "&newQuestion=yes";
    $qText = '';
    $qTypeSubQuestion = 0;
    foreach ($q_answers as $q) {
        if ($q->sub_qid > 0) {
            $qText = Database::get()->querySingle("SELECT question_text FROM poll_question WHERE pqid = ?d", $q->sub_qid)->question_text;
            $qTypeSubQuestion = Database::get()->querySingle("SELECT qtype FROM poll_question WHERE pqid = ?d", $q->sub_qid)->qtype;
            $newOrEditQ = "&modifyQuestion=$q->sub_qid";
        }
    }

    $tool_content .= "
    <div class='card panelCard card-default px-lg-4 py-lg-3'>
        <div class='card-header border-0 d-flex justify-content-between align-items-center'>
            <h2 class='text-heading-h3'>$langAddSubQuestion</h2>
        </div>
        <div class='card-body'>
            <form method='post' action='" . $_SERVER['SCRIPT_NAME'] . "?course=$course_code&pid=$pid$newOrEditQ'>" . generate_csrf_token_form_field() . "

                <input type='hidden' name='submit_sub_question' value='1'>

                <div class='form-group'>
                    <label class='form-label' for='ans_id'>$langReferencedObject <span class='asterisk Accent-200-cl'>(*)</span></label>
                    <select class='form-select' id='ans_id' name='sub_pr_ans'>
                        <option>$langSelect</option>";
                    foreach ($q_answers as $q) {
                        $tool_content .= "<option value='$q->pqaid' " . ($q->sub_qid > 0 ? 'selected' : '') . ">" . q($q->answer_text) . "</option>";
                    }
        $tool_content .= "</select></div>

                <div class='form-group mt-4'>
                    <label for='questionName' class='form-label'>$langQuestion <span class='asterisk Accent-200-cl'>(*)</span></label>
                    <input type='text' class='form-control' id='questionName' name='questionName' value='" . q($qText) . "'>
                </div>

                <div class='form-group mt-4'>
                    <label class='form-label'>$langType</label>
                    <div class='radio mb-1'>
                      <label>
                        <input type='radio' name='answerType' class='answerType' value='".QTYPE_SINGLE."' ".($qTypeSubQuestion == QTYPE_SINGLE ? 'checked' : '').">
                        ". $aType[QTYPE_SINGLE - 1] . "
                      </label>
                    </div>
                    <div class='radio mb-1'>
                      <label>
                        <input type='radio' name='answerType' class='answerType' value='".QTYPE_MULTIPLE."' ".($qTypeSubQuestion == QTYPE_MULTIPLE ? 'checked' : '').">
                        ". $aType[QTYPE_MULTIPLE - 1] . "
                      </label>
                    </div>
                    <div class='radio mb-1'>
                        <label>
                        <input type='radio' name='answerType' class='answerType' value='".QTYPE_FILL."' ".($qTypeSubQuestion == QTYPE_FILL ? 'checked' : '').">
                        ". $aType[QTYPE_FILL - 1] . "
                        </label>
                    </div>
                </div>

                <div class='d-flex justify-content-center align-items-center gap-2'>
                    <button class='btn submitAdminBtn mt-4' type='submit' name='submitQuestion'>$langNextStep</button>
                    <a class='btn cancelAdminBtn mt-4' href='".$_SERVER['SCRIPT_NAME']."?course=$course_code&pid=$pid&modifyAnswers=$qid'>$langPrevStep</a>
                </div>

            </form>
        </div>
    </div>";

} else {

    $pageName = $langEditChange;
    $navigation[] = array('url' => "admin.php?course=$course_code&amp;pid=$pid", 'name' => $poll->name);

    if ($poll->type == POLL_NORMAL) {
        $poll_type = $langGeneralSurvey;
    } else if ($poll->type == POLL_MULTIPLE_SUBMISSIONS_HISTORY) {
        $poll_type = $langPollMultipleSubmissionsHistory;
    } else if($poll->type == POLL_COLLES) {
        $poll_type = $langCollesSurvey." $langSurvey";
    } else if($poll->type == POLL_ATTLS) {
        $poll_type = $langATTLSSurvey." $langSurvey";
    } else if ($poll->type == POLL_LIMESURVEY) {
        $poll_type = $langLimeSurvey." $langSurvey";
    } else if ($poll->type == POLL_QUICK) {
        $poll_type = $langQuickSurvey;
    } else if ($poll->type == POLL_COURSE_EVALUATION) {
        $poll_type = $langCourseEvaluationSurvey;
    }

    if ($poll->assign_to_specific == 1) {
        $assign_to_users_message = "$langWorkToUser";
    } else if ($poll->assign_to_specific == 2) {
        $assign_to_users_message = "$langWorkToGroup";
    } else {
        $assign_to_users_message = "$langWorkToAllUsers";
    }

    $questions = Database::get()->queryArray("SELECT * FROM poll_question WHERE pid = ?d AND has_sub_question != ?d ORDER BY q_position", $pid, -1);

    $action_bar = action_bar(array(
        array('title' => $langSee,
            'level' => 'primary-label',
            'button-class' => 'btn-danger',
            'url' => "pollparticipate.php?course=$course_code&amp;UseCase=1&amp;pid=$pid",
            'icon' => 'fa-play-circle')
        ));
    $tool_content .= $action_bar;

    $tool_content .= "
    <div class='col-12 mb-4'>
        <div class='card panelCard border-card-left-default px-lg-4 py-lg-3'>
          <div class='card-header border-0 d-flex justify-content-between align-items-center'>
            <h2 class='text-heading-h3'>$langInfoPoll &nbsp;".icon('fa-edit', $langEditPoll, "admin.php?course=$course_code&amp;pid=$pid&amp;modifyPoll=yes")."</h2>
          </div>
          <div class='card-body'>


          <ul class='list-group list-group-flush'>

            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langTitle</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        " . q($poll->name) . "
                    </div>
                </div>
            </li>
            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langStart</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        ". format_locale_date(strtotime($poll->start_date)) ."
                    </div>
                </div>
            </li>
            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langPollEnd</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        ". format_locale_date(strtotime($poll->end_date)) ."
                    </div>
                </div>
            </li>
            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langWorkAssignTo</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        ". $assign_to_users_message ."
                    </div>
                </div>
            </li>
            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langResults</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        " . (($poll->anonymized) ? icon('regular fa-check') : icon('regular fa-xmark')) ." $langPollAnonymize <br>
                        " . (($poll->show_results) ? icon('regular fa-check') : icon('regular fa-xmark')) ." $langPollShowResults
                    </div>
                </div>
            </li>

            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langAnswers</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        ".(($poll->multiple_submissions) ? icon('regular fa-check') : icon('regular fa-xmark'))." $langActivateMulSubmissions <br>
                        ".(($poll->default_answer) ? icon('regular fa-check') : icon('regular fa-xmark'))." $langActivateDefaultAnswer
                    </div>
                </div>
            </li>


            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langType</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        $poll_type
                    </div>
                </div>
            </li>
            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1 margin-bottom-fat ".($poll->type == POLL_QUICK ? "" : "hide")."'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langShowFront</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        ".(($poll->display_position) ? $langYes : $langNo)."
                    </div>
                </div>
            </li>


            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langDescription</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        " . standard_text_escape($poll->description) . "
                    </div>
                </div>
            </li>


            <li class='list-group-item element'>
                <div class='row row-cols-1 row-cols-md-2 g-1'>
                    <div class='col-md-3 col-12'>
                        <div class='title-default'>$langPollEndMessage</div>
                    </div>
                    <div class='col-md-9 col-12 title-default-line-height'>
                        " . standard_text_escape($poll->end_message) . "
                    </div>
                </div>
            </li>

            </ul>
          </div>
        </div>
    </div>
    ";

    if ($poll->type == POLL_NORMAL || $poll->type == POLL_MULTIPLE_SUBMISSIONS_HISTORY || $poll->type == POLL_COURSE_EVALUATION) {
        $tool_content .= action_bar(array(
            array('title' => $langNewQu,
                  'level' => 'primary-label',
                  'url' => $_SERVER['SCRIPT_NAME'] . "?course=$course_code&pid=$pid&newQuestion=yes",
                  'icon' => 'fa-plus-circle',
                  'button-class' => 'btn-success'),
            array('title' => $langNewLa,
                  'level' => 'primary-label',
                  'url' => $_SERVER['SCRIPT_NAME'] . "?course=$course_code&pid=$pid&newQuestion=yes&questionType=label",
                  'icon' => 'fa-tag',
                  'button-class' => 'btn-success'),
            array('title' => $langAddPageBreak,
                  'level' => 'primary-label',
                  'url' => $_SERVER['SCRIPT_NAME'] . "?course=$course_code&pid=$pid&pageBreakOn=yes&" . generate_csrf_token_link_parameter(),
                  'icon' => 'fa-regular fa-file',
                  'button-class' => 'btn-success',
                  'show' => (count($questions) > 1))
            ),false);
        if ($questions) {

            load_js('sortable/Sortable.min.js');

            $head_content .= "<script>
                $(document).ready(function(){
                    Sortable.create(pollAnswers,{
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
                                    token: '{$_SESSION['csrf_token']}'
                                }
                            });
                        }
                    });
                });
            </script>";

            $tool_content .= "<div class='table-responsive'><table class='table-default'>
                        <tbody id='pollAnswers'>
                            <tr class='list-header'>
                              <th class='p-2' colspan='2'>$langQuesList</th>
                              <th class='text-center' aria-label='$langSettingSelect'>".icon('fa-gears', $langActions)."</th>
                            </tr>";
            $i=1;
            $nbrQuestions = count($questions);
            foreach ($questions as $question) {
                if ($question->require_response) {
                    $RequiredQuestionHtml = "<span data-bs-toggle='tooltip' data-bs-placement='top' title='$langRequireAnswer'>(<i class='fa-solid fa-asterisk text-danger'></i>)</span>&nbsp;";
                } else {
                    $RequiredQuestionHtml = '';
                }
                if ($question->require_grade) {
                    $RequiredQuestionGradeHtml = "<span data-bs-toggle='tooltip' data-bs-placement='top' title='$langScoreOn'>(<i class='fa-solid fa-star text-success'></i>)</span>&nbsp;";
                } else {
                    $RequiredQuestionGradeHtml = '';
                }
                $typeText = '';
                if (isset($aType[$question->qtype - 1])) {
                    $typeText = $aType[$question->qtype - 1];
                }
                if ($question->qtype == 0) { // page break
                    $i = $i - 1;
                }
                $tool_content .= "  <tr class='even' data-id='$question->pqid'>
                                        <td class='text-nowrap' align='text-right' width='1'>" . ($question->qtype == 0 ? '' : $i.'.') . "</td>
                                        <td>
                                            <p>$RequiredQuestionHtml $RequiredQuestionGradeHtml";
                                            if ($question->qtype != QTYPE_LABEL) {
                                                if ($question->qtype == 0) { // page break
                                                    $tool_content .= "<strong>$langPageBreak</strong>";
                                                } else {
                                                    $tool_content .= q($question->question_text) . "<br>" . $typeText;
                                                }
                                            } else {
                                                $tool_content .= purify($question->question_text) . "<br>" . $typeText;
                                            }
                                            if ($question->has_sub_question == 1) {
                                                $tool_content .= "<br><span class='help-block text-info'>$langSubQuestionExists</span>";
                                                $subQid = Database::get()->querySingle("SELECT sub_qid FROM poll_question_answer WHERE pqid = ?d AND sub_qid > ?d", $question->pqid, 0)->sub_qid;
                                                $subQtitle = Database::get()->querySingle("SELECT question_text FROM poll_question WHERE pqid = ?d", $subQid)->question_text;
                                                $tool_content .= "<br><ul><li>" . q($subQtitle) . "</li></ul>";
                                            }
                      $tool_content .= "    </p>
                                        </td>
                                        <td>
                                            <div class='d-flex justify-content-end align-items-center gap-2'>
                                                <div class='reorder-btn pull-left' style='font-size: 16px; cursor: pointer; vertical-align: bottom;'>
                                                    <span class='fa fa-arrows' data-bs-toggle='tooltip' data-bs-placement='top' data-bs-original-title='$langReorder'></span>
                                                </div>
                                                <div class='pull-left'>".action_button(array(
                                                        array(
                                                            'title' => $langEditChange,
                                                            'icon' => 'fa-edit',
                                                            'url' => (($question->qtype != QTYPE_LABEL) and ($question->qtype != QTYPE_FILL) and ($question->qtype != QTYPE_SCALE) and ($question->qtype != QTYPE_TABLE) and ($question->qtype != QTYPE_DATETIME) and ($question->qtype != QTYPE_SHORT) and ($question->qtype != QTYPE_FILE) and ($question->qtype != QTYPE_DATE))?
                                                                            "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;modifyAnswers=$question->pqid" :
                                                                            "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;modifyQuestion=$question->pqid",
                                                            'show' => $question->qtype != 0
                                                        ),
                                                        array(
                                                            'title' => $langEditRowsColsTable,
                                                            'icon' => 'fa-edit',
                                                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;modifyTableAnswers=$question->pqid",
                                                            'show' => ($question->qtype == QTYPE_TABLE)
                                                        ),
                                                        array(
                                                            'title' => $langDelete,
                                                            'icon' => 'fa-times',
                                                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;deleteQuestion=$question->pqid",
                                                            'form-fields' => generate_csrf_token_form_field(),
                                                            'class' => 'delete',
                                                            'confirm' => $langConfirmYourChoice
                                                        )
                                                    ))."
                                                </div>
                                            </div>
                                        </td>
                                    </tr>";
                $i++;
            }

            if (isset($_GET['pageBreakOn'])) {
                if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
                $maxPosition = Database::get()->querySingle("SELECT MAX(q_position) AS position FROM poll_question WHERE pid = ?d", $pid)->position;
                $maxPosition++;
                $insert = Database::get()->query("INSERT INTO poll_question SET
                                                    pid = ?d,
                                                    question_text = ?s,
                                                    qtype = ?d,
                                                    q_position = ?d", $pid, '--- Page Break ---', 0, $maxPosition);

                $dataId = $insert->lastInsertID;
                $tool_content .= "
                    <tr class='page_break_td' data-id='$dataId'>
                        <td colspan='3'>
                            <div class='d-flex justify-content-between align-items-center gap-3'>
                                <p><strong>--- Page Break ---</strong></p>
                                <div class='d-flex justify-content-end align-items-center gap-2'>
                                    <div class='reorder-btn pull-left' style='font-size: 16px; cursor: pointer; vertical-align: bottom;'>
                                        <span class='fa fa-arrows' data-bs-toggle='tooltip' data-bs-placement='top' data-bs-original-title='$langReorder'></span>
                                    </div>
                                    <div class='pull-left'>".action_button(array(
                                        array(
                                            'title' => $langDelete,
                                            'icon' => 'fa-times',
                                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;deleteQuestion=$insert->lastInsertID",
                                            'form-fields' => generate_csrf_token_form_field(),
                                            'class' => 'delete',
                                            'confirm' => $langConfirmYourChoice
                                        )
                                        ))."
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>";
            }

            $tool_content .= "</tbody></table></div>";
        } else {
            $tool_content .= "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langPollEmpty</span></div>";
        }
    } elseif ($poll->type==1) {
        $tool_content .= "<div class='alert alert-info' role='alert'><i class='fa-solid fa-circle-info fa-lg'></i><span>$colles_desc</span></div>";
    } elseif ($poll->type==2) {
        $tool_content .= "<div class='alert alert-info' role='alert'><i class='fa-solid fa-circle-info fa-lg'></i><span>$rate_scale</span></div>";
    } elseif ($poll->type==3) {
        if (count($questions) < 1) {
            $tool_content .= action_bar(array(
                array('title' => $langNewQu,
                    'level' => 'primary-label',
                    'url' => $_SERVER['SCRIPT_NAME'] . "?course=$course_code&pid=$pid&newQuestion=yes&quickpoll",
                    'icon' => 'fa-plus-circle',
                    'button-class' => 'btn-success'),
            ),false);
        }
        if ($questions) {

            load_js('sortable/Sortable.min.js');

            $head_content .= "<script>
                $(document).ready(function(){
                    Sortable.create(pollAnswers,{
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
                                    token: '{$_SESSION['csrf_token']}'
                                }
                            });
                        }
                    });
                });
            </script>";

            $tool_content .= "<div class='table-responsive'><table class='table-default'>
                        <tbody id='pollAnswers'>
                            <tr class='list-header'>
                              <th colspan='2'>$langQuesList</th>
                              <th class='text-center' aria-label='$langSettingSelect'>".icon('fa-gears', $langActions)."</th>
                            </tr>";
            $i=1;
            $nbrQuestions = count($questions);
            foreach ($questions as $question) {
                $tool_content .= "<tr class='even' data-id='$question->pqid'>
                                <td class='text-nowrap' align='text-right' width='1'>$i.</td>
                                <td>".(($question->qtype != QTYPE_LABEL) ? q($question->question_text).'<br>' : purify($question->question_text)).
                    $aType[$question->qtype - 1]."</td>
                                <td style='padding: 10px 0; width: 85px;'>
                                    <div class='reorder-btn pull-left' style='padding:5px 10px 0; font-size: 16px; cursor: pointer; vertical-align: bottom;'>
                                            <span class='fa fa-arrows' data-toggle='tooltip' data-placement='top' title='$langReorder'></span>
                                    </div>
                                <div class='pull-left'>".action_button(array(
                        array(
                            'title' => $langEditChange,
                            'icon' => 'fa-edit',
                            'url' => (($question->qtype != QTYPE_LABEL) and ($question->qtype != QTYPE_FILL) and ($question->qtype != QTYPE_SCALE) and ($question->qtype != QTYPE_DATETIME) and ($question->qtype != QTYPE_SHORT) and ($question->qtype != QTYPE_FILE) and ($question->qtype != QTYPE_DATE))?
                                "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;modifyAnswers=$question->pqid" :
                                "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;modifyQuestion=$question->pqid",
                        ),
                        array(
                            'title' => $langDelete,
                            'icon' => 'fa-times',
                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;pid=$pid&amp;deleteQuestion=$question->pqid",
                            'form-fields' => generate_csrf_token_form_field(),
                            'class' => 'delete',
                            'confirm' => $langConfirmYourChoice
                        )
                    ))."</div></td></tr>";
                $i++;
            }
            $tool_content .= "</tbody></table></div>";
        } else {
            $tool_content .= "<div class='alert alert-warning'>$langPollEmpty</div>";
        }
    }
}
draw($tool_content, 2, null, $head_content);



function updatePageBreak($pollQuestionId) {
    $q_res = Database::get()->queryArray("SELECT pqid,qtype,q_position FROM poll_question WHERE pid = ?d ORDER BY q_position", $pollQuestionId);
    $page = 1;
    foreach ($q_res as $q) {
        if ($q->qtype == 0) {// arrive at page break
            $page++;
        } else {
            Database::get()->query("UPDATE poll_question SET `page` = ?d WHERE pqid = ?d", $page, $q->pqid);
        }
    }
}
