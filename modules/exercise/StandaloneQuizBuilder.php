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
 * @file StandaloneQuizBuilder.php
 * @brief Standalone quiz pages of an exercise, as used by the learning path exports
 *        (SCORM 2004, SCORM 1.2, IMS CP).
 *
 * analyze() tells what such a page leaves out of an exercise, build() builds the page.
 */

require_once __DIR__ . '/exercise.class.php';

class StandaloneQuizBuilder {

    /**
     * @brief question types a standalone quiz page can render and grade
     * @return int[]
     */
    public static function supportedTypes(): array {
        return [UNIQUE_ANSWER, MULTIPLE_ANSWER, FILL_IN_BLANKS, MATCHING, TRUE_FALSE, FILL_IN_BLANKS_TOLERANT];
    }

    /**
     * @brief what the standalone quiz page of an exercise leaves out
     *
     * Issues (each an array with at least 'code' and 'level'):
     *  - warnings
     *    'unsupported_type': fixed questions of a type the page cannot render,
     *                        'questions' => [['id', 'title', 'type'], ...]
     *    'malformed':        fixed questions of a supported type whose stored answers cannot be graded,
     *                        'questions' => [['id', 'title', 'type', 'reason'], ...],
     *                        reason: 'no_answers', 'no_correct' or 'no_blanks'
     *    'no_gradable':      no question of the exercise can be graded
     *  - notices
     *    'random_criteria':  entries drawn at random by difficulty and/or category,
     *                        'entries' => number of such entries, 'questions' => questions they draw per attempt
     *    'random_subset':    each attempt shows a random subset, 'shown' => N, 'total' => number of entries
     *    'certainty':        certainty-based mode
     *
     * @param int $exerciseId
     * @return array|null ['id', 'title', 'gradable', 'gradable_weight', 'issues' => [...]];
     *                    null if the exercise does not exist in the current course
     */
    public static function analyze(int $exerciseId): ?array {
        $exercise = new Exercise();
        if (!$exercise->read($exerciseId)) {
            return null;
        }

        $supported = self::supportedTypes();
        $gradable = 0;
        $gradableWeight = 0.0;
        $unsupported = [];
        $malformed = [];
        $criteriaEntries = 0;
        $criteriaQuestions = 0;

        $questionList = $exercise->selectQuestionList();
        foreach ($questionList as $entry) {
            if (is_array($entry)) {
                // random-pool entry: ['criteria' => kind, number => value], read as in Exercise::selectQuestions()
                $criteriaEntries++;
                reset($entry);
                next($entry);
                $criteriaQuestions += intval(key($entry));
                continue;
            }
            $question = new Question();
            if (!$question->read($entry)) {
                continue; // invalid entry: neither the platform nor the export shows it
            }
            $type = intval($question->selectType());
            $info = [
                'id' => intval($entry),
                'title' => (string) $question->selectTitle(),
                'type' => $type,
            ];
            if (!in_array($type, $supported, true)) {
                $unsupported[] = $info;
                continue;
            }
            $reason = self::malformedReason($question);
            if ($reason !== null) {
                $info['reason'] = $reason;
                $malformed[] = $info;
                continue;
            }
            $gradable++;
            $gradableWeight += floatval($question->selectWeighting());
        }

        $issues = [];
        if ($unsupported) {
            $issues[] = ['code' => 'unsupported_type', 'level' => 'warning', 'questions' => $unsupported];
        }
        if ($malformed) {
            $issues[] = ['code' => 'malformed', 'level' => 'warning', 'questions' => $malformed];
        }
        if ($gradable == 0) {
            $issues[] = ['code' => 'no_gradable', 'level' => 'warning'];
        }
        if ($criteriaEntries > 0) {
            $issues[] = ['code' => 'random_criteria', 'level' => 'notice',
                         'entries' => $criteriaEntries, 'questions' => $criteriaQuestions];
        }
        // the platform draws this many entries of the list per attempt (Exercise::selectShuffleQuestions())
        $random = intval($exercise->isRandom());
        if ($random > 0 and $random < count($questionList)) {
            $issues[] = ['code' => 'random_subset', 'level' => 'notice',
                         'shown' => $random, 'total' => count($questionList)];
        }
        if ($exercise->getCalcGradeMethod() == CALC_GRADE_METHOD_CERTAINTY_BASED) {
            $issues[] = ['code' => 'certainty', 'level' => 'notice'];
        }

        return [
            'id' => $exerciseId,
            'title' => (string) $exercise->selectTitle(),
            'gradable' => $gradable,
            'gradable_weight' => $gradableWeight,
            'issues' => $issues,
        ];
    }

