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

use Firebase\JWT\JWT;

/**
 * @file ServiceAccounts.php
 * @brief API v2 service accounts: named, non-human credentials with scopes.
 *
 * An administrator creates a service account under External Tools
 * (modules/admin/apiserviceaccounts.php), ticks the scopes it may use, and is
 * shown its token once. The token is a long-lived HS256 JWT signed with
 * `code_key`, like every other v2 token, carrying:
 *
 *   type   'service_account'
 *   sub    'service_account:<id>' -- the api_service_account row
 *   jti    the row's current token id; issuing a new token replaces it, which
 *          is what revokes the old one
 *   scope  space-separated scopes, the OAuth convention
 *
 * The token alone is not enough: every request also loads the row, which must
 * be enabled, unexpired, still carry the token's jti, and accept the caller's
 * address. Disabling, deleting or expiring an account therefore takes effect on
 * the next request, without waiting for the token to run out.
 *
 * Scopes are declared per endpoint in its OpenAPI attribute,
 * `security: [["bearerAuth" => ["users:create"]]]`, and enforced by
 * RequireScopes. An endpoint that declares none is closed to service accounts.
 *
 * An account reaches either all courses (`all_courses`) or the courses listed
 * in api_service_account_course; CourseLimit applies the list. A limited
 * account sees only the users enrolled in its courses, and cannot use
 * PLATFORM_SCOPES at all. The courses are read from the row on every request,
 * so changing them needs no new token.
 *
 * An account with `managed_by` set belongs to another settings page, which
 * creates it and keeps its scopes and courses in step with its own settings:
 * the AI assistants (modules/admin/aimoduleconf.php) each have one, named
 * 'chatbot_course' and 'chatbot_general'. The service accounts page leaves
 * those two things alone, and does not delete the account.
 */
final class ServiceAccounts
{
    /** JWT `type` claim. */
    public const TOKEN_TYPE = 'service_account';

    /** Role AuthMiddleware gives a service-account caller. */
    public const ROLE = 'service_account';

    /**
     * The External Tools entry (modules/admin/extconfig/apiserviceaccountsapp.php).
     * Its on/off switch is stored by ExtApp as ext_<name>_enabled, and while it is
     * off every service-account token is refused.
     */
    public const APP_NAME = 'apiserviceaccounts';

    /**
     * Every scope, in display order, with the language variable describing it.
     * The admin page, token issuing and validation all read this list.
     */
    public const SCOPES = [
        'users:read' => 'langApiScopeUsersRead',
        'users:create' => 'langApiScopeUsersCreate',
        'users:update' => 'langApiScopeUsersUpdate',
        'courses:read' => 'langApiScopeCoursesRead',
        'courses:create' => 'langApiScopeCoursesCreate',
        'courses:update' => 'langApiScopeCoursesUpdate',
        'courses:delete' => 'langApiScopeCoursesDelete',
        'courses:export' => 'langApiScopeCoursesExport',
        'units:read' => 'langApiScopeUnitsRead',
        'units:create' => 'langApiScopeUnitsCreate',
        'units:update' => 'langApiScopeUnitsUpdate',
        'units:delete' => 'langApiScopeUnitsDelete',
        'groups:read' => 'langApiScopeGroupsRead',
        'groups:create' => 'langApiScopeGroupsCreate',
        'groups:update' => 'langApiScopeGroupsUpdate',
        'assignments:read' => 'langApiScopeAssignmentsRead',
        'submissions:read' => 'langApiScopeSubmissionsRead',
        'submissions:update' => 'langApiScopeSubmissionsUpdate',
        'enrollments:read' => 'langApiScopeEnrollmentsRead',
        'enrollments:write' => 'langApiScopeEnrollmentsWrite',
        'departments:read' => 'langApiScopeDepartmentsRead',
        'departments:create' => 'langApiScopeDepartmentsCreate',
        'departments:update' => 'langApiScopeDepartmentsUpdate',
        'departments:delete' => 'langApiScopeDepartmentsDelete',
        'scorms:read' => 'langApiScopeScormsRead',
        'scormtracking:read' => 'langApiScopeScormtrackingRead',
        'system:read' => 'langApiScopeSystemRead',
        'ai:read' => 'langApiScopeAiRead',
    ];

