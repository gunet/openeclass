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

require_once 'genericrequiredparam.php';

class secondfaApp extends ExtApp {

    public const TYPE_TOTP = 1;
    public const TYPE_RECOVERY = 2;

    public static $ServiceNames = array("g2fa");

    public function __construct() {
        parent::__construct();
    }

    public function getLongDescription() {
        return $GLOBALS['langsecondfaDescription'];
    }

    public function getShortDescription() {
        return $GLOBALS['langsecondfaDescription'];
    }

    public function getDisplayName() {
        return '2FA';
    }

    public function getConfigUrl() {
        return 'modules/admin/secondfamoduleconf.php';
    }

    /**
     * Returns true if a connector has been selected
     *
     * @return boolean
     */
    public function isConfigured() {
        return in_array(get_config('secondfa_connector'), self::$ServiceNames, true);
    }

    /**
     * Global availability of 2FA. Both the ExtApp and a valid connector
     * must be enabled.
     */
    public static function globallyEnabled(): bool {
        return get_config('ext_2fa_enabled') === '1' &&
            in_array(get_config('secondfa_connector'), self::$ServiceNames, true);
    }

    public static function getsecondfa() {
        $secondfa = ExtAppManager::getApp('2fa');
        $connectorName = get_config('secondfa_connector');
        if (!in_array($connectorName, self::$ServiceNames, true)) {
            $connectorName = 'g2fa';
        }
        $connector = new $connectorName();
        if ($secondfa) {
            $param = $connector->getParam('enabled');
            if ($param) {
                $param->setValue($secondfa->isEnabled());
            }
        }
        return $connector;
    }

    public static function block($output) {
        require_once 'include/tools.php';
        Session::Messages($output, 'alert-warning');
        header("Location: {$_SERVER['SCRIPT_NAME']}");
        exit();
    }

    /**
     * @return array connector class names
     */
    public static function getsecondfaServices() {
        return self::$ServiceNames;
    }

    /**
     * Display label for a factor type.
     */
    public static function typeLabel(int $type): string {
        switch ($type) {
            case self::TYPE_TOTP:
                return $GLOBALS['langSecondfaTypeTotp'] ?? '';
            case self::TYPE_RECOVERY:
                return $GLOBALS['langSecondfaTypeRecovery'] ?? '';
            default:
                return $GLOBALS['langSecondfaTypeUnknown'] ?? '';
        }
    }

    /**
     * 2FA policy for an authentication method.
     *
     * 0 = disallow, 1 = optional, 2 = mandatory
     */
    public static function policyForAuthId(int $auth_id): int {
        $row = Database::get()->querySingle("SELECT auth_2fa FROM auth WHERE auth_id = ?d", $auth_id);
        if (!$row) {
            return 0;
        }
        return max(0, min(2, intval($row->auth_2fa)));
    }

    public static function authIdForMethod(?string $method): int {
        if ($method === null || $method === '') {
            return 1;
        }
        $row = Database::get()->querySingle("SELECT auth_id FROM auth WHERE auth_name = ?s", $method);
        return $row ? intval($row->auth_id) : 1;
    }

