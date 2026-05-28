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

$path = realpath(dirname(__FILE__));
require_once $path . '/../../include/baseTheme.php';
require_once $path . '/../../config/config.php';
require_once $path . '/../../modules/admin/debug.php';
require_once $path . '/../db/database.php';
require_once $path . '/../admin/extconfig/externals.php';
foreach (CloudDriveManager::$DRIVENAMES as $driveName)
    require_once 'plugins/' . strtolower($driveName) . '.php';

load_js('filetree');

final class CloudDriveManager {

    public static $DRIVENAMES = array("GoogleDrive", "OneDrive", "Dropbox", "OwnCloud", "WebDAV", "FTP");

    const DRIVE = "clouddrive";
    const FILEPENDING = "pendingcloud";
    const CALLBACK = "callbackcloud";

    private static $DRIVES = null;

    /**
     * @return CloudDrive
     */
    public static function getValidDrives() {
        if (CloudDriveManager::$DRIVES == null) {
            $drives = array();
            foreach (CloudDriveManager::$DRIVENAMES as $driveName) {
                $drive = new $driveName();
                if ($drive->isPresent())
                    $drives[$drive->getName()] = $drive;
            }
            CloudDriveManager::$DRIVES = $drives;
        }
        return CloudDriveManager::$DRIVES;
    }

