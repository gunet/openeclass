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
 * The page is graded in the browser by standalone_quiz.js (same folder), which build() lists in the
 * result's files.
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
     * The page shows the questions of a supported type in the stored order, numbered 1, 2, ...
     * unsupported questions and random-criteria entries are left out (see $result->issues).
     * Its only generated script is the data block window.eclassQuiz (questions and answer key),
     * standalone_quiz.js, delivered through $result->files, grades it as the platform does.
     *
     * @param int $exerciseId
     * @param int $rawToPass score (percent) needed to pass, written into the page's data block
     * @param string $flavor '2004' (SCORM 2004 calls, also used by IMS CP) or '1.2' (SCORM 1.2 calls)
     * @param array $options 'assetDir' => folder of the package that holds the page's files (default 'Exercises')
     * @return StandaloneQuizResult
     * @throws InvalidArgumentException on an unknown flavor
     */
    public static function build(int $exerciseId, int $rawToPass, string $flavor, array $options = []): StandaloneQuizResult {
        global $langQuestion, $langSubmit, $langScore, $claro_stylesheet, $langError,
                $charset, $langExerciseDone;

        if (!in_array($flavor, ['2004', '1.2'], true)) {
            throw new InvalidArgumentException("Unknown standalone quiz flavor: $flavor");
        }

        $result = new StandaloneQuizResult((string) $charset);

        // read the exercise
        $quiz = new Exercise();
        if (!$quiz->read($exerciseId)) {
            $result->errors[] = $langError;
            return $result;
        }

        $questions = [];        // data block entries
        $questionsHtml = '';
        $total = 0.0;
        $unsupported = [];
        $criteriaEntries = 0;
        $criteriaQuestions = 0;
        $n = 0;                 // number shown on the page
        foreach ($quiz->selectQuestionList() as $entry) {
            if (is_array($entry)) {
                // random-pool entry: ['criteria' => kind, number => value], read as in analyze()
                $criteriaEntries++;
                reset($entry);
                next($entry);
                $criteriaQuestions += intval(key($entry));
                continue;
            }
            $question = new Question();
            if (!$question->read($entry)) {
                $result->errors[] = $langError;
                continue;
            }
            $described = self::describeQuestion($question, $n + 1);
            if (isset($described['unsupported'])) {
                $unsupported[] = [
                    'id' => intval($entry),
                    'title' => (string) $question->selectTitle(),
                    'type' => intval($question->selectType()),
                ];
                continue;
            }
            $n++;
            $questions[] = $described['data'];
            $questionsHtml .= $described['html'];
            $total += $described['data']['weight'];
        }
        $total = round($total, 2);

        // what the page leaves out, with the codes and shape of analyze()
        if ($unsupported) {
            $result->issues[] = ['code' => 'unsupported_type', 'level' => 'warning', 'questions' => $unsupported];
        }
        if ($criteriaEntries > 0) {
            $result->issues[] = ['code' => 'random_criteria', 'level' => 'notice',
                                 'entries' => $criteriaEntries, 'questions' => $criteriaQuestions];
        }

        $data = [
            'version' => 1,
            'flavor' => $flavor,
            'rawToPass' => $rawToPass,
            'total' => $total,
            'lang' => ['score' => (string) $langScore, 'done' => (string) $langExerciseDone],
            'questions' => $questions,
        ];
        // JSON_HEX_*: the block cannot close its <script> element or leave a string,
        // invalid UTF-8 in stored text is substituted instead of failing the whole block
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                                   | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            $result->errors[] = $langError;
            return $result;
        }

        // Page header: what goes into <head> after the page's own meta tags (see StandaloneQuizResult::page())
        $result->head = '<link rel="stylesheet" type="text/css" href="default.css" />
