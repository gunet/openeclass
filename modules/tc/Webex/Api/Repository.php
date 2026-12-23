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
use DateTime;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;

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

    // Limits set by Webex
    const MIN_DURATION = 10; // minutes
    const MAX_DURATION = 24 * 60 - 1; // minutes
    const MAX_TITLE_LENGTH = 128;
    const MAX_AGENDA_LENGTH = 1300;
    const MAX_NAME_LENGTH = 128;

    const LINK_VALIDITY = 30; // minutes

    /**
     * @var Client
     */
    private $client;

    /**
     * @param Client $client HTTP client for the requests to Webex
     */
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
        return Database::get()->withLock('webex_tokens', self::LOCK_TIMEOUT, function () use ($min_validity) {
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
        });
    }

    /**
     * Request new tokens from Webex, without storing them
     *
     * @param string $client_id client id of the Service App
     * @param string $client_secret client secret of the Service App
     * @param string $refresh_token refresh token, as given when the Service App was authorized or last renewed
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
            // without a code, as it doesn't concern the resource being requested
            throw new Exception($this->apiException($e)->getMessage());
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
     * Create a meeting
     *
     * @param string $host_email e-mail of a Webex user with host privileges
     * @param array $session title, description, start_date, end_date, record (as in table tc_session)
     * @return object the meeting: id, password, webLink etc.
     * @throws Exception with code 404 if there is no Webex host with this e-mail
     */
    public function createMeeting(string $host_email, array $session) : object
    {
        $fields = $this->meetingFields($host_email, $session) + [
            'enabledJoinBeforeHost' => false,
            // participants enter without waiting in the lobby, once the meeting has started
            'unlockedMeetingJoinSecurity' => 'allowJoin',
        ];
        if (get_config('ext_webex_siteUrl')) {
            $fields['siteUrl'] = get_config('ext_webex_siteUrl');
        }
        $meeting = $this->request('POST', '/meetings', ['json' => $fields]);
        if (empty($meeting->id)) {
            throw new Exception('No meeting id in Webex response');
        }
        return $meeting;
    }

    /**
     * Update a meeting. Not possible while it is in progress.
     *
     * @param string $meeting_id id of the meeting, as returned by createMeeting()
     * @param string $host_email e-mail of the host of the meeting
     * @param array $session as in createMeeting()
     * @throws Exception
     */
    public function updateMeeting(string $meeting_id, string $host_email, array $session) : void
    {
        $this->request('PATCH', "/meetings/$meeting_id", ['json' => $this->meetingFields($host_email, $session)]);
    }

    /**
     * Delete a meeting. Not possible while it is in progress.
     * A meeting that no longer exists in Webex is not an error.
     *
     * @param string $meeting_id id of the meeting, as returned by createMeeting()
     * @param string $host_email e-mail of the host of the meeting
     * @throws Exception
     */
    public function deleteMeeting(string $meeting_id, string $host_email) : void
    {
        try {
            $this->request('DELETE', "/meetings/$meeting_id",
                ['query' => ['hostEmail' => $host_email, 'sendEmail' => 'false']]);
        } catch (Exception $e) {
            if ($e->getCode() != 404) {
                throw $e;
            }
        }
    }

    /**
     * Check if a meeting is in progress. Webex keeps reporting it as such
     * for a few minutes after everyone has left.
     *
     * @param string $meeting_id id of the meeting, as returned by createMeeting()
     * @param string $host_email e-mail of the host of the meeting
     * @throws Exception
     */
    public function isMeetingInProgress(string $meeting_id, string $host_email) : bool
    {
        $meeting = $this->request('GET', "/meetings/$meeting_id", ['query' => ['hostEmail' => $host_email]]);
        return ($meeting->state ?? '') == 'inProgress';
    }

    /**
     * Get a personal link for joining a meeting
     *
     * @param string $meeting_id id of the meeting, as returned by createMeeting()
     * @param string $host_email e-mail of the host of the meeting
     * @param string $password password of the meeting, as returned by createMeeting()
     * @param string $email e-mail of the user joining, not necessarily known to Webex
     * @param string $name name displayed to the other participants
     * @param bool $as_host get a link that starts the meeting, or takes the host role from the current
     *      host if it is in progress. Webex gives such links for any e-mail, so the caller must check
     *      that the user is allowed to have it.
     * @throws Exception
     */
    public function getJoinLink(string $meeting_id, string $host_email, string $password,
                                string $email, string $name, bool $as_host) : string
    {
        $links = $this->request('POST', '/meetings/join', ['json' => [
            'meetingId' => $meeting_id,
            'hostEmail' => $host_email,
            'password' => $password,
            'email' => $email,
            'displayName' => mb_substr($name, 0, self::MAX_NAME_LENGTH),
            'joinDirectly' => false,
            'expirationMinutes' => self::LINK_VALIDITY,
        ]]);
        $link = $as_host ? ($links->startLink ?? '') : ($links->joinLink ?? '');
        if (!$link) {
            throw new Exception('No link in Webex response');
        }
        return $link;
    }

    /**
     * Get a meeting
     *
     * @param string $meeting_id id of the meeting, as returned by createMeeting()
     * @param string $host_email e-mail of the host of the meeting
     * @return object id, meetingNumber, state etc.
     * @throws Exception
     */
    public function getMeeting(string $meeting_id, string $host_email) : object
    {
        return $this->request('GET', "/meetings/$meeting_id", ['query' => ['hostEmail' => $host_email]]);
    }

    /**
     * Get the instances of a meeting: each time it was started is a separate instance
     *
     * @param string $meeting_id id of the meeting series, as returned by createMeeting()
     * @param string $host_email e-mail of the host of the meeting
     * @return array of objects: id, state, start, end etc.
     * @throws Exception
     */
    public function getMeetingInstances(string $meeting_id, string $host_email) : array
    {
        return $this->getAllItems('/meetings',
            ['meetingSeriesId' => $meeting_id, 'meetingType' => 'meeting', 'hostEmail' => $host_email]);
    }

    /**
     * Get the participants of a meeting instance. A participant who reconnected is listed more than once.
     * Webex may take a few minutes after the end of an instance to report them.
     *
     * @param string $instance_id as returned by getMeetingInstances()
     * @param string $host_email e-mail of the host of the meeting
     * @return array of objects: email, displayName, state, joinedTime, leftTime etc.
     * @throws Exception
     */
    public function getMeetingParticipants(string $instance_id, string $host_email) : array
    {
        return $this->getAllItems('/meetingParticipants', ['meetingId' => $instance_id, 'hostEmail' => $host_email]);
    }

    /**
     * Create a webhook that notifies the platform when a meeting ends
     *
     * @param string $meeting_number number of the meeting, the same for all its instances
     * @param string $host_email e-mail of the host of the meeting
     * @param string $target_url where Webex sends the notifications
     * @param string $secret key with which Webex signs the notifications
     * @return string id of the webhook
     * @throws Exception
     */
    public function createMeetingEndedWebhook(string $meeting_number, string $host_email,
                                              string $target_url, string $secret) : string
    {
        $webhook = $this->request('POST', '/webhooks', ['json' => [
            'name' => "Open eClass meeting $meeting_number",
            'targetUrl' => $target_url,
            'resource' => 'meetings',
            'event' => 'ended',
            'filter' => "meetingNumber=$meeting_number&hostEmail=$host_email", // not URL-encoded, as Webex expects
            'secret' => $secret,
            'ownedBy' => 'org', // otherwise only meetings of the Service App itself are notified
        ]]);
        if (empty($webhook->id)) {
            throw new Exception('No webhook id in Webex response');
        }
        return $webhook->id;
    }

    /**
     * Delete a webhook. A webhook that no longer exists is not an error.
     *
     * @param string $webhook_id as returned by createMeetingEndedWebhook()
     * @throws Exception
     */
    public function deleteWebhook(string $webhook_id) : void
    {
        try {
            $this->request('DELETE', "/webhooks/$webhook_id", []);
        } catch (Exception $e) {
            if ($e->getCode() != 404) {
                throw $e;
            }
        }
    }

    /**
     * Check the signature of a webhook notification
     *
     * @param string $body the notification, as received
     * @param string $signature the X-Spark-Signature header
     * @param string $secret as given to createMeetingEndedWebhook()
     */
    public static function isValidWebhookSignature(string $body, string $signature, string $secret) : bool
    {
        return $signature !== '' && hash_equals(hash_hmac('sha1', $body, $secret), $signature);
    }

    /**
     * Convert tc_session fields to the corresponding Webex meeting fields
     *
     * @param string $host_email e-mail of the host of the meeting
     * @param array $session as in createMeeting()
     */
    private function meetingFields(string $host_email, array $session) : array
    {
        // Webex does not accept times in the past. This doesn't affect when users
        // can join, as this is checked by the platform and not by Webex.
        $start = max(new DateTime($session['start_date']), new DateTime('+2 minutes'));
        $end = max(new DateTime($session['end_date']),
            (clone $start)->modify('+' . self::MIN_DURATION . ' minutes'));
        return [
            'hostEmail' => $host_email,
            'title' => mb_substr($session['title'], 0, self::MAX_TITLE_LENGTH),
            'agenda' => mb_substr(trim(html2text($session['description'] ?? '')), 0, self::MAX_AGENDA_LENGTH),
            'start' => $start->format('Y-m-d\TH:i:00'),
            'end' => $end->format('Y-m-d\TH:i:00'),
            'timezone' => date_default_timezone_get(),
            'enabledAutoRecordMeeting' => $session['record'] === 'true',
            'sendEmail' => false, // users are notified by the platform
        ];
    }

    /**
     * @param string $method HTTP method
     * @param string $path path of the resource, relative to API_URL
     * @param array $options Guzzle request options
     * @throws Exception with the HTTP status as its code
     */
    private function request(string $method, string $path, array $options) : ?object
    {
        return json_decode($this->rawRequest($method, self::API_URL . $path, $options)->getBody()->getContents());
    }

    /**
     * Get all items of a list, following the links to its further pages
     *
     * @param string $path path of the list, relative to API_URL
     * @param array $query query parameters
     * @throws Exception with the HTTP status as its code
     */
    private function getAllItems(string $path, array $query) : array
    {
        $items = [];
        $url = self::API_URL . $path . '?' . http_build_query($query + ['max' => 100]);
        for ($pages = 0; $url && $pages < 100; $pages++) {
            $response = $this->rawRequest('GET', $url, []);
            $items = array_merge($items, json_decode($response->getBody()->getContents())->items ?? []);
            // further pages are linked in the header: <url>; rel="next"
            $url = preg_match('/<([^>]+)>;\s*rel="next"/', $response->getHeaderLine('Link'), $m) ? $m[1] : '';
        }
        return $items;
    }

    /**
     * @param string $method HTTP method
     * @param string $url full URL of the resource
     * @param array $options Guzzle request options
     * @throws Exception with the HTTP status as its code
     */
    private function rawRequest(string $method, string $url, array $options) : ResponseInterface
    {
        $options['headers'] = ['Authorization' => 'Bearer ' . $this->getAccessToken()];
        $options['timeout'] = self::REQUEST_TIMEOUT;
        try {
            return $this->client->request($method, $url, $options);
        } catch (GuzzleException $e) {
            throw $this->apiException($e);
        }
    }

    /**
     * Get an exception with a short description of a failed request, including the
     * tracking id needed by Webex support, and the HTTP status (0 if none) as its code
     *
     * @param GuzzleException $e as thrown by the HTTP client
     */
    private function apiException(GuzzleException $e) : Exception
    {
        if (!($e instanceof RequestException) || !$e->hasResponse()) {
            return new Exception($e->getMessage());
        }
        $response = $e->getResponse();
        $data = json_decode((string) $response->getBody());
        $message = $data->errors[0]->description ?? $data->message ?? $data->error_description ?? $response->getReasonPhrase();
        return new Exception("$message (HTTP " . $response->getStatusCode() .
            (isset($data->trackingId) ? ", $data->trackingId" : '') . ')', $response->getStatusCode());
    }
}
