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

require_once 'vendor/autoload.php';
require_once 'oauthdrive.php';

final class GoogleDrive extends OAuthDrive {

    private ?Google_Client $client = null;

    private function init(): void {
        if ($this->client == null) {
            $client = new Google_Client();
            $client->setClientId($this->getClientID());
            $client->setClientSecret($this->getSecret());
            $client->setRedirectUri($this->getRedirect());
            $client->addScope(Google_Service_Drive::DRIVE);
            $this->client = $client;
        }
    }

    private function mayRefreshToken(array $token): void {
        $this->client->setAccessToken($token);
        if ($this->client->isAccessTokenExpired()) {
            if ($this->client->getRefreshToken()) {
                $token = $this->client->fetchAccessTokenWithRefreshToken($this->client->getRefreshToken());
                $this->client->setAccessToken($token);
            }
        }
        $this->setAuthorizeToken($token);
    }

    public function getDisplayName(): string {
        return "GoogleDrive";
    }

    public function getAuthURL(): string {
        $this->init();
        return $this->client->createAuthUrl();
    }

    public function authorize($callbackToken): bool {
        $this->init();
        $token = $this->client->fetchAccessTokenWithAuthCode($callbackToken);
        $this->mayRefreshToken($token);
        return $this->isAuthorized();
    }

    public function isAuthorized(): bool {
        $authToken = $this->getAuthorizeToken();
        if (!$authToken)
            return false;
        $this->init();
        $this->mayRefreshToken($authToken);
        return !$this->client->isAccessTokenExpired();
    }

    /**
     * @throws \Google\Service\Exception
     */
    public function getFiles($dir): array {
        $files = array();
        if ($this->isAuthorized()) {
            $service = new Google_Service_Drive($this->client);
            $folderId = strcmp($dir, "") == 0 ? "root" : $dir;
            $pageToken = null;
            do {
                $params = [
                    'q' => "'" . $folderId . "' in parents and trashed = false",
                    'fields' => 'nextPageToken, files(id, name, mimeType, size)',
                    'pageSize' => 1000,
                ];
                if ($pageToken) {
                    $params['pageToken'] = $pageToken;
                }
                $files_list = $service->files->listFiles($params);
                foreach ($files_list->getFiles() as $file) {
                    /** @var Google\Service\Drive\DriveFile $file */
                    $files[] = new CloudFile($file->getName(), $file->getId(), ($file->getMimeType() === 'application/vnd.google-apps.folder'), $file->getSize(), $this->getName());
                }
                $pageToken = $files_list->getNextPageToken();
            } while ($pageToken);
        }
        return $files;
    }

    /**
     *
     * @param CloudFile $cloudfile
     * @param string $path
     * @return int
     */
    public function store($cloudfile, $path): int {
        if (!$this->isAuthorized())
            return CloudDriveResponse::AUTHORIZATION_ERROR;
        $service = new Google_Service_Drive($this->client);
        try {
            $response = $service->files->get($cloudfile->id(), ['alt' => 'media']);
            $body = $response->getBody();
            file_put_contents($path, $body);
            return CloudDriveResponse::OK;
        } catch (\Google\Service\Exception $e) {
            return CloudDriveResponse::FILE_NOT_SAVED;
        }
    }

}
