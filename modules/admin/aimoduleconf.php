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

$require_admin = true;
require_once '../../include/baseTheme.php';
require_once 'modules/admin/extconfig/externals.php';
require_once 'include/lib/ai/AIProviderFactory.php';
require_once 'include/lib/ai/services/AIService.php';
require_once 'include/lib/ai/chatbotEmbed.php';
require_once 'include/lib/hierarchy.class.php';
require_once 'vendor/autoload.php';

use OpenEclass\Api\Services\ServiceAccounts;

$toolName = $langAINode;

$navigation[] = array('url' => 'index.php', 'name' => $langAdmin);

load_js('tools.js');
load_js('slimselect');
const AI_KEY_DURATION_TIME = 365*24*60*60; // one year (in seconds)

/**
 * The AI assistants (chatbots) are AI services like the others: each provider
 * assigned to one is an ai_modules row with its courses, and the course gets
 * the provider attached to its closest hierarchy node (AIService). On top of
 * that an assistant has settings of its own -- where its appliance lives
 * ({service}_api_host, _bot_id, _public_key) and an API v2 service account --
 * which this page shows on the assistant's heading in the list of services.
 */
/**
 * Each assistant calls API v2 as a service account of its own, managed from
 * this page (ServiceAccounts' `managed_by` is the assistant's service name).
 * The course assistant may read and export the courses its rows cover; the
 * homepage assistant reaches no course. Both may fetch their AI provider.
 *
 * Brings the account's scopes and courses in step with the assistant's rows.
 * The account is created when its first token is issued ($create); until then
 * there is nothing to keep in step.
 *
 * @return int|null the account's id, null when it does not exist yet
 */
function chatbot_sync_service_account($module, $create = false) {
    $service = chatbot_service_name($module);
    if (!$create && !ServiceAccounts::managedBy($service)) {
        return null;
    }

    $scopes = ['ai:read'];
    $allCourses = false;
    $courses = [];
    if ($module == AI_MODULE_CHATBOT_COURSE) {
        $scopes = ['courses:read', 'courses:export', 'ai:read'];
        // The courses where the assistant is on (AIService): those of its rows
        // whose provider is enabled, within the categories that provider covers.
        $db = Database::get();
        $rows = $db->queryArray("SELECT m.id, m.all_courses, p.id AS provider FROM ai_modules m
                JOIN ai_providers p ON p.id = m.ai_provider_id AND p.enabled = 1
                WHERE m.ai_module_id = ?d", $module);
        foreach ($rows as $row) {
            $limited = (bool) $db->querySingle("SELECT 1 AS found FROM ai_provider_department WHERE provider = ?d LIMIT 1", $row->provider);
            if ($row->all_courses && !$limited) {
                $allCourses = true;
                break;
            }
            $sql = "SELECT c.id FROM course c WHERE 1 = 1";
            $params = [];
            if (!$row->all_courses) {
                $sql .= " AND c.id IN (SELECT course_id FROM ai_courses WHERE ai_module = ?d)";
                $params[] = $row->id;
            }
            if ($limited) {
                $sql .= " AND EXISTS (SELECT 1 FROM course_department cd
                            JOIN hierarchy h ON h.id = cd.department
                            JOIN hierarchy n ON h.lft BETWEEN n.lft AND n.rgt
                            JOIN ai_provider_department apd ON apd.department = n.id
                           WHERE cd.course = c.id AND apd.provider = ?d)";
                $params[] = $row->provider;
            }
            foreach ($db->queryArray($sql, ...$params) as $c) {
                $courses[] = (int) $c->id;
            }
        }
        $courses = array_values(array_unique($courses));
    }

    return ServiceAccounts::saveManaged($service, AIService::getAIServices()[$module] ?? $service, $scopes, $allCourses, $courses);
}

/**
 * Keep both assistants' service accounts in step, after a change that can move
 * where they are on (a provider enabled, disabled, deleted or re-categorised).
 */
function chatbot_sync_all_service_accounts() {
    foreach (AI_ASSISTANT_MODULES as $module) {
        chatbot_sync_service_account($module);
    }
}

/**
 * Whether an assistant's service account has a token out.
 */
