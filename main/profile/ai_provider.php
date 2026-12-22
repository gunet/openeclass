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
 * @file ai_provider.php
 * @abstract The user's own AI provider and API key, used where the institution provides none
 */

$require_login = true;
$require_valid_uid = true;

require_once '../../include/baseTheme.php';
require_once 'include/lib/ai/AIProviderFactory.php';
require_once 'include/lib/ai/services/AIService.php';

$toolName = $langMyProfile;
$pageName = $langAIMyProvider;
$navigation[] = array('url' => 'display_profile.php', 'name' => $langMyProfile);

check_uid();

if (!get_config('ai_user_keys', 1) || $_SESSION['status'] == USER_STUDENT) {
    redirect_to_home_page('main/profile/display_profile.php');
}

$data['provider_type'] = $data['model_name'] = $data['current'] = '';
$data['user_ai_services'] = [];

$pageUrl = 'main/profile/ai_provider.php';
$data['current'] = $current = Database::get()->querySingle("SELECT provider_type, model_name, api_key FROM ai_user_provider WHERE user_id = ?d", $uid);
if ($current) {
    // The key is never sent back to the browser, only a recognizable part of it
    $data['maskedKey'] = AIProviderFactory::maskApiKey($current->api_key);
    $data['provider_type'] = $provider_type = $current->provider_type;
    $data['model_name'] = $model_name = $current->model_name;
    unset($current->api_key);
}

$ai_services = AIService::getAIServices();
$user_ai_services = AIService::getAIUserServices();
foreach ($user_ai_services as $user_ai_service) {
    $data['user_ai_services'][] = $ai_services[$user_ai_service];
}

// Only providers with a working implementation. Custom endpoints are admin-only:
// a user-supplied URL would make the server call arbitrary hosts
$providerTypes = array_intersect_key(AIProviderFactory::getProviderDisplayNames(), ['openai' => true, 'anthropic' => true, 'gemini' => true]);

if (isset($_POST['delete'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        csrf_token_error();
    }
    Database::get()->query("DELETE FROM ai_user_provider WHERE user_id = ?d", $uid);
    Session::flash('message', $langAIUserProviderDeleted);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page($pageUrl);
} else if (isset($_POST['submit'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        csrf_token_error();
    }
    $provider_type = $_POST['provider'] ?? '';
    $api_key = trim($_POST['api_key'] ?? '');
    $model = mb_substr(trim($_POST['model'] ?? ''), 0, 255);
    // A saved key can only be kept for the same provider
    $keep_key = $current && $current->provider_type == $provider_type;

    if (!isset($providerTypes[$provider_type]) or !$model or (!$api_key and !$keep_key)) {
        Session::flash('message', $langFieldsMissing);
        Session::flash('alert-class', 'alert-warning');
        redirect_to_home_page($pageUrl);
    }

    if ($current) {
        Database::get()->query("UPDATE ai_user_provider SET
                                    provider_type = ?s,
                                    api_key = IF(?s = '', api_key, ?s),
                                    model_name = ?s,
                                    updated = " . DBHelper::timeAfter() . "
                                WHERE user_id = ?d",
                                $provider_type, $api_key, $api_key, $model, $uid);
    } else {
        Database::get()->query("INSERT INTO ai_user_provider (user_id, provider_type, api_key, model_name, created, updated)
                                VALUES (?d, ?s, ?s, ?s, " . DBHelper::timeAfter() . ", " . DBHelper::timeAfter() . ")",
                                $uid, $provider_type, $api_key, $model);
    }
    Session::flash('message', $langAIConfigSaved);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page($pageUrl);
}

// Models per provider; keep the saved model selectable even if it is no longer listed
$models = [];
foreach (array_keys($providerTypes) as $type) {
    $models[$type] = AIProviderFactory::create($type)->getAvailableModels();
}
if ($current and isset($models[$current->provider_type]) and !isset($models[$current->provider_type][$current->model_name])) {
    $models[$current->provider_type] = [$current->model_name => $current->model_name] + $models[$current->provider_type];
}



$data['pageUrl'] = $urlAppend . $pageUrl;
$data['current'] = $current;
$data['providerTypes'] = $providerTypes;
$data['models'] = $models;
$data['action_bar'] = action_bar([
    ['title' => $langBack,
     'url' => 'display_profile.php',
     'icon' => 'fa-reply',
     'level' => 'primary']
]);

view('main.profile.ai_provider', $data);
