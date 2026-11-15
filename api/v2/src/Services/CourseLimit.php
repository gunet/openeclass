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

namespace OpenEclass\Api\Services;

/**
 * @file CourseLimit.php
 * @brief The courses a non-human API v2 caller may reach.
 *
 * Two kinds of token belong to a system rather than a person, and both can be
 * limited to a set of courses:
 *
 *   - the chatbot's `type: service` tokens, whose `courses` / `all_courses`
 *     claims are baked into the token (modules/admin/aimoduleconf.php reissues
 *     it when the chatbot's courses change);
 *   - service accounts (ServiceAccounts), whose courses are stored in
 *     api_service_account_course and read on every request, so a change takes
 *     effect without a new token.
 *
 * AuthMiddleware puts the same two keys on either caller array -- `courses`
 * (list of course ids) and `all_courses` (bool) -- and every course check reads
 * them through this class, so the two kinds of token cannot drift apart.
 *
 * The limit narrows what a caller may otherwise do; it never grants anything.
 * Which endpoints a caller may use at all stays decided elsewhere: by scopes for
 * a service account (RequireScopes), by the controllers' role checks for the
 * chatbot.
 *
 * People are reached through their courses: a limited caller sees a user only
 * when the user is enrolled in one of its courses.
 */
final class CourseLimit
{
    /**
     * Whether the caller is a token that carries a course limit at all (it may
     * still be "all courses"). People's tokens never do.
     */
    public static function appliesTo($user): bool
    {
        return is_array($user)
            && in_array($user['role'] ?? null, ['service', ServiceAccounts::ROLE], true);
    }

    /**
     * Whether the caller is held to a list of courses -- false for people and
     * for all-courses tokens.
     */
    public static function isLimited($user): bool
    {
        return self::appliesTo($user) && empty($user['all_courses']);
    }

    /**
     * @return list<int> the caller's courses; meaningful only when isLimited()
     */
    public static function courseIds(array $user): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) ($user['courses'] ?? [])))));
    }

    /**
     * Whether the limit lets the caller reach a course. True for callers the
     * limit does not apply to: their own access rules still have to be checked.
     */
    public static function allowsCourse($user, int $courseId): bool
    {
        return !self::isLimited($user) || in_array($courseId, self::courseIds($user), true);
    }

    /**
     * Whether the limit lets the caller reach a user: one enrolled in any of its
     * courses. True for callers the limit does not apply to.
     */
    public static function allowsUser($user, int $userId): bool
    {
        $condition = self::userCondition($user, '?d');
        if ($condition === null) {
            return true;
        }

        [$sql, $params] = $condition;

        return (bool) \Database::get()->querySingle("SELECT 1 AS ok FROM DUAL WHERE $sql", $userId, ...$params);
    }

    /**
     * SQL condition (and its parameters) keeping only the caller's courses.
     * Null when the caller is not limited.
     *
     * @param string $column the course id column, e.g. 'c.id'
     * @return array{0:string,1:list<int>}|null
     */
    public static function courseCondition($user, string $column): ?array
    {
        if (!self::isLimited($user)) {
            return null;
        }

        $ids = self::courseIds($user);
        if (!$ids) {
            return ['1 = 0', []];
        }

        return ["$column IN (" . implode(', ', array_fill(0, count($ids), '?d')) . ')', $ids];
    }

    /**
     * SQL condition (and its parameters) keeping only users enrolled in one of
     * the caller's courses. Null when the caller is not limited.
     *
     * @param string $column the user id column, e.g. 'user.id'
     * @return array{0:string,1:list<int>}|null
     */
    public static function userCondition($user, string $column): ?array
    {
        $courses = self::courseCondition($user, 'cl_cu.course_id');
        if ($courses === null) {
            return null;
        }

        [$sql, $params] = $courses;

        return ["EXISTS (SELECT 1 FROM course_user cl_cu WHERE cl_cu.user_id = $column AND $sql)", $params];
    }
}