<link rel="stylesheet" type="text/css" href="' . $claro_stylesheet . '" media="screen, projection, tv" />
<script language="javascript" type="text/javascript" src="APIWrapper.js"></script>
<script language="javascript" type="text/javascript" src="standalone_quiz.js"></script>
<script type="text/javascript">
window.eclassQuiz = ' . $json . ';
</script>
';

        // Page body: what goes inside <body>
        $result->body = '
    <div id="claroBody"><form id="quiz">
    <table class="table-default"><tr><td>' . "\n" . $questionsHtml . '</td></tr>
            <tr>
                <td align="center"><br><input class="btn submitAdminBtn" type="button" value="' . $langSubmit . '" onClick="eclassQuizSubmit()"></td>
            </tr>
            </table>
            </form>
            </div>';

        $result->files[] = ['src' => __DIR__ . '/standalone_quiz.js', 'dest' => 'standalone_quiz.js'];
        $result->totalWeight = $total;
        $result->ok = true;
        return $result;
    }

    /**
     * @brief the data block entry and the markup of one question, or why the page cannot show it
     *
     * Data block entry (the engine's contract, see standalone_quiz.js):
     *   'id', 'type', 'weight' (question weight), 'input' (name of its form inputs) and per type
     *   - UNIQUE_ANSWER, TRUE_FALSE, MULTIPLE_ANSWER: 'answers' => [['id', 'weight'], ...]
     *   - MATCHING: 'items' => [['id', 'correct' (option id), 'weight'], ...]
     *   - FILL_IN_BLANKS, FILL_IN_BLANKS_TOLERANT: 'blanks' => [['answers' => [text, ...], 'weight'], ...]
     *
     * Texts are shown as the exercise module shows them to a student (title escaped, rich text purified),
     * except that math is shown as its source text and glossary terms are not expanded.
     *
     * @param Question $question
     * @param int $n number of the question on the page
     * @return array ['data' => array, 'html' => string] or ['unsupported' => 'unsupported_type']
     */
    private static function describeQuestion(Question $question, int $n): array {
        global $langQuestion, $langSelect;

        $type = intval($question->selectType());
        if (!in_array($type, self::supportedTypes(), true)) {
            return ['unsupported' => 'unsupported_type'];
        }
        $qid = intval($question->selectId());
        $input = 'q' . $n;
        $data = [
            'id' => $qid,
            'type' => $type,
            'weight' => self::points($question->selectWeighting()),
            'input' => $input,
        ];

        $html = '<table class="table-default">
                <tr><th valign="top" colspan="2">' . $langQuestion . ' ' . $n . '</th></tr>
                <tfoot>
                        <tr><td valign="top" colspan="2">' . q($question->selectTitle()) . '</td></tr>
                        <tr><td valign="top" colspan="2"><i>' . self::richText($question->selectDescription()) . '</i></td></tr>' . "\n";

        $answer = new Answer($qid);
        $answerCount = $answer->selectNbrAnswers();

        if ($type == UNIQUE_ANSWER or $type == TRUE_FALSE or $type == MULTIPLE_ANSWER) {
            // as MultipleChoiceUniqueAnswer / MultipleChoiceMultipleAnswer: the value is the answer id
            $data['answers'] = [];
            for ($answerId = 1; $answerId <= $answerCount; $answerId++) {
                $data['answers'][] = ['id' => $answerId, 'weight' => self::points($answer->getWeighting($answerId))];
                $elementId = $input . '_' . $answerId;
                if ($type == MULTIPLE_ANSWER) {
                    $control = '<label class="label-container" aria-label="' . $langSelect . '"><input type="checkbox" name="' . $input . '"
                        id="' . $elementId . '"
                        value="' . $answerId . '"><span class="checkmark"></span></label>';
                } else {
                    $control = '<input type="radio" name="' . $input . '"
                        id="' . $elementId . '"
                        value="' . $answerId . '">';
                }
                $html .= '<tr><td width="5%" align="center">
                        ' . $control . '</td>
                    <td width="95%"><label for="' . $elementId . '">' . self::richText($answer->getTitle($answerId)) . '</label>
                    </td></tr>';
            }
        } elseif ($type == FILL_IN_BLANKS or $type == FILL_IN_BLANKS_TOLERANT) {
            // as FillInBlanksAnswer::AnswerQuestion() (display) and Exercise::insert_answer_records() (grading):
            // input k gets the k-th blank of Question::getBlanks() and the k-th weight
            list($text, $weighting) = Question::blanksSplitAnswer($answer->getTitle(1));
            $weights = explode(',', $weighting);
            $blanks = Question::getBlanks($text);
            $options = json_decode($question->selectOptions() ?? '', true);
            $sized = !empty($options['blankWidthByAnswer']);
            $data['blanks'] = [];
            $textHtml = self::richText($text, function ($m) use ($input, $sized, $type, $blanks, $weights, &$data) {
                $k = count($data['blanks']) + 1;
                $blank = $blanks[$k - 1] ?? '';
                if ($type == FILL_IN_BLANKS_TOLERANT) {
                    $blank = remove_accents($blank);
                }
                $data['blanks'][] = [
                    'answers' => array_map('canonicalize_whitespace', preg_split('/\s*\|\s*/', $blank)),
                    'weight' => self::points($weights[$k - 1] ?? 0),
                ];
                $size = 'size="10"';
                if ($sized) {
                    $length = Question::blankDisplayLength($m[0]);
                    $size = 'size="' . $length . '" maxlength="' . $length . '"';
                }
                return '<input type="text" name="' . $input . '_' . $k . '" ' . $size . '>';
            });
            $html .= '<tr><td colspan="2">' . $textHtml . '</td></tr>' . "\n";
        } elseif ($type == MATCHING) {
            // as MatchingAnswer::AnswerQuestion(): answers with correct = 0 are the options (A, B, ...),
            // the others are the items to match, each pointing to its option, the value is the option id
            $data['items'] = [];
            $options = [];      // option id => [letter, text]
            $letter = 'A';
            $itemCounter = 1;
            for ($answerId = 1; $answerId <= $answerCount; $answerId++) {
                $answerText = $answer->getTitle($answerId);
                $correct = $answer->isCorrect($answerId);
                if (!$correct) {
                    $options[$answerId] = [$letter, $answerText];
                    $letter = self::nextLetter($letter);
                    continue;
                }
                $data['items'][] = ['id' => $answerId, 'correct' => intval($correct),
                                    'weight' => self::points($answer->getWeighting($answerId))];
                $html .= '<tr><td colspan="2">
                        <table border="0" cellpadding="0" cellspacing="0" width="99%">
                        <tr>
                            <td width="40%" valign="top"><b>' . $itemCounter . '.</b> ' . q($answerText) . '</td>
                            <td width="20%" valign="center">&nbsp;<select name="' . $input . '_' . $answerId . '">
                            <option value="0">--</option>';
                foreach ($options as $optionId => $option) {
                    $html .= '<option value="' . $optionId . '">' . $option[0] . '</option>';
                }
                $html .= '</select></td><td width="40%" valign="top">';
                // the right column shows the option whose id is the item's number, as the platform does
                if (isset($options[$itemCounter])) {
                    $html .= '<b>' . $options[$itemCounter][0] . '.</b> ' . q($options[$itemCounter][1]);
                }
                $html .= '&nbsp;</td></tr></table></td></tr>' . "\n";
                $itemCounter++;

                // after the last answer, the options not shown yet
                if ($answerId == $answerCount) {
                    while (isset($options[$itemCounter])) {
                        $html .= '<tr><td colspan="2">
                                <table border="0" cellpadding="0" cellspacing="0" width="99%">
                                <tr>
                                    <td width="40%">&nbsp;</td>
                                    <td width="20%">&nbsp;</td>
                                    <td width="40%"><b>' . $options[$itemCounter][0] . '.</b> ' . q($options[$itemCounter][1]) . '</td>
                                </tr>
                                </table>
                                </td></tr>' . "\n";
                        $itemCounter++;
                    }
                }
            }
        }
        $html .= '</tfoot></table>' . "\n\n";

        return ['data' => $data, 'html' => $html];
    }

    /**
     * @brief stored rich text (HTML) as the exercise module shows it to a student (standard_text_escape()),
     *        except that math ([m]...[/m]) stays as its source text and glossary terms are not expanded.
     *        standard_text_escape() itself is not used: its math renderer writes image files.
     * @param string|null $text
     * @param callable|null $blank if given, replaces each [blank] of the purified text, as FillInBlanksAnswer does
     * @return string
     */
    private static function richText(?string $text, ?callable $blank = null): string {
        global $purifier;

        $math = [];
        $marker = 'eclassquizmath' . bin2hex(random_bytes(8)) . '_';
        $text = preg_replace_callback('/\[m\].*?\[\/m\]/s', function ($m) use (&$math, $marker) {
            $math[] = $m[0];
            return $marker . (count($math) - 1) . '_';
        }, (string) $text);
        $html = $purifier->purify($text);
        if ($blank) {
            $html = preg_replace_callback('/\[[^]]+\]/', $blank, $html);
        }
        foreach ($math as $i => $source) {
            $html = str_replace($marker . $i . '_', q(html_entity_decode($source)), $html);
        }
        return $html;
    }

    /**
     * @brief points as the platform stores them in an answer record: floatval(), then MySQL's rounding
     *        into a FLOAT(11,2) column (truncate_float()): floor(x) + rint((x - floor(x)) * 100) / 100,
     *        rint rounding halves to even (0.125 -> 0.12, 0.155 -> 0.16, 1.055 -> 1.05, -2.865 -> -2.87).
     *        Same rule as round2() in standalone_quiz.js.
     * @param mixed $value
     * @return float
     */
    private static function points($value): float {
        $value = floatval($value);
        if (!is_finite($value)) {
            return 0.0;
        }
        $whole = floor($value);
        $hundredths = ($value - $whole) * 100;
        $cents = floor($hundredths);
        $rest = $hundredths - $cents;
        if ($rest > 0.5 or ($rest == 0.5 and fmod($cents, 2) != 0)) {
            $cents += 1;
        }
        return round(($whole + $cents / 100) * 100) / 100 + 0.0;
    }

    /**
     * @brief next option letter of a matching question: A, B, ..., Z, AA, AB, ... (as str_increment())
     * @param string $letter
     * @return string
     */
    private static function nextLetter(string $letter): string {
        $i = strlen($letter) - 1;
        while ($i >= 0 and $letter[$i] == 'Z') {
            $letter[$i] = 'A';
            $i--;
        }
        return $i < 0 ? 'A' . $letter : substr_replace($letter, chr(ord($letter[$i]) + 1), $i, 1);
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
    /** @var array what the page leaves out, in the shape of StandaloneQuizBuilder::analyze() issues:
     *              'unsupported_type' (warning) and 'random_criteria' (notice) */
    public array $issues = [];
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