    public static function authIdForUser(int $userid): int {
        $row = Database::get()->querySingle("SELECT auth.auth_id
            FROM auth JOIN user ON user.password = auth.auth_name
            WHERE user.id = ?d", $userid);
        return $row ? intval($row->auth_id) : 1;
    }

    public static function policyForUser(int $userid): int {
        return self::policyForAuthId(self::authIdForUser($userid));
    }

    public static function policyForSession(): int {
        $method = $_SESSION['login_method'] ?? null;
        if ($method !== null && $method !== '') {
            return self::policyForAuthId(self::authIdForMethod($method));
        }
        $userid = intval($_SESSION['uid'] ?? 0);
        return $userid ? self::policyForUser($userid) : 0;
    }

    /* DB functions */

    public static function getTotpSecret(int $userid): ?string {
        $record = Database::get()->querySingle("SELECT secret FROM secondfactorauth
            WHERE user_id = ?d AND type = ?d AND secret <> ''
            ORDER BY id LIMIT 1",
            $userid, self::TYPE_TOTP);
        return $record ? $record->secret : null;
    }

    public static function hasTotpFactor(int $userid): bool {
        return self::getTotpSecret($userid) !== null;
    }

    public static function storeTotpSecret(int $userid, string $secret): void {
        $record = Database::get()->querySingle("SELECT id FROM secondfactorauth
            WHERE user_id = ?d AND type = ?d ORDER BY id LIMIT 1",
            $userid, self::TYPE_TOTP);
        if ($record) {
            Database::get()->query("UPDATE secondfactorauth SET secret = ?s, last_used_at = NULL
                WHERE id = ?d", $secret, $record->id);
        } else {
            Database::get()->query("INSERT INTO secondfactorauth
                (user_id, type, secret) VALUES (?d, ?d, ?s)",
                $userid, self::TYPE_TOTP, $secret);
        }
    }

    public static function deleteTotpFactor(int $userid): void {
        Database::get()->query("DELETE FROM secondfactorauth
            WHERE user_id = ?d AND type = ?d", $userid, self::TYPE_TOTP);
    }

    public static function deleteAllFactors(int $userid): void {
        Database::get()->query("DELETE FROM secondfactorauth WHERE user_id = ?d", $userid);
    }

    /**
     * Reserved for the future multi-factor UI. Secrets are deliberately not
     * returned here.
     */
    public static function listFactors(int $userid): array {
        return Database::get()->queryArray("SELECT id, user_id, type, created_at,
                last_used_at, used_at
            FROM secondfactorauth WHERE user_id = ?d
            ORDER BY type, id", $userid);
    }

    /* Session state */

    public static function clearSessionState(): void {
        if (function_exists('secondfa_clear_state')) {
            secondfa_clear_state();
            return;
        }
        unset($_SESSION['secondfa_required'], $_SESSION['secondfa_auth_id'],
            $_SESSION['secondfa_next'], $_SESSION['secondfa_attempts'],
            $_SESSION['sfatempkey'], $_SESSION['sfatempqr'], $_SESSION['sfakey']);
    }

    /**
     * Set the login-time 2FA requirement for the current session.
     */
    public static function markRequiredForLogin(int $userid, ?string $method): void {
        if (defined('M_INIT') && M_INIT) {
            return;
        }
        if (!self::globallyEnabled()) {
            self::clearSessionState();
            return;
        }

        $auth_id = self::authIdForMethod($method);
        $policy = self::policyForAuthId($auth_id);
        $has_secret = self::hasTotpFactor($userid);

        self::clearSessionState();
        if ($policy === 2 || ($policy === 1 && $has_secret)) {
            $_SESSION['secondfa_required'] = 1;
            $_SESSION['secondfa_auth_id'] = $auth_id;
            unset($_SESSION['secondfa_attempts']);
        }
    }

    /* Enrollment / verification */

    public static function beginEnrollment(int $userid): ?array {
        if (empty($_SESSION['sfatempkey']) || empty($_SESSION['sfatempqr'])) {
            $user = Database::get()->querySingle("SELECT email FROM user WHERE id = ?d", $userid);
            $email = $user ? $user->email : '';
            $keypack = self::getsecondfa()->generateSecret($userid, get_config('site_name'), $email);
            if (!$keypack) {
                return null;
            }
            $_SESSION['sfatempkey'] = $keypack[1];
            $_SESSION['sfatempqr'] = $keypack[0];
        }
        return array($_SESSION['sfatempqr'], $_SESSION['sfatempkey']);
    }

    public static function verifyCode(int $userid, string $secret, string $code): bool {
        $code = preg_replace('/\s+/', '', trim($code));
        if ($code === '' || $secret === '') {
            return false;
        }
        $result = self::getsecondfa()->check($userid, $code, $secret);
        return $result && $result->status === secondfaConnectorResult::STATUS_OK;
    }

    /* User API Calls
     *  secondfaApp::showUserProfile()
     *  secondfaApp::saveUserProfile()
     *
     *  secondfaApp::showChallenge()
     *  secondfaApp::checkChallenge()
     */

    public static function showUserProfile($userid, ?int $policy = null){
        if (!self::globallyEnabled()) {
            return '';
        }
        $policy = $policy ?? self::policyForUser($userid);
        if ($policy === 0) {
            return '';
        }

        $sfa_secret = self::getTotpSecret($userid);
        if ($sfa_secret) {
            if ($policy === 2) {
                return "<div class='alert alert-info mt-3'><i class='fa-solid fa-circle-info fa-lg'></i><span>" .
                    q($GLOBALS['langSecondfaMandatoryNotice']) . "</span></div>";
            }
            return self::getUnitialize();
        }
        return self::getInitialize($userid);
    }

    public static function saveUserProfile($userid){
        if (!self::globallyEnabled()) {
            return;
        }
        $policy = self::policyForUser($userid);
        if ($policy === 0) {
            return;
        }

        if (self::hasTotpFactor($userid)) {
            self::setUnitialize($userid, $policy);
        } else {
            self::setInitialize($userid);
        }
    }

    public static function showChallenge($userid){
        if (!self::globallyEnabled() || self::policyForSession() === 0) {
            return '';
        }
        if (!self::hasTotpFactor($userid)) {
            return '';
        }
        return self::challenge();
    }

    public static function checkChallenge($userid){
        if (!self::globallyEnabled() || self::policyForSession() === 0) {
            return 'OK';
        }
        $sfa_secret = self::getTotpSecret($userid);
        if (!$sfa_secret) {
            return 'OK';
        }
        if (self::verifyCode($userid, $sfa_secret, $_POST['sfaanswer'] ?? '')) {
            return 'OK';
        }
        Session::Messages($GLOBALS['langSFAfail'], 'alert-danger');
        header("Location: {$_SERVER['SCRIPT_NAME']}");
        exit();
    }

    /* INITIALIZATION FUNCTIONS */
    public static function getUnitialize(){
        global $langSFAkeep, $langSFAremove;

        return "<select name='sfaremove' class='form-select'>
                    <option value='KEEP' selected>$langSFAkeep</option>
                    <option value='REMOVE'>$langSFAremove</option>
                </select>";
    }

    public static function setUnitialize($userid, ?int $policy = null) {
        $policy = $policy ?? self::policyForUser($userid);
        if ($policy === 2) {
            return;
        }
        if (isset($_POST['sfaremove']) && !empty($_POST['sfaremove']) && $_POST['sfaremove'] === 'REMOVE') {
            self::deleteTotpFactor($userid);
            self::clearSessionState();
        }
    }

    public static function getInitialize($userid){
        global $langSFAadd, $langSFAremove, $langSFAScan, $langSFATypeWYS, $langSFAInsert, $langConfigError;

        $keypack = self::beginEnrollment($userid);
        if (!$keypack) {
            return "$langConfigError";
        }

        $sfa_svg = $keypack[0];
        $sfa_secret = $keypack[1];
        return "<div name ='2fabutton' class='mt-3'>
                    <input type='button' class='btn submitAdminBtn' value='$langSFAadd' onclick='document.getElementsByName(\"2fa\")[0].style.display=\"block\";document.getElementsByName(\"2fa\")[0].style.visibility=\"visible\";document.getElementsByName(\"2fabutton\")[0].style.display=\"none\";document.getElementsByName(\"2fabutton\")[0].style.visibility=\"hidden\"'>
                </div>
                <div name='2fa' style='visibility:hidden;display:none'>
                    <input type='button' class='btn deleteAdminBtn mt-3' value='$langSFAremove' onclick='document.getElementsByName(\"2fa\")[0].style.display=\"none\";document.getElementsByName(\"2fa\")[0].style.visibility=\"hidden\";document.getElementsByName(\"2fabutton\")[0].style.display=\"block\";document.getElementsByName(\"2fabutton\")[0].style.visibility=\"visible\"'>
                        <div class='row justify-content-center'>
                            <div class='m-3 text-center'>
                                <strong>$langSFAScan</strong>
                                <div class='d-flex justify-content-center'>
                                    $sfa_svg
                                </div>
                            </div>
                            <div class='mb-3'>
                                <p class='form-label'>$langSFAInsert</p>
                                <input class='form-control' type='text' autocomplete='off' name='sfasecret' disabled=disabled value='" . q($sfa_secret) . "'>
                            </div>
                            <div class='mb-3'>
                                <p class='form-label font-weight-bold'>$langSFATypeWYS</p>
                                <input class='form-control' type='password' autocomplete='off' name='sfaanswer' value='' placeholder='0 0 0 0 0 0'>
                            </div>
                        </div>
                </div>";
    }

    public static function setInitialize($userid){
        global $langSFAfail;

        if (!empty($_POST['sfaanswer'])) {
            $answer = $_POST['sfaanswer'];
            $temp_key = $_SESSION['sfatempkey'] ?? '';
            if ($temp_key !== '' && self::verifyCode($userid, $temp_key, $answer)) {
                self::storeTotpSecret($userid, $temp_key);
                unset($_SESSION['sfatempkey'], $_SESSION['sfatempqr']);
                return;
            }
            Session::Messages($langSFAfail, 'alert-danger');
            header("Location: {$_SERVER['SCRIPT_NAME']}");
            exit();
        }
    }

    /**
     * @brief Challenge Response Functions
     */
    public static function challenge(){
        return "<input type='password' class='form-control' autocomplete='off' name='sfaanswer' value='' placeholder='0 0 0 0 0 0'>";
    }

    public static function verify($userid, $sfa_secret){
        if (!empty($_POST['sfaanswer']) && self::verifyCode($userid, $sfa_secret, $_POST['sfaanswer'])) {
            $output = new secondfaConnectorResult();
            $output->status = $output::STATUS_OK;
            $output->output = "OK";
            return $output;
        }

        $output = new secondfaConnectorResult();
        if (empty($_POST['sfaanswer'])) {
            $output->status = $output::STATUS_NOTCHECKED;
            $output->output = "UNKNOWN";
        } else {
            $output->status = $output::STATUS_FAIL;
            $output->output = "FAIL";
        }
        return $output;
    }
}

interface secondfaConnector {
    public function check($userid, $answer, $sfa_secret);

    public function generateSecret($userid, $company, $email);

    public function getConfigFields();

    public function getName();
}

class secondfaConnectorResult {
    public $status;

    public $output;

    const STATUS_OK = 'OK';
    const STATUS_FAIL = 'FAIL';
    const STATUS_NOTCHECKED = 'COULD NOT BE CHECKED';
}

foreach (secondfaApp::$ServiceNames as $serviceName)
    require_once strtolower($serviceName) . '.php';
