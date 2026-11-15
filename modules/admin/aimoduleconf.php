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
require_once 'modules/admin/extconfig/aiapp.php';
require_once 'include/lib/ai/AIProviderFactory.php';
require_once 'include/lib/ai/services/AIService.php';
require_once 'include/lib/ai/chatbotEmbed.php';
require_once 'vendor/autoload.php';

use OpenEclass\Api\Controllers\AuthController;

$toolName = $langAINode;

$navigation[] = array('url' => 'index.php', 'name' => $langAdmin);
$navigation[] = array('url' => 'extapp.php', 'name' => $langExtAppConfig);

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
 * Generate and persist the service JWT for a chatbot module.
 *
 * The course assistant token carries the course scope configured for that
 * module (specific course ids, or an all-courses flag); the homepage assistant
 * token carries no course access since it is not meant to export courses. Both
 * carry the configured bot id and host as informational claims.
 *
 * Persisting under "{service}_service_key" both stores and activates the token;
 * any previously issued token for the same service stops validating.
 */
function generate_chatbot_service_token($module) {
    $host = chatbot_config($module, 'api_host');
    $botId = chatbot_config($module, 'bot_id');
    $service = chatbot_service_name($module);

    if ($module == AI_MODULE_CHATBOT_COURSE) {
        $cm = Database::get()->querySingle("SELECT id, all_courses FROM ai_modules WHERE ai_module_id = ?d", AI_MODULE_CHATBOT_COURSE);
        $allCourses = $cm && $cm->all_courses == 1;
        $courses = [];
        if ($cm && !$allCourses) {
            foreach (Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $cm->id) as $r) {
                $courses[] = (int) $r->course_id;
            }
        }
        $claims = ['courses' => $courses, 'all_courses' => $allCourses, 'bot_id' => $botId, 'host' => $host];
    } else {
        $claims = ['courses' => [], 'all_courses' => false, 'bot_id' => $botId, 'host' => $host];
    }

    $key = AuthController::generateServiceToken($service, $claims);
    set_config($service . '_service_key', $key);
    return $key;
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

