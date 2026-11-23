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
require_once 'include/lib/hierarchy.class.php';

$toolName = $langAINode;

$navigation[] = array('url' => 'index.php', 'name' => $langAdmin);

load_js('tools.js');
load_js('slimselect');
const AI_KEY_DURATION_TIME = 365*24*60*60; // one year (in seconds)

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
    Database::get()->query("DELETE FROM ai_modules WHERE id = ?d", $_GET['delete_service']);
    Database::get()->query("DELETE FROM ai_courses WHERE ai_module = ?d", $_GET['delete_service']);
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
    Session::Messages($langAIConfigSaved, 'alert-success');
    redirect_to_home_page('modules/admin/aimoduleconf.php');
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
    $selections = array();
    $courses_content = "<option value='0' selected><h2>$langToAllCourses</h2></option>";
    foreach ($courses_list as $c) {
        $courses_content .= "<option value='$c->id'>" . q($c->title) . " (" . q($c->code) . ")</option>";
    }
    $data['courses_content'] = $courses_content;

    $data['ai_services'] = AIService::getAIServices();
    $data['provider_model_data'] = service_provider_options();
    $data['currentModelName'] = $currentModelName = '';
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

} else { // list
    $ai_module_data = [];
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
    $q = Database::get()->queryArray("SELECT ai_modules.id, ai_module_id, ai_providers.id AS provider_id, name, model_name, all_courses, enabled
                FROM ai_modules
                    LEFT JOIN ai_providers
                ON ai_modules.ai_provider_id = ai_providers.id");
    foreach ($q as $modules_data) {
        $ai_module_data[] = [ 'id' => $modules_data->id,
                              'ai_module_id' => $modules_data->ai_module_id,
                              'module_name' => $ai_services[$modules_data->ai_module_id],
                              'name' => $modules_data->provider_id ? $modules_data->name : $langAIUserKeysOnly,
                              'model_name' => $modules_data->model_name,
                              'all_courses' => $modules_data->all_courses,
                              'enabled' => $modules_data->provider_id ? $modules_data->enabled : 1
                            ];
    }
    $data['ai_module_data'] = $ai_module_data;
    $data['ai_user_keys'] = get_config('ai_user_keys', 1);
}

view('admin.other.extapps.aimoduleconf', $data);


/**
 * @brief Retrieve the titles of courses associated with an AI module
 * @param int $ai_module AI module identifier
 * @return string comma-separated course titles
 */
function get_courses_with_ai_module($ai_module): string
{
    $r = Database::get()->queryArray("SELECT course_id FROM ai_courses WHERE ai_module = ?d", $ai_module);
    $ai_course_title = '';
    if (count($r) > 0) {
        foreach ($r as $ai_course) {
            $ai_course_title .= course_id_to_title($ai_course->course_id) . ", ";
        }
    }

    return rtrim($ai_course_title, ', ');
}