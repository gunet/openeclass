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
 *        (SCORM 2004, SCORM 1.2, IMS CP) and the offline course.
 *
 * analyze() tells what such a page leaves out of an exercise, build() builds the page.
 * The page is graded in the browser by standalone_quiz.js (same folder), which build() lists in the
 * result's files, together with the pictures of its questions.
 */

require_once __DIR__ . '/exercise.class.php';

class StandaloneQuizBuilder {

    /**
     * @brief question types a standalone quiz page can render and grade
     * @return int[]
     */
    public static function supportedTypes(): array {
        return [UNIQUE_ANSWER, MULTIPLE_ANSWER, FILL_IN_BLANKS, MATCHING, TRUE_FALSE, FILL_IN_BLANKS_TOLERANT,
                FILL_IN_FROM_PREDEFINED_ANSWERS, DRAG_AND_DROP_TEXT];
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
     * @return array|null ['id', 'title', 'gradable', 'gradable_weight', 'issues' => [...]],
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
     * standalone_quiz.js, delivered through $result->files, grades it as the platform does. A question's
     * picture is shown under its description and also delivered through $result->files.
     *
     * @param int $exerciseId
     * @param int $rawToPass score (percent) needed to pass, written into the page's data block
     * @param string $flavor '2004' (SCORM 2004 calls, also used by IMS CP), '1.2' (SCORM 1.2 calls)
     *                       or 'none' (no LMS calls, as in the offline course: $head does not load APIWrapper.js)
     * @param array $options 'assetDir' => folder, relative to the page, that receives the question pictures
     *                       (default 'Exercises')
     * @return StandaloneQuizResult
     * @throws InvalidArgumentException on an unknown flavor
     */
    public static function build(int $exerciseId, int $rawToPass, string $flavor, array $options = []): StandaloneQuizResult {
        global $langSubmit, $langScore, $langError, $charset, $langExerciseDone, $language, $langLpExportNoQuestionsOnPage;

        if (!in_array($flavor, ['2004', '1.2', 'none'], true)) {
            throw new InvalidArgumentException("Unknown standalone quiz flavor: $flavor");
        }
        $assetDir = trim((string) ($options['assetDir'] ?? 'Exercises'), '/');

        $result = new StandaloneQuizResult((string) $charset, (string) $language);

        // read the exercise
        $quiz = new Exercise();
        if (!$quiz->read($exerciseId)) {
            $result->errors[] = $langError;
            return $result;
        }
        $result->title = (string) $quiz->selectTitle();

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
            $described = self::describeQuestion($question, $n + 1, $assetDir);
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
            foreach ($described['files'] as $file) {
                $result->files[] = $file;
            }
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

        // What the quiz itself needs in <head>: the SCORM wrapper it reports through (not for 'none',
        // which reports nothing), the engine and its data.
        // The document shell, the stylesheet included, is StandaloneQuizResult::page()'s.
        $result->head = ($flavor === 'none' ? '' : '<script src="APIWrapper.js"></script>
') . '<script src="standalone_quiz.js"></script>
<script>
window.eclassQuiz = ' . $json . ';
</script>
';

        // A page without questions (only unsupported types or random-pool entries) still has to be
        // submitted for the module to complete, so it says so above the button.
        if ($n == 0) {
            $questionsHtml = '<div class="alert alert-info">' . q($langLpExportNoQuestionsOnPage) . "</div>\n";
        }

        // The quiz markup: one card per question, then the submit button. The form is never sent
        // (onsubmit): Enter in a lone text box would otherwise reload the page and lose the answers.
        $result->body = '<form id="quiz" onsubmit="return false;">
' . $questionsHtml . '<input type="button" class="btn btn-primary" value="' . q($langSubmit) . '" onclick="eclassQuizSubmit()">
</form>
';

        array_unshift($result->files, ['src' => __DIR__ . '/standalone_quiz.js', 'dest' => 'standalone_quiz.js']);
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
     *   - FILL_IN_FROM_PREDEFINED_ANSWERS: 'blanks' => [['correct' (option number or null), 'weight'], ...]
     *   - DRAG_AND_DROP_TEXT: 'blanks' => [['number' (gap number), 'correct' => [option number, ...], 'weight'], ...]
     *
     * Texts are shown as the exercise module shows them to a student (title escaped, rich text purified),
     * except that math is shown as its source text and glossary terms are not expanded.
     *
     * Markup: a card per question, named for screen readers by its heading and title, with the
     * description, the picture and the answers in the order of the exercise module. Element ids start
     * with the question's input name, so they are unique on the page.
     *
     * @param Question $question
     * @param int $n number of the question on the page
     * @param string $assetDir folder of the question's picture, relative to the page ('' = the page's own)
     * @return array ['data' => array, 'html' => string, 'files' => [['src', 'dest'], ...]]
     *               or ['unsupported' => 'unsupported_type']
     */
    private static function describeQuestion(Question $question, int $n, string $assetDir): array {
        global $langQuestion, $langAnswer, $langColumnA, $langColumnB;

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
        $files = [];

        $html = '<div class="card mb-4" role="group" aria-labelledby="' . $input . '_head ' . $input . '_title">
<div class="card-header"><h2 class="h6 mb-0" id="' . $input . '_head">' . q($langQuestion) . ' ' . $n . '</h2></div>
<div class="card-body">
<p class="fw-bold" id="' . $input . '_title">' . q($question->selectTitle()) . '</p>
';
        $description = self::richText($question->selectDescription());
        if (trim($description) !== '') {
            $html .= '<div class="mb-3">' . $description . "</div>\n";
        }
        $picture = self::picture($qid, $assetDir);
        if ($picture) {
            $files[] = $picture;
            $url = implode('/', array_map('rawurlencode', explode('/', $picture['dest'])));
            $html .= '<img class="img-fluid d-block mb-3" src="' . q($url) . '" alt="">' . "\n";
        }

        $answer = new Answer($qid);
        $answerCount = $answer->selectNbrAnswers();

        if ($type == UNIQUE_ANSWER or $type == TRUE_FALSE or $type == MULTIPLE_ANSWER) {
            // as MultipleChoiceUniqueAnswer / MultipleChoiceMultipleAnswer: the value is the answer id
            $data['answers'] = [];
            $inputType = $type == MULTIPLE_ANSWER ? 'checkbox' : 'radio';
            for ($answerId = 1; $answerId <= $answerCount; $answerId++) {
                $data['answers'][] = ['id' => $answerId, 'weight' => self::points($answer->getWeighting($answerId))];
                $elementId = $input . '_' . $answerId;
                $html .= '<div class="form-check">'
                    . '<input class="form-check-input" type="' . $inputType . '" name="' . $input . '" id="' . $elementId . '" value="' . $answerId . '">'
                    . '<label class="form-check-label" for="' . $elementId . '">' . self::richText($answer->getTitle($answerId)) . "</label></div>\n";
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
            $textHtml = self::richText($text, function ($m) use ($input, $sized, $type, $blanks, $weights, &$data, $langAnswer) {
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
                return '<input type="text" class="form-control form-control-sm d-inline-block w-auto" name="' . $input . '_' . $k . '" '
                    . $size . ' aria-label="' . q($langAnswer) . ' ' . $k . '">';
            });
            $html .= '<div class="lh-lg">' . $textHtml . "</div>\n";
        } elseif ($type == FILL_IN_FROM_PREDEFINED_ANSWERS) {
            $data['blanks'] = [];
            $html .= '<div class="lh-lg">' . self::predefinedBlanks($answer, $input, $data['blanks']) . "</div>\n";
        } elseif ($type == DRAG_AND_DROP_TEXT) {
            $data['blanks'] = [];
            $html .= '<div class="lh-lg">' . self::dragDropGaps($qid, $input, $data['blanks']) . "</div>\n";
        } elseif ($type == MATCHING) {
            // as MatchingAnswer::AnswerQuestion(): answers with correct = 0 are the options (A, B, ...),
            // the others are the items to match, each pointing to its option, the value is the option id
            $data['items'] = [];
            $options = [];      // option id => [letter, text]
            $letter = 'A';
            $itemCounter = 1;
            $itemsHtml = '';    // column A: the items, each labelling its select
            $shown = [];        // column B: the options in the platform's right-hand column, in its order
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
                $elementId = $input . '_' . $answerId;
                $itemsHtml .= '<div class="row g-2 align-items-center mb-2">'
                    . '<div class="col"><label for="' . $elementId . '"><strong>' . $itemCounter . '.</strong> ' . q($answerText) . '</label></div>'
                    . '<div class="col-auto"><select class="form-select form-select-sm" name="' . $elementId . '" id="' . $elementId . '">'
                    . '<option value="0">--</option>';
                foreach ($options as $optionId => $option) {
                    $itemsHtml .= '<option value="' . $optionId . '">' . $option[0] . '</option>';
                }
                $itemsHtml .= "</select></div></div>\n";
                // the right column shows the option whose id is the item's number, as the platform does
                if (isset($options[$itemCounter])) {
                    $shown[] = $options[$itemCounter];
                }
                $itemCounter++;

                // after the last answer, the options not shown yet
                if ($answerId == $answerCount) {
                    while (isset($options[$itemCounter])) {
                        $shown[] = $options[$itemCounter];
                        $itemCounter++;
                    }
                }
            }
            // two columns side by side, stacked on a narrow screen
            $html .= '<div class="row g-3">
<div class="col-md-7"><p class="small text-muted mb-2">' . q($langColumnA) . "</p>\n" . $itemsHtml . "</div>\n";
            if ($shown) {
                $html .= '<div class="col-md-5"><p class="small text-muted mb-2">' . q($langColumnB) . '</p>
<ul class="list-unstyled mb-0">' . "\n";
                foreach ($shown as $option) {
                    $html .= '<li class="mb-2"><strong>' . $option[0] . '.</strong> ' . q($option[1]) . "</li>\n";
                }
                $html .= "</ul></div>\n";
            }
            $html .= "</div>\n";
        }
        $html .= "</div>\n</div>\n";

        return ['data' => $data, 'html' => $html, 'files' => $files];
    }

    /**
     * @brief the stored answer of a "fill in from predefined answers" question, as answer_admin.inc.php
     *        writes it into its first answer: serialize([text, [correct option of each blank], [weight of each blank]]),
     *        both lists counted from 0, a correct option is the option's number in its blank (1 = first).
     *        Read without creating objects and without a warning.
     * @param mixed $stored
     * @return array|null [text, correct options, weights], the lists empty if they are not lists,
     *                    null if the text cannot be read
     */
    private static function predefinedAnswer($stored): ?array {
        if (!is_string($stored)) {
            return null;
        }
        $value = @unserialize($stored, ['allowed_classes' => false]);
        if (!is_array($value) or !isset($value[0]) or !is_string($value[0])) {
            return null;
        }
        return [$value[0],
                isset($value[1]) && is_array($value[1]) ? $value[1] : [],
                isset($value[2]) && is_array($value[2]) ? $value[2] : []];
    }

    /**
     * @brief the text of a "fill in from predefined answers" question with one select per blank,
     *        as FillInPredefinedAnswer::AnswerQuestion() shows it and Exercise::insert_answer_records() grades it
     *
     * Each [...] of the purified text becomes a select: a first entry "--- Select ---" with value 0
     * (nothing chosen), then the blank's options in the written order (no shuffling), value 1, 2, ...
     * The options are split as the platform splits them: brackets replaced by spaces, then split on '|'.
     * Select k (counted from 1 in the purified text) earns the k-th stored weight when its value equals
     * the k-th stored correct option as PHP's == compares them, as the platform grades the posted value.
     * Option texts are shown as the text their piece of purified HTML stands for, escaped once.
     *
     * @param Answer $answer
     * @param string $input name of the question's inputs, select k is named $input . '_' . k
     * @param array $blanks receives the data block entry of each select, in page order:
     *                      ['correct' => value that earns the weight (0 = nothing chosen) or null if none does,
     *                       'weight' => points]
     * @return string the purified text with its selects, '' if the stored answer cannot be read
     *                (the platform then shows no text either)
     */
    private static function predefinedBlanks(Answer $answer, string $input, array &$blanks): string {
        global $langAnswer, $langSelect;

        $stored = self::predefinedAnswer($answer->getTitle(1));
        if ($stored === null) {
            return '';
        }
        list($text, $right, $weights) = $stored;
        return self::richText($text, function ($m) use ($input, $right, $weights, &$blanks, $langAnswer, $langSelect) {
            $k = count($blanks) + 1;
            $options = explode('|', str_replace(['[', ']'], ' ', $m[0]));
            $correct = null;
            if (isset($right[$k - 1]) and is_scalar($right[$k - 1])) {
                for ($value = 0; $value <= count($options); $value++) {
                    if ((string) $value == $right[$k - 1]) {
                        $correct = $value;
                        break;
                    }
                }
            }
            $weight = $weights[$k - 1] ?? 0;
            $blanks[] = ['correct' => $correct, 'weight' => self::points(is_scalar($weight) ? $weight : 0)];
            $select = '<select class="form-select form-select-sm d-inline-block w-auto mw-100" name="' . $input . '_' . $k . '"'
                . ' aria-label="' . q($langAnswer) . ' ' . $k . '"><option value="0">--- ' . q($langSelect) . ' ---</option>';
            foreach ($options as $i => $option) {
                $select .= '<option value="' . ($i + 1) . '">'
                    . q(html_entity_decode($option, ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</option>';
            }
            return $select . '</select>';
        });
    }

    /**
     * @brief the stored answer of a "drag and drop text" question, read as Answer::get_drag_and_drop_text(),
     *        get_drag_and_drop_answer_text() and get_drag_and_drop_answer_grade() read it, but without creating
     *        objects and without a warning
     *
     * answer_admin.inc.php stores one answer row: serialize([['pr_text' => text, 'pr_answers' =>
     * serialize([['index' => i, 'choice_answer' => word, 'choice_grade' => weight], ...])]]), text and words
     * purified. Word i (counted from 0) is the answer of the gap [i + 1] of the text, a word whose gap is not
     * in the text only adds to the pool. Entries of another shape are left out.
     *
     * @param int $questionId
     * @return array|null [text, words in the order of their index (counted from 0, as the platform's pool
     *                    lists them), weights by index], null if there is no stored answer or it cannot be read
     */
    private static function dragDropAnswer(int $questionId): ?array {
        // the platform's own query: one answer row, without an order
        $row = Database::get()->querySingle("SELECT answer FROM exercise_answer WHERE question_id = ?d", $questionId);
        if (!$row or !is_string($row->answer)) {
            return null;
        }
        $stored = @unserialize($row->answer, ['allowed_classes' => false]);
        if (!is_array($stored) or !isset($stored[0]) or !is_array($stored[0])) {
            return null;
        }
        $text = isset($stored[0]['pr_text']) && is_string($stored[0]['pr_text']) ? $stored[0]['pr_text'] : '';
        $entries = $stored[0]['pr_answers'] ?? null;
        $entries = is_string($entries) ? @unserialize($entries, ['allowed_classes' => false]) : null;
        $words = $weights = [];
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if (!is_array($entry) or !isset($entry['index'], $entry['choice_answer'])
                        or !(is_int($entry['index']) or is_string($entry['index'])) or !is_string($entry['choice_answer'])) {
                    continue;
                }
                $words[$entry['index']] = $entry['choice_answer'];
                $weights[$entry['index']] = $entry['choice_grade'] ?? 0;
            }
        }
        ksort($words);
        return [$text, array_values($words), $weights];
    }

    /**
     * @brief what the platform's page posts for a word of the pool dropped into a gap
     *
     * DragAndDropTextAnswer::AnswerQuestion() writes the stored word unescaped into data-word='...', and
     * user_answers_calculation() (js/drag-and-drop-shapes.js) posts that attribute's value. A browser ends
     * the value at the word's first apostrophe and decodes character references, so a word with an
     * apostrophe is posted cut short, and a word stored with &amp; &lt; &gt; is posted decoded.
     *
     * @param string $word stored word
     * @return string
     */
    private static function dragDropPosted(string $word): string {
        $apostrophe = strpos($word, "'");
        return html_entity_decode($apostrophe === false ? $word : substr($word, 0, $apostrophe),
                                  ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @brief the text of a "drag and drop text" question with one select per gap, standing in for the
     *        platform's pool of words to drag (DragAndDropTextAnswer::AnswerQuestion()), graded as
     *        Exercise::insert_answer_records() grades what that page posts
     *
     * Each [number] of the stored text becomes a select (as replaceBracketsWithBlanks(), [0] and a number
     * without a word included), a [number] inside a tag stays as written. Every select offers the whole pool
     * (the gaps' words and the words of no gap), each different word once, sorted by the text shown, value
     * 1, 2, ... in that order, after a first entry "--- Select ---" with value 0. The platform lists the pool
     * in the order of the gaps, which would give the answers away in a select.
     * A select earns the weight of its gap number N when the word chosen is one the platform scores for N:
     * what its page posts for the word (dragDropPosted()) is not == 0, not empty and == word N, PHP's
     * comparisons. As on the platform, a word may go into any number of gaps, and when a number appears
     * more than once in the text, its last gap decides.
     * Option texts are shown as the text the stored word stands for, escaped once.
     *
     * @param int $questionId
     * @param string $input name of the question's inputs, select k is named $input . '_' . k
     * @param array $blanks receives the data block entry of each select, in page order:
     *                      ['number' => gap number, 'correct' => [values that earn the weight],
     *                       'weight' => points of the gap's word]
     * @return string|null the purified text with its selects, null if the stored answer cannot be read
     */
    private static function dragDropGaps(int $questionId, string $input, array &$blanks): ?string {
        global $langAnswer, $langSelect;

        $stored = self::dragDropAnswer($questionId);
        if ($stored === null) {
            return null;
        }
        list($text, $words, $weights) = $stored;

        $options = [];      // [shown text, stored word] in select order
        foreach (array_unique($words) as $word) {
            $options[] = [html_entity_decode(strip_tags($word), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $word];
        }
        usort($options, function ($a, $b) {
            return strcmp(mb_strtolower($a[0], 'UTF-8'), mb_strtolower($b[0], 'UTF-8'))
                ?: strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]);
        });
        $optionsHtml = '<option value="0">--- ' . q($langSelect) . ' ---</option>';
        foreach ($options as $i => $option) {
            $optionsHtml .= '<option value="' . ($i + 1) . '">' . q($option[0]) . '</option>';
        }

        // the gaps are marked before the text is purified, so that a gap inside math is found as the platform finds it
        $marker = 'eclassquizgap' . bin2hex(random_bytes(8)) . '_';
        $numbers = [];
        $text = preg_replace_callback('/\[(\d+)\]/', function ($m) use (&$numbers, $marker) {
            $numbers[] = $m[1];
            return $marker . (count($numbers) - 1) . '_';
        }, $text);
        $html = self::richText($text);

        return preg_replace_callback('/<[^>]*>|' . $marker . '(\d+)_/',
            function ($m) use ($marker, $numbers, $words, $weights, $options, $optionsHtml, $input, &$blanks, $langAnswer) {
                if ($m[0][0] === '<') {
                    return preg_replace_callback('/' . $marker . '(\d+)_/', function ($g) use ($numbers) {
                        return '[' . $numbers[$g[1]] . ']';
                    }, $m[0]);
                }
                $number = (int) $numbers[$m[1]];
                $correct = [];
                foreach ($options as $i => $option) {
                    $posted = self::dragDropPosted($option[1]);
                    // Exercise::insert_answer_records(): a posted value == 0 counts as no word
                    if ($posted != 0 and $number > 0 and !empty($posted)
                            and array_key_exists($number - 1, $words) and $words[$number - 1] == $posted) {
                        $correct[] = $i + 1;
                    }
                }
                $weight = $weights[$number - 1] ?? 0;
                $blanks[] = ['number' => $number, 'correct' => $correct,
                             'weight' => self::points(is_scalar($weight) ? $weight : 0)];
                $k = count($blanks);
                return '<select class="form-select form-select-sm d-inline-block w-auto mw-100" name="' . $input . '_' . $k . '"'
                    . ' aria-label="' . q($langAnswer) . ' ' . $k . '">' . $optionsHtml . '</select>';
            }, $html);
    }

    /**
     * @brief the copy of a question's picture that goes with the page
     *
     * The platform stores the picture as courses/<course code>/image/quiz-<question id>, without an
     * extension (Question::uploadPicture(), which saves JPEG). The copy gets the extension of its
     * content, so that a web server, an LMS that checks extensions on import (eClass's own does) and
     * a browser opening the page from disk all treat it as an image. A file that is not a JPEG, PNG
     * or GIF image is left out, and the question is shown without a picture.
     *
     * @param int $questionId
     * @param string $assetDir folder of the copy, relative to the page ('' = the page's own)
     * @return array|null ['src' => absolute path, 'dest' => path relative to the page] or null if no picture
     */
    private static function picture(int $questionId, string $assetDir): ?array {
        global $webDir, $course_code;

        $path = "$webDir/courses/$course_code/image/quiz-$questionId";
        if (!is_file($path) or !is_readable($path)) {
            return null;
        }
        $magic = (string) file_get_contents($path, false, null, 0, 8);
        if (str_starts_with($magic, "\xFF\xD8\xFF")) {
            $extension = 'jpg';
        } elseif (str_starts_with($magic, "\x89PNG\r\n\x1A\n")) {
            $extension = 'png';
        } elseif (str_starts_with($magic, 'GIF87a') or str_starts_with($magic, 'GIF89a')) {
            $extension = 'gif';
        } else {
            return null;
        }
        $name = "quiz-$questionId.$extension";
        return ['src' => $path, 'dest' => $assetDir === '' ? $name : "$assetDir/$name"];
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

        if ($type == FILL_IN_FROM_PREDEFINED_ANSWERS) {
            // judged on the selects the page shows: a select earns points if one of its values is the
            // stored correct option and its weight is above 0
            if (self::predefinedAnswer($answer->getTitle(1)) === null) {
                return 'no_answers';
            }
            $blanks = [];
            self::predefinedBlanks($answer, 'q', $blanks);
            if (!$blanks) {
                return 'no_blanks';
            }
            foreach ($blanks as $blank) {
                if ($blank['correct'] !== null and $blank['weight'] > 0) {
                    return null;
                }
            }
            return 'no_correct';
        }

        if ($type == DRAG_AND_DROP_TEXT) {
            // judged on the selects the page shows: a select earns points if one of its words is scored
            // for its gap and the gap's weight is above 0
            $blanks = [];
            if (self::dragDropGaps(intval($question->selectId()), 'q', $blanks) === null) {
                return 'no_answers';
            }
            if (!$blanks) {
                return 'no_blanks';
            }
            foreach ($blanks as $blank) {
                if ($blank['correct'] and $blank['weight'] > 0) {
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
    /** @var string[] error messages in the order they occurred. A question that cannot be read
     *                adds one but does not stop the page, an exercise that cannot be read adds one and sets $ok false */
    public array $errors = [];
    /** @var string the exercise title, as stored (plain text, not escaped) */
    public string $title = '';
    /** @var string what the quiz needs in <head>: its scripts and data block (no stylesheet, see page()) */
    public string $head = '';
    /** @var string the quiz markup (questions and submit button), styled with Bootstrap 5 classes */
    public string $body = '';
    /** @var array files the page needs, [['src' => absolute path, 'dest' => path relative to the page's folder], ...]:
     *             the engine, and the pictures of the questions under the 'assetDir' option of build() */
    public array $files = [];
    /** @var float sum of the weights of the questions on the page */
    public float $totalWeight = 0.0;
    /** @var array what the page leaves out, in the shape of StandaloneQuizBuilder::analyze() issues:
     *              'unsupported_type' (warning) and 'random_criteria' (notice) */
    public array $issues = [];
    /** @var string charset of the page's meta tag */
    private string $charset;
    /** @var string language code of the page's texts (the platform's interface language) */
    private string $language;

    public function __construct(string $charset, string $language) {
        $this->charset = $charset;
        $this->language = $language;
    }

    /**
     * @brief the whole page, as the learning path exports write it to quiz_<id>.html: a document of its own,
     *        styled by the package's bootstrap.min.css (Bootstrap 5, next to the page), with the exercise
     *        title as title and heading, then $head and $body. For the flavors '2004' and '1.2' only: the body's
     *        onload calls loadPage() of APIWrapper.js, which a 'none' page does not load.
     * @return string
     */
    public function page(): string {
        $lang = preg_match('/^[a-z]{2,3}$/', $this->language) ? ' lang="' . $this->language . '"' : '';
        return '<!DOCTYPE html>
<html' . $lang . '>
<head>
<meta charset="' . q($this->charset) . '">
<meta http-equiv="expires" content="Tue, 05 DEC 2000 07:00:00 GMT">
<meta http-equiv="Pragma" content="no-cache">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>' . q($this->title) . '</title>
<link rel="stylesheet" href="bootstrap.min.css">
' . $this->head . '</head>
<body onload="loadPage()">
<main class="container py-4" style="max-width: 860px">
<h1 class="h2 mb-4">' . q($this->title) . '</h1>
' . $this->body . '</main>
</body>
</html>
';
    }
}
