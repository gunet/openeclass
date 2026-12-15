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

namespace modules\tc\Zoom\Api;

require_once 'include/init.php';

use Database;
use DateTime;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use modules\tc\Zoom\User\ZoomUser;
use Session;

class Repository
{
    const ZOOM_API_BASE_URL =   'https://api.zoom.us';
    const DATETIME_FORMAT   =   'Y-m-d\TH:i:s'; // local time, sent along with a `timezone` field
    const MAX_AGENDA_LENGTH =   2000;
    const REQUEST_TIMEOUT   =   10;
    const RECORDING_NONE    =   'none';
    const RECORDING_CLOUD   =   'cloud';
    const RECORDING_LOCAL   =   'local';
    const ACCESS_TOKEN_DURATION = 3500;

    /**
     * @var Client
     */
    private $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    public function createMeeting(ZoomUser $zoomUser, string $agenda, string $topic, string $date, string $auto_recording)
    {
        global $langZoomCreateMeetingError;

        $accessToken = $this->getAccessToken();

        $body = [
            'default_password' => true,
            'pre_schedule' => false,
        ] + $this->meetingFields([
            'title' => $topic,
            'description' => $agenda,
            'start_date' => $date,
            'record' => $auto_recording,
        ]);

        try {
            $res = $this->client->post(
                self::ZOOM_API_BASE_URL . '/v2/users/' . $zoomUser->id . '/meetings',
                [
                    'headers' => ['Authorization' => 'Bearer ' . $accessToken],
                    'json' => $body
                ]
            );
        } catch (GuzzleException $e) {
            error_log('Zoom API: create meeting failed: ' . $e->getMessage());
            Session::flash('message', $langZoomCreateMeetingError);
            Session::flash('alert-class', 'alert-warning');
            redirect_to_home_page($_SERVER['HTTP_REFERER'], true);
        }

        $responseDataJson = $res->getBody()->getContents();
        return json_decode($responseDataJson);
    }

    /**
     * Update a meeting. Only the changed fields should be given, as Zoom
     * replaces a start time that is in the past with the current time.
     *
     * @param string $meetingId
     * @param array $changes any of title, description, start_date, record (as in table tc_session)
     * @throws Exception
     */
    public function updateMeeting(string $meetingId, array $changes) : void
    {
        $this->client->patch(
            self::ZOOM_API_BASE_URL . '/v2/meetings/' . $meetingId,
            [
                'headers' => ['Authorization' => 'Bearer ' . $this->fetchAccessToken()],
                'json' => $this->meetingFields($changes),
                'timeout' => self::REQUEST_TIMEOUT
            ]
        );
    }

    /**
     * Delete a meeting. A meeting that no longer exists in Zoom is not an error.
     *
     * @throws Exception
     */
    public function deleteMeeting(string $meetingId) : void
    {
        $accessToken = $this->fetchAccessToken();
        try {
            $this->client->delete(
                self::ZOOM_API_BASE_URL . '/v2/meetings/' . $meetingId,
                [
                    'headers' => ['Authorization' => 'Bearer ' . $accessToken],
                    'timeout' => self::REQUEST_TIMEOUT
                ]
            );
        } catch (ClientException $e) {
            if ($e->getResponse()->getStatusCode() != 404) {
                throw $e;
            }
        }
    }

    /**
     * Convert tc_session fields to the corresponding Zoom meeting fields
     */
    private function meetingFields(array $session) : array
    {
        $fields = [];
        if (isset($session['title'])) {
            $fields['topic'] = $session['title'];
        }
        if (isset($session['description'])) {
            $fields['agenda'] = mb_substr(trim(html2text($session['description'])), 0, self::MAX_AGENDA_LENGTH);
        }
        if (isset($session['start_date'])) {
            $fields['start_time'] = (new DateTime($session['start_date']))->format(self::DATETIME_FORMAT);
            $fields['timezone'] = date_default_timezone_get();
        }
        if (isset($session['record'])) {
            $fields['settings'] = [
                'auto_recording' => $session['record'] === 'true' ? self::RECORDING_CLOUD : self::RECORDING_NONE
            ];
        }
        return $fields;
    }

    /**
     * Get an access token, or redirect back with an error message
     */
    public function getAccessToken() : string
    {
        global $langZoomAccessTokenError;

        try {
            return $this->fetchAccessToken();
        } catch (Exception $e) {
            error_log('Zoom API: access token failed: ' . $e->getMessage());
            Session::flash('message', $langZoomAccessTokenError);
            Session::flash('alert-class', 'alert-warning');
            redirect_to_home_page($_SERVER['HTTP_REFERER'], true);
        }
    }

    /**
     * Get the stored access token, renewing it if needed
     *
     * @throws Exception
     */
    private function fetchAccessToken() : string
    {
        $accessTokenCreated = $this->getAccessTokenCreation();

        if (
            empty($accessTokenCreated)
            || $accessTokenCreated === 'null'
            || (strtotime('now') - $accessTokenCreated >= self::ACCESS_TOKEN_DURATION)
        ) {
            $generateAccessToken = $this->generateAccessToken();
            $this->saveAccessTokenInDatabase($generateAccessToken);
        }
        $dbToken = Database::get()->querySingle("SELECT `value` FROM `config` WHERE `key` = 'zoomApiAccessToken'");
        if (empty($dbToken->value)) {
            throw new Exception('no stored access token');
        }
        return $dbToken->value;
    }

    public function isEnabled() : bool
    {
        return (
            !empty($this->getClientId())
            && !empty($this->getClientSecret())
            && !empty($this->getAccountId())
            && $this->getZoomWebAppType() == 'api'
        );
    }

    /**
     * @throws Exception
     */
    private function generateAccessToken() : string
    {
        $clientId = $this->getClientId();
        $clientSecret = $this->getClientSecret();
        $accountId = $this->getAccountId();

        $headers = [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Authorization' => 'Basic ' . base64_encode($clientId.':'.$clientSecret),
        ];

        $res = $this->client->request(
            'POST',
            self::ZOOM_API_BASE_URL . '/oauth/token?grant_type=account_credentials&account_id=' . $accountId,
            [
                'headers' => $headers,
                'timeout' => self::REQUEST_TIMEOUT
            ]
        );

        $responseDataJson = $res->getBody()->getContents();
        $responseData = json_decode($responseDataJson);
        if (empty($responseData->access_token)) {
            throw new Exception('no access_token in response');
        }
        return $responseData->access_token;
    }

    private function saveAccessTokenInDatabase(string $accessToken) : void
    {
        global $langZoomAccessTokenError;

        $query = "REPLACE INTO `config` (`key`, `value`) 
                VALUES ('zoomApiAccessToken', '".$accessToken."'), 
                ('zoomApiAccessTokenCreated', '".strtotime('now')."')";

        try {
            Database::get()->querySingle($query);
        } catch (Exception $e) {
            Session::flash('message', $langZoomAccessTokenError);
            Session::flash('alert-class', 'alert-warning');
            redirect_to_home_page($_SERVER['HTTP_REFERER'], true);
        }
    }

    private function getAccountId()
    {
        return get_config('ext_zoom_accountId');
    }

    private function getClientId()
    {
        return get_config('ext_zoom_clientId');
    }

    private function getClientSecret()
    {
        return get_config('ext_zoom_clientSecret');
    }

    private function getZoomWebAppType()
    {
        $q = Database::get()->querySingle("SELECT webapp FROM tc_servers WHERE type = 'zoom'");

        if (
            !$q
            || empty($q->webapp)
        ) {
            return null;
        }
        return $q->webapp;
    }

    private function getAccessTokenCreation()
    {
        $q = Database::get()->querySingle("SELECT `value` AS `key_creation` 
                                                    FROM `config` 
                                                    WHERE `key` = 'zoomApiAccessTokenCreated'");
        return $q->key_creation;
    }
}