    /**
     * Scopes that only mean something on a managed account, so the service
     * accounts form does not offer them. ai:read lets an AI assistant fetch the
     * provider assigned to it (GET /ai/providers); any other account gets 404.
     */
    public const MANAGED_SCOPES = [
        'ai:read',
    ];

    /**
     * Scopes whose endpoints still answer 501. They can be granted, and start
     * working when the endpoint does; the admin page marks them meanwhile.
     * Remove a scope from here when its endpoint is implemented.
     */
    public const NOT_YET_AVAILABLE = [
        'courses:create',
        'courses:update',
        'courses:delete',
        'enrollments:write',
    ];

    /**
     * Scopes that act on the platform as a whole, with no course to limit them
     * to. An account limited to some courses cannot hold them: the admin page
     * refuses the combination, and authenticate() drops them should it occur.
     */
    public const PLATFORM_SCOPES = [
        'users:create',
        'courses:create',
        'system:read',
    ];

    /** Scope prefix => language variable for its group heading. */
    public const GROUPS = [
        'users' => 'langApiScopeGroupUsers',
        'courses' => 'langApiScopeGroupCourses',
        'units' => 'langApiScopeGroupUnits',
        'groups' => 'langApiScopeGroupGroups',
        'assignments' => 'langApiScopeGroupAssignments',
        'submissions' => 'langApiScopeGroupSubmissions',
        'enrollments' => 'langApiScopeGroupEnrollments',
        'departments' => 'langApiScopeGroupDepartments',
        'scorms' => 'langApiScopeGroupScorms',
        'scormtracking' => 'langApiScopeGroupScormtracking',
        'system' => 'langApiScopeGroupSystem',
    ];

    /** last_used_at is written at most this often per account, in seconds. */
    private const LAST_USED_RESOLUTION = 60;

    /** Tokens do not lapse on their own; the row's expires_at governs. */
    private const TOKEN_LIFETIME = 50 * 365 * 24 * 3600;

    /**
     * Keep the known scopes, once each, in catalogue order.
     *
     * @param iterable<mixed> $scopes
     * @return list<string>
     */
    public static function normaliseScopes(iterable $scopes): array
    {
        $wanted = [];
        foreach ($scopes as $scope) {
            if (is_string($scope)) {
                $wanted[$scope] = true;
            }
        }

        return array_values(array_filter(
            array_keys(self::SCOPES),
            static fn (string $scope): bool => isset($wanted[$scope])
        ));
    }

    /**
     * @return list<string> the scopes stored on a row
     */
    public static function rowScopes(object $account): array
    {
        return self::normaliseScopes(preg_split('/\s+/', (string) $account->scopes, -1, PREG_SPLIT_NO_EMPTY));
    }

    /**
     * Issue a new token for an account, replacing -- and so revoking -- the one
     * it had. The token is not stored; the caller shows it once.
     */
    public static function issueToken(int $accountId): string
    {
        $account = \Database::get()->querySingle('SELECT * FROM api_service_account WHERE id = ?d', $accountId);
        if (!$account) {
            throw new \RuntimeException("Service account $accountId does not exist");
        }

        $secretKey = base64_decode((string) get_config('code_key'));
        if ($secretKey === '') {
            throw new \RuntimeException('JWT secret key (code_key) not configured');
        }

        $jti = bin2hex(random_bytes(16));
        $issuedAt = time();

        $updated = \Database::get()->query(
            'UPDATE api_service_account SET jti = ?s, token_issued_at = ' . \DBHelper::timeAfter() . ' WHERE id = ?d',
            $jti, $accountId
        );
        if (!$updated) {
            throw new \RuntimeException("Could not store the token id for service account $accountId");
        }

        return JWT::encode([
            'iss' => 'openeclass-api-v2',
            'aud' => 'openeclass-api-v2',
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::TOKEN_LIFETIME,
            'type' => self::TOKEN_TYPE,
            'sub' => self::TOKEN_TYPE . ':' . $accountId,
            'jti' => $jti,
            'scope' => implode(' ', self::rowScopes($account)),
        ], $secretKey, 'HS256');
    }