    /**
     * @brief build the standalone quiz page of an exercise
     *
     * @param int $exerciseId
     * @param int $rawToPass score (percent) needed to pass, written into the page's script
     * @param string $flavor '2004' (SCORM 2004 calls, also used by IMS CP) or '1.2' (SCORM 1.2 calls)
     * @param array $options 'assetDir' => folder of the package that holds the page's files (default 'Exercises')
     * @return StandaloneQuizResult
     * @throws InvalidArgumentException on an unknown flavor
     */
    public static function build(int $exerciseId, int $rawToPass, string $flavor, array $options = []): StandaloneQuizResult {
        global $langQuestion, $langSubmit, $langScore, $claro_stylesheet, $langError,
                $charset, $langExerciseDone, $langSelect;

        if (!in_array($flavor, ['2004', '1.2'], true)) {
            throw new InvalidArgumentException("Unknown standalone quiz flavor: $flavor");
        }
        // parse_user_text(), clean_str_for_javascript()
        require_once 'include/lib/learnPathLib.inc.php';

        $result = new StandaloneQuizResult((string) $charset);

        // Page header: what goes into <head> after the page's own meta tags (see StandaloneQuizResult::page())
        $head = '<link rel="stylesheet" type="text/css" href="default.css" />
<link rel="stylesheet" type="text/css" href="' . $claro_stylesheet . '" media="screen, projection, tv" />
<script language="javascript" type="text/javascript" src="APIWrapper.js"></script>
<script language="javascript" type="text/javascript" src="scores.js"></script>
' . "\n";


        // Page body: what goes inside <body>
        $body = '
    <div id="claroBody"><form id="quiz">
    <table class="table-default"><tr><td>' . "\n";


        // read the exercise
        $quiz = new Exercise();
        if (!$quiz->read($exerciseId)) {
            $result->errors[] = $langError;
            return $result;
        }

        // Get the question list
        $questionList = $quiz->selectQuestionList();
        $questionCount = $quiz->selectNbrQuestions();

        // Keep track of raw scores (ponderation) for each question
        $questionPonderationList = [];

        // Keep track of correct texts for fill-in type questions
        $fillAnswerList = [];

        // Counter used to generate the elements' id. Incremented after every <input> or <select>
        $idCounter = 0;

        // Display each question
        $questionCount = 0;
        foreach ($questionList as $questionId) {
            // Update question number
            $questionCount++;

            // read the question, abort on error
            $question = new Question();
            if (is_array($questionId)) { // ignore `questions with criteria`
                continue;
            }
            if (!$question->read($questionId)) {
                $result->errors[] = $langError;
                continue;
            }

            $qtype = $question->selectType();
            $qtitle = $question->selectTitle();
            $qdescription = $question->selectDescription();
            $questionPonderationList[$questionId] = $question->selectWeighting();

            // Generic display, valid for all kind of question
            $body .= '<table class="table-default">
                <tr><th valign="top" colspan="2">' . $langQuestion . ' ' . $questionCount . '</th></tr>
                <tfoot>
                        <tr><td valign="top" colspan="2">' . $qtitle . '</td></tr>
                        <tr><td valign="top" colspan="2"><i>' . parse_user_text($qdescription) . '</i></td></tr>' . "\n";

            /*
             * Display the possible answers
             */

            $answer = new Answer($questionId);
            $answerCount = $answer->selectNbrAnswers();

            // Used for matching:
            $letterCounter = 'A';
            $choiceCounter = 1;
            $Select = array();

            for ($answerId = 1; $answerId <= $answerCount; $answerId++) {
                $answerText = $answer->getTitle($answerId);
                $answerCorrect = $answer->isCorrect($answerId);

                // Unique answer
                if ($qtype == UNIQUE_ANSWER || $qtype == TRUE_FALSE) {
                    // Construct the identifier
                    $htmlQuestionId = 'unique_' . $questionCount . '_x';

                    $body .= '<tr><td width="5%" align="center">
                        <input type="radio" name="' . $htmlQuestionId . '"
                        id="scorm_' . $idCounter . '"
                        value="' . $answer->getWeighting($answerId) . '"></td>
                    <td width="95%"><label for="scorm_' . $idCounter . '">' . $answerText . '</label>
                    </td></tr>';

                    $idCounter++;
                }
                // Multiple answers
                elseif ($qtype == MULTIPLE_ANSWER) {
                    // Construct the identifier
                    $htmlQuestionId = 'multiple_' . $questionCount . '_' . $answerId;

                    // Compute the score modifier if this answer is checked
                    $raw = $answer->getWeighting($answerId);

                    $body .= '<tr><td width="5%" align="center">
                        <label class="label-container" aria-label="'.$langSelect.'"><input type="checkbox" name="' . $htmlQuestionId . '"
                        id="scorm_' . $idCounter . '"
                        value="' . $raw . '"><span class="checkmark"></span></label></td>
                    <td width="95%"><label for="scorm_' . $idCounter . '">' . $answerText . '</label>
                    </td></tr>';

                    $idCounter++;
                }
                // Fill in blanks
                elseif ($qtype == FILL_IN_BLANKS || $qtype == FILL_IN_BLANKS_TOLERANT) {
                    $body .= '<tr><td colspan="2">';

                    // We must split the text, to be able to treat each input independently
                    // separate the text and the scorings
                    $explodedAnswer = explode('::', $answerText);
                    $phrase = (isset($explodedAnswer[0])) ? $explodedAnswer[0] : '';
                    $weighting = (isset($explodedAnswer[1])) ? $explodedAnswer[1] : '';
                    $fillType = (!empty($explodedAnswer[2])) ? $explodedAnswer[2] : 1;
                    // default value if value is invalid
                    if ($fillType != TEXTFIELD_FILL && $fillType != LISTBOX_FILL) {
                        $fillType = TEXTFIELD_FILL;
                    }
                    $wrongAnswers = (!empty($explodedAnswer[3])) ? explode('[', $explodedAnswer[3]) : array();
                    // get the scorings as a list
                    $fillScoreList = explode(',', $weighting);
                    $fillScoreCounter = 0;
                    //listbox
                    if ($fillType == LISTBOX_FILL) {
                        // get the list of propositions (good and wrong) to display in lists
                        // add wrongAnswers in the list
                        $answerList = $wrongAnswers;
                        // add good answers in the list
                        // we save the answer because it will be modified
                        $temp = $phrase;
                        while (1) {
                            // quits the loop if there are no more blanks
                            if (($pos = strpos($temp, '[')) === false) {
                                break;
                            }
                            // removes characters till '['
                            $temp = substr($temp, $pos + 1);
                            // quits the loop if there are no more blanks
                            if (($pos = strpos($temp, ']')) === false) {
                                break;
                            }
                            // stores the found blank into the array
                            $answerList[] = substr($temp, 0, $pos);
                            // removes the character ']'
                            $temp = substr($temp, $pos + 1);
                        }
                        // alphabetical sort of the array
                        natcasesort($answerList);
                    }
                    // Split after each blank
                    $responsePart = explode(']', $phrase);
                    $acount = 0;
                    foreach ($responsePart as $part) {
                        // Split between text and (possible) blank
                        if (strpos($part, '[') !== false) {
                            list($rawtext, $blankText) = explode('[', $part);
                        } else {
                            $rawtext = $part;
                            $blankText = "";
                        }

                        $body .= $rawtext;

                        // If there's a blank to fill-in after the text (this is usually not the case at the end)
                        if (!empty($blankText)) {
                            // Build the element's name
                            $name = 'fill_' . $questionCount . '_' . $acount;
                            // Keep track of the correspondance between element's name and correct value + scoring
                            $fillAnswerList[$name] = array($blankText, $fillScoreList[$fillScoreCounter]);
                            if ($fillType == LISTBOX_FILL) {// listbox
                                $body .= '<select name="' . $name . '" id="scorm_' . $idCounter . '">' . "\n"
                                        . '<option value="">&nbsp;</option>';

                                foreach ($answerList as $answer) {
                                    $body .= '<option value="' . htmlspecialchars($answer) . '">' . $answer . '</option>' . "\n";
                                }

                                $body .= '</select>' . "\n";
                            } else {
                                $body .= '<input type="text" name="' . $name . '" size="10" id="scorm_' . $idCounter . '">';
                            }
                            $fillScoreCounter++;
                            $idCounter++;
                        }
                        $acount++;
                    }
                    $body .= '</td></tr>' . "\n";
                }
                // Matching
                elseif ($qtype == MATCHING) {
                    if (!$answer->isCorrect($answerId)) {
                        // Add the option as a possible answer.
                        $Select[$answerId] = $answerText;
                    } else {
                        $body .= '<tr><td colspan="2">
                        <table border="0" cellpadding="0" cellspacing="0" width="99%">
                        <tr>
                            <td width="40%" valign="top"><b>' . $choiceCounter . '.</b> ' . $answerText . '</td>
                            <td width="20%" valign="center">&nbsp;<select name="matching_' . $questionCount . '_' .
                                $answerId . '" id="scorm_' . $idCounter . '">
                            <option value="0">--</option>';

                        $idCounter++;

                        // fills the list-box
                        $letter = 'A';
                        foreach ($Select as $key => $val) {
                            $scoreModifier = ( $key == $answer->isCorrect($answerId) ) ? $answer->getWeighting($answerId) : 0;
                            $body .= '<option value="' . $scoreModifier . '">' . $letter++ .
                                    '</option>';
                        }

                        $body .= '</select></td><td width="40%" valign="top">';
                        if (isset($Select[$choiceCounter])) {
                            $body .= '<b>' . $letterCounter . '.</b> ' . $Select[$choiceCounter];
                        }
                        $body .= '&nbsp;</td></tr></table></td></tr>' . "\n";

                        // Done with this one
                        $letterCounter++;
                        $choiceCounter++;

                        // If the left side has been completely displayed :
                        if ($answerId == $answerCount) {
                            // Add all possibly remaining answers to the right
                            while (isset($Select[$choiceCounter])) {
                                $body .= '<tr><td colspan="2">
                                <table border="0" cellpadding="0" cellspacing="0" width="99%">
                                <tr>
                                    <td width="40%">&nbsp;</td>
                                    <td width="20%">&nbsp;</td>
                                    <td width="40%"><b>' . $letterCounter . '.</b> ' . $Select[$choiceCounter] . '</td>
                                </tr>
                                </table>
                                </td></tr>' . "\n";

                                $letterCounter++;
                                $choiceCounter++;
                            } // end while
                        } // end if
                    } // else
                } // end if (MATCHING)
            } // end for each answer
            // End of the question
            $body .= '</tfoot></table>' . "\n\n";
        } // foreach($questionList as $questionId)
        // No more questions, add the button.
        $body .= '</td></tr>
            <tr>
                <td align="center"><br><input class="btn submitAdminBtn" type="button" value="' . $langSubmit . '" onClick="calcScore()"></td>
            </tr>
            </table>
            </form>
            </div>';

        /* Generate the javascript that'll calculate the score
         * We have the following variables to help us :
         * $idCounter : number of elements to check. their id are "scorm_XY"
         * $rawToPass : score (on 100) needed to pass the quiz
         * $fillAnswerList : a list of arrays (text, score) indexed on <input>'s names
         *
         */
        $head .= '
<script type="text/javascript" language="javascript">
    var raw_to_pass = ' . $rawToPass . ';
    var weighting = ' . array_sum($questionPonderationList) . ';
    var rawScore;
    var scoreCommited = false;
    var showScore = true;
    var fillAnswerList = new Array();' . "\n";

        // Add the data for fillAnswerList
        foreach ($fillAnswerList as $key => $val) {
            $head .= "    fillAnswerList['" . $key . "'] = new Array('" . $val[0] . "', '" . $val[1] . "');\n";
        }

        // This is the actual code present in every exported exercise: the SCORM calls of the flavor.
        if ($flavor == '2004') {
            $head .= '

    function calcScore()
    {
		if( !scoreCommited )
		{
	        rawScore = CalculateRawScore(document, ' . $idCounter . ', fillAnswerList);
	        var score = Math.max(Math.round(rawScore * 100 / weighting), 0);
	        var oldScore = doGetValue("cmi.score.raw");

	        doSetValue("cmi.score.max", weighting);
	        doSetValue("cmi.score.min", 0);

	        computeTime();

	        if (score > oldScore) // Update only if score is better than the previous time.
	        {
	            doSetValue("cmi.score.raw", rawScore);
	        }

			var oldStatus = doGetValue( "cmi.success_status" )
			if (score >= raw_to_pass)
			{
				doSetValue("cmi.success_status", "passed");
			}
			else if (oldStatus != "passed" ) // If passed once, never mark it as failed.
			{
				doSetValue("cmi.success_status", "failed");
			}

	        doCommit();
	        doTerminate();
	        scoreCommited = true;
	        if(showScore) alert(\'' . clean_str_for_javascript($langScore) . ' :\n\' + rawScore + \'/\' + weighting + \'\n\' + \'' . clean_str_for_javascript($langExerciseDone) . '\');
		}
    }

</script>
';
        } else {
            $head .= '

    function calcScore()
    {
		if( !scoreCommited )
		{
	        rawScore = CalculateRawScore(document, ' . $idCounter . ', fillAnswerList);
	        var score = Math.max(Math.round(rawScore * 100 / weighting), 0);
	        var oldScore = doLMSGetValue("cmi.core.score.raw");

	        doLMSSetValue("cmi.core.score.max", weighting);
	        doLMSSetValue("cmi.core.score.min", 0);

	        computeTime();

	        if (score > oldScore) // Update only if score is better than the previous time.
	        {
	            doLMSSetValue("cmi.core.score.raw", rawScore);
	        }

	        var mode = doLMSGetValue( "cmi.core.lesson_mode" );
	        if ( mode != "review"  &&  mode != "browse" )
	        {
	            var oldStatus = doLMSGetValue( "cmi.core.lesson_status" )
	            if (score >= raw_to_pass)
	            {
	                doLMSSetValue("cmi.core.lesson_status", "passed");
	            }
	            else if (oldStatus != "passed" ) // If passed once, never mark it as failed.
	            {
	                doLMSSetValue("cmi.core.lesson_status", "failed");
	            }
	        }

	        doLMSCommit();
	        doLMSFinish();
	        scoreCommited = true;
	        if(showScore) alert(\'' . clean_str_for_javascript($langScore) . ' :\n\' + rawScore + \'/\' + weighting + \'\n\' + \'' . clean_str_for_javascript($langExerciseDone) . '\');
		}
    }

</script>
';
        }

        $result->head = $head;
        $result->body = $body;
        $result->totalWeight = floatval(array_sum($questionPonderationList));
        $result->ok = true;
        return $result;
    }

    /**
     * @brief why a question of a supported type cannot be graded at all, judged from its stored answers
     *        as the platform reads them. null if it can be graded.
     * @param Question $question
     * @return string|null 'no_answers', 'no_correct' or 'no_blanks'
     */
    private static function malformedReason(Question $question): ?string {
        if (!$question->hasAnswers()) {
            return 'no_answers';
        }
        $type = intval($question->selectType());
        $answer = new Answer($question->selectId());
        $count = $answer->selectNbrAnswers();

        if ($type == FILL_IN_BLANKS or $type == FILL_IN_BLANKS_TOLERANT) {
            // text and weights are stored in the first answer, split as the platform does
            list($text, $weights) = Question::blanksSplitAnswer($answer->getTitle(1));
            if (!Question::getBlanks($text)) {
                return 'no_blanks';
            }
            foreach (explode(',', $weights) as $weight) {
                if (floatval($weight) > 0) {
                    return null;
                }
            }
            return 'no_correct';
        }

        if ($type == MATCHING) {
            // options have correct = 0. items to match point to an option and carry the points
            $hasOption = false;
            $hasScoringItem = false;
            for ($i = 1; $i <= $count; $i++) {
                if (!$answer->isCorrect($i)) {
                    $hasOption = true;
                } elseif (floatval($answer->getWeighting($i)) > 0) {
                    $hasScoringItem = true;
                }
            }
            return ($hasOption and $hasScoringItem) ? null : 'no_correct';
        }

        // unique answer, multiple answer, true/false: the choices carry the points
        for ($i = 1; $i <= $count; $i++) {
            if (floatval($answer->getWeighting($i)) > 0) {
                return null;
            }
        }
        return 'no_correct';
    }
}

/**
 * @brief a standalone quiz page, as StandaloneQuizBuilder::build() returns it
 */
class StandaloneQuizResult {

    /** @var bool false if the page could not be built (then see $errors) */
    public bool $ok = false;
    /** @var string[] error messages in the order they occurred; a question that cannot be read
     *                adds one but does not stop the page, an exercise that cannot be read adds one and sets $ok false */
    public array $errors = [];
    /** @var string what goes into the page's <head> after its meta tags: stylesheets and scripts */
    public string $head = '';
    /** @var string what goes inside the page's <body> */
    public string $body = '';
    /** @var array files the page needs, [['src' => absolute path, 'dest' => path relative to the package root], ...] */
    public array $files = [];
    /** @var float sum of the weights of the questions on the page */
    public float $totalWeight = 0.0;
    /** @var string charset of the page's meta tag */
    private string $charset;

    public function __construct(string $charset) {
        $this->charset = $charset;
    }

    /**
     * @brief the whole page, as the learning path exports write it to quiz_<id>.html
     * @return string
     */
    public function page(): string {
        return '<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=' . $this->charset . '">
<meta http-equiv="expires" content="Tue, 05 DEC 2000 07:00:00 GMT">
<meta http-equiv="Pragma" content="no-cache">
' . $this->head . '<body onload="loadPage()">' . $this->body . '</body></html>' . "\n";
    }
}
