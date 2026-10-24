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
 * @file AIQuestionnaireService.php
 * @brief AI-generated questionnaires (surveys) for the questionnaire module.
 *
 * Three modes:
 * - description: the teacher describes the purpose and subject of the survey
 * - form: an existing survey form (text or document) is converted as is
 * - feedback: a student feedback survey about a document's material
 *
 * The AI returns the questionnaire as JSON with generic question types, which
 * normalizeQuestionnaire() maps to the module's QTYPE_* types. Questionnaires are
 * saved hidden, for the teacher to review before students see them.
 */

require_once __DIR__ . '/AIService.php';
require_once 'modules/questionnaire/functions.php';

class AIQuestionnaireService extends AIService {

    const MODE_DESCRIPTION = 'description';
    const MODE_FORM = 'form';
    const MODE_FEEDBACK = 'feedback';

    // Question types the AI may use, and the questionnaire type each one is saved as
    const QUESTION_TYPES = [
        'single_choice' => QTYPE_SINGLE,
        'multiple_choice' => QTYPE_MULTIPLE,
        'scale' => QTYPE_SCALE,
        'free_text' => QTYPE_FILL,
        'short_text' => QTYPE_SHORT,
        'date' => QTYPE_DATE,
        'label' => QTYPE_LABEL
    ];

    /**
     * @brief Generate a questionnaire from text
     * @param string $mode one of the MODE_* constants
     * @param string $content purpose and subject, form text or material; empty if $options['document'] is set
     * @param array $options question_count, language (code), and optionally document (as for providers)
     * @return array questionnaire: title, description, questions (type, text, options, scale_labels, required)
     */
    public function generateQuestionnaire(string $mode, string $content, array $options = []): array {
        global $langAINotAvailable, $langAINotEnabledCourse;

        if (!$this->canUserUseAI()) {
            throw new Exception($langAINotAvailable);
        }
        $provider = $this->getModuleProvider(AI_MODULE_QUESTIONNAIRE);
        if (!$provider) {
            throw new Exception($langAINotEnabledCourse);
        }

        $data = $provider->completeJSON($this->buildInstructions(), $this->buildPrompt($mode, $content, $options), $options);
        return $this->normalizeQuestionnaire($data);
    }

    /**
     * @brief Generate a questionnaire from a document. Its text is used when it has
     * any; a PDF without a text layer is sent as a file, if the provider reads documents.
     * @param string $mode MODE_FORM or MODE_FEEDBACK
     * @param object $file Document from AIDocumentService (path, filename, extension)
     * @param string $pages page or slide range; empty for the whole document
     * @param array $options as for generateQuestionnaire()
     * @return array 'questionnaire', plus 'text_length' and 'truncated' describing the
     *               text sent, or 'read_as_file' if the PDF itself was sent
     */
    public function generateQuestionnaireFromDocument(string $mode, object $file, string $pages, array $options = []): array {
        $prepared = $this->prepareDocument($file, $pages, AI_MODULE_QUESTIONNAIRE);
        if ($prepared['document']) {
            $options['document'] = $prepared['document'];
        }
        $questionnaire = $this->generateQuestionnaire($mode, $prepared['content'], $options);
        unset($prepared['content'], $prepared['document']);
        return ['questionnaire' => $questionnaire] + $prepared;
    }

    /**
     * @brief Save a generated questionnaire to the course, hidden
     * @param array $questionnaire as returned by generateQuestionnaire()
     * @param string $title title to save it with
     * @return int pid of the new questionnaire
     */
    public function saveQuestionnaire(array $questionnaire, string $title): int {
        $description = $questionnaire['description'] === '' ? '' : '<p>' . q($questionnaire['description']) . '</p>';
        $pid = Database::get()->query("INSERT INTO poll
                    (course_id, creator_id, name, creation_date, start_date, end_date, active, description, type)
                    VALUES (?d, ?d, ?s, " . DBHelper::timeAfter() . ", " . DBHelper::timeAfter() . ", " . DBHelper::timeAfter(365 * 24 * 60 * 60) . ", 0, ?s, ?d)",
                    $this->courseId, $this->userId, $title, $description, POLL_NORMAL)->lastInsertID;

        foreach ($questionnaire['questions'] as $position => $question) {
            $qtype = self::QUESTION_TYPES[$question['type']];
            $scale = $qtype == QTYPE_SCALE ? count($question['scale_labels']) : null;
            $answerScale = $qtype == QTYPE_SCALE ? implode('|', $question['scale_labels']) : '';
            // Labels are rich text, other questions plain text
            $text = $qtype == QTYPE_LABEL ? '<p>' . q($question['text']) . '</p>' : $question['text'];
            $pqid = Database::get()->query("INSERT INTO poll_question
                        (pid, question_text, qtype, q_position, description, answer_scale, page, require_response, require_grade, q_scale)
                        VALUES (?d, ?s, ?d, ?d, '', ?s, 1, ?d, 0, ?d)",
                        $pid, $text, $qtype, $position + 1, $answerScale, $question['required'] ? 1 : 0, $scale)->lastInsertID;
            if ($qtype == QTYPE_SINGLE or $qtype == QTYPE_MULTIPLE) {
                foreach ($question['options'] as $option) {
                    Database::get()->query("INSERT INTO poll_question_answer (pqid, answer_text, `weight`) VALUES (?d, ?s, 0)",
                        $pqid, $option);
                }
            }
        }

        Log::record($this->courseId, MODULE_ID_QUESTIONNAIRE, LOG_INSERT,
            array('id' => $pid,
                  'title' => $title,
                  'description' => $description));
        return $pid;
    }