    public static function renderAsButtons() {
        global $langPathUploadFile, $urlAppend, $langPleaseWait, $langCloudDriveAuthBlocked, $langCloudDriveAuthCancelled, $langCloudDriveAuthFailed, $langRetry;
        $setPendingUrl    = $urlAppend . 'modules/drives/setpending.php';
        $popupUrl         = $urlAppend . 'modules/drives/popup.php';
        $fileproviderUrl  = $urlAppend . 'modules/drives/fileprovider.php';
        $callbackParam    = CloudDriveManager::CALLBACK;
        $driveParam       = CloudDriveManager::DRIVE;
        $csrfToken        = $_SESSION['csrf_token'] ?? '';

        $connectingLabel = json_encode($langPleaseWait . '…');
        $blockedLabel    = json_encode($langCloudDriveAuthBlocked);
        $cancelledLabel  = json_encode($langCloudDriveAuthCancelled);
        $errorLabel      = json_encode($langCloudDriveAuthFailed);

        $result = "
<script>
    let cloudauthCurrentDrive = null;
    let cloudauthMessageListener = null;
    let cloudauthCancelPoll = null;

    function cloudauthShowState(state, message) {
        $('.cloudauth-state').hide();
        if (state === 'connecting') {
            $('#cloudauth_connecting_message').text(message || $connectingLabel);
            $('#cloudauth_connecting').show();
        } else if (state === 'error') {
            $('#cloudauth_error_message').text(message || $errorLabel);
            $('#cloudauth_error').show();
        } else if (state === 'tree') {
            $('#fileTreeDemo').show();
        }
    }

    function cloudauthCleanup() {
        if (cloudauthMessageListener) {
            window.removeEventListener('message', cloudauthMessageListener);
            cloudauthMessageListener = null;
        }
        if (cloudauthCancelPoll) {
            clearInterval(cloudauthCancelPoll);
            cloudauthCancelPoll = null;
        }
    }

    function cloudauthMarkAuthorized(driveName) {
        $('a[data-drivename=\"' + driveName + '\"]').each(function () {
            $(this).attr('data-authorized', 'true');
            $(this).find('i.fa').removeClass('fa-plug').addClass('fa-file');
        });
    }

    function callback(file) {
        $.post('$setPendingUrl', { file: file, token: '$csrfToken' })
            .done(function() { window.location.reload(); })
            .fail(function() { console.error('Failed to save cloud file selection'); });
    }

    function loadFileTree(driveQueryString) {
        cloudauthShowState('tree');
        $('#fileTreeDemo').empty();
        $('#fileTreeDemo').fileTree({
            root: '/',
            script: '$fileproviderUrl?' + driveQueryString,
            loadMessage: 'Please wait...'
        }, function (file) {
            $('#tree_container').modal('hide');
            callback(file);
        });
    }

    function startOAuth(driveName) {
        cloudauthCurrentDrive = driveName;
        cloudauthShowState('connecting');
        let url = '$popupUrl?$callbackParam=' + encodeURIComponent(window.location.href) + '&$driveParam=' + encodeURIComponent(driveName);
        let popup = window.open(url, 'Connecting...', 'height=600,width=400,scrollbars=yes');
        if (!popup) {
            cloudauthShowState('error', $blockedLabel);
            return;
        }
        let receivedMessage = false;
        cloudauthMessageListener = function (event) {
            if (event.origin !== window.location.origin) return;
            if (event.source !== popup) return;
            if (!event.data || event.data.drive !== driveName) return;
            receivedMessage = true;
            cloudauthCleanup();
            if (event.data.status === 'ok') {
                cloudauthMarkAuthorized(driveName);
                loadFileTree('$driveParam=' + driveName);
            } else {
                cloudauthShowState('error', event.data.reason || $errorLabel);
            }
        };
        window.addEventListener('message', cloudauthMessageListener);
        cloudauthCancelPoll = setInterval(function () {
            if (popup.closed) {
                clearInterval(cloudauthCancelPoll);
                cloudauthCancelPoll = null;
                setTimeout(function () {
                    if (!receivedMessage) {
                        cloudauthCleanup();
                        cloudauthShowState('error', $cancelledLabel);
                    }
                }, 500);
            }
        }, 500);
    }

    $(document).ready(function () {
        $('#tree_container').on('show.bs.modal', function (event) {
            let source = $(event.relatedTarget);
            let driveQueryString = source.attr('data-drive');
            let driveName = source.attr('data-drivename');
            let authorized = source.attr('data-authorized') === 'true';
            cloudauthCleanup();
            if (authorized) {
                loadFileTree(driveQueryString);
            } else {
                startOAuth(driveName);
            }
        });
        $('#tree_container').on('hidden.bs.modal', function () {
            cloudauthCleanup();
        });
        $('#cloudauth_retry').on('click', function () {
            if (cloudauthCurrentDrive) startOAuth(cloudauthCurrentDrive);
        });
    });
</script>
<div class='modal fade' id='tree_container' tabindex='-1' role='dialog' aria-labelledby='myModalLabel' aria-hidden='true'>
  <div class='modal-dialog'>
    <div class='modal-content'>
      <div class='modal-header'>
        <div class='modal-title' id='myModalLabel'>$langPathUploadFile</div>
        <button type='button' class='close' data-bs-dismiss='modal' aria-label='Close'></button>
      </div>
      <div class='modal-body' style='overflow:auto;'>
        <div id='cloudauth_connecting' class='cloudauth-state' style='display:none;text-align:center;padding:20px;'>
          <i class='fa fa-spinner fa-spin fa-2x'></i>
          <p id='cloudauth_connecting_message' style='margin-top:10px;'></p>
        </div>
        <div id='cloudauth_error' class='cloudauth-state alert alert-danger' style='display:none;'>
          <p id='cloudauth_error_message'></p>
          <p>&nbsp;</p>
          <button type='button' class='btn btn-secondary' id='cloudauth_retry'>$langRetry</button>
        </div>
        <div id='fileTreeDemo' class='browsearea cloudauth-state' style='display:none;'></div>
      </div>
    </div>
  </div>
</div>";
        foreach (CloudDriveManager::getValidDrives() as $drive) {
            $isAuthorized = $drive->isAuthorized();
            $icon       = $isAuthorized ? 'fa-file' : 'fa-plug';
            $authorized = $isAuthorized ? 'true'    : 'false';
            $result .= "<a class='btn btn-default' href='javascript:void(0);' data-bs-toggle=\"modal\" data-bs-target=\"#tree_container\" data-drive=\"" . $drive->getDriveDefaultParameter() . "\" data-drivename=\"" . $drive->getName() . "\" data-authorized=\"$authorized\"><i class='fa $icon space-after-icon'></i>" . $drive->getDisplayName() . "</a> \n";
        }
        return "\n" . $result;
    }

    public static function getSessionDrive() {
        return CloudDriveManager::getDrive($drive_name = isset($_GET[CloudDriveManager::DRIVE]) ? $_GET[CloudDriveManager::DRIVE] : null);
    }

    public static function getDrive($drivename) {
        if ($drivename == null) {
            die("Error while retrieving cloud connectivity");
        }
        $drives = CloudDriveManager::getValidDrives();
        return $drives[$drivename];
    }

