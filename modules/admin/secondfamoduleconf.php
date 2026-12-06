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
$require_help = true;
$helpTopic = 'external_tools';
$helpSubTopic = '2fa';

require_once '../../include/baseTheme.php';
require_once 'modules/auth/auth.inc.php';
require_once 'modules/admin/extconfig/externals.php';
require_once 'modules/admin/extconfig/secondfaapp.php';
$nameTools = $langSFAadd;
$navigation[] = array('url' => 'index.php', 'name' => $langAdmin);
$navigation[] = array('url' => 'extapp.php', 'name' => $langExtAppConfig);

// Scan the connectors directory and locate the appropriate classes
$connectorClasses = secondfaApp::getsecondfaServices();
$data['connectorClasses'] = $connectorClasses;
if (isset($_POST['submit'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    if (in_array($_POST['formconnector'] ?? '', $connectorClasses, true)) {
        set_config('secondfa_connector', $_POST['formconnector']);
    }
    foreach($connectorClasses as $curConnectorClass) {
        $connector = new $curConnectorClass();
        foreach($connector->getConfigFields() as $curField => $curLabel) {
            set_config($curField, preg_replace('/[^A-Za-z0-9-.\/]/', '', $_POST['form'.$curField]));
        }
    }

    // Display result message
    Session::flash('message',$langsecondfaUpdated);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page('modules/admin/secondfamoduleconf.php');
} // end of if($submit)

$toolName = $langBasicCfgSetting;
$data['connectorOptions'] = array_map(function($connectorClass) {
    $connector = new $connectorClass();
    $selected = get_config('secondfa_connector') === $connectorClass ? " selected='selected'" : '';
    return "<option value='$connectorClass'$selected>".$connector->getName()."</option>";
}, $data['connectorClasses']);
// Display link to index.php
$data['action_bar'] = action_bar(array(
    array('title' => $langBack,
        'url' => "extapp.php",
        'icon' => 'fa-reply',
        'level' => 'primary')));

$head_content .= "
    <script type='text/javascript'>
    function update_connector_config_visibility() {
        $('tr.connector-config').hide();
        $('tr.connector-config input').removeAttr('required');
        $('tr.connector-'+$('select[name=\"formconnector\"]').val()).show();
        $('tr.connector-'+$('select[name=\"formconnector\"]').val()+' input').attr('required', 'required');
    }
    $(document).ready(function() {
        $('select[name=\"formconnector\"]').change(function() {
            update_connector_config_visibility();
        });
        update_connector_config_visibility();
    });
    </script>";

view ('admin.other.extapps.secondfamoduleconf', $data);