    private function buildInstructions(): string {
        return "You design surveys (questionnaires) for a university e-learning platform. " .
               "Survey questions have no correct answers. Always respond with a valid JSON object.";
    }

    private function buildPrompt(string $mode, string $content, array $options): string {
        $count = intval($options['question_count'] ?? 10);
        $language = self::languageName($options['language'] ?? 'en');
        if ($content === '' and !empty($options['document'])) {
            $source = empty($options['document']['pages'])
                ? "the attached document"
                : "pages {$options['document']['pages']} of the attached document (ignore the other pages)";
        } else {
            $source = "the text below";
        }

        switch ($mode) {
            case self::MODE_FORM:
                $task = "Convert the survey form in $source into a questionnaire. Keep every question, in the same order and " .
                        "with the same wording, language and answer choices. Do not add, drop or merge questions. Pick the closest " .
                        "question type for each one; use \"label\" for section headings and instructions to respondents. " .
                        "Leave out the form's own question numbering and blank lines or boxes meant for writing answers. " .
                        "Use the form's title and introduction as the title and description.";
                break;
            case self::MODE_FEEDBACK:
                $task = "Create a student feedback questionnaire in $language about the course material in $source, with about $count questions. " .
                        "Ask how clear, useful and difficult students found the material and its specific topics, what they understood " .
                        "and what remained unclear. Use mostly scale questions, with a few free-text questions.";
                break;
            default:
                $task = "Create a questionnaire in $language with about $count questions for the purpose and subject the teacher " .
                        "describes in $source. Use the question types that suit each question best.";
                break;
        }

        $prompt = "$task\n\n" .
            "Respond with this JSON structure:\n" .
            "{\n" .
            "  \"title\": \"Questionnaire title\",\n" .
            "  \"description\": \"Short introduction for respondents\",\n" .
            "  \"questions\": [\n" .
            "    {\"type\": \"single_choice\", \"text\": \"Question\", \"options\": [\"Choice 1\", \"Choice 2\"], \"required\": false},\n" .
            "    {\"type\": \"scale\", \"text\": \"Statement\", \"scale_labels\": [\"Strongly disagree\", \"Disagree\", \"Neutral\", \"Agree\", \"Strongly agree\"], \"required\": false}\n" .
            "  ]\n" .
            "}\n\n" .
            "Question types:\n" .
            "- single_choice: one answer from \"options\"\n" .
            "- multiple_choice: any number of answers from \"options\"\n" .
            "- scale: a rating; \"scale_labels\" has one short label per point, 2 to 10 points, lowest first, without commas\n" .
            "- free_text: a long written answer\n" .
            "- short_text: a short written answer\n" .
            "- date: a date\n" .
            "- label: not a question, a heading or instructions shown to respondents\n" .
            "Set \"required\" to true only for questions that must be answered.\n" .
            "Do not state in the title or description whether answers are anonymous, or anything else about how the " .
            "questionnaire is run; the teacher sets that separately.";

        if ($source === "the text below") {
            $prompt .= "\n\nText:\n$content";
        }
        return $prompt;
    }

    /**
     * @brief Keep the questions that fit a questionnaire type, with their fields cleaned up
     * @param array $data JSON object from the AI
     * @return array
     */
    private function normalizeQuestionnaire(array $data): array {
        global $langAINoQuestionnaireQuestions;

        $questions = [];
        foreach ($data['questions'] ?? [] as $question) {
            if (!is_array($question)) {
                continue;
            }
            $type = $question['type'] ?? '';
            $text = trim(strval($question['text'] ?? ''));
            if (!isset(self::QUESTION_TYPES[$type]) or $text === '') {
                continue;
            }
            $options = array_values(array_filter(array_map(function ($option) {
                return trim(strval($option));
            }, is_array($question['options'] ?? null) ? $question['options'] : []), 'strlen'));
            // The questionnaire stores scale labels '|'-separated and its slider splits them on
            // commas inside a single-quoted attribute, so none of the three can be in a label
            $scaleLabels = array_values(array_filter(array_map(function ($label) {
                return trim(str_replace(['|', ',', "'"], ['/', '', '’'], strval($label)));
            }, is_array($question['scale_labels'] ?? null) ? $question['scale_labels'] : []), 'strlen'));

            if (($type === 'single_choice' or $type === 'multiple_choice') and count($options) < 2) {
                // A choice without choices can only be answered in writing
                $type = 'short_text';
            }
            if ($type === 'scale' and (count($scaleLabels) < 2 or count($scaleLabels) > 10)) {
                $type = 'free_text';
            }
            $questions[] = [
                'type' => $type,
                'text' => $text,
                'options' => in_array($type, ['single_choice', 'multiple_choice']) ? $options : [],
                'scale_labels' => $type === 'scale' ? $scaleLabels : [],
                'required' => $type !== 'label' and !empty($question['required'])
            ];
        }
        if (!$questions) {
            throw new Exception($langAINoQuestionnaireQuestions);
        }
        return [
            'title' => mb_substr(trim(strval($data['title'] ?? '')), 0, 255),
            'description' => trim(strval($data['description'] ?? '')),
            'questions' => $questions
        ];
    }

    private static function languageName(string $code): string {
        $names = ['el' => 'Greek', 'en' => 'English', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'it' => 'Italian'];
        return $names[$code] ?? 'English';
    }
}
