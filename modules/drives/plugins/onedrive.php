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

require_once 'oauthdrive.php';
require_once 'vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;


final class OneDrive extends OAuthDrive {

    private string $client_id;
    private string $redirect_url;
    private string $client_secret;

    public function __construct() {
        if ($this->isPresent()) {
            $this->client_id = $this->getClientID();
            $this->redirect_url = $this->getRedirect();
            $this->client_secret = $this->getSecret();
        }
    }

    public function isValid(): bool {
        return true;
    }

    public function getDisplayName(): string {
        return "OneDrive";
    }

    public function isAuthorized(): bool {
        $token = $this->getAuthorizeToken();
        if (!$token)
            return false;
        try {
            $client = new Client();
            $response = $client->get('https://graph.microsoft.com/v1.0/me', [
                'headers' => [
                    'Authorization' => "Bearer $token"
                ]
            ]);
            $me = json_decode($response->getBody(), true);
            return !in_array("error", $me);
        } catch (ClientException $ex) {
            return false;
        }
    }

    public function getAuthURL(): string {
        return "https://login.microsoftonline.com/common/oauth2/v2.0/authorize?" . http_build_query([
            'client_id' => $this->client_id,
            'response_type' => 'code',
            'redirect_uri' => $this->redirect_url,
            'response_mode' => 'query',
            'scope' => 'offline_access Files.ReadWrite User.Read'
        ]);
    }

    public function authorize($code): bool {
        try {
            $client = new Client();
            $tokenUrl = "https://login.microsoftonline.com/common/oauth2/v2.0/token";
            $response = $client->post($tokenUrl, [
                'form_params' => [
                    'client_id' => $this->client_id,
                    'client_secret' => $this->client_secret,
                    'code' => $_GET['code'],
                    'redirect_uri' => $this->redirect_url,
                    'grant_type' => 'authorization_code'
                ]
            ]);
            $data = json_decode($response->getBody(), true);
            $accessToken = $data['access_token'];
            $this->setAuthorizeToken($accessToken);
            return true;
        } catch (ClientException $ex) {
            return false;
        }
    }

    public function getFiles($dir): array {
        $access = $this->getAuthorizeToken();
        $files = array();
        $path = strlen($dir) == 0 ? "root" : "items/" . $dir;
        $client = new Client();
        $url = "https://graph.microsoft.com/v1.0/me/drive/$path/children";
        while ($url) {
            $response = $client->get($url, [
                'headers' => [
                    'Authorization' => "Bearer $access"
                ]
            ]);
            $body = json_decode($response->getBody(), true);
            foreach ($body['value'] as $item) {
                $files[] = new CloudFile($item['name'], $item['id'], isset($item['folder']), $item['size'], $this->getName());
            }
            $url = $body['@odata.nextLink'] ?? null;
        }
        return $files;
    }

    public function store($cloudfile, $path): int {
        if (!$this->isAuthorized())
            return CloudDriveResponse::AUTHORIZATION_ERROR;
        try {
            $accessToken = $this->getAuthorizeToken();
            $client = new Client();
            $response = $client->get("https://graph.microsoft.com/v1.0/me/drive/items/" . $cloudfile->id() . "/content", [
                'headers' => [
                    'Authorization' => "Bearer $accessToken"
                ],
                'stream' => true // Important for large files
            ]);
            $body = $response->getBody();
            file_put_contents($path, $body);
            return CloudDriveResponse::OK;
        } catch (ClientException $ex) {
            return CloudDriveResponse::FILE_NOT_SAVED;
        }
    }

}
