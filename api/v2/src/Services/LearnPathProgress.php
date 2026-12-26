<?php

namespace OpenEclass\Api\Services;

/**
 * @file LearnPathProgress.php
 * @brief SCORM / learning-path progress computation for API v2.
 *
 */
final class LearnPathProgress
{
    /** Legacy `CTLABEL_` content type: label modules never count as progress. */
    private const CTLABEL = 'LABEL';

    /** Legacy `SCORM_TIME_MASK` (SCORM 1.2 `H:MM:SS[.cc]`). */
    private const SCORM_TIME_MASK = "/^([0-9]{2,4}):([0-9]{2}):([0-9]{2}).?([0-9]?[0-9]?)$/";

    /**
     * Progress details for one user in one learning path.
     *
     * With `$total` true, returns a single aggregate row:
     * `[progress, totalTime, started, accessed, status, attempts, score, scoreMax]`
     * for the best attempt, where `progress` is `null` when
     * `$returnNullScore` is set and the user scored nothing ,
     * and otherwise the `progress_measure` percentage when any module reported
     * one. `attempts` is the highest attempt number seen (0 when there are no
     * progress rows at all).
     *
     * With `$total` false, returns one row per attempt that has a start time,
     * keyed by attempt number:
     * `[progress, time, started, accessed, status, attempt]`.
     *
     * @return array<int, mixed>
     */
    public static function details(
        int $lpid,
        int $lpUid,
        bool $total = true,
        ?string $fromDate = null,
        ?int $courseId = null,
        bool $returnNullScore = false
    ): array {
        $sql = "SELECT UMP.`raw` AS R, UMP.`scoreMax` AS SMax, M.`contentType` AS CTYPE, UMP.`lesson_status` AS STATUS, UMP.`total_time`,
                       UMP.`started`, UMP.`accessed`, UMP.`attempt`, UMP.`progress_measure` AS PM
                 FROM `lp_learnPath` AS LP,
                      `lp_rel_learnPath_module` AS LPM,
                      `lp_user_module_progress` AS UMP,
                      `lp_module` AS M
                WHERE LP.`learnPath_id` = LPM.`learnPath_id`
                  AND LPM.`learnPath_module_id` = UMP.`learnPath_module_id`
                  AND UMP.`user_id` = ?d
                  AND LP.`learnPath_id` = ?d
                  AND LP.`course_id` = ?d
                  AND LPM.`visible` = 1
                  AND M.`module_id` = LPM.`module_id`
                  AND M.`contentType` != ?s"
            . ($fromDate ? " AND UMP.`started` >= ?s" : '') . "
                ORDER BY UMP.`attempt`, LPM.`rank`";
        $params = [$lpUid, $lpid, $courseId, self::CTLABEL];
        if ($fromDate) {
            $params[] = $fromDate;
        }

        $modules = \Database::get()->queryArray($sql, ...$params);

        $totalProgress = 0;
        $totalStarted = $totalAccessed = $totalStatus = $totalScoreMax = null;
        $maxAttempt = 0;
        $totalTime = '0000:00:00';

        $globalProgress = $globalScoreMax = $globalStarted = $globalAccessed = $globalStatus = $globalTime = [];

        $maxProgressMeasure = 0;
        if (is_array($modules) && !empty($modules)) {
            $maxAttempt = 1; // discover number of attempts
            $modsForProg = []; // prepare sub-arrays for progression calculation
            foreach ($modules as $module) {
                if ((float)($module->PM ?? 0) > (float)$maxProgressMeasure) {
                    $maxProgressMeasure = $module->PM;
                }
                if ($module->attempt > $maxAttempt) {
                    $maxAttempt = $module->attempt;
                }
                $modsForProg[$module->attempt][] = $module;
            }

            for ($i = 1; $i <= $maxAttempt; $i++) {
                $globalScoreMax[$i] = '';
                $globalStarted[$i] = '';
                $globalAccessed[$i] = '';
                $globalStatus[$i] = '';
                $globalTime[$i] = '0000:00:00';
                // total progress calculation
                $globalProgress[$i] = isset($modsForProg[$i])
                    ? self::calculateProgress($lpid, (int)$courseId, $modsForProg[$i])
                    : 0;
            }

            foreach ($modules as $module) {
                if (!empty($module->SMax)) {
                    $globalScoreMax[$module->attempt] = $module->SMax;
                }

                // total time calculation
                $mtt = preg_replace('/\.[0-9]{0,2}/', '', $module->total_time ?? '');
                $globalTime[$module->attempt] = self::addScormTime($globalTime[$module->attempt], $mtt);

                // total started and accessed calculations (reset per module:
                // the legacy code reused the previous module's timestamps
                // when a module had none of its own)
                $mst = !is_null($module->started) ? strtotime($module->started) : null;
                $mat = !is_null($module->accessed) ? strtotime($module->accessed) : null;
                if ($mst !== null) {
                    if ($globalStarted[$module->attempt] === '') {
                        $globalStarted[$module->attempt] = $module->started;
                    } elseif (strtotime($globalStarted[$module->attempt]) > $mst) {
                        $globalStarted[$module->attempt] = $module->started;
                    }
                }
                if ($mat !== null) {
                    if ($globalAccessed[$module->attempt] === '') {
                        $globalAccessed[$module->attempt] = $module->accessed;
                    } elseif (strtotime($globalAccessed[$module->attempt]) < $mat) {
                        $globalAccessed[$module->attempt] = $module->accessed;
                    }
                }

                // total status calculation
                if ($globalStatus[$module->attempt] === ''
                    || self::enumLessonStatus($module->STATUS) < self::enumLessonStatus($globalStatus[$module->attempt])) {
                    $globalStatus[$module->attempt] = $module->STATUS;
                }
                $totalTime = self::addScormTime($totalTime, $globalTime[$module->attempt]);
            }

            $bestAttempt = 1; // discover best attempt
            for ($i = 1; $i <= $maxAttempt; $i++) {
                if ($globalProgress[$i] > $globalProgress[$bestAttempt]
                    || self::enumLessonStatus($globalStatus[$i]) > self::enumLessonStatus($globalStatus[$bestAttempt])) {
                    $bestAttempt = $i;
                }
            }

            $totalProgress = $globalProgress[$bestAttempt];
            $totalScoreMax = $globalScoreMax[$bestAttempt] === '' ? null : $globalScoreMax[$bestAttempt];
            $totalStarted = $globalStarted[$bestAttempt] === '' ? null : $globalStarted[$bestAttempt];
            $totalAccessed = $globalAccessed[$bestAttempt] === '' ? null : $globalAccessed[$bestAttempt];
            $totalStatus = $globalStatus[$bestAttempt] === '' ? null : $globalStatus[$bestAttempt];
        }

        $totalTime = ($totalTime == '0000:00:00') ? '00:00:00' : $totalTime;
        if ($total) {
            $score = $totalProgress;
            if ($returnNullScore && !$totalProgress) {
                $totalProgress = null;
            } else {
                $totalProgress = $maxProgressMeasure ? (100 * $maxProgressMeasure) : $totalProgress;
            }
            return [$totalProgress, $totalTime, $totalStarted, $totalAccessed, $totalStatus, $maxAttempt, $score, $totalScoreMax];
        }

        $attempts = [];
        for ($i = 1; $i <= $maxAttempt; $i++) {
            if ($globalStarted[$i]) {
                $attempts[$i] = [
                    ($returnNullScore && !$globalScoreMax[$i]) ? null : $globalProgress[$i],
                    $globalTime[$i],
                    $globalStarted[$i],
                    $globalAccessed[$i] === '' ? null : $globalAccessed[$i],
                    $globalStatus[$i] === '' ? null : $globalStatus[$i],
                    $i,
                ];
            }
        }
        return $attempts;
    }

