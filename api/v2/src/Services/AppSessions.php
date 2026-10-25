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
use Firebase\JWT\Key;

/**
 * @file AppSessions.php
 * @brief API v2 app logins: sliding refresh tokens, short-lived codes, public clients.
 *
 * Every user login through the API -- the password grant, or the browser login
 * of the authorization code grant -- opens an *app session*, one row of
 * api_app_session. The session is what keeps a user logged in; the tokens are
 * just its current credentials:
 *
 *   access token   a one-hour JWT carrying the session id in `sid`. AuthMiddleware
 *                  checks the session on every request, so revoking it takes
 *                  effect at once rather than when the JWT runs out.
 *   refresh token  an opaque string, stored hashed in the session row. Each
 *                  refresh retires the token presented and returns its successor.
 *
 * A session lasts as long as it keeps being used: each refresh moves its
 * last_used_at, and it lapses only after `api_session_idle_days` (default 90)
 * without one. There is no absolute lifetime. It also ends when
 *   - the user logs out (POST /oauth/revoke),
 *   - the user's password changes, by any route -- the session keeps a
 *     fingerprint of the password hash it was opened with,
 *   - the account is deleted or expires.
 *
 * A token's successor is derived from it (an HMAC), not drawn at random, so
 * refreshing with the same token always yields the same successor. The session
 * keeps the hashes of its current token and of the one before: a refresh with
 * the current token moves both along, and a refresh with the previous one -- the
 * app retrying after the response was lost on a bad connection, however much
 * later -- returns the current token again. Any older token is refused.
 *
 * Short-lived codes bridge the API and the browser, where only a URL can carry
 * a login across:
 *   authorization  issued by modules/auth/oauth_authorize.php after a browser
 *                  login, exchanged at /oauth/token with the PKCE verifier.
 *   web_session    issued by POST /auth/web-session, redeemed by
 *                  modules/auth/handoff.php to open a web session for an app
 *                  WebView. The web session ends with the app session.
 * A code is a JWT signed like every other v2 token, carrying what it is for and
 * valid for CODE_LIFETIME seconds. Nothing is stored, so within those seconds a
 * code can be used more than once: PKCE keeps an intercepted authorization code
 * useless without the app's verifier, and handoff.php only serves app WebViews.
 *
 * Public clients are built in rather than registered, because the official app
 * has to work with every Open eClass installation unchanged.
 */
final class AppSessions
{
    /**
     * Built-in public clients, by client_id. Changing an entry reaches an
     * installation only when it upgrades, so treat these as fixed.
     *
     * loopback_redirects: also accept http://127.0.0.1 and http://[::1]
     * redirects on any port and path (RFC 8252 section 7.3), for desktop
     * apps, command-line tools and testing. Only the user's own machine can
     * receive them, and PKCE still keeps an intercepted code useless.
     */
    public const CLIENTS = [
        'eclass-mobile' => [
            'name' => 'Open eClass Mobile',
            'redirect_uris' => ['gr.gunet.eclass3:/oauth/callback'],
            'loopback_redirects' => true,
        ],
    ];

    /** Access token lifetime, in seconds. */
    public const ACCESS_TOKEN_LIFETIME = 3600;

    /** Idle days after which a session lapses, unless api_session_idle_days says otherwise. */
    public const DEFAULT_IDLE_DAYS = 90;

    /** How long a code is valid, in seconds. */
    private const CODE_LIFETIME = 60;

    public const CODE_AUTHORIZATION = 'authorization';
    public const CODE_WEB_SESSION = 'web_session';

    public static function idleDays(): int
    {
        $days = (int) get_config('api_session_idle_days');

        return $days > 0 ? $days : self::DEFAULT_IDLE_DAYS;
    }

    public static function isKnownClient(?string $clientId): bool
    {
        return $clientId !== null && isset(self::CLIENTS[$clientId]);
    }

