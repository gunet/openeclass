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
 * @brief Context of a script that includes exercise_submit.php / exercise_result.php
 *        on behalf of another module (e.g. the learning path player).
 *
 * An including script sets the global $exerciseHost to an instance of this class
 * before including the exercise pages. While it is set, every URL the student
 * can follow or post to from these pages goes through the host's URL, and new
 * attempts are linked to the host's learning path progress row.
 *
 * URLs are site-relative (no leading slash) with plain '&', the base URL must
 * already contain a query string. Callers prefix $urlAppend, apply q() inside
 * HTML attributes, or pass them to redirect_to_home_page().
 */
final class ExerciseHost {

    /**
     * @param string $baseUrl site-relative URL of the host page, with a query string
     * @param int|null $lpUmpId lp_user_module_progress id to link new attempts to
     * @param bool $allowInactive allow students to play an inactive (hidden) exercise
     */
    public function __construct(
        private string $baseUrl,
        public readonly ?int $lpUmpId = null,
        public readonly bool $allowInactive = false) {}

    /**
     * @brief page to return to when leaving the exercise (cancel, pause, errors)
     */
    public function backUrl(): string {
        return $this->baseUrl;
    }

    /**
     * @brief page that runs exercise_submit.php
     */
    public function startUrl(): string {
        return $this->baseUrl . '&lp_op=run';
    }

    /**
     * @brief page that runs exercise_result.php for an attempt
     */
    public function resultUrl(int $eurid): string {
        return $this->baseUrl . '&lp_op=result&eurId=' . $eurid;
    }
}