    /**
     * Percentage progression of a set of modules (one attempt's rows) into a
     * learning path. Legacy `calculate_learnPath_progress()`.
     */
    public static function calculateProgress(int $lpid, int $courseId, $modules): int
    {
        if (!is_array($modules) || empty($modules)) {
            return 0;
        }

        [$bestAttempt, $bestProgress] = self::calculateBestAttemptProgress($modules);

        if ($bestAttempt <= 0) {
            return 0;
        }

        $nbrOfVisibleModules = self::numberOfVisibleModules($lpid, $courseId);

        return is_numeric($nbrOfVisibleModules) ? (int)@round($bestProgress / $nbrOfVisibleModules) : 0;
    }

    /**
     * Best attempt and its percentage, summing each module's raw/scoreMax
     * percentage (100 for a completed/passed SCORM module with no scoreMax).
     * Legacy `calculate_learnPath_bestAttempt_progress()`.
     *
     * @return array{0: int, 1: int|float}
     */
    public static function calculateBestAttemptProgress($modules): array
    {
        if (!is_array($modules) || empty($modules)) {
            return [0, 0];
        }

        $maxAttempt = 1; // discover number of attempts
        foreach ($modules as $module) {
            if ($module->attempt > $maxAttempt) {
                $maxAttempt = $module->attempt;
            }
        }

        // init progress per attempt
        $progress = [];
        for ($i = 1; $i <= $maxAttempt; $i++) {
            $progress[$i] = 0;
        }

        // progression is calculated in percents
        foreach ($modules as $module) {
            if ($module->SMax <= 0) {
                $modProgress = 0;
            } else {
                $modProgress = @round($module->R / $module->SMax * 100);
            }

            // in case of scorm module, progression depends on the lesson status value
            if (($module->CTYPE == 'SCORM') && ($module->SMax <= 0)
                && (($module->STATUS == 'COMPLETED') || ($module->STATUS == 'PASSED'))) {
                $modProgress = 100;
            }

            if ($modProgress >= 0) {
                $progress[$module->attempt] += $modProgress;
            }
        }

        $bestAttempt = 1; // discover best attempt
        for ($i = 1; $i <= $maxAttempt; $i++) {
            if ($progress[$i] > $progress[$bestAttempt]) {
                $bestAttempt = $i;
            }
        }

        return [$bestAttempt, $progress[$bestAttempt]];
    }

