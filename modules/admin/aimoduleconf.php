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
 * Embed settings of each chatbot island, keyed by ai_module_id. Used to fill
 * the chatbot form with the settings of the island being configured.
 */
function chatbot_config_by_module() {
    $map = [];
    foreach ([AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE] as $module) {
        foreach (['api_host', 'bot_id', 'public_key'] as $field) {
            $map[$module][$field] = chatbot_config($module, $field);
        }
    }
    return $map;
}

/**
 * Each assistant calls API v2 as a service account of its own, managed from
 * this page (ServiceAccounts' `managed_by` is the assistant's service name).
 * The course assistant may read and export the courses it is enabled for; the
 * homepage assistant reaches no course. Both may fetch their AI provider.
 *
 * Brings the account's scopes and courses in step with the assistant's
 * settings. The account is created when its first token is issued ($create);
 * until then there is nothing to keep in step.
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
        $cm = Database::get()->querySingle("SELECT id, all_courses FROM ai_modules WHERE ai_module_id = ?d", AI_MODULE_CHATBOT_COURSE);
        $allCourses = $cm && $cm->all_courses == 1;
        if ($cm && !$allCourses) {
            foreach (Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $cm->id) as $r) {
                $courses[] = (int) $r->course_id;
            }
        }
    }

    return ServiceAccounts::saveManaged($service, AIService::getAIServices()[$module] ?? $service, $scopes, $allCourses, $courses);
}

/**
 * Whether an assistant's service account has a token out.
 */
function chatbot_service_key_exists($module) {
    $account = ServiceAccounts::managedBy(chatbot_service_name($module));

    return $account && !empty($account->jti);
}

/**
 * Provider options for the chatbot island dropdown, keyed by id. Includes
 * disabled providers too, so an island already assigned to a now-disabled
 * provider keeps showing it (rather than silently snapping to "none" on save).
 */
function chatbot_provider_options() {
    $out = [];
    foreach (Database::get()->queryArray("SELECT id, name, model_name FROM ai_providers ORDER BY name") as $p) {
        $out[$p->id] = $p->name . ' (' . $p->model_name . ')';
    }
    return $out;
}

/**
 * Current LLM provider assigned to each chatbot island, keyed by ai_module_id
 * (0 = none). Used to pre-select the provider dropdown per island.
 */
function chatbot_provider_by_module() {
    $map = [AI_MODULE_CHATBOT_HOMEPAGE => 0, AI_MODULE_CHATBOT_COURSE => 0];
    $rows = Database::get()->queryArray("SELECT ai_module_id, ai_provider_id FROM ai_modules WHERE ai_module_id IN (?d, ?d)",
        AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE);
    foreach ($rows as $r) {
        $map[(int) $r->ai_module_id] = (int) $r->ai_provider_id;
    }
    return $map;
}

/**
 * Build the <option> list for the course-chatbot course selector, pre-selecting
 * the course chatbot's currently configured scope (or "all courses" if unset).
 * Kept separate from the standard AI-service selector so a chatbot's scope never
 * leaks into standard service creation.
 */