function chatbot_service_key_exists($module) {
    $account = ServiceAccounts::managedBy(chatbot_service_name($module));

    return $account && !empty($account->jti);
}

/**
 * What the heading of each assistant in the list of services shows, keyed by
 * ai_module_id: where its appliance lives and when its key was issued.
 */
function chatbot_assistants() {
    $assistants = [];
    foreach (AI_ASSISTANT_MODULES as $module) {
        $account = ServiceAccounts::managedBy(chatbot_service_name($module));
        $assistants[$module] = [
            'host' => chatbot_config($module, 'api_host'),
            'key_issued' => ($account && $account->jti) ? $account->token_issued_at : null,
        ];
    }
    return $assistants;
}

$tree = new Hierarchy();

/**
 * @brief Build the hierarchy node picker for the provider form
 * @param int|null $provider_id
 * @return string picker html
 */
function provider_departments_picker($provider_id) {
    global $tree, $head_content;

    $departments = [];
    if ($provider_id) {
        $departments = array_map(function ($item) {
            return $item->department;
        }, Database::get()->queryArray("SELECT department FROM ai_provider_department WHERE provider = ?d", $provider_id));
    }
    list($js, $html) = $tree->buildNodePicker([
        'params' => 'name="provider_departments[]"',
        'multiple' => true,
        'defaults' => $departments
    ]);
    $head_content .= $js;
    return $html;
}

/**
 * @brief Provider choices for an AI service: the enabled providers, plus
 * running only on users' own keys
 * @return array provider id => label
 */
