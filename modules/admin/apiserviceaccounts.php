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

/**
 * @file apiserviceaccounts.php
 * @brief Manage API v2 service accounts (External Tools > API v2 Service Accounts).
 *
 * A service account is a named credential another system uses to call API v2,
 * limited to the scopes ticked here. Its token is shown once, right after it is
 * issued -- on create, on regenerate, and whenever the scopes change, since the
 * scopes are carried in the token. Issuing a token revokes the previous one.
 * The account reaches all courses, or only the courses chosen here (and the
 * users enrolled in them); those are read on every request, so changing them
 * keeps the token.
 *
 * An account another settings page manages (`managed_by`, e.g. the AI
 * assistants') is listed and can be renamed, restricted by address, expired,
 * disabled or given a new token here, but its permissions and courses follow
 * that page, and it is deleted from there.
 * See api/v2/src/Services/ServiceAccounts.php for how the API checks them.
 *
 * GET  (none)                    list
 * GET  ?action=create            empty form
 * GET  ?action=edit&id=N         form for account N
 * POST ?action=store             create, then show its token
 * POST ?action=update&id=N       save; a scope change issues a new token
 * POST ?action=regenerate&id=N   issue a new token
 * POST ?action=delete&id=N       delete
 */

$require_admin = true;
$require_help = true;
$helpTopic = 'external_tools';

require_once '../../include/baseTheme.php';
require_once 'modules/admin/extconfig/externals.php';

use OpenEclass\Api\Services\ServiceAccounts;

$toolName = $langApiServiceAccounts;
$navigation[] = ['url' => 'index.php', 'name' => $langAdmin];
$navigation[] = ['url' => 'extapp.php', 'name' => $langExtAppConfig];

load_js('bootstrap-datetimepicker');
load_js('tools.js');
load_js('slimselect');

$self = $_SERVER['SCRIPT_NAME'];
$action = $_GET['action'] ?? '';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

/** Form fields re-filled from the session after a failed submission. */
const SERVICE_ACCOUNT_FIELDS = ['name', 'description', 'scopes', 'courses', 'allowed_ips', 'expires_at', 'enabled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        csrf_token_error();
    }

    $account = $id ? service_account_find($id) : null;
    if (in_array($action, ['update', 'regenerate', 'delete'], true) && !$account) {
        Session::flash('message', $langApiServiceAccountNotFound);
        Session::flash('alert-class', 'alert-danger');
        redirect_to_home_page('modules/admin/apiserviceaccounts.php');
    }

    if ($action === 'delete' && $account->managed_by !== null) {
        Session::flash('message', $langApiServiceAccountManaged);
        Session::flash('alert-class', 'alert-danger');
        redirect_to_home_page('modules/admin/apiserviceaccounts.php');
    }

    if ($action === 'store' || $action === 'update') {
        [$fields, $errors] = service_account_form_input($action === 'store', $account);
        if ($errors) {
            Session::flashPost()->Messages($errors, 'alert-danger');
            redirect_to_home_page('modules/admin/apiserviceaccounts.php?action='
                . ($action === 'store' ? 'create' : 'edit&id=' . $id));
        }

        if ($action === 'store') {
            $newId = Database::get()->query('INSERT INTO api_service_account
                    SET name = ?s, description = ?s, scopes = ?s, allowed_ips = ?s, all_courses = ?d,
                        enabled = ?d, expires_at = ?t, created_by = ?d,
                        created_at = ' . DBHelper::timeAfter() . ', updated_at = ' . DBHelper::timeAfter(),
                $fields['name'], $fields['description'], $fields['scopes'], $fields['allowed_ips'],
                $fields['all_courses'], $fields['enabled'], $fields['expires_at'], $uid)->lastInsertID;
            ServiceAccounts::saveCourses($newId, $fields['courses']);
            if (!service_account_flash_token($newId, $fields['name'])) {
                // An account without a token is no use to anyone; do not keep it.
                Database::get()->query('DELETE FROM api_service_account WHERE id = ?d', $newId);
                redirect_to_home_page('modules/admin/apiserviceaccounts.php');
            }
            Session::flash('message', $langApiServiceAccountCreated);
        } else {
            Database::get()->query('UPDATE api_service_account
                    SET name = ?s, description = ?s, scopes = ?s, allowed_ips = ?s, all_courses = ?d,
                        enabled = ?d, expires_at = ?t, updated_at = ' . DBHelper::timeAfter() . '
                    WHERE id = ?d',
                $fields['name'], $fields['description'], $fields['scopes'], $fields['allowed_ips'],
                $fields['all_courses'], $fields['enabled'], $fields['expires_at'], $id);
            ServiceAccounts::saveCourses($id, $fields['courses']);
            // The scopes travel in the token, so a token issued under the old
            // ones has to be replaced; the API would otherwise narrow it to what
            // the row still grants, but never widen it.
            if ($fields['scopes'] !== implode(' ', ServiceAccounts::rowScopes($account))
                    && !service_account_flash_token($id, $fields['name'])) {
                redirect_to_home_page('modules/admin/apiserviceaccounts.php');
            }
            Session::flash('message', $langApiServiceAccountUpdated);
        }
        Session::flash('alert-class', 'alert-success');
    } elseif ($action === 'regenerate') {
        if (!service_account_flash_token($id, $account->name)) {
            redirect_to_home_page('modules/admin/apiserviceaccounts.php');
        }
        Session::flash('message', $langApiServiceAccountRegenerated);
        Session::flash('alert-class', 'alert-success');
    } elseif ($action === 'delete') {
        Database::get()->query('DELETE FROM api_service_account WHERE id = ?d', $id);
        Session::flash('message', $langApiServiceAccountDeleted);
        Session::flash('alert-class', 'alert-success');
    }

    redirect_to_home_page('modules/admin/apiserviceaccounts.php');
}