    public static function renderSubmitSpinner(): string {
        global $langPleaseWait;
        $waitLabel = json_encode($langPleaseWait . '…');
        return "
<script>
    (function () {
        let formEl = document.currentScript ? document.currentScript.closest('form') : null;
        $(function () {
            if (!formEl) return;
            let armed = false;
            $(formEl).on('submit', function () {
                if (armed) return;
                armed = true;
                let submitButtons = $(this).find('button[type=submit], input[type=submit]');
                submitButtons.each(function () {
                    let submitButton = $(this);
                    if (submitButton.is('button')) {
                        submitButton.html('<i class=\"fa fa-spinner fa-spin space-after-icon\"></i>' + " . $waitLabel . ");
                    } else {
                        submitButton.val(" . $waitLabel . ");
                    }
                });
                setTimeout(function () { submitButtons.prop('disabled', true); }, 0);
            });
        });
    })();
</script>";
    }

    public static function setFileUploadPending($json) {
        $_SESSION[CloudDriveManager::FILEPENDING] = $json;
    }

    public static function getFileUploadPending() {
        if (!isset($_SESSION[CloudDriveManager::FILEPENDING])) {
            return null;
        }
        $value = $_SESSION[CloudDriveManager::FILEPENDING];
        unset($_SESSION[CloudDriveManager::FILEPENDING]);
        return $value;
    }

}

abstract class CloudDrive {

    /**
     * @var ExtApp
     */
    private $extapp;

    public function getName() {
        return strtolower(str_replace(' ', '', $this->getDisplayName()));
    }

    public function getDriveDefaultParameter() {
        return CloudDriveManager::DRIVE . "=" . $this->getName();
    }

    protected function getExtApp() {
        if (!$this->extapp) {
            $this->extapp = ExtAppManager::getApp($this->getName());
        }
        return $this->extapp;
    }

    protected function downloadToFile($url, $filename, $post = null, $credentials = null) {
        try {
            $fout = fopen($filename, "w+b");
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            if ($post)
                curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
            if ($credentials)
                curl_setopt($ch, CURLOPT_USERPWD, $credentials);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 20);
            curl_setopt($ch, CURLOPT_FILE, $fout);
            $result = curl_exec($ch);
            curl_close($ch);
            fclose($fout);
        } catch (Exception $ex) {
            return CloudDriveResponse::FILE_NOT_SAVED;
        }
        if ($result)
            return CloudDriveResponse::OK;
        return CloudDriveResponse::FILE_NOT_FOUND;
    }

    protected function downloadToOutput($url, $post = null) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        if ($post)
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 20);
        $result = curl_exec($ch);
        curl_close($ch);
        return $result;
    }

    public function isPresent() {
        $extApp = $this->getExtApp();
        return $extApp != null && $extApp->isEnabled();
    }

    public function getCallbackName() {
        return "code";
    }

    public function getCallbackToken() {
        $name = $this->getCallbackName();
        return isset($_GET[$name]) ? $_GET[$name] : null;
    }

    protected function getAuthorizeName() {
        return $this->getName() . "_session_authorize";
    }

    protected function setAuthorizeToken($code) {
        $_SESSION[$this->getAuthorizeName()] = $code;
    }

    public function getAuthorizeToken() {
        $name = $this->getAuthorizeName();
        return isset($_SESSION[$name]) ? $_SESSION[$name] : null;
    }

    public abstract function store($cloudfile, $path);

    public abstract function getDisplayName();

    public abstract function isAuthorized();

    public abstract function getAuthURL();

    public abstract function authorize($callbackToken);

    public abstract function getFiles($dir);
}

final class CloudFile {

    private $name;
    private $id;
    private $isFolder;
    private $size;
    private $drivename;

    public function __construct($name, $id, $isFolder, $size, $drivename) {
        $this->name = $name;
        $this->id = $id;
        $this->isFolder = $isFolder;
        $this->size = $size;
        $this->drivename = $drivename;
    }

    public static function fromJSON($json) {
        $values = json_decode($json);
        return new CloudFile($values->name, $values->id, false, $values->size, $values->drivename);
    }

    public function isFolder() {
        return $this->isFolder;
    }

    public function name() {
        return $this->name;
    }

    public function id() {
        return $this->id;
    }

    public function size() {
        return $this->size;
    }

    public function drive() {
        return CloudDriveManager::getDrive($this->drivename);
    }

    public function storeToLocalFile($file) {
        return $this->drive()->store($this, $file);
    }

    public function toJSON() {
        return json_encode(array('name' => $this->name, 'id' => $this->id, 'size' => $this->size, 'drivename' => $this->drivename));
    }

}

class CloudDriveResponse {

    const OK = 0;
    const FILE_NOT_FOUND = 1;
    const FILE_NOT_SAVED = 2;
    const AUTHORIZATION_ERROR = 3;

}