    /**
     * Number of visible, non-label modules in a path. Legacy
     * `calculate_number_of_visible_modules()`, with the course id passed in
     * instead of read from the global.
     */
    public static function numberOfVisibleModules(int $lpid, int $courseId): int|false
    {
        $sql = "SELECT COUNT(M.`module_id`) AS count
                  FROM `lp_rel_learnPath_module` AS LPM,
                       `lp_module` AS M
                 WHERE LPM.`learnPath_id` = ?d
                   AND LPM.`visible` = 1
                   AND M.`contentType` != ?s
                   AND M.`module_id` = LPM.`module_id`
                   AND M.`course_id` = ?d";
        $result = \Database::get()->querySingle($sql, $lpid, self::CTLABEL, $courseId);

        if (!is_object($result) || empty($result->count)) {
            return false;
        }
        return (int)$result->count;
    }

    /** Legacy `addScormTime()`: sum two `H:MM:SS[.cc]` SCORM durations. */
    public static function addScormTime(?string $time1, ?string $time2): string
    {
        [$hours1, $minutes1, $seconds1, $primes1] = self::extractScormTime($time1);
        [$hours2, $minutes2, $seconds2, $primes2] = self::extractScormTime($time2);

        return self::calculateScormTime($hours1, $minutes1, $seconds1, $primes1, $hours2, $minutes2, $seconds2, $primes2);
    }

    /** Legacy `extractScormTime()`. */
    private static function extractScormTime(?string $time): array
    {
        preg_match(self::SCORM_TIME_MASK, $time, $matches);
        $hours = intval($matches[1] ?? 0);
        $minutes = intval($matches[2] ?? 0);
        $seconds = intval($matches[3] ?? 0);
        $primes = intval($matches[4] ?? 0);
        return [$hours, $minutes, $seconds, $primes];
    }

    /** Legacy `calculateScormTime()`. */
    private static function calculateScormTime(
        int $hours1, int $minutes1, int $seconds1, int $primes1,
        int $hours2, int $minutes2, int $seconds2, int $primes2
    ): string {
        // calculate primes
        if ($primes1 < 10) {
            $primes1 = $primes1 * 10;
        }
        if ($primes2 < 10) {
            $primes2 = $primes2 * 10;
        }
        $totalPrimes = $primes1 + $primes2;
        $primesReport = false;
        if ($totalPrimes >= 100) {
            $totalPrimes -= 100;
            $primesReport = true;
        }

        // calculate seconds
        $totalSeconds = $seconds1 + $seconds2;
        if ($primesReport) {
            $totalSeconds++;
        }
        $secondsReport = false;
        if ($totalSeconds >= 60) {
            $totalSeconds -= 60;
            $secondsReport = true;
        }

        // calculate minutes
        $totalMinutes = $minutes1 + $minutes2;
        if ($secondsReport) {
            $totalMinutes++;
        }
        $minutesReport = false;
        if ($totalMinutes >= 60) {
            $totalMinutes -= 60;
            $minutesReport = true;
        }

        // calculate hours
        $totalHours = $hours1 + $hours2;
        if ($minutesReport) {
            $totalHours++;
        }
        if ($totalHours >= 10000) {
            $totalHours -= 10000;
        }

        // construct and return result string
        if ($totalHours < 10) {
            $totalHours = '0' . $totalHours;
        }
        if ($totalMinutes < 10) {
            $totalMinutes = '0' . $totalMinutes;
        }
        if ($totalSeconds < 10) {
            $totalSeconds = '0' . $totalSeconds;
        }

        $totalTime = $totalHours . ':' . $totalMinutes . ':' . $totalSeconds;
        // add primes only if != 0
        if ($totalPrimes != 0) {
            $totalTime .= '.' . $totalPrimes;
        }
        return $totalTime;
    }

    /** `enum_lesson_status()`: rank a SCORM lesson status. */
    public static function enumLessonStatus(string $lessonStatus): int
    {
        if ($lessonStatus == 'NOT ATTEMPTED') {
            return 1;
        } elseif ($lessonStatus == 'INCOMPLETE') {
            return 2;
        } elseif ($lessonStatus == 'FAILED') {
            return 3;
        } elseif ($lessonStatus == 'COMPLETED' || $lessonStatus == 'BROWSED' || $lessonStatus == 'PASSED') {
            return 4;
        }
        return 0;
    }
}
