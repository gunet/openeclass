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

use Kunnu\Dropbox\DropboxApp as dbxApp;
use Kunnu\Dropbox\Dropbox as dbx;
use Kunnu\Dropbox\Exceptions\DropboxClientException;

final class DropBox extends OAuthDrive {

    private ?dbx $dbx = null;
    private ?dbxApp $app = null;
    private ?dbx $dbxInfo = null;
    private ?dbxApp $appInfo = null;

    /**
     * @throws DropboxClientException
     */
    private function init($accessToken): void {
        if (!$this->app) {
            $this->app = new dbxApp($this->getClientID(), $this->getSecret(), $accessToken);
            $this->dbx = new dbx($this->app);
        }
    }

    /**
     * @throws DropboxClientException
     */
    private function initInfo(): void {
        if (!$this->appInfo) {
            $this->appInfo = new dbxApp($this->getClientID(), $this->getSecret());
            $this->dbxInfo = new dbx($this->appInfo);
        }
    }

    public function isValid(): bool {
        return true;
    }

    public function getDisplayName(): string {
        return "DropBox";
    }

    public function isAuthorized(): bool {
        $token = $this->getAuthorizeToken();
        if (!$token)
            return false;
        try {
            $this->init($token);
            $account = $this->dbx->getCurrentAccount();
            return true;
        } catch (DropboxClientException $ex) {
            return false;
        }
    }

    /**
     * @throws DropboxClientException
     */
    public function getAuthURL(): string {
        $this->initInfo();
        $authHelper = $this->dbxInfo->getAuthHelper();
        return $authHelper->getAuthUrl($this->getRedirect());
    }

    public function getCallbackToken(): ?array {
        $name = $this->getCallbackName();
        return isset($_GET[$name]) ? array($name => $_GET[$name], 'state' => $_GET['state']) : null;
    }

    public function authorize($callback_auth): bool {
        try {
            $this->initInfo();
            $authHelper = $this->dbxInfo->getAuthHelper();
            $accessToken = $authHelper->getAccessToken($callback_auth['code'], $callback_auth['state'], $this->getRedirect());
            $this->setAuthorizeToken($accessToken->getToken());
            return true;
        } catch (DropboxClientException $ex) {
            return false;
        }
    }

    /**
     * @throws DropboxClientException
     */
    public function getFiles($dir): array {
        $files = array();
        $this->init($this->getAuthorizeToken());
        $listFolderContents = $this->dbx->listFolder(strlen($dir) == 0 ? "/" : $dir);
        while (true) {
            $items = $listFolderContents->getItems();
            foreach ($items->all() as $item) {
                /** @var Kunnu\Dropbox\Models\FolderMetadata $item */
                $files[] = new CloudFile($item->getName(), $item->getPathLower(), ($item->getTag() === 'folder'), 0, $this->getName());
            }
            if (!$listFolderContents->hasMoreItems()) {
                break;
            }
            $listFolderContents = $this->dbx->listFolderContinue($listFolderContents->getCursor());
        }
        return $files;
    }

    public function store($cloudfile, $path): int {
        if (!$this->isAuthorized())
            return CloudDriveResponse::AUTHORIZATION_ERROR;
        try {
            $this->init($this->getAuthorizeToken());
            $file = $this->dbx->download($cloudfile->id(), $path);
            $fileMetadata = $file->getMetadata();
            if (is_null($fileMetadata)) {
                return CloudDriveResponse::FILE_NOT_FOUND;
            }
            return CloudDriveResponse::OK;
        } catch (DropboxClientException $ex) {
            return CloudDriveResponse::FILE_NOT_SAVED;
        }
    }

}