function service_provider_options($current = 0) {
    global $langAIUserKeysOnly, $langInactive;

    $options = [];
    // The provider a row already has stays on offer when disabled, so that
    // saving the row does not silently move it to another provider
    foreach (Database::get()->queryArray("SELECT id, name, model_name, enabled FROM ai_providers
                WHERE enabled = 1 OR id = ?d ORDER BY enabled DESC, id", $current) as $provider) {
        $options[$provider->id] = $provider->name . ' (' . $provider->model_name . ')'
            . ($provider->enabled ? '' : ' - ' . $langInactive);
    }
    $options[0] = $langAIUserKeysOnly;
    return $options;
}

if (isset($_GET['edit_provider'])) {
    $toolName = $langAddProvider;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);

    $data['existingConfig'] = $existingConfig = Database::get()->querySingle("SELECT * FROM ai_providers WHERE id = ?d", $_GET['edit_provider']);
    $currentModelName = '';
    if ($existingConfig) {
        $currentModelName = $existingConfig->model_name;
        // The key is never sent back to the browser, only a recognisable part of it
        $data['maskedKey'] = AIProviderFactory::maskApiKey($existingConfig->api_key);
        unset($existingConfig->api_key);
    }
    $data['currentModelName'] = $currentModelName;
    $providerDisplayNames = AIProviderFactory::getProviderDisplayNames();

    $data['dropdownOptions'] = array_map(function ($key, $value) {
        return ['value' => $key, 'label' => $value];
    }, array_keys($providerDisplayNames), $providerDisplayNames);
    load_js('jstree');
    $data['pickerHtml'] = provider_departments_picker($existingConfig ? $existingConfig->id : null);
} else if (isset($_GET['delete_provider'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
    // An assistant cannot fall back to users' own keys, so its rows on this provider go with it
    Database::get()->query("DELETE FROM ai_courses WHERE ai_module IN (SELECT id FROM ai_modules
            WHERE ai_provider_id = ?d AND ai_module_id IN (?d, ?d))", $_GET['delete_provider'], ...AI_ASSISTANT_MODULES);
    Database::get()->query("DELETE FROM ai_modules WHERE ai_provider_id = ?d AND ai_module_id IN (?d, ?d)",
        $_GET['delete_provider'], ...AI_ASSISTANT_MODULES);
    Database::get()->query("DELETE FROM ai_providers WHERE id = ?d", $_GET['delete_provider']);
    Database::get()->query("DELETE FROM ai_provider_department WHERE provider = ?d", $_GET['delete_provider']);
    chatbot_sync_all_service_accounts();
    Session::flash('message', $langAITokenDeleted);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_GET['delete_service'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
    $module = Database::get()->querySingle("SELECT ai_module_id FROM ai_modules WHERE id = ?d", $_GET['delete_service']);
    Database::get()->query("DELETE FROM ai_modules WHERE id = ?d", $_GET['delete_service']);
    Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $_GET['delete_service']);
    // An assistant loses only this provider; its key follows its remaining courses
    if ($module && in_array((int) $module->ai_module_id, AI_ASSISTANT_MODULES)) {
        chatbot_sync_service_account((int) $module->ai_module_id);
    }
    Session::flash('message', $langAIModuleDeleted);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['submit_provider'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    $provider_type = $_POST['provider'] ?? '';
    $api_key = trim($_POST['api_key']) ?? '';
    $model = $_POST['model'] ?? '';
    $endpoint_url = !empty($_POST['endpoint_url']) ? $_POST['endpoint_url'] : null;
    $model_name = $_POST['model_name'] ?? '';
    $api_type = $_POST['api_type'] ?? 'openai_chat';
    $ai_enabled = isset($_POST['ai_enabled']) ? 1 : 0;
    $expirationDate = DateTime::createFromFormat("Y-m-d H:i", date('Y-m-d H:i', strtotime("now") + AI_KEY_DURATION_TIME))->format("Y-m-d H:i:s");

    // For "custom" or "other" provider type, use custom values
    if ($provider_type === 'other' || $provider_type === 'custom') {
        $provider_type = 'custom';
        $model = $model_name;
    }

    // An empty key keeps the saved one, but only for the same provider type
    $keep_key = !$api_key && !empty($_POST['provider_id']) &&
        Database::get()->querySingle("SELECT 1 FROM ai_providers WHERE id = ?d AND provider_type = ?s", $_POST['provider_id'], $provider_type);

    if ($api_key !== '' && !preg_match('/^[\x21-\x7E]+$/', $api_key)) {
        Session::Messages($langInvalidData ?? 'Το API Key πρέπει να περιέχει μόνο λατινικούς χαρακτήρες (ASCII) χωρίς κενά.', 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php?' .
            (!empty($_POST['provider_id']) ? 'edit_provider=' . intval($_POST['provider_id']) : 'add_provider'));
    }

    if ($provider_type && ($api_key || $keep_key) && $model) {
        try {
            if (!empty($_POST['provider_id'])) {
                // Update existing provider
                $provider_id = intval($_POST['provider_id']);
                Database::get()->query("UPDATE ai_providers SET
                                        name = IF(provider_type = ?s, name, ?s),
                                        provider_type = ?s,
                                        api_key = IF(?s = '', api_key, ?s),
                                        model_name = ?s,
                                        endpoint_url = ?s,
                                        enabled = ?d,
                                        updated = " . DBHelper::timeAfter() . "
                                    WHERE id = ?d",
                                    $provider_type, ucfirst($provider_type) . ' Provider', $provider_type, $api_key, $api_key, $model, $endpoint_url, $ai_enabled, $provider_id);
            } else {
                // Insert new provider
                $insertResult = Database::get()->query("INSERT INTO ai_providers (name, provider_type, api_key, model_name, endpoint_url, enabled, created, updated, expired)
                                            VALUES (?s, ?s, ?s, ?s, ?s, ?s, " . DBHelper::timeAfter() . "," . DBHelper::timeAfter() . ", ?t)",
                                        ucfirst($provider_type) . ' Provider',
                                        $provider_type,
                                        $api_key,
                                        $model,
                                        $endpoint_url,
                                        $ai_enabled,
                                        $expirationDate);
                if (!$insertResult || empty($insertResult->lastInsertID)) {
                    throw new Exception('Failed to insert AI provider.');
                }
                $provider_id = $insertResult->lastInsertID;
            }

            // Hierarchy nodes covered by the provider; none means the whole platform
            Database::get()->query("DELETE FROM ai_provider_department WHERE provider = ?d", $provider_id);
            foreach (array_unique(array_map('intval', $_POST['provider_departments'] ?? [])) as $department) {
                if ($department > 0) {
                    Database::get()->query("INSERT INTO ai_provider_department (provider, department) VALUES (?d, ?d)", $provider_id, $department);
                }
            }

            // Enabling, disabling or re-categorising a provider moves where the assistants are on
            chatbot_sync_all_service_accounts();

            Session::Messages($langAIConfigSaved, 'alert-success');
            redirect_to_home_page('modules/admin/aimoduleconf.php');
        } catch (Exception $e) {
            Session::Messages($langGeneralError . ': ' . $e->getMessage(), 'alert-danger');
        }
    } else {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php?' .
            (!empty($_POST['provider_id']) ? 'edit_provider=' . intval($_POST['provider_id']) : 'add_provider'));
    }
} else if (isset($_POST['submit_chatbot'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    $api_host = trim($_POST['chatbot_api_host'] ?? '');
    $bot_id = trim($_POST['chatbot_bot_id'] ?? '');
    $public_key = trim($_POST['chatbot_public_key'] ?? '');
    $chatbot_module = intval($_POST['chatbot_module'] ?? 0);

    if (!in_array($chatbot_module, AI_ASSISTANT_MODULES)) {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php');
        exit;
    }
    if ($api_host === '' || $bot_id === '' || $public_key === '') {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php?assistant=' . $chatbot_module);
        exit;
    }

    // Each assistant is a separate bot on the chatbot side, with its own settings.
    // Its providers and courses are its rows in the list of services.
    $service = chatbot_service_name($chatbot_module);
    set_config($service . '_api_host', $api_host);
    set_config($service . '_bot_id', $bot_id);
    set_config($service . '_public_key', $public_key);

    Session::Messages($langChatbotConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_GET['delete_assistant'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
    $module = intval($_GET['delete_assistant']);
    if (in_array($module, AI_ASSISTANT_MODULES)) {
        $service = chatbot_service_name($module);
        // Its settings, its providers and courses, and its key all go
        Database::get()->query("DELETE FROM ai_courses WHERE ai_module IN (SELECT id FROM ai_modules WHERE ai_module_id = ?d)", $module);
        Database::get()->query("DELETE FROM ai_modules WHERE ai_module_id = ?d", $module);
        Database::get()->query("DELETE FROM api_service_account WHERE managed_by = ?s", $service);
        Database::get()->query("DELETE FROM config WHERE `key` IN (?s, ?s, ?s)",
            $service . '_api_host', $service . '_bot_id', $service . '_public_key');
        (new FileCache('config', 300))->clear();
        Session::flash('message', $langChatbotConfigDeleted);
        Session::flash('alert-class', 'alert-success');
    }
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['submit_service'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    $module = intval($_POST['module'] ?? 0);
    $provider_id = intval($_POST['provider_model'] ?? 0);
    $service_id = isset($_POST['ai_service_id']) ? intval($_POST['ai_service_id']) : 0;
    $back = 'modules/admin/aimoduleconf.php?' . ($service_id ? 'edit_service=' . $service_id : 'add_service');
    $ai_courses = array_values(array_unique(array_map('intval', (array) ($_POST['ai_courses'] ?? [0]))));
    $all_courses = (!$ai_courses || $ai_courses[0] == 0) ? 1 : 0;
    if ($module == AI_MODULE_CHATBOT_COURSE) {
        // Its courses are what its key can read and export, so they are never a
        // default: "all courses" counts only when chosen on its own, and no
        // choice is refused.
        $posted = array_map('intval', (array) ($_POST['ai_courses'] ?? []));
        $ai_courses = array_values(array_unique(array_filter($posted)));
        $all_courses = (!$ai_courses && in_array(0, $posted, true)) ? 1 : 0;
        if (!$ai_courses && !$all_courses) {
            Session::Messages($langApiServiceAccountCoursesRequired, 'alert-warning');
            redirect_to_home_page($back . ($service_id ? '' : '&module=' . $module));
            exit;
        }
    }

    if (!isset(AIService::getAIServices()[$module])) {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page($back);
        exit;
    }
    if (in_array($module, AI_ASSISTANT_MODULES)) {
        // An assistant's requests come from no user, so it needs an enabled provider
        $provider = $provider_id ? Database::get()->querySingle("SELECT id FROM ai_providers WHERE id = ?d AND enabled = 1", $provider_id) : null;
        if (!$provider) {
            Session::Messages($langChatbotProviderRequired, 'alert-warning');
            redirect_to_home_page($back);
            exit;
        }
        // The homepage assistant is used outside any course, so only a provider
        // covering the whole platform can serve it
        if ($module == AI_MODULE_CHATBOT_HOMEPAGE
                && Database::get()->querySingle("SELECT 1 AS found FROM ai_provider_department WHERE provider = ?d LIMIT 1", $provider_id)) {
            Session::Messages($langChatbotHomepageProviderPlatform, 'alert-warning');
            redirect_to_home_page($back);
            exit;
        }
        // The homepage assistant is not used inside a course
        if ($module == AI_MODULE_CHATBOT_HOMEPAGE) {
            $all_courses = 1;
        }
    }

    // A row moved to another service leaves its old one, whose key then follows
    $old = $service_id ? Database::get()->querySingle("SELECT ai_module_id FROM ai_modules WHERE id = ?d", $service_id) : null;

    if ($service_id) { // update
        Database::get()->query("UPDATE ai_modules SET ai_module_id = ?d, ai_provider_id = ?d, all_courses = ?d WHERE id = ?d",
            $module, $provider_id, $all_courses, $service_id);
        Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $service_id);
    } else { // new
        $service_id = Database::get()->query("INSERT INTO ai_modules (ai_module_id, ai_provider_id, all_courses) VALUES (?d, ?d, ?d)",
            $module, $provider_id, $all_courses)->lastInsertID;
    }
    if (!$all_courses) {
        foreach ($ai_courses as $ai_course) {
            Database::get()->query("INSERT INTO ai_courses (course_id, ai_module) VALUES (?d, ?d)", $ai_course, $service_id);
        }
    }

    foreach (array_unique(array_filter([$module, $old ? (int) $old->ai_module_id : 0])) as $touched) {
        if (in_array($touched, AI_ASSISTANT_MODULES)) {
            chatbot_sync_service_account($touched);
        }
    }
    Session::Messages($langAIConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['generate_service_key']) || isset($_POST['regenerate_service_key'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    // Generate on POST, then redirect (POST-redirect-GET): a browser refresh of the
    // resulting page must not re-generate and revoke the key already handed out.
    $module = intval($_POST['key_module'] ?? 0);
    if (!in_array($module, AI_ASSISTANT_MODULES)) {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php');
        exit;
    }
    // Issuing a token revokes the one the assistant's service account had.
    try {
        $newKey = ServiceAccounts::issueToken(chatbot_sync_service_account($module, true));
    } catch (Exception $e) {
        error_log('Chatbot service account token: ' . $e->getMessage());
        Session::Messages($langApiServiceAccountTokenFailed, 'alert-danger');
        redirect_to_home_page('modules/admin/aimoduleconf.php?generate_key=' . $module);
        exit;
    }
    Session::flash('chatbot_new_key', $newKey);
    redirect_to_home_page('modules/admin/aimoduleconf.php?generate_key=' . $module);
    exit;
} else if (isset($_GET['test_webhook'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
    // Send a ping to the course assistant's appliance (its "Test connection").
    require_once 'include/lib/ai/chatbotWebhook.php';
    $result = chatbot_webhook_send('ping');
    if ($result['ok']) {
        Session::Messages($langChatbotWebhookTestOk, 'alert-success');
    } else {
        Session::Messages($langChatbotWebhookTestFailed . ' ' . q($result['error']), 'alert-danger');
    }
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_GET['generate_key'])) {
    $toolName = $langChatbotServiceKey;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);
    $module = intval($_GET['generate_key']);
    if (!in_array($module, AI_ASSISTANT_MODULES)) {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php');
        exit;
    }
    $data['key_module'] = $module;
    $data['key_module_name'] = AIService::getAIServices()[$module] ?? '';
    // A freshly generated key is shown once, via one-time session flash from the POST above.
    $data['generated_key'] = Session::has('chatbot_new_key') ? Session::get('chatbot_new_key') : null;
    $data['key_exists'] = chatbot_service_key_exists($module);
} else if (isset($_POST['submit_user_keys'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        csrf_token_error();
    }
    set_config('ai_user_keys', isset($_POST['ai_user_keys']) ? 1 : 0);
    Session::Messages($langAIConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_GET['assistant'])) {
    $module = intval($_GET['assistant']);
    if (!in_array($module, AI_ASSISTANT_MODULES)) {
        redirect_to_home_page('modules/admin/aimoduleconf.php');
    }
    $toolName = AIService::getAIServices()[$module];
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);
    $data['assistant_module'] = $module;
    foreach (['api_host', 'bot_id', 'public_key'] as $field) {
        $data['assistant_' . $field] = chatbot_config($module, $field);
    }
} else if (isset($_GET['add_provider'])) {
    $toolName = $langAddProvider;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);
// Get provider display names
    $providerDisplayNames = AIProviderFactory::getProviderDisplayNames();

    $data['dropdownOptions'] = array_map(function ($key, $value) {
        return ['value' => $key, 'label' => $value];
    }, array_keys($providerDisplayNames), $providerDisplayNames);
    $data['currentModelName'] = $currentModelName = '';
    load_js('jstree');
    $data['pickerHtml'] = provider_departments_picker(null);
} else if (isset($_GET['add_service'])) {
    $toolName = $langAssignAIToModule;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);
    $courses_list = Database::get()->queryArray("SELECT id, code, title FROM course
                                                    WHERE visible != " . COURSE_INACTIVE . "
                                                 ORDER BY title");

    // Defaults to all courses, except for the course assistant, whose courses
    // are what its API key can reach: they are always chosen explicitly.
    $data['course_assistant_ready'] = isset($_GET['module']) && intval($_GET['module']) == AI_MODULE_CHATBOT_COURSE;
    $all_default = $data['course_assistant_ready'] ? '' : 'selected';
    // A reload that switched the service keeps the provider already chosen
    if (isset($_GET['provider'])) {
        $data['ai_provider_id'] = intval($_GET['provider']);
    }
    $courses_content = "<option value='0' $all_default><h2>$langToAllCourses</h2></option>";
    foreach ($courses_list as $c) {
        $courses_content .= "<option value='$c->id'>" . q($c->title) . " (" . q($c->code) . ")</option>";
    }
    $data['courses_content'] = $courses_content;

    $data['ai_services'] = AIService::getAIServices();
    $data['provider_model_data'] = service_provider_options();
    $data['currentModelName'] = $currentModelName = '';

    $data['assistant_modules'] = AI_ASSISTANT_MODULES;
} else if (isset($_GET['edit_service'])) {
    $toolName = $langAssignAIToModule;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);
    $data['currentModelName'] = '';
    $data['ai_services'] = AIService::getAIServices();
    $q = Database::get()->querySingle("SELECT id, ai_module_id, ai_provider_id, all_courses
                FROM ai_modules
                WHERE id = ?d", $_GET['edit_service']);
    if (!$q) {
        redirect_to_home_page('modules/admin/aimoduleconf.php');
    }
    $data['provider_model_data'] = service_provider_options((int) $q->ai_provider_id);
    $data['ai_service'] = $q->ai_module_id;
    $data['ai_provider_id'] = $q->ai_provider_id;
    $all_courses = $q->all_courses;
    $id = $q->id;
    // Switching a row to the course assistant reloads the form, with that
    // service and the chosen provider, and with no course chosen: its courses
    // are what its API key can reach, so they are always chosen explicitly
    $switched = isset($_GET['module']) && intval($_GET['module']) == AI_MODULE_CHATBOT_COURSE
        && (int) $q->ai_module_id != AI_MODULE_CHATBOT_COURSE;
    if ($switched) {
        $data['ai_service'] = AI_MODULE_CHATBOT_COURSE;
        $data['ai_provider_id'] = isset($_GET['provider']) ? intval($_GET['provider']) : $q->ai_provider_id;
        $all_courses = 0;
        $id = 0;  // no course of the row is preselected
    }
    $data['course_assistant_ready'] = $switched || (int) $q->ai_module_id == AI_MODULE_CHATBOT_COURSE;

    $courses_list = Database::get()->queryArray("SELECT id, code, title FROM course
                                                    WHERE visible != " . COURSE_INACTIVE . "
                                                 ORDER BY title");
    $selections = [];
    $all_selected = $some_selected = "";
    if ($all_courses == 1) {
        $all_selected = "selected";
    } else {
        $ai_courses = Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $id);
        foreach ($ai_courses as $ai_course) {
            $selections[] = $ai_course->course_id;
        }
    }
    $courses_content = "<option value='0' $all_selected><h2>$langToAllCourses</h2></option>";
    foreach ($courses_list as $c) {
        $some_selected = in_array($c->id, $selections) ? "selected" : "";
        $courses_content .= "<option value='$c->id' $some_selected>" . q($c->title) . " (" . q($c->code) . ")</option>";
    }
    $data['courses_content'] = $courses_content;

    $data['assistant_modules'] = AI_ASSISTANT_MODULES;
} else { // list
    $providerDisplayNames = AIProviderFactory::getProviderDisplayNames();
    $data['q'] = $q = Database::get()->queryArray("SELECT * FROM ai_providers");
    $provider_departments = [];
    foreach (Database::get()->queryArray("SELECT provider, department FROM ai_provider_department") as $row) {
        $provider_departments[$row->provider][] = $tree->getFullPath($row->department);
    }
    $data['provider_departments'] = $provider_departments;

    $data['dropdownOptions'] = array_map(function ($key, $value) {
        return ['value' => $key, 'label' => $value];
    }, array_keys($providerDisplayNames), $providerDisplayNames);

// Get the current model name for JavaScript (escaped for security)
    $currentModelName = '';
    if ($q && isset($q->model_name)) {
        $currentModelName = htmlspecialchars($q->model_name, ENT_QUOTES, 'UTF-8');
    }

    $ai_services = AIService::getAIServices();
    $q = Database::get()->queryArray("SELECT ai_modules.id, ai_module_id, ai_providers.id AS provider_id, ai_providers.name, ai_providers.model_name, all_courses, ai_providers.enabled
                FROM ai_modules
                    LEFT JOIN ai_providers
                ON ai_modules.ai_provider_id = ai_providers.id
                ORDER BY ai_module_id, ai_modules.id");

    // One group per service, its rows (one per provider) under it. The
    // assistants are always listed, so that they can be set up.
    $ai_service_groups = [];
    $assistants = chatbot_assistants();
    foreach (array_keys($ai_services) as $module) {
        if (isset($assistants[$module])) {
            $ai_service_groups[$module] = ['module_id' => $module, 'name' => $ai_services[$module],
                'assistant' => $assistants[$module], 'rows' => []];
        }
    }
    foreach ($q as $modules_data) {
        $module = (int) $modules_data->ai_module_id;
        if (!isset($ai_service_groups[$module])) {
            $ai_service_groups[$module] = ['module_id' => $module, 'name' => $ai_services[$module] ?? '-',
                'assistant' => null, 'rows' => []];
        }
        $titles = [];
        foreach (Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $modules_data->id) as $ai_course) {
            $titles[] = course_id_to_title($ai_course->course_id);
        }
        $ai_service_groups[$module]['rows'][] = [
            'id' => $modules_data->id,
            // Without a provider, a service runs on users' own keys
            'name' => $modules_data->provider_id ? $modules_data->name : $langAIUserKeysOnly,
            'model_name' => $modules_data->provider_id ? $modules_data->model_name : '-',
            'all_courses' => $modules_data->all_courses,
            'enabled' => $modules_data->provider_id ? $modules_data->enabled : 1,
            'course_titles' => implode(', ', $titles),
        ];
    }
    ksort($ai_service_groups);
    $data['ai_service_groups'] = $ai_service_groups;

    $data['ai_user_keys'] = get_config('ai_user_keys', 1);
}

// The assistants call the API as service accounts, which the External Tools
// switch for those can refuse wholesale: say so while an assistant is set up.
$data['serviceAccountsDisabled'] = !ServiceAccounts::toolEnabled()
    && Database::get()->querySingle("SELECT 1 AS found FROM ai_modules WHERE ai_module_id IN (?d, ?d) LIMIT 1",
        ...AI_ASSISTANT_MODULES);

view('admin.other.extapps.aimoduleconf', $data);
