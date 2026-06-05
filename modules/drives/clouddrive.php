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

load_js('jstree3');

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
        global $langPathUploadFile, $urlAppend, $langPleaseWait, $langCloudDriveAuthBlocked, $langCloudDriveAuthCancelled, $langCloudDriveAuthFailed, $langRetry, $langSearch, $langCloudFile;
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
        $searchPlaceholder = htmlspecialchars(isset($langSearch) ? $langSearch : 'Search', ENT_QUOTES, 'UTF-8');

        $result = "
<style>
    #tree_container .cloudauth-toolbar { display:flex; align-items:center; gap:12px; padding:8px 4px 12px; border-bottom:1px solid #e5e5e5; margin-bottom:8px; }
    #tree_container .cloudauth-breadcrumb { flex:1 1 auto; margin:0; padding:0; background:transparent; font-size:0.95em; }
    #tree_container .cloudauth-breadcrumb .breadcrumb-item { cursor:pointer; }
    #tree_container .cloudauth-breadcrumb .breadcrumb-item.active { cursor:default; color:#6c757d; }
    #tree_container .cloudauth-search { flex:0 0 auto; width:220px; max-width:40%; }
    #tree_container #cloudauth_tree { height:60vh; overflow:auto; padding:4px 0; }
    #tree_container .jstree-proton .jstree-node { display:flex; flex-wrap:wrap; align-items:flex-start; height:auto; }
    #tree_container .jstree-proton .jstree-node > .jstree-ocl { flex:0 0 auto; }
    #tree_container .jstree-proton .jstree-node > .jstree-children { flex:0 0 100%; }
    #tree_container .jstree-proton .jstree-anchor { flex:1 1 0; min-width:0; max-width:none; display:flex; align-items:flex-start; height:auto; white-space:normal; line-height:1.5; padding:3px 6px 3px 2px; word-break:break-word; overflow-wrap:anywhere; }
    #tree_container .jstree-proton .jstree-anchor > .jstree-icon { flex:0 0 auto; }
