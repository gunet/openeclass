<?php
/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2026, Greek Universities Network - GUnet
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

namespace modules\tc\Webex\Api;

use Database;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * Webex API client, acting as a Webex Service App.
 *
 * A Service App can't get tokens with its client credentials alone: the Webex admin authorizes
 * it in Control Hub and gets a refresh token. This is used here to get access tokens, and has to
 * be renewed regularly, as it expires too.
 */
class Repository
{
    const API_URL = 'https://webexapis.com/v1';
    const REQUEST_TIMEOUT = 10;
    const TOKENS_KEY = 'webexApiTokens'; // key in table `config`
    const LOCK_TIMEOUT = 2 * self::REQUEST_TIMEOUT;

    /**
     * @var Client
     */
    private $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Check if the platform is set to connect to Webex via the API
     */
    public function isEnabled() : bool
    {
        $server = Database::get()->querySingle("SELECT webapp FROM tc_servers WHERE `type` = 'webex'");
        return $server
            && $server->webapp == 'api'
            && get_config('ext_webex_clientId')
            && get_config('ext_webex_clientSecret')
            && $this->getTokens();
    }

    /**
     * Get a valid access token, renewing the stored one if needed
     *
     * @param int $min_validity renew the token if it expires in less than this number of seconds
     * @throws Exception
     */
    public function getAccessToken(int $min_validity = 300) : string
    {
        $tokens = $this->getTokens();
        if ($tokens && $tokens->access_token_expires > time() + $min_validity) {
            return $tokens->access_token;
        }

        // Renewal may replace the refresh token, so it must not run twice in parallel
        $lock = Database::get()->querySingle("SELECT GET_LOCK(CONCAT(DATABASE(), '.webex_tokens'), ?d) AS acquired", self::LOCK_TIMEOUT);
        if (!$lock || !$lock->acquired) {
            throw new Exception('Timeout while waiting for access token renewal');
        }
        try {
            $tokens = $this->getTokens(); // may have been renewed while waiting for the lock
            if (!$tokens) {
                throw new Exception('No stored refresh token');
            }
            if ($tokens->access_token_expires <= time() + $min_validity) {
                try {
                    $tokens = $this->requestTokens(get_config('ext_webex_clientId'),
                        get_config('ext_webex_clientSecret'), $tokens->refresh_token);
                    $this->storeTokens($tokens);
                } catch (Exception $e) {
                    if ($tokens->access_token_expires <= time()) {
                        throw $e;
                    }
                    error_log('Webex API: early access token renewal failed: ' . $e->getMessage());
                }
            }
            return $tokens->access_token;
        } finally {
            Database::get()->querySingle("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.webex_tokens')) AS released");
        }
    }

    /**
     * Request new tokens from Webex, without storing them
     *
     * @return object access_token, refresh_token and their expiration times
     * @throws Exception
     */
    public function requestTokens(string $client_id, string $client_secret, string $refresh_token) : object
    {
        try {
            $response = $this->client->post(self::API_URL . '/access_token', [
                'form_params' => [
                    'grant_type' => 'refresh_token',
                    'client_id' => $client_id,
                    'client_secret' => $client_secret,
                    'refresh_token' => $refresh_token,
                ],
                'timeout' => self::REQUEST_TIMEOUT,
            ]);
        } catch (GuzzleException $e) {
            throw new Exception($this->describeError($e));
        }
        $data = json_decode($response->getBody()->getContents());
        if (empty($data->access_token) || empty($data->expires_in)) {
            throw new Exception('No access token in Webex response');
        }
        return (object) [
            'access_token' => $data->access_token,
            'access_token_expires' => time() + $data->expires_in,
            'refresh_token' => $data->refresh_token ?? $refresh_token,
            'refresh_token_expires' => isset($data->refresh_token_expires_in) ? time() + $data->refresh_token_expires_in : null,
        ];
    }

    /**
     * Get the stored tokens. They are read directly from the database, as get_config()
     * may return cached values from before the last renewal.
     *
     * @return object|null as returned by requestTokens()
     */
    public function getTokens() : ?object
    {
        $row = Database::get()->querySingle("SELECT `value` FROM config WHERE `key` = ?s", self::TOKENS_KEY);
        return $row && $row->value ? json_decode($row->value) : null;
    }

    /**
     * @param object|null $tokens as returned by requestTokens(), null to delete the stored ones
     */
    public function storeTokens(?object $tokens) : void
    {
        set_config(self::TOKENS_KEY, $tokens ? json_encode($tokens) : '');
    }

    /**
     * Get a short description of a failed request, including the tracking id needed by Webex support
     */
    private function describeError(GuzzleException $e) : string
    {
        if (!($e instanceof RequestException) || !$e->hasResponse()) {
            return $e->getMessage();
        }
        $response = $e->getResponse();
        $data = json_decode((string) $response->getBody());
        $message = $data->message ?? $data->error_description ?? $response->getReasonPhrase();
        return "$message (HTTP " . $response->getStatusCode() .
            (isset($data->trackingId) ? ", $data->trackingId" : '') . ')';
    }
}
