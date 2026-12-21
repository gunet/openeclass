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
 * At this stage the class only tells what such a page leaves out of an exercise, it does not build pages yet.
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