</style>
<script>
    let cloudauthCurrentDrive = null;
    let cloudauthMessageListener = null;
    let cloudauthCancelPoll = null;
    let cloudauthCurrentDriveName = null;
    let cloudauthSearchTimer = null;

    function cloudauthShowState(state, message) {
        $('.cloudauth-state').hide();
        if (state === 'connecting') {
            $('#cloudauth_connecting_message').text(message || $connectingLabel);
            $('#cloudauth_connecting').show();
        } else if (state === 'error') {
            $('#cloudauth_error_message').text(message || $errorLabel);
            $('#cloudauth_error').show();
        } else if (state === 'tree') {
            $('#cloudauth_picker').show();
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
        if (cloudauthSearchTimer) {
            clearTimeout(cloudauthSearchTimer);
            cloudauthSearchTimer = null;
        }
        let treeEl = $('#cloudauth_tree');
        if (treeEl.length && treeEl.jstree(true)) treeEl.jstree('destroy');
        treeEl.empty();
        $('#cloudauth_search').val('');
        $('#cloudauth_breadcrumb').empty();
    }

    function cloudauthMarkAuthorized(driveName) {
        $('a[data-drivename=\"' + driveName + '\"]').each(function () {
            $(this).attr('data-authorized', 'true');
            $(this).removeClass('is-disconnected').addClass('is-connected');
        });
    }

    function callback(file) {
        if (typeof window.cloudDriveOnSelect === 'function') {
            window.cloudDriveOnSelect(file);
            return;
        }
        $.post('$setPendingUrl', { file: file, token: '$csrfToken' })
            .done(function() { window.location.reload(); })
            .fail(function() { cloudauthShowState('error', $errorLabel); });
    }

    function cloudauthRenderBreadcrumb(pathNodes) {
        let bc = $('#cloudauth_breadcrumb').empty();
        let rootText = $('a[data-drivename=\"' + cloudauthCurrentDriveName + '\"]').first().text().trim() || '/';
        let rootItem = $('<li class=\"breadcrumb-item\"></li>').text(rootText).on('click', function () {
            let tree = $('#cloudauth_tree').jstree(true);
            if (tree) tree.close_all();
            cloudauthRenderBreadcrumb([]);
        });
        bc.append(rootItem);
        pathNodes.forEach(function (n, idx) {
            let item = $('<li class=\"breadcrumb-item\"></li>').text(n.text);
            if (idx === pathNodes.length - 1) {
                item.addClass('active').attr('aria-current', 'page');
            } else {
                item.on('click', function () {
                    let tree = $('#cloudauth_tree').jstree(true);
                    if (!tree) return;
                    tree.close_all();
                    let chain = pathNodes.slice(0, idx + 1);
                    (function openNext(i) {
                        if (i >= chain.length) return;
                        tree.open_node(chain[i].id, function () { openNext(i + 1); });
                    })(0);
                });
            }
            bc.append(item);
        });
    }

    function cloudauthDeepestOpenNode(tree) {
        let opened = tree.get_json('#', { flat: true }).filter(function (n) { return n.state && n.state.opened; });
        if (!opened.length) return null;
        let deepest = null, deepestLen = -1;
        opened.forEach(function (n) {
            let path = tree.get_path(n.id, false, true);
            if (path.length > deepestLen) { deepestLen = path.length; deepest = n.id; }
        });
        return deepest;
    }

    function cloudauthUpdateBreadcrumb() {
        let tree = $('#cloudauth_tree').jstree(true);
        if (!tree) return;
        let selected = tree.get_selected();
        let target = (selected && selected.length) ? selected[0] : cloudauthDeepestOpenNode(tree);
        if (!target) { cloudauthRenderBreadcrumb([]); return; }
        let ids = tree.get_path(target, false, true);
        let nodes = ids.map(function (id) { return { id: id, text: tree.get_text(id) }; });
        cloudauthRenderBreadcrumb(nodes);
    }

    function loadFileTree(driveQueryString) {
        cloudauthShowState('tree');
        cloudauthRenderBreadcrumb([]);
        let tree = $('#cloudauth_tree');
        if (tree.jstree(true)) tree.jstree('destroy');
        tree.empty();
        tree.jstree({
            core: {
                data: {
                    url: '$fileproviderUrl?' + driveQueryString,
                    data: function (node) {
                        return { driveId: (node.id === '#' ? '' : (node.original && node.original.driveId ? node.original.driveId : '')) };
                    },
                    dataType: 'json'
                },
                themes: { name: 'proton', dots: false, icons: true, responsive: false },
                multiple: false,
                worker: false
            },
            types: {
                'default': { icon: 'fa fa-file-lines' },
                folder:    { icon: 'fa fa-folder' },
                file:      { icon: 'fa fa-file-lines' }
            },
            sort: function (a, b) {
                let na = this.get_node(a), nb = this.get_node(b);
                if (na.type !== nb.type) return na.type === 'folder' ? -1 : 1;
                return na.text.localeCompare(nb.text, undefined, { numeric: true, sensitivity: 'base' });
            },
            search: { show_only_matches: true, show_only_matches_children: true },
            plugins: ['types', 'sort', 'search']
        })
        .off('.cloudauth')
        .on('select_node.jstree.cloudauth', function (e, data) {
            if (data.node.type === 'file') {
                cloudauthShowState('connecting');
                callback(data.node.data.file);
            } else {
                let inst = $(this).jstree(true);
                inst.toggle_node(data.node);
                cloudauthUpdateBreadcrumb();
            }
        })
        .on('open_node.jstree.cloudauth close_node.jstree.cloudauth', cloudauthUpdateBreadcrumb);
    }

    function startOAuth(driveName) {
        cloudauthCurrentDrive = driveName;
        cloudauthCurrentDriveName = driveName;
        cloudauthShowState('connecting');
        let url = '$popupUrl?$callbackParam=' + encodeURIComponent(window.location.href) + '&$driveParam=' + encodeURIComponent(driveName);
        let w = 500, h = 650;
        let dualLeft = window.screenLeft ?? window.screenX;
        let dualTop  = window.screenTop  ?? window.screenY;
        let viewW = window.innerWidth  ?? document.documentElement.clientWidth  ?? screen.width;
        let viewH = window.innerHeight ?? document.documentElement.clientHeight ?? screen.height;
        let left = dualLeft + (viewW - w) / 2;
        let top  = dualTop  + (viewH - h) / 2;
        let popup = window.open(url, 'cloudauth_oauth',
            'height=' + h + ',width=' + w + ',left=' + left + ',top=' + top + ',scrollbars=yes');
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
            cloudauthCurrentDriveName = driveName;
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
        $('#cloudauth_search').on('input', function () {
            let term = $(this).val();
            if (cloudauthSearchTimer) clearTimeout(cloudauthSearchTimer);
            cloudauthSearchTimer = setTimeout(function () {
                let inst = $('#cloudauth_tree').jstree(true);
                if (!inst) return;
                if (!term) { inst.clear_search(); } else { inst.search(term); }
            }, 200);
        });
    });
