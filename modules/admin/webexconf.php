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

use GuzzleHttp\Client;
use modules\tc\Webex\Api\Repository;

$require_admin = true;
$require_help = true;
$helpTopic = 'external_tools';
$helpSubTopic = 'webex';
require_once '../../include/baseTheme.php';
require_once 'modules/admin/extconfig/externals.php';
require_once 'modules/admin/extconfig/webexapp.php';
require_once 'modules/tc/Webex/Api/Repository.php';

$app = ExtAppManager::getApp('webex');
$toolName = $langConfig . ' ' . $app->getDisplayName();
$navigation[] = array('url' => 'index.php', 'name' => $langAdmin);
$navigation[] = array('url' => 'extapp.php', 'name' => $langExtAppConfig);

$webexRepo = new Repository(new Client());
$webexTokens = $webexRepo->getTokens();

load_js('tools.js');
load_js('slimselect');

$head_content .= "<script type='text/javascript'>
    function doSelectedCourses() {
        let selectedVals = $('#select-courses').val();
        let i = 0;
        let csvSelection = '';

        // comma separate selection and update field
        while (i < selectedVals.length) {
            if (csvSelection.length > 0) {
                csvSelection = csvSelection.concat(',', selectedVals[i]);
            } else {
                csvSelection = csvSelection.concat(selectedVals[i]);
            }
            i++;
        }
        $('#enabled-courses').val(csvSelection);

        // remove 'all courses' selection when selected other courses
        if (selectedVals.length > 1) {
            let index = selectedVals.indexOf('0');
            if (index > -1) {
                selectedVals.splice(index, 1);
                $('#select-courses').val(selectedVals).trigger('change');
            }
        }
        // restore all courses selection when deselected other courses
        if (selectedVals.length <= 0) {
            selectedVals.push(0);
            $('#select-courses').val(selectedVals).trigger('change');
        }
    }

    $(document).ready(function () {

        $('input[name=webapp]').change(function() {
            $('#webex-api-settings').toggle($('#webapp-api').prop('checked'));
        });

        slimSelectFun (
            '#select-courses',
            '" . js_escape(trans('langSearch')) . "',
            '" . js_escape(trans('langWelcomeSelect')) . "',
            '" . js_escape(trans('langSelectAll')) . "',
            '" . js_escape(trans('langListChoices')) . "'
        );
        $('#selectAll').click(function(e) {
            e.preventDefault();
            let stringVal = [];
            $('#select-courses').find('option').each(function(){
                if ($(this).val() != 0) {
                    stringVal.push($(this).val());
                }
            });
            $('#select-courses').val(stringVal).trigger('change');
        });
        $('#removeAll').click(function(e) {
            e.preventDefault();
            let stringVal = [];
            stringVal.push(0);
            $('#select-courses').val(stringVal).trigger('change');
        });
        $('#select-courses').change(function(e) {
            doSelectedCourses();
        });
        doSelectedCourses();
    });
</script>";