    /**
     * Resolve a decoded, signature-checked service-account token to the caller
     * array AuthMiddleware puts on the request.
     *
     * @throws \Exception with the reason, when the token must be refused
     */
    public static function authenticate(object $decoded): array
    {
        $sub = is_string($decoded->sub ?? null) ? $decoded->sub : '';
        $prefix = self::TOKEN_TYPE . ':';
        $accountId = strpos($sub, $prefix) === 0 ? (int) substr($sub, strlen($prefix)) : 0;

        if ($accountId <= 0 || !is_string($decoded->jti ?? null) || $decoded->jti === '') {
            throw new \Exception('Malformed service account token');
        }

        if (!self::toolEnabled()) {
            throw new \Exception('Service accounts are disabled on this platform');
        }

        $account = \Database::get()->querySingle(
            'SELECT *, (expires_at IS NOT NULL AND expires_at < NOW()) AS has_expired,
                    (last_used_at IS NULL OR last_used_at < NOW() - INTERVAL ?d SECOND) AS stale_use
               FROM api_service_account WHERE id = ?d',
            self::LAST_USED_RESOLUTION, $accountId
        );

        // One message for all of these, so the reply does not tell a stolen,
        // revoked token apart from a deleted account.
        if (!$account || !$account->enabled || $account->has_expired
                || !hash_equals((string) $account->jti, $decoded->jti)) {
            throw new \Exception('Service account token has been revoked or the account is inactive');
        }

        if (!self::addressAllowed((string) $account->allowed_ips)) {
            throw new \Exception('Service account not allowed from this address');
        }

        if ($account->stale_use) {
            \Database::get()->query(
                'UPDATE api_service_account SET last_used_at = ' . \DBHelper::timeAfter() . ' WHERE id = ?d',
                $accountId
            );
        }

        // The token's scopes, narrowed to what the row still grants. The admin
        // page reissues the token whenever scopes change, so the two normally
        // agree; the intersection keeps a stale token from outliving a removal.
        $claimed = preg_split('/\s+/', is_string($decoded->scope ?? null) ? $decoded->scope : '', -1, PREG_SPLIT_NO_EMPTY);
        $scopes = array_values(array_intersect(self::normaliseScopes($claimed), self::rowScopes($account)));

        $allCourses = (bool) $account->all_courses;
        if (!$allCourses) {
            $scopes = array_values(array_diff($scopes, self::PLATFORM_SCOPES));
        }

        return [
            'id' => null,
            'username' => null,
            'email' => null,
            'status' => null,
            'role' => self::ROLE,
            'service_account_id' => $accountId,
            'service_account_name' => $account->name,
            'scopes' => $scopes,
            // Read through CourseLimit, as the chatbot's claims of the same name are.
            'courses' => $allCourses ? [] : self::rowCourses($accountId),
            'all_courses' => $allCourses,
            'managed_by' => $account->managed_by,
            'authenticated_via' => 'jwt_service_account',
        ];
    }

    /**
     * The account a settings page manages, if it has created one.
     */
    public static function managedBy(string $owner): ?object
    {
        return \Database::get()->querySingle('SELECT * FROM api_service_account WHERE managed_by = ?s', $owner) ?: null;
    }

    /**
     * Create the account a settings page manages, or bring its scopes and
     * courses in step with that page's settings. The token is untouched: issue
     * one with issueToken(), which a change of scopes also calls for.
     *
     * @param list<string> $scopes
     * @param list<int> $courseIds the courses it is limited to, unless $allCourses
     * @return int the account's id
     */
    public static function saveManaged(string $owner, string $name, array $scopes, bool $allCourses, array $courseIds): int
    {
        $scopes = implode(' ', self::normaliseScopes($scopes));
        $account = self::managedBy($owner);

        if ($account) {
            $accountId = (int) $account->id;
            \Database::get()->query(
                'UPDATE api_service_account SET scopes = ?s, all_courses = ?d, updated_at = ' . \DBHelper::timeAfter() . '
                  WHERE id = ?d',
                $scopes, $allCourses ? 1 : 0, $accountId
            );
        } else {
            $accountId = (int) \Database::get()->query(
                "INSERT INTO api_service_account
                    SET name = ?s, description = '', scopes = ?s, allowed_ips = '', all_courses = ?d, managed_by = ?s,
                        created_at = " . \DBHelper::timeAfter() . ', updated_at = ' . \DBHelper::timeAfter(),
                $name, $scopes, $allCourses ? 1 : 0, $owner
            )->lastInsertID;
        }

        self::saveCourses($accountId, $allCourses ? [] : $courseIds);

        return $accountId;
    }