    public static function isRegisteredRedirect(string $clientId, string $redirectUri): bool
    {
        if (!self::isKnownClient($clientId)) {
            return false;
        }
        if (in_array($redirectUri, self::CLIENTS[$clientId]['redirect_uris'], true)) {
            return true;
        }

        return !empty(self::CLIENTS[$clientId]['loopback_redirects'])
            && preg_match('#^http://(127\.0\.0\.1|\[::1\])(:\d{1,5})?(/[^\#\s]*)?$#', $redirectUri) === 1;
    }

    /**
     * Check an authorization request (RFC 6749 section 4.1.1, PKCE required).
     *
     * Returns null when it is acceptable. Otherwise [error, description,
     * redirectable]: an unknown client or unregistered redirect_uri must not be
     * redirected to, every other error goes back to the client's redirect_uri.
     *
     * @return array{0:string, 1:string, 2:bool}|null
     */
    public static function authorizationRequestError(array $query): ?array
    {
        $clientId = is_string($query['client_id'] ?? null) ? $query['client_id'] : '';
        $redirectUri = is_string($query['redirect_uri'] ?? null) ? $query['redirect_uri'] : '';

        if (!self::isKnownClient($clientId)) {
            return ['invalid_client', 'Unknown client_id', false];
        }
        if (!self::isRegisteredRedirect($clientId, $redirectUri)) {
            return ['invalid_request', 'redirect_uri is not registered for this client', false];
        }
        if (($query['response_type'] ?? null) !== 'code') {
            return ['unsupported_response_type', 'Only response_type=code is supported', true];
        }
        if (!is_string($query['code_challenge'] ?? null)
                || !preg_match('/^[A-Za-z0-9\-_]{43}$/', $query['code_challenge'])) {
            return ['invalid_request', 'A PKCE code_challenge is required', true];
        }
        if (($query['code_challenge_method'] ?? null) !== 'S256') {
            return ['invalid_request', 'code_challenge_method must be S256', true];
        }
        if (isset($query['state']) && !is_string($query['state'])) {
            return ['invalid_request', 'Invalid state', true];
        }

        return null;
    }

    /**
     * An app login waiting in this browser for the user to log in, kept in the
     * PHP session by modules/auth/oauth_authorize.php. Steps the login may force
     * first (password change, e-mail verification) return to it when done.
     */
    private const PENDING_KEY = 'oauth_authorize_pending';

    /** How long a pending app login waits, in seconds. */
    private const PENDING_LIFETIME = 900;

    public static function setPendingAuthorization(string $path): void
    {
        $_SESSION[self::PENDING_KEY] = ['path' => $path, 'since' => time()];
    }

    /** The authorize page to return to, or null when no app login is waiting. */
    public static function pendingAuthorization(): ?string
    {
        $pending = $_SESSION[self::PENDING_KEY] ?? null;

        return is_array($pending) && time() - $pending['since'] < self::PENDING_LIFETIME ? $pending['path'] : null;
    }

    public static function clearPendingAuthorization(): void
    {
        unset($_SESSION[self::PENDING_KEY]);
    }

    /**
     * Add OAuth response parameters to a client's redirect URI.
     */
    public static function redirectWith(string $redirectUri, array $params): string
    {
        $params = array_filter($params, static fn ($value) => $value !== null && $value !== '');

        return $redirectUri . (strpos($redirectUri, '?') === false ? '?' : '&') . http_build_query($params);
    }

    /**
     * Normalise a page path for a WebView hand-off: relative to the platform's
     * base URL, so the redirect can never leave the platform. Returns null for
     * anything that is not a plain path.
     */
    public static function webSessionPath(string $path): ?string
    {
        if (strlen($path) > 2000 || preg_match('/[\x00-\x1f\x7f\\\\]/', $path)) {
            return null;
        }
        $path = ltrim($path, '/');
        $parts = parse_url($path);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }

        return $path === '' ? 'main/portfolio.php' : $path;
    }

    /**
     * Open a session for a user who has just authenticated.
     *
     * @return array{session_id:int, refresh_token:string}
     */
    public static function start(object $user, ?string $clientId): array
    {
        $refreshToken = self::randomToken();
        $result = \Database::get()->query(
            'INSERT INTO api_app_session SET user_id = ?d, client_id = ?s, password_fingerprint = ?s,
                current_token_hash = ?s,
                created_at = ' . \DBHelper::timeAfter() . ', last_used_at = ' . \DBHelper::timeAfter() . ',
                ip = ?s, user_agent = ?s',
            $user->id, $clientId, self::passwordFingerprint($user), self::hash($refreshToken),
            self::clientIp(), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)
        );
        if (!$result) {
            throw new \RuntimeException('Could not open an app session');
        }

        self::purgeLapsed();

        return ['session_id' => (int) $result->lastInsertID, 'refresh_token' => $refreshToken];
    }

    /**
     * Exchange a refresh token for a new one.
     *
     * Returns null for every reason the token cannot be used -- unknown, too
     * old, lapsed, revoked, wrong client -- so the caller answers invalid_grant
     * without telling them apart.
     *
     * @return array{user:object, session_id:int, refresh_token:string}|null
     */
    public static function refresh(string $refreshToken, ?string $clientId): ?array
    {
        $hash = self::hash($refreshToken);
        $session = self::sessionOfToken($hash);
        if (!$session) {
            return null;
        }

        $sessionId = (int) $session->id;

        // client_id is optional: refuse only a token that another client was given.
        if ($clientId !== null && $session->client_id !== null && $clientId !== $session->client_id) {
            return null;
        }

        $successor = self::successor($refreshToken);

        if ($session->current_token_hash !== $hash
                && $session->current_token_hash !== self::hash($successor)) {
            return null;
        }

        $user = self::activeUser($sessionId);
        if (!$user) {
            return null;
        }

        // The current token moves both hashes along. The previous one -- a
        // retry -- just gets the current token again, which is its successor.
        // The hash condition keeps two simultaneous refreshes from moving twice.
        $updated = \Database::get()->query(
            'UPDATE api_app_session
                SET previous_token_hash = IF(current_token_hash = ?s, current_token_hash, previous_token_hash),
                    current_token_hash = IF(current_token_hash = ?s, ?s, current_token_hash),
                    last_used_at = ' . \DBHelper::timeAfter() . '
              WHERE id = ?d',
            $hash, $hash, self::hash($successor), $sessionId
        );
        if (!$updated) {
            throw new \RuntimeException('Could not rotate the refresh token');
        }

        return [
            'user' => $user,
            'session_id' => $sessionId,
            'refresh_token' => $successor,
        ];
    }

    /**
     * The user behind a session, or null when the session no longer counts:
     * revoked, idle too long, password changed, or account gone or expired.
     */
    public static function activeUser(int $sessionId): ?object
    {
        $user = \Database::get()->querySingle(
            "SELECT u.*, s.password_fingerprint
               FROM api_app_session s JOIN user u ON u.id = s.user_id
              WHERE s.id = ?d AND s.revoked_at IS NULL
                AND s.last_used_at > NOW() - INTERVAL ?d DAY
                AND u.password != ''",
            $sessionId, self::idleDays()
        );
        if (!$user
                || !hash_equals($user->password_fingerprint, self::passwordFingerprint($user))
                || !self::accountActive($user)) {
            return null;
        }
        unset($user->password_fingerprint);

        return $user;
    }

    public static function revoke(int $sessionId): void
    {
        \Database::get()->query(
            'UPDATE api_app_session SET revoked_at = ' . \DBHelper::timeAfter() . '
              WHERE id = ?d AND revoked_at IS NULL',
            $sessionId
        );
    }

    /** Revoke the session a refresh token belongs to. Unknown tokens are ignored. */
    public static function revokeByRefreshToken(string $refreshToken): void
    {
        $session = self::sessionOfToken(self::hash($refreshToken));
        if ($session) {
            self::revoke((int) $session->id);
        }
    }

    /** The session whose current or previous refresh token has this hash. */
    private static function sessionOfToken(string $hash): ?object
    {
        return \Database::get()->querySingle(
            'SELECT id, client_id, current_token_hash FROM api_app_session
              WHERE current_token_hash = ?s OR previous_token_hash = ?s',
            $hash, $hash
        ) ?: null;
    }

    /**
     * Issue a code: a JWT whose `type` names its kind, so a code of one kind,
     * or any other v2 token, is never accepted as another.
     *
     * @param array{session_id?:int, client_id?:string, redirect?:string, code_challenge?:string} $fields
     */
    public static function issueCode(string $kind, int $userId, array $fields): string
    {
        $issuedAt = time();

        return JWT::encode([
            'iss' => 'openeclass-api-v2',
            'aud' => 'openeclass-api-v2',
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::CODE_LIFETIME,
            'type' => $kind . '_code',
            'user_id' => $userId,
            'session_id' => $fields['session_id'] ?? null,
            'client_id' => $fields['client_id'] ?? null,
            'redirect' => $fields['redirect'] ?? '',
            'code_challenge' => $fields['code_challenge'] ?? null,
        ], self::signingKey(), 'HS256');
    }

    /**
     * Check a code. Returns what it carries (user_id, session_id, client_id,
     * redirect, code_challenge), or null if it is forged, expired or of
     * another kind.
     */
    public static function redeemCode(string $kind, string $code): ?object
    {
        try {
            $claims = JWT::decode($code, new Key(self::signingKey(), 'HS256'));
        } catch (\Throwable $e) {
            return null;
        }

        return ($claims->type ?? null) === $kind . '_code' ? $claims : null;
    }

    private static function signingKey(): string
    {
        $key = base64_decode((string) get_config('code_key'));
        if ($key === '') {
            throw new \RuntimeException('JWT secret key (code_key) not configured');
        }

        return $key;
    }

    /** PKCE S256 (RFC 7636): BASE64URL(SHA256(verifier)) must equal the challenge. */
    public static function pkceMatches(string $verifier, string $challenge): bool
    {
        if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier)) {
            return false;
        }
        $computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return hash_equals($challenge, $computed);
    }

    /** The token a refresh with $token returns: the same every time. */
    private static function successor(string $token): string
    {
        $raw = hash_hmac('sha256', $token, 'refresh-successor|' . get_config('code_key'), true);

        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * Drop sessions nobody can use any more.
     * Run whenever a session opens, which is often enough to keep the table small.
     */
    private static function purgeLapsed(): void
    {
        \Database::get()->query(
            'DELETE FROM api_app_session
              WHERE last_used_at < NOW() - INTERVAL ?d DAY
                 OR revoked_at < NOW() - INTERVAL 1 DAY',
            self::idleDays()
        );
    }

    /**
     * Same rule as login() in modules/auth/auth.inc.php: is_active_account(),
     * without its side effect of extending the expiry date, and administrators
     * always active. Accounts of external methods store the method name (ldap,
     * cas, ...) instead of a hash, which is how they are told apart here.
     */
    public static function accountActive(object $user): bool
    {
        $externalAuth = strlen($user->password) < 32;
        if (get_config($externalAuth ? 'block_duration_alt_account' : 'block_duration_account')) {
            return true;
        }
        if ($user->expires_at !== null && strtotime($user->expires_at) > time()) {
            return true;
        }

        return get_admin_rights($user->id) == ADMIN_USER;
    }

    private static function passwordFingerprint(object $user): string
    {
        return hash_hmac('sha256', (string) $user->password, (string) get_config('code_key'));
    }

    private static function randomToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function clientIp(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }
}