if (isset($_POST['submit'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    if ($_POST['submit'] == 'clear') {
        foreach ($app->getParams() as $param) {
            $param->setValue('');
            $param->persistValue();
        }
        $webexRepo->storeTokens(null);
        Database::get()->query("UPDATE tc_servers SET webapp = ?s, enable_recordings = 'false' WHERE `type` = 'webex'", $app::CUSTOM);
        Session::Messages($langFileUpdatedSuccess, 'alert-info');
    } else {
        $oldClientId = $app->getParam($app::CLIENT_ID)->value();
        $oldClientSecret = $app->getParam($app::CLIENT_SECRET)->value();
        if (isset($_POST['webapp']) && $_POST['webapp'] == $app::API) {
            $webapp = $app::API;
            $clientId = trim($_POST[$app::CLIENT_ID]);
            // secrets are not displayed in the form: empty means unchanged
            $clientSecret = trim($_POST[$app::CLIENT_SECRET]) ?: $oldClientSecret;
            $refreshToken = trim($_POST['refreshToken']) ?: ($webexTokens->refresh_token ?? '');
            $siteUrl = preg_replace('|^https?://|', '', strtolower(trim($_POST[$app::SITE_URL], " /")));

            $error = '';
            if (!$clientId || !$clientSecret || !$refreshToken) {
                $error = $langWebexMissingCredentials;
            } elseif ($siteUrl && !filter_var($siteUrl, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $error = $langWebexInvalidSite;
            } elseif ($clientId != $oldClientId || $clientSecret != $oldClientSecret || !empty($_POST['refreshToken'])) {
                try {
                    $webexRepo->storeTokens($webexRepo->requestTokens($clientId, $clientSecret, $refreshToken));
                } catch (Exception $e) {
                    $error = $langWebexConnectionError . ' ' . q($e->getMessage());
                }
            }
            if ($error) { // keep the previous settings
                Session::Messages($error, 'alert-danger');
                Session::flash($app::CLIENT_ID, $clientId);
                Session::flash($app::SITE_URL, $siteUrl);
                Session::flash('webapp', $webapp);
                redirect_to_home_page($app->getConfigUrl());
            }
            $_POST[$app::CLIENT_SECRET] = $clientSecret;
            $_POST[$app::SITE_URL] = $siteUrl;
        } else {
            $webapp = $app::CUSTOM;
            // keep the API settings, in case the admin switches back to the API
            $_POST[$app::CLIENT_ID] = $oldClientId;
            $_POST[$app::CLIENT_SECRET] = $oldClientSecret;
            $_POST[$app::SITE_URL] = $app->getParam($app::SITE_URL)->value();
        }
        $result = $app->storeParams();
        if (isset($_POST['enabled'])) {
            $enabled = 'true';
        } else {
            $enabled = 'false';
        }
        $recordings = $webapp == $app::API ? 'true' : 'false';
        if ($_POST['enabledcourses'] == 0) {
            $all_courses = 1;
        } else {
            $all_courses = 0;
        }

        $tc_sql = Database::get()->querySingle("SELECT id FROM tc_servers WHERE `type` = 'webex'");
        if ($tc_sql) {
            $tc_id = $tc_sql->id;
            Database::get()->query("UPDATE tc_servers SET enabled = ?s, all_courses = ?s, webapp = ?s, enable_recordings = ?s WHERE id = ?d",
                $enabled, $all_courses, $webapp, $recordings, $tc_id);
        } else {
            $tc_sql = Database::get()->query("INSERT INTO tc_servers (`type`, hostname, api_url, enabled, all_courses, webapp, enable_recordings)
                                            VALUES('webex', ?s, ?s, ?s, ?s, ?s, ?s)",
                $app::WEBEXDEFAULURL, $app::WEBEXDEFAULURL, $enabled, $all_courses, $webapp, $recordings);
            $tc_id = $tc_sql->lastInsertID;
        }

        Database::get()->query("DELETE FROM course_external_server WHERE external_server = ?d", $tc_id);
        if (($all_courses == 0) and count($_POST['tc_courses']) > 0) {
            foreach ($_POST['tc_courses'] as $tc_courses) {
                Database::get()->query("INSERT INTO course_external_server (course_id, external_server)
                                              VALUES (?d, ?d)", $tc_courses, $tc_id);
            }
        }
        if ($result) {
            Session::Messages($result, 'alert-danger');
        } else {
            Session::Messages($langFileUpdatedSuccess, 'alert-success');
        }
    }
    redirect_to_home_page($app->getConfigUrl());
}

$server = Database::get()->querySingle("SELECT webapp FROM tc_servers WHERE `type` = 'webex'");
$webapp = Session::get('webapp') ?: ($server->webapp ?? $app::CUSTOM);
$clientId = Session::get($app::CLIENT_ID) ?: $app->getParam($app::CLIENT_ID)->value();
$siteUrl = Session::get($app::SITE_URL) ?: $app->getParam($app::SITE_URL)->value();
$apiChecked = $webapp == $app::API ? 'checked' : '';
$customChecked = $apiChecked ? '' : 'checked';
$apiDisplay = $apiChecked ? '' : "style='display: none'";
$secretPlaceholder = $app->getParam($app::CLIENT_SECRET)->value() ? q($langWebexUnchangedSecret) : '';
$tokenPlaceholder = $webexTokens ? q($langWebexUnchangedSecret) : '';
$tokenStatus = '';
if (!empty($webexTokens->refresh_token_expires)) {
    $tokenStatus = "<div class='help-block'>$langWebexTokenExpires " .
        format_locale_date($webexTokens->refresh_token_expires) . "</div>";
}

$boolean_field = "";
$tool_content .= "
    <div class='row extapp'><div class='col-lg-6 col-12'>
      <div class='form-wrapper form-edit border-0 px-0'>
        <form class='form-horizontal' role='form' action='$_SERVER[SCRIPT_NAME]' method='post'>
          <fieldset class='form-group'>
            <legend class='control-label-notes'>$langWebexConnect</legend>
            <div class='radio mb-2'><label>
                <input type='radio' id='webapp-custom' name='webapp' value='" . $app::CUSTOM . "' $customChecked> $langWebexConnectNoApi
            </label></div>
            <div class='radio mb-2'><label>
                <input type='radio' id='webapp-api' name='webapp' value='" . $app::API . "' $apiChecked> $langWebexConnectViaApi
            </label></div>
          </fieldset>
          <div id='webex-api-settings' $apiDisplay>
            <div class='alert alert-info mt-4'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langWebexApiInstructions</span></div>
            <div class='form-group mt-4'>
              <label for='clientId' class='col-12 control-label-notes'>Client ID</label>
              <input id='clientId' class='form-control' type='text' name='" . $app::CLIENT_ID . "' value='" . q($clientId) . "'>
            </div>
            <div class='form-group mt-4'>
              <label for='clientSecret' class='col-12 control-label-notes'>Client Secret</label>
              <input id='clientSecret' class='form-control' type='password' name='" . $app::CLIENT_SECRET . "' placeholder='$secretPlaceholder' autocomplete='new-password'>
            </div>
            <div class='form-group mt-4'>
              <label for='refreshToken' class='col-12 control-label-notes'>Refresh Token</label>
              <input id='refreshToken' class='form-control' type='password' name='refreshToken' placeholder='$tokenPlaceholder' autocomplete='new-password'>
              $tokenStatus
            </div>
            <div class='form-group mt-4'>
              <label for='siteUrl' class='col-12 control-label-notes'>$langWebexSite</label>
              <input id='siteUrl' class='form-control' type='text' name='" . $app::SITE_URL . "' value='" . q($siteUrl) . "' placeholder='example.webex.com'>
              <div class='help-block'>$langWebexSiteInfo</div>
            </div>
          </div>";

foreach ($app->getParams() as $param) {
    if ($param->getType() == ExtParam::TYPE_BOOLEAN) {
        $checked = $param->value() == 1 ? "checked" : "";
        $boolean_field .= "<div class='form-group mt-4'><div class='col-sm-offset-3 col-sm-9'><div class='checkbox'>";
        $boolean_field .= "<label class='label-container' aria-label='$langSelect'><input type='checkbox' name='" . $param->name() . "' value='1' $checked><span class='checkmark'></span>" . $param->display() . "</label>";
        $boolean_field .= "</div></div></div>";
    } else if ($param->name() == WebexApp::ENABLEDCOURSES) {
        $courses_list = Database::get()->queryArray("SELECT id, code, title FROM course
                                                                WHERE visible != " . COURSE_INACTIVE . "
                                                             ORDER BY title");
        $csvSelection = $param->value();
        $selections = array();
        if (!empty($csvSelection) && strlen($csvSelection) > 0) {
            $selections = explode(",", $csvSelection);
            $selected = in_array("0", $selections) ? "selected" : "";
        } else {
            $selected = "selected";
        }
        $tool_content .= "<div class='form-group mt-4' id='courses-list'>";
        $tool_content .= "<label for='select-courses' class='col-12 control-label-notes'>$langUseOfService&nbsp;&nbsp;";
        $tool_content .= "<span class='fa fa-info-circle' data-bs-toggle='tooltip' data-bs-placement='right' title='$langUseOfServiceInfo'></span></label>";
        $tool_content .= "<div class='col-12'><select id='select-courses' class='form-control' name='tc_courses[]' multiple>";
        $tool_content .= "<option value='0' $selected><h2>$langToAllCourses</h2></option>";
        foreach ($courses_list as $c) {
            $selected = in_array($c->id, $selections) ? "selected" : "";
            $tool_content .= "<option value='$c->id' $selected>" . q($c->title) . " (" . q($c->code) . ")</option>";
        }
        $tool_content .= "</select></div></div>";
        $tool_content .= "<input type='hidden' id='enabled-courses' name='" . $param->name() . "'>";
    }
}

$tool_content .= $boolean_field;
$tool_content .= "
            <div class='form-group mt-4'>
              <div class='col-12 d-flex justify-content-end gap-2 flex-wrap'>
                <button class='btn submitAdminBtn' type='submit' name='submit'>$langSubmit</button>
                <button class='btn deleteAdminBtn' type='submit' name='submit' value='clear'>$langClearSettings</button>
                <a href='extapp.php' class='btn cancelAdminBtn'>$langCancel</a>
              </div>
            </div>" .
    generate_csrf_token_form_field() . "
        </form>
      </div>
    </div>
    <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
        <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
    </div>
  </div>";

draw($tool_content, 3, null, $head_content);