    /**
     * @return list<int> the courses an account is limited to (empty for an
     *                   all-courses account, whose list is not consulted)
     */
    public static function rowCourses(int $accountId): array
    {
        return array_map(
            static fn ($row): int => (int) $row->course_id,
            \Database::get()->queryArray(
                'SELECT course_id FROM api_service_account_course WHERE service_account_id = ?d ORDER BY course_id',
                $accountId
            ) ?: []
        );
    }

    /**
     * Replace the courses an account is limited to, in one transaction so a
     * request in between never sees the list half written. Ids of courses that
     * no longer exist are left out.
     *
     * @param list<int> $courseIds
     */
    public static function saveCourses(int $accountId, array $courseIds): void
    {
        $courseIds = array_values(array_unique(array_filter(array_map('intval', $courseIds))));

        $saved = \Database::get()->transaction(function () use ($accountId, $courseIds) {
            if (!\Database::get()->query('DELETE FROM api_service_account_course WHERE service_account_id = ?d', $accountId)) {
                return \Database::TRANSACTION_ERROR;
            }
            if ($courseIds) {
                $inserted = \Database::get()->query(
                    'INSERT INTO api_service_account_course (service_account_id, course_id)
                     SELECT ?d, id FROM course WHERE id IN (' . implode(', ', array_fill(0, count($courseIds), '?d')) . ')',
                    $accountId, ...$courseIds
                );
                if (!$inserted) {
                    return \Database::TRANSACTION_ERROR;
                }
            }
            return \Database::TRANSACTION_SUCCESS;
        });

        if (!$saved) {
            throw new \RuntimeException("Could not save the courses of service account $accountId");
        }
    }

    /**
     * Whether the caller's address is on the account's allowlist. An empty list
     * allows any address.
     *
     * REMOTE_ADDR only, deliberately: Log::get_client_ip() -- which the v1 API
     * token check uses -- takes X-Forwarded-For and similar headers on trust, so
     * any client could name an allowed address and walk past the list.
     */
    public static function addressAllowed(string $allowedIps): bool
    {
        $entries = preg_split('/[\s,]+/', $allowedIps, -1, PREG_SPLIT_NO_EMPTY);
        if (!$entries) {
            return true;
        }

        $ip = self::normaliseAddress((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        return $ip !== '' && match_ip_to_ip_or_cidr($ip, array_map([self::class, 'normaliseAddress'], $entries));
    }

    /**
     * One spelling per address, so match_ip_to_ip_or_cidr()'s exact comparison
     * works: IPv6 compressed the canonical way ("2001:0db8::1" is "2001:db8::1"),
     * and an IPv4-mapped address ("::ffff:203.0.113.10", what a dual-stack
     * listener reports for an IPv4 client) as plain IPv4. CIDR ranges and
     * anything unparseable pass through unchanged.
     */
    public static function normaliseAddress(string $address): string
    {
        $packed = strpos($address, '/') === false ? @inet_pton($address) : false;
        if ($packed === false) {
            return $address;
        }

        if (strlen($packed) === 16 && strncmp($packed, str_repeat("\0", 10) . "\xff\xff", 12) === 0) {
            return inet_ntop(substr($packed, 12));
        }

        return inet_ntop($packed);
    }

    /**
     * The External Tools switch for the whole feature.
     */
    public static function toolEnabled(): bool
    {
        return (string) get_config('ext_' . self::APP_NAME . '_enabled') === '1';
    }

    /**
     * Whether a caller array belongs to a service account.
     */
    public static function isServiceAccount($user): bool
    {
        return is_array($user) && ($user['role'] ?? null) === self::ROLE;
    }
}
