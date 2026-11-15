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
 * @file AITextGeneratorService.php
 * @brief AI text generation for the editors of course tools.
 *
 * Each kind of text (unit description, announcement, ...) is an entry in TEXT_TYPES
 * with its own task and rules; the rules every text shares are in buildPrompt().
 * The text is based on a title, on the teacher's notes on what it should say, or
 * on both; at least one of them is required.
 * The AI returns the text as simple HTML, which the teacher can edit before saving.
 *
 * To support a new kind of text:
 * 1. add an entry to TEXT_TYPES
 * 2. in the tool's page, include the layouts.partials.ai_text_generator view
 *    next to its editor (see modules/units/info.php and its view)
 */

require_once __DIR__ . '/AIService.php';

class AITextGeneratorService extends AIService {

    /**
     * Kinds of text that can be generated.
     * task: what to write; the title and the teacher's notes, if given, follow it in the prompt
     * rules: guidelines for this kind of text, added to the common ones
     */
    const TEXT_TYPES = [
        'unit_description' => [
            'task' => 'Write a short description for a course unit.',
            'rules' => [
                '1 to 2 short paragraphs, about 60-120 words in total, addressed to the students.',
                'Say what the unit covers and what students will learn from it.',
                'Do not say dear students etc',
                'Do not refer to the title of unit into the description'
            ]
        ],
        'course_description' => [
            'task' => 'Write a short description of the course',
            'rules' => [
                'Write 1-2 short paragraphs, approximately 60-120 words in total.',
                'Describe the course content, the topics covered, and what users will learn.',
                'Do not repeat or explicitly refer to the course title in the description.',
                'Use clear, engaging, and informative language.',
                'Avoid generic statements that do not provide meaningful information about the course.'
            ]
        ]
    ];

    /**
     * @brief Check if a kind of text is supported
     * @param string $type
     * @return bool
     */
    public static function isValidType(string $type): bool {
        return isset(self::TEXT_TYPES[$type]);
    }

    /**
     * @brief Generate a text
     * @param string $type one of the TEXT_TYPES keys
     * @param string $title title of the item the text is for (unit, announcement, ...), may be empty
     * @param string $notes notes of the teacher on what the text should say, may be empty
     * @param array $options course_title, language (code)
     * @return string the text as simple HTML, safe to display
     */
    public function generate(string $type, string $title = '', string $notes = '', array $options = []): string {
        global $langAINotAvailable, $langAINotEnabledCourse, $langAINoText, $langAITitleOrNotesRequired;

        if (!self::isValidType($type)) {
            throw new InvalidArgumentException("Unknown text type: $type");
        }
        $title = trim($title);
        $notes = trim($notes);
        if ($title === '' and $notes === '') {
            throw new Exception($langAITitleOrNotesRequired);
        }
        if (!$this->canUserUseAI()) {
            throw new Exception($langAINotAvailable);
        }
        $provider = $this->getModuleProvider(AI_MODULE_TEXT_GENERATOR);
        if (!$provider) {
            throw new Exception($langAINotEnabledCourse);
        }

        $data = $provider->completeJSON($this->buildInstructions(), $this->buildPrompt($type, $title, $notes, $options), $options);
        $text = trim(strval($data['text'] ?? ''));
        if ($text === '') {
            throw new Exception($langAINoText);
        }
        // The text is inserted into the page, so remove any unsafe HTML
        return purify($text);
    }

    private function buildInstructions(): string {
        return "You are an experienced instructor who writes clear, concise texts " .
               "for the courses of an e-learning platform. Always respond with a valid JSON object.";
    }

    private function buildPrompt(string $type, string $title, string $notes, array $options): string {
        $textType = self::TEXT_TYPES[$type];
        $language = self::languageName($options['language'] ?? 'en');
        $courseTitle = trim($options['course_title'] ?? '');

        $prompt = $textType['task'] . "\n";
        if ($courseTitle !== '') {
            $prompt .= "It is part of the course \"$courseTitle\".\n";
        }
        if ($title !== '') {
            $prompt .= "Title: \"$title\"\n";
        }
        if ($notes !== '') {
            $prompt .= "The teacher's notes on what the text should say:\n$notes\n";
        }

        $rules = array_merge($textType['rules'], [
            "Write in $language.",
            'Do not invent specific facts such as dates, deadlines, grades or names.',
            'Use simple HTML with only <p>, <strong>, <ul> and <li> tags.'
        ]);

        return $prompt . "\nRules:\n- " . implode("\n- ", $rules) . "\n\n" .
               "Respond with a JSON object of the form: {\"text\": \"<the HTML text>\"}";
    }

    private static function languageName(string $code): string {
        $names = ['el' => 'Greek', 'en' => 'English', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'it' => 'Italian'];
        return $names[$code] ?? 'English';
    }
}