function chatbot_courses_options($courses_list) {
    global $langToAllCourses;

    $selections = array();
    $all_selected = 'selected';
    $courseModule = Database::get()->querySingle(
        "SELECT id, all_courses FROM ai_modules WHERE ai_module_id = ?d", AI_MODULE_CHATBOT_COURSE);
    if ($courseModule && !$courseModule->all_courses) {
        foreach (Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $courseModule->id) as $r) {
            $selections[] = $r->course_id;
        }
        $all_selected = '';
    }
    $html = "<option value='0' $all_selected><h2>$langToAllCourses</h2></option>";
    foreach ($courses_list as $c) {
        $some_selected = in_array($c->id, $selections) ? 'selected' : '';
        $html .= "<option value='$c->id' $some_selected>" . q($c->title) . " (" . q($c->code) . ")</option>";
    }
    return $html;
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
function service_provider_options() {
    global $langAIUserKeysOnly;

    $options = [];
    foreach (Database::get()->queryArray("SELECT id, name, model_name FROM ai_providers WHERE enabled = 1") as $provider) {
        $options[$provider->id] = $provider->name . ' (' . $provider->model_name . ')';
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
    Database::get()->query("DELETE FROM ai_providers WHERE id = ?d", $_GET['delete_provider']);
    Database::get()->query("DELETE FROM ai_provider_department WHERE provider = ?d", $_GET['delete_provider']);
    Session::flash('message', $langAITokenDeleted);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_GET['delete_service'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) csrf_token_error();
    $module = Database::get()->querySingle("SELECT ai_module_id FROM ai_modules WHERE id = ?d", $_GET['delete_service']);
    Database::get()->query("DELETE FROM ai_modules WHERE id = ?d", $_GET['delete_service']);
    Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $_GET['delete_service']);
    // Clean up chatbot config when a chatbot module is removed
    if ($module && in_array($module->ai_module_id, [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
        $service = chatbot_service_name($module->ai_module_id);
        // Drop this island's embed settings
        Database::get()->query("DELETE FROM config WHERE `key` IN (?s, ?s, ?s)",
            $service . '_api_host', $service . '_bot_id', $service . '_public_key');
        // Its service account goes with it, and so does the token
        Database::get()->query("DELETE FROM api_service_account WHERE managed_by = ?s", $service);
        (new FileCache('config', 300))->clear();
        Session::flash('message', $langChatbotConfigDeleted);
    } else {
        Session::flash('message', $langAIModuleDeleted);
    }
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
                $provider_id = Database::get()->query("INSERT INTO ai_providers (name, provider_type, api_key, model_name, endpoint_url, enabled, created, updated, expired)
                                            VALUES (?s, ?s, ?s, ?s, ?s, ?s, " . DBHelper::timeAfter() . "," . DBHelper::timeAfter() . ", ?t)",
                                        ucfirst($provider_type) . ' Provider',
                                        $provider_type,
                                        $api_key,
                                        $model,
                                        $endpoint_url,
                                        $ai_enabled,
                                        $expirationDate)->lastInsertID;
            }

            // Hierarchy nodes covered by the provider; none means the whole platform
            Database::get()->query("DELETE FROM ai_provider_department WHERE provider = ?d", $provider_id);
            foreach (array_unique(array_map('intval', $_POST['provider_departments'] ?? [])) as $department) {
                if ($department > 0) {
                    Database::get()->query("INSERT INTO ai_provider_department (provider, department) VALUES (?d, ?d)", $provider_id, $department);
                }
            }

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
    $provider_id = intval($_POST['chatbot_provider'] ?? 0);   // LLM provider assigned to this island (0 = none)
    $chatbot_module = intval($_POST['chatbot_module'] ?? AI_MODULE_CHATBOT_HOMEPAGE);

    if (!in_array($chatbot_module, [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
        $chatbot_module = AI_MODULE_CHATBOT_HOMEPAGE;
    }

    if (empty($api_host) || empty($bot_id) || empty($public_key)) {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php?add_service&module=' . $chatbot_module);
        exit;
    }

    // A non-zero provider must name a real provider row (guards tampered/stale forms).
    if ($provider_id !== 0 && !Database::get()->querySingle("SELECT id FROM ai_providers WHERE id = ?d", $provider_id)) {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php?add_service&module=' . $chatbot_module);
        exit;
    }

    // Each assistant is a separate bot on the chatbot side, with its own embed settings.
    $service = chatbot_service_name($chatbot_module);
    set_config($service . '_api_host', $api_host);
    set_config($service . '_bot_id', $bot_id);
    set_config($service . '_public_key', $public_key);

    // Only touch the module that was actually submitted — the two assistants are
    // configured independently, so saving one must not rewrite the other's scope.
    if ($chatbot_module == AI_MODULE_CHATBOT_COURSE) {
        // Course chatbot — with course selection.
        // Treat as "all courses" only when no specific course is chosen; if specific
        // courses are selected, ignore a lingering "all" (0) option rather than widening.
        $chatbot_courses = $_POST['chatbot_courses'] ?? [];
        $specific_courses = array_values(array_filter($chatbot_courses, function ($c) {
            return (int)$c !== 0;
        }));
        $all_courses = empty($specific_courses) ? 1 : 0;

        $existingCourse = Database::get()->querySingle(
            "SELECT id, all_courses FROM ai_modules WHERE ai_module_id = ?d", AI_MODULE_CHATBOT_COURSE);

        if ($existingCourse) {
            Database::get()->query("UPDATE ai_modules SET ai_provider_id = ?d, all_courses = ?d WHERE id = ?d",
                $provider_id, $all_courses, $existingCourse->id);
            $courseModuleId = $existingCourse->id;
        } else {
            $q = Database::get()->query("INSERT INTO ai_modules (ai_module_id, ai_provider_id, all_courses) VALUES (?d, ?d, ?d)",
                AI_MODULE_CHATBOT_COURSE, $provider_id, $all_courses);
            $courseModuleId = $q->lastInsertID;
        }
        Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $courseModuleId);
        if ($all_courses == 0) {
            foreach ($specific_courses as $course_id) {
                Database::get()->query("INSERT INTO ai_courses (course_id, ai_module) VALUES (?d, ?d)",
                    $course_id, $courseModuleId);
            }
        }
    } else {
        // Homepage (general) chatbot — no course scope; it never exports courses.
        $existingHomepage = Database::get()->querySingle(
            "SELECT id FROM ai_modules WHERE ai_module_id = ?d", AI_MODULE_CHATBOT_HOMEPAGE);
        if ($existingHomepage) {
            Database::get()->query("UPDATE ai_modules SET ai_provider_id = ?d WHERE id = ?d",
                $provider_id, $existingHomepage->id);
        } else {
            Database::get()->query("INSERT INTO ai_modules (ai_module_id, ai_provider_id, all_courses) VALUES (?d, ?d, 1)",
                AI_MODULE_CHATBOT_HOMEPAGE, $provider_id);
        }
    }

    // The assistant's service account follows its courses; the token stays valid.
    chatbot_sync_service_account($chatbot_module);

    Session::Messages($langChatbotConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['submit_service'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    if ($_POST['ai_courses'][0] == 0) {
        $all_courses = 1;
    } else {
        $all_courses = 0;
    }

    if (isset($_POST['ai_service_id'])) { // update
        $q = Database::get()->query("UPDATE ai_modules SET 
                                        ai_module_id = ?d, 
                                        ai_provider_id = ?d,
                                        all_courses = ?d
                                WHERE id = ?d",
                            $_POST['module'], $_POST['provider_model'], $all_courses, $_POST['ai_service_id']);
        if ($all_courses == 1) {
            Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $_POST['ai_service_id']);
        } else {
            Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $_POST['ai_service_id']);
            foreach ($_POST['ai_courses'] as $ai_course) {
                Database::get()->query("INSERT INTO ai_courses (course_id, ai_module) VALUES (?d, ?d)", $ai_course, $_POST['ai_service_id']);
            }
        }
    } else { // new
        $q = Database::get()->query("INSERT INTO ai_modules (ai_module_id, ai_provider_id, all_courses) VALUES (?d, ?d, ?d)",
            $_POST['module'], $_POST['provider_model'], $all_courses);
        $ai_module = $q->lastInsertID;
        if (($all_courses == 0) and count($_POST['ai_courses']) > 0) {
            foreach ($_POST['ai_courses'] as $ai_course) {
                Database::get()->query("INSERT INTO ai_courses (course_id, ai_module) VALUES (?d, ?d)", $ai_course, $ai_module);
            }
        }
    }
    // Chatbot modules are meant to be edited through the chatbot form, but this
    // generic path is POST-reachable: keep the assistant's service account in step.
    if (in_array((int) $_POST['module'], [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
        chatbot_sync_service_account((int) $_POST['module']);
    }
    Session::Messages($langAIConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['generate_service_key']) || isset($_POST['regenerate_service_key'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    // Generate on POST, then redirect (POST-redirect-GET): a browser refresh of the
    // resulting page must not re-generate and revoke the key already handed out.
    $module = intval($_POST['key_module'] ?? 0);
    if (!in_array($module, [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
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
    if (!in_array($module, [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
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

    // Standard AI service form: always defaults to all courses.
    $courses_content = "<option value='0' selected><h2>$langToAllCourses</h2></option>";
    foreach ($courses_list as $c) {
        $courses_content .= "<option value='$c->id'>" . q($c->title) . " (" . q($c->code) . ")</option>";
    }
    $data['courses_content'] = $courses_content;

    // Chatbot course form gets its own pre-selected option list (see helper), so a
    // chatbot's scope never leaks into standard AI-service creation.
    $data['chatbot_courses_content'] = chatbot_courses_options($courses_list);

    $data['ai_services'] = AIService::getAIServices();
    $data['provider_model_data'] = service_provider_options();
    $data['currentModelName'] = $currentModelName = '';

    // Chatbot config
    $data['chatbot_config_by_module'] = chatbot_config_by_module();
    $data['chatbot_module_ids'] = [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE];
    $data['chatbot_provider_by_module'] = chatbot_provider_by_module();
    $data['chatbot_provider_options'] = chatbot_provider_options();
} else if (isset($_GET['edit_service'])) {
    $toolName = $langAssignAIToModule;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);
    $data['currentModelName'] = '';
    $data['ai_services'] = AIService::getAIServices();
    $data['provider_model_data'] = service_provider_options();
    $q = Database::get()->querySingle("SELECT id, ai_module_id, ai_provider_id, all_courses
                FROM ai_modules
                WHERE id = ?d", $_GET['edit_service']);
    $data['ai_service'] = $q->ai_module_id;
    $data['ai_provider_id'] = $q->ai_provider_id;
    $all_courses = $q->all_courses;
    $id = $q->id;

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

    // Chatbot config for edit
    $data['chatbot_config_by_module'] = chatbot_config_by_module();
    $data['chatbot_module_ids'] = [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE];
    $data['chatbot_provider_by_module'] = chatbot_provider_by_module();
    $data['chatbot_provider_options'] = chatbot_provider_options();
    // The chatbot form is JS-toggled in this view too, so its selector needs its own options.
    $data['chatbot_courses_content'] = chatbot_courses_options($courses_list);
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
                ON ai_modules.ai_provider_id = ai_providers.id");
    $ai_module_data = [];
    $chatbot_module_ids = [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE];
    foreach ($q as $modules_data) {
        $is_chatbot = in_array($modules_data->ai_module_id, $chatbot_module_ids);
        $r = Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $modules_data->id);
        $course_titles = '';
        if (count($r) > 0) {
            $titles = [];
            foreach ($r as $ai_course) {
                $titles[] = course_id_to_title($ai_course->course_id);
            }
            $course_titles = implode(', ', $titles);
        }
        $ai_module_data[] = [ 'id' => $modules_data->id,
                              'ai_module_id' => $modules_data->ai_module_id,
                              'module_name' => $ai_services[$modules_data->ai_module_id] ?? '-',
                              // A chatbot is served by its assistant, shown by host; any other
                              // module without a provider runs on users' own keys
                              'name' => $is_chatbot ? (chatbot_config($modules_data->ai_module_id, 'api_host') ?: '-')
                                  : ($modules_data->provider_id ? $modules_data->name : $langAIUserKeysOnly),
                              'model_name' => $is_chatbot ? '-' : ($modules_data->model_name ?? '-'),
                              'all_courses' => $modules_data->all_courses,
                              'enabled' => ($is_chatbot || !$modules_data->provider_id) ? 1 : $modules_data->enabled,
                              'is_chatbot' => $is_chatbot,
                              'course_titles' => $course_titles
                            ];
    }
    $data['ai_module_data'] = $ai_module_data;
    $data['ai_user_keys'] = get_config('ai_user_keys', 1);
}

// The assistants call the API as service accounts, which the External Tools
// switch for those can refuse wholesale: say so while an assistant is set up.
$data['serviceAccountsDisabled'] = !ServiceAccounts::toolEnabled()
    && Database::get()->querySingle("SELECT 1 AS found FROM ai_modules WHERE ai_module_id IN (?d, ?d) LIMIT 1",
        AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE);

view('admin.other.extapps.aimoduleconf', $data);