</script>
<div class='modal fade' id='tree_container' tabindex='-1' role='dialog' aria-labelledby='myModalLabel' aria-hidden='true'>
  <div class='modal-dialog modal-lg modal-dialog-scrollable'>
    <div class='modal-content'>
      <div class='modal-header'>
        <h5 class='modal-title' id='myModalLabel'><i class='fa fa-cloud space-after-icon'></i>$langPathUploadFile</h5>
        <button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='Close'></button>
      </div>
      <div class='modal-body'>
        <div id='cloudauth_connecting' class='cloudauth-state' style='display:none;text-align:center;padding:32px;'>
          <i class='fa fa-spinner fa-spin fa-2x'></i>
          <p id='cloudauth_connecting_message' style='margin-top:10px;'></p>
        </div>
        <div id='cloudauth_error' class='cloudauth-state alert alert-danger' style='display:none;'>
          <p id='cloudauth_error_message'></p>
          <p>&nbsp;</p>
          <button type='button' class='btn btn-secondary' id='cloudauth_retry'>$langRetry</button>
        </div>
        <div id='cloudauth_picker' class='cloudauth-state' style='display:none;'>
          <div class='cloudauth-toolbar'>
            <ol class='breadcrumb cloudauth-breadcrumb' id='cloudauth_breadcrumb'></ol>
            <input type='search' class='form-control form-control-sm cloudauth-search' id='cloudauth_search' placeholder=\"$searchPlaceholder\" autocomplete='off'>
          </div>
          <div id='cloudauth_tree'></div>
        </div>
      </div>
    </div>
  </div>
</div>";
        $driveIcons = array(
            'googledrive' => 'fa-brands fa-google-drive',
            'onedrive'    => 'fa-brands fa-microsoft',
            'dropbox'     => 'fa-brands fa-dropbox',
            'owncloud'    => 'fa-solid fa-cloud',
            'webdav'      => 'fa-solid fa-server',
            'ftp'         => 'fa-solid fa-network-wired',
        );
        $buttons = '';
        foreach (CloudDriveManager::getValidDrives() as $drive) {
            $name         = $drive->getName();
            $isAuthorized = $drive->isAuthorized();
            $authorized   = $isAuthorized ? 'true' : 'false';
            $stateClass   = $isAuthorized ? 'is-connected' : 'is-disconnected';
            $iconClass    = $driveIcons[$name] ?? 'fa-solid fa-cloud';
            $buttons .= "<a class='clouddrive-btn clouddrive-btn--$name $stateClass' href='javascript:void(0);' "
                . "data-bs-toggle=\"modal\" data-bs-target=\"#tree_container\" "
                . "data-drive=\"" . $drive->getDriveDefaultParameter() . "\" data-drivename=\"$name\" data-authorized=\"$authorized\">"
                . "<span class='clouddrive-btn-icon'><i class='$iconClass'></i></span>"
                . "<span class='clouddrive-btn-label'>" . $drive->getDisplayName() . "</span>"
                . "<span class='clouddrive-status' aria-hidden='true'></span>"
                . "</a>\n";
        }
        $result .= "<div class='clouddrive-group'>"
            . "<span class='clouddrive-group-label'><i class='fa-solid fa-cloud-arrow-up'></i> " . $langCloudFile . "</span>"
            . "<div class='clouddrive-btns'>" . $buttons . "</div>"
            . "</div>";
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