$data['scopeGroups'] = service_account_scope_groups();

if ($action === 'create' || $action === 'edit') {
    $account = null;
    if ($action === 'edit') {
        $account = service_account_find($id);
        if (!$account) {
            Session::flash('message', $langApiServiceAccountNotFound);
            Session::flash('alert-class', 'alert-danger');
            redirect_to_home_page('modules/admin/apiserviceaccounts.php');
        }
    }

    $data['account'] = $account;
    $data['values'] = service_account_form_values($account);
    // Inactive courses are offered only when the account already has them, so
    // that saving the form does not drop them unseen.
    $data['courseOptions'] = Database::get()->queryArray('SELECT id, code, title FROM course
        WHERE visible != ?d
           OR id IN (SELECT course_id FROM api_service_account_course WHERE service_account_id = ?d)
        ORDER BY title', COURSE_INACTIVE, $account ? (int) $account->id : 0);
    $data['formAction'] = $self . '?action=' . ($account ? 'update&id=' . $account->id : 'store');
    $data['action_bar'] = action_bar([
        ['title' => $langBack, 'url' => $self, 'icon' => 'fa-reply', 'level' => 'primary'],
    ]);
    $pageName = $account ? $langEditChange . ': ' . $account->name : $langApiServiceAccountNew;
    view('admin.other.extapps.apiserviceaccounts_form', $data);
} else {
    $data['accounts'] = Database::get()->queryArray('SELECT *,
            (expires_at IS NOT NULL AND expires_at < NOW()) AS has_expired,
            (SELECT COUNT(*) FROM api_service_account_course c WHERE c.service_account_id = a.id) AS course_count
        FROM api_service_account a ORDER BY name');
    $data['issuedToken'] = Session::has('api_service_account_token') ? Session::get('api_service_account_token') : null;
    $data['toolEnabled'] = ServiceAccounts::toolEnabled();
    $data['longDescription'] = ExtAppManager::getApp(ServiceAccounts::APP_NAME)->getLongDescription();
    $data['action_bar'] = action_bar([
        ['title' => $langApiServiceAccountNew, 'url' => $self . '?action=create',
         'icon' => 'fa-plus-circle', 'level' => 'primary-label', 'button-class' => 'btn-success'],
        ['title' => $langBack, 'url' => 'extapp.php', 'icon' => 'fa-reply', 'level' => 'primary'],
    ]);
    view('admin.other.extapps.apiserviceaccounts_index', $data);
}

function service_account_find(int $id): ?object
{
    return Database::get()->querySingle('SELECT * FROM api_service_account WHERE id = ?d', $id) ?: null;
}

/**
 * Issue a new token for an account and keep it for the next page only, which
 * is the one time it is shown.
 *
 * @return bool false when no token could be issued (e.g. code_key is missing);
 *              the error is already flashed
 */
function service_account_flash_token(int $id, string $name): bool
{
    global $langApiServiceAccountTokenFailed;

    try {
        $token = ServiceAccounts::issueToken($id);
    } catch (Exception $e) {
        error_log('API v2 service account token for ' . $id . ': ' . $e->getMessage());
        Session::flash('message', $langApiServiceAccountTokenFailed);
        Session::flash('alert-class', 'alert-danger');
        return false;
    }

    Session::flash('api_service_account_token', ['name' => $name, 'token' => $token]);
    return true;
}

/**
 * @return array{0: array, 1: list<string>} the row's column values, and errors
 */
function service_account_form_input(bool $creating, ?object $account): array
{
    global $langApiServiceAccountNameRequired, $langApiServiceAccountScopesRequired,
        $langApiServiceAccountInvalidIp, $langApiServiceAccountInvalidDate,
        $langApiServiceAccountPlatformScopes, $langApiServiceAccountInvalidCourses,
        $langApiServiceAccountCoursesRequired;

    $errors = [];

    $name = canonicalize_whitespace(trim((string) ($_POST['name'] ?? '')));
    if ($name === '' || mb_strlen($name) > 255) {
        $errors[] = $langApiServiceAccountNameRequired;
    }

    // A managed account keeps the permissions and courses its own page gave it.
    if ($account && $account->managed_by !== null) {
        $_POST['scopes'] = ServiceAccounts::rowScopes($account);
        $_POST['courses'] = $account->all_courses ? [] : ServiceAccounts::rowCourses((int) $account->id);
    } else {
        $_POST['scopes'] = array_diff((array) ($_POST['scopes'] ?? []), ServiceAccounts::MANAGED_SCOPES);
    }

    $scopes = ServiceAccounts::normaliseScopes((array) ($_POST['scopes'] ?? []));
    if (!$scopes) {
        $errors[] = $langApiServiceAccountScopesRequired;
    }

    // "All courses" is option 0, and only counts when it is chosen on its own: a
    // lingering 0 next to specific courses must not widen the account, and
    // neither must an empty choice -- say an account whose courses were all
    // deleted, saved for some other change.
    $posted = array_map('intval', (array) ($_POST['courses'] ?? []));
    $courses = array_values(array_unique(array_filter($posted)));
    $managed = $account && $account->managed_by !== null;
    if ($managed) {
        $allCourses = (int) $account->all_courses;
    } else {
        $allCourses = !$courses && in_array(0, $posted, true) ? 1 : 0;
        if (!$courses && !$allCourses) {
            $errors[] = $langApiServiceAccountCoursesRequired;
        }
    }
    if ($courses) {
        $known = Database::get()->querySingle('SELECT COUNT(*) AS n FROM course WHERE id IN ('
            . implode(', ', array_fill(0, count($courses), '?d')) . ')', ...$courses);
        if ((int) $known->n !== count($courses)) {
            $errors[] = $langApiServiceAccountInvalidCourses;
        }
        $platform = array_intersect($scopes, ServiceAccounts::PLATFORM_SCOPES);
        if ($platform) {
            $errors[] = sprintf($langApiServiceAccountPlatformScopes, q(implode(', ', $platform)));
        }
    }

    $ips = preg_split('/[\s,]+/', (string) ($_POST['allowed_ips'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    foreach ($ips as $ip) {
        if (!isIPv4($ip) && !isIPv4cidr($ip) && !isIPv6($ip) && !isIPv6cidr($ip)) {
            $errors[] = sprintf($langApiServiceAccountInvalidIp, q($ip));
        }
    }

    $expiresAt = null;
    $expiresInput = trim((string) ($_POST['expires_at'] ?? ''));
    if ($expiresInput !== '') {
        $parsed = DateTime::createFromFormat('!d-m-Y H:i', $expiresInput);
        $problems = DateTime::getLastErrors();
        if (!$parsed || ($problems && ($problems['warning_count'] || $problems['error_count']))) {
            $errors[] = $langApiServiceAccountInvalidDate;
        } else {
            $expiresAt = $parsed->format('Y-m-d H:i:s');
        }
    }

    return [[
        'name' => $name,
        'description' => trim((string) ($_POST['description'] ?? '')),
        'scopes' => implode(' ', $scopes),
        'all_courses' => $allCourses,
        'courses' => $courses,
        'allowed_ips' => implode(' ', array_map([ServiceAccounts::class, 'normaliseAddress'], $ips)),
        'expires_at' => $expiresAt,
        // A new account starts enabled; the form offers the switch only on edit.
        'enabled' => $creating || !empty($_POST['enabled']) ? 1 : 0,
    ], $errors];
}

/**
 * What the form shows: what was just submitted if it failed validation,
 * otherwise the stored account, otherwise the defaults for a new one.
 */
function service_account_form_values(?object $account): array
{
    $values = [
        'name' => $account->name ?? '',
        'description' => $account->description ?? '',
        'scopes' => $account ? ServiceAccounts::rowScopes($account) : [],
        'courses' => $account && !$account->all_courses ? ServiceAccounts::rowCourses((int) $account->id) : [],
        'all_courses' => $account ? (bool) $account->all_courses : true,
        'allowed_ips' => $account->allowed_ips ?? '',
        'expires_at' => $account && $account->expires_at ? date('d-m-Y H:i', strtotime($account->expires_at)) : '',
        'enabled' => $account ? (bool) $account->enabled : true,
    ];

    if (Session::has('name')) {
        foreach (SERVICE_ACCOUNT_FIELDS as $field) {
            $old = Session::get($field);
            if ($field === 'scopes') {
                $values[$field] = is_array($old) ? $old : [];
            } elseif ($field === 'courses') {
                $posted = is_array($old) ? array_map('intval', $old) : [];
                $values[$field] = array_values(array_filter($posted));
                $values['all_courses'] = !$values[$field] && in_array(0, $posted, true);
            } elseif ($field === 'enabled') {
                $values[$field] = (bool) $old;
            } else {
                $values[$field] = is_string($old) ? $old : '';
            }
        }
    }

    return $values;
}

/**
 * @return array<string, array{label: string, scopes: array<string, string>}>
 *         group prefix => heading and its scopes with their labels
 */
function service_account_scope_groups(): array
{
    $groups = [];
    foreach (ServiceAccounts::GROUPS as $prefix => $label) {
        $groups[$prefix] = ['label' => $GLOBALS[$label] ?? $prefix, 'scopes' => []];
    }
    foreach (ServiceAccounts::SCOPES as $scope => $label) {
        if (in_array($scope, ServiceAccounts::MANAGED_SCOPES, true)) {
            continue;
        }
        $prefix = strstr($scope, ':', true);
        $text = $GLOBALS[$label] ?? $scope;
        if (in_array($scope, ServiceAccounts::NOT_YET_AVAILABLE, true)) {
            $text .= ' (' . $GLOBALS['langApiScopeNotAvailableYet'] . ')';
        }
        $groups[$prefix]['scopes'][$scope] = $text;
    }

    return $groups;
}