if (isset($_GET['edit_provider'])) {
    $toolName = $langAddProvider;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);

    $data['existingConfig'] = $existingConfig = Database::get()->querySingle("SELECT * FROM ai_providers WHERE id = ?d", $_GET['edit_provider']);
    $currentModelName = '';
    if ($existingConfig) {
        $currentModelName = $existingConfig->model_name;
    }
    $data['currentModelName'] = $currentModelName;
    $providerDisplayNames = AIProviderFactory::getProviderDisplayNames();

    $data['dropdownOptions'] = array_map(function ($key, $value) {
        return ['value' => $key, 'label' => $value];
    }, array_keys($providerDisplayNames), $providerDisplayNames);
} else if (isset($_GET['delete_provider'])) {
    Database::get()->query("DELETE FROM ai_providers WHERE id = ?d", $_GET['delete_provider']);
    Session::flash('message', $langAITokenDeleted);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_GET['delete_service'])) {
    $module = Database::get()->querySingle("SELECT ai_module_id FROM ai_modules WHERE id = ?d", $_GET['delete_service']);
    Database::get()->query("DELETE FROM ai_modules WHERE id = ?d", $_GET['delete_service']);
    Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $_GET['delete_service']);
    // Clean up chatbot config when a chatbot module is removed
    if ($module && in_array($module->ai_module_id, [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
        $service = chatbot_service_name($module->ai_module_id);
        // Drop this island's embed settings
        Database::get()->query("DELETE FROM config WHERE `key` IN (?s, ?s, ?s)",
            $service . '_api_host', $service . '_bot_id', $service . '_public_key');
        // Revoke its service token (empty value fails the middleware check). Done last,
        // since set_config also refreshes the config cache after the delete above.
        set_config($service . '_service_key', '');
        Session::flash('message', $langChatbotConfigDeleted);
    } else {
        Session::flash('message', $langAIModuleDeleted);
    }
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['submit_provider'])) {
    $provider_type = $_POST['provider'] ?? '';
    $api_key = trim($_POST['api_key']) ?? '';
    $model = $_POST['model'] ?? '';
    $endpoint_url = !empty($_POST['endpoint_url']) ? $_POST['endpoint_url'] : null;
    $model_name = $_POST['model_name'] ?? '';
    $api_type = $_POST['api_type'] ?? 'openai_chat';
    $ai_enabled = isset($_POST['ai_enabled']) ? 1 : 0;
    $expirationDate = DateTime::createFromFormat("Y-m-d H:i", date('Y-m-d H:i', strtotime("now") + AI_KEY_DURATION_TIME))->format("Y-m-d H:i:s");

    if ($provider_type && $api_key) {
        try {
            // For "custom" or "other" provider type, use custom values
            if ($provider_type === 'other' || $provider_type === 'custom') {
                $provider_type = 'custom';
                $model = $model_name;
            }
            // Check if the provider already exists
            $existing = Database::get()->querySingle("SELECT id FROM ai_providers WHERE provider_type = ?s", $provider_type);

            if ($existing) {
                // Update existing provider
                Database::get()->query("UPDATE ai_providers SET 
                                        api_key = ?s, 
                                        model_name = ?s, 
                                        endpoint_url = ?s, 
                                        enabled = ?d 
                                    WHERE provider_type = ?s",
                                    $api_key, $model, $endpoint_url, $ai_enabled, $provider_type);
            } else {
                // Insert new provider
                Database::get()->query("INSERT INTO ai_providers (name, provider_type, api_key, model_name, endpoint_url, enabled, created, updated, expired) 
                                            VALUES (?s, ?s, ?s, ?s, ?s, ?s, " . DBHelper::timeAfter() . "," . DBHelper::timeAfter() . ", ?t)",
                                        ucfirst($provider_type) . ' Provider',
                                        $provider_type,
                                        $api_key,
                                        $model,
                                        $endpoint_url,
                                        $ai_enabled,
                                        $expirationDate);
            }

            Session::Messages($langAIConfigSaved, 'alert-success');
            redirect_to_home_page('modules/admin/aimoduleconf.php');
        } catch (Exception $e) {
            Session::Messages($langGeneralError . ': ' . $e->getMessage(), 'alert-danger');
        }
    } else {
        Session::Messages($langFieldsMissing, 'alert-warning');
    }
} else if (isset($_POST['submit_chatbot'])) {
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

        // Capture the previous scope so we can detect a change and revoke a now-stale
        // course token (its course list is baked in at generation time).
        $old_all_courses = $existingCourse ? (int) $existingCourse->all_courses : null;
        $old_courses = [];
        if ($existingCourse && !$old_all_courses) {
            foreach (Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $existingCourse->id) as $r) {
                $old_courses[] = (int) $r->course_id;
            }
        }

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

        // If the course scope changed, any previously issued course token is stale;
        // revoke it (fail closed) so the admin regenerates one matching the new scope.
        $new_courses = array_map('intval', $specific_courses);
        sort($old_courses);
        sort($new_courses);
        $scope_changed = ($old_all_courses !== $all_courses) || ($old_courses !== $new_courses);
        if ($scope_changed && !empty(get_config('chatbot_course_service_key'))) {
            set_config('chatbot_course_service_key', '');
            Session::Messages($langChatbotConfigSaved . ' ' . $langChatbotCourseKeyRevoked, 'alert-warning');
            redirect_to_home_page('modules/admin/aimoduleconf.php');
            exit;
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

    Session::Messages($langChatbotConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['submit_service'])) {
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
    // Defensive: chatbot modules are meant to be edited through the chatbot form,
    // but this generic path is POST-reachable. If it touches a chatbot module, its
    // baked-scope token is now potentially stale, so revoke it (fail closed).
    if (in_array((int) $_POST['module'], [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
        set_config(chatbot_service_name((int) $_POST['module']) . '_service_key', '');
    }
    Session::Messages($langAIConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
} else if (isset($_POST['generate_service_key']) || isset($_POST['regenerate_service_key'])) {
    // Generate on POST, then redirect (POST-redirect-GET): a browser refresh of the
    // resulting page must not re-generate and revoke the key already handed out.
    $module = intval($_POST['key_module'] ?? 0);
    if (!in_array($module, [AI_MODULE_CHATBOT_HOMEPAGE, AI_MODULE_CHATBOT_COURSE])) {
        Session::Messages($langFieldsMissing, 'alert-warning');
        redirect_to_home_page('modules/admin/aimoduleconf.php');
        exit;
    }
    $newKey = generate_chatbot_service_token($module);
    Session::flash('chatbot_new_key', $newKey);
    redirect_to_home_page('modules/admin/aimoduleconf.php?generate_key=' . $module);
    exit;
} else if (isset($_GET['test_webhook'])) {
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
    $data['key_exists'] = !empty(get_config(chatbot_service_name($module) . '_service_key'));
} else if (isset($_GET['add_provider'])) {
    $toolName = $langAddProvider;
    $navigation[] = array('url' => 'aimoduleconf.php', 'name' => $langAINode);
// Get provider display names
    $providerDisplayNames = AIProviderFactory::getProviderDisplayNames();

    $data['dropdownOptions'] = array_map(function ($key, $value) {
        return ['value' => $key, 'label' => $value];
    }, array_keys($providerDisplayNames), $providerDisplayNames);
    $data['currentModelName'] = $currentModelName = '';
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

    $provider_model_data = [];
    $data['ai_services'] = AIService::getAIServices();
    $providers_data = Database::get()->queryArray("SELECT id, name, model_name FROM ai_providers WHERE enabled = 1");
    foreach ($providers_data as $provider_data) {
        $provider_model_data[$provider_data->id] = $provider_data->name . ' (' . $provider_data->model_name . ')';
    }
    $data['provider_model_data'] = $provider_model_data;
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
    $providers_data = Database::get()->queryArray("SELECT id, name, model_name FROM ai_providers WHERE enabled = 1");
    foreach ($providers_data as $provider_data) {
        $provider_model_data[$provider_data->id] = $provider_data->name . ' (' . $provider_data->model_name . ')';
    }
    $data['provider_model_data'] = $provider_model_data;
    $q = Database::get()->querySingle("SELECT ai_modules.id, ai_module_id, name, model_name, all_courses, enabled 
                FROM ai_modules 
                    JOIN ai_providers 
                ON ai_modules.ai_provider_id = ai_providers.id
                WHERE ai_modules.id = ?d", $_GET['edit_service']);
    $data['ai_service'] = $q->ai_module_id;
    $data['model_data'] = $q->name . ' (' . $q->model_name . ')';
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

    $data['dropdownOptions'] = array_map(function ($key, $value) {
        return ['value' => $key, 'label' => $value];
    }, array_keys($providerDisplayNames), $providerDisplayNames);

// Get the current model name for JavaScript (escaped for security)
    $currentModelName = '';
    if ($q && isset($q->model_name)) {
        $currentModelName = htmlspecialchars($q->model_name, ENT_QUOTES, 'UTF-8');
    }

    $ai_services = AIService::getAIServices();
    $q = Database::get()->queryArray("SELECT ai_modules.id, ai_module_id, ai_providers.name, ai_providers.model_name, all_courses, ai_providers.enabled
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
                              'name' => $is_chatbot ? (chatbot_config($modules_data->ai_module_id, 'api_host') ?: '-') : ($modules_data->name ?? '-'),
                              'model_name' => $is_chatbot ? '-' : ($modules_data->model_name ?? '-'),
                              'all_courses' => $modules_data->all_courses,
                              'enabled' => $is_chatbot ? 1 : ($modules_data->enabled ?? 0),
                              'is_chatbot' => $is_chatbot,
                              'course_titles' => $course_titles
                            ];
    }
    $data['ai_module_data'] = $ai_module_data;
}

view('admin.other.extapps.aimoduleconf', $data);
