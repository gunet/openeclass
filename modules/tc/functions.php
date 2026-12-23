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
use modules\tc\Zoom\Api\Service;
use modules\tc\Zoom\Api\Repository;
use modules\tc\Zoom\User\ZoomUser;
use modules\tc\Zoom\User\ZoomUserRepository;
use modules\tc\Webex\Api\Repository as WebexRepository;
require_once 'bbb-api.php';
require_once 'modules/tc/Zoom/Api/Service.php';
require_once 'modules/tc/Zoom/Api/Repository.php';
require_once 'modules/tc/Zoom/User/ZoomUser.php';
require_once 'modules/tc/Zoom/User/ZoomUserRepository.php';
require_once 'modules/tc/Webex/Api/Repository.php';

// seconds after the end of a Webex session during which its attendance is updated
const WEBEX_ATTENDANCE_GRACE = 24 * 3600;
// seconds within which Webex reports the participants of a meeting, as a rule
const WEBEX_REPORT_DELAY = 10 * 60;


/**
 * @brief choose tc server for session
 * @return string
 */
function select_tc_server($course_id) {
    global $tool_content, $urlAppend, $course_code, $langNewBBBSession, $langZoomLongDescription,
           $langBBBLongDescription, $langJitsiLongDescription, $langGoogleMeetLongDescription,
           $langWebexLongDescription, $langMsTeamsLongDescription;

    $tool_content .= "<div class='row extapp'><div class='col-sm-12'>";

    // If the request comes from session module then we will get the current session id.
    $session_req = "";
    if(isset($_GET['for_session'])){
        $session_req = "&amp;for_session=" . $_GET['for_session'];
    }

    $descriptions = [
        'bbb' => ['BigBlueButton', $langBBBLongDescription],
        'jitsi' => ['Jitsi', $langJitsiLongDescription],
        'googlemeet' => ['Google Meet', $langGoogleMeetLongDescription],
        'zoom' => ['Zoom', $langZoomLongDescription],
        'webex' => ['Webex', $langWebexLongDescription],
        'microsoftteams' => ['Microsoft Teams', $langMsTeamsLongDescription]
    ];
    foreach (get_enabled_tc_services() as $name) {
        $icon = $name == 'bbb'? 'bigbluebutton': $name;
        $title = q($descriptions[$name][0]);
        $description = $descriptions[$name][1];
        if (is_active_tc_server($name, $course_id)) {
            $tool_content .= "
                <div class='table-responsive'><table class='table-default dataTable no-footer extapp-table mb-3 border-0'>
                  <tr>
                    <td>
                      <div>
                        <img height='50' width='89' src='{$urlAppend}resources/icons/$icon.png' alt=''>
                        $title
                      </div>
                    </td>
                    <td>
                        <div class='d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                            <span>$description</span>
                            <span><a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;add=1$session_req&amp;tc_type=$name' class='btn submitAdminBtn'>$langNewBBBSession</a></span>
                        </div>
                    </td>
                  </tr>
                </table></div>";
        }
    }
    $tool_content .= "</div></div>";

    return $tool_content;
}


/**
 * @brief form for new / edit tc session
 */
function tc_session_form($session_id = 0, $tc_type = 'bbb') {

    global $course_id, $uid, $tool_content, $course_code,
        $langUnitDescr, $langStart, $langVisible, $langInvisible,
        $langNewBBBSessionStatus, $langBBBSessionAvailable, $langBBBMinutesBefore,
        $start_session, $BBBEndDate, $langAnnouncements, $langBBBAnnDisplay,
        $langTitle, $langNo, $langYes, $langSubmit,
        $langBBBNotifyUsers, $langBBBNotifyExternalUsers, $langBBBSessionMaxUsers,
        $langAllUsers, $langParticipants, $langBBBRecord,
        $langBBBSessionSuggestedUsers, $langBBBSessionSuggestedUsers2,
        $langBBBAlertTitle, $langBBBAlertMaxParticipants,
        $langNewBBBSessionEnd, $langBBBEndHelpBlock, $langBBBExternalUsers,
        $langBBBmuteOnStart, $langBBBlockSettingsDisableCam,
        $langBBBlockSettingsDisableMic, $langBBBlockSettingsDisablePrivateChat,
        $langBBBlockSettingsDisablePublicChat, $langBBBlockSettingsDisableNote,
        $langBBBlockSettingsHideUserList, $langBBBwebcamsOnlyForModerator,
        $langBBBMaxPartPerRoom, $langBBBHideParticipants, $langDelete,
        $langInsertUserInfo, $langSurnameName, $langProfEmail,
        $langGoToGoogleMeetLinkText, $langLink, $langGoToGoogleMeetLink,
        $langGoToMicrosoftTeamsLink, $langGoToMicrosoftTeamsLinkText,
        $langGoToZoomLink, $langGoToZoomLinkText, $langZoomUserNotRegistered, $langGoToWebexLinkText,
        $langGoToWebexLink, $urlServer, $langZoomUserNotFound, $langImgFormsDes,
        $langSelect, $langForm, $langOpenNewTab, $langBasicItems, $langTcBasicInfo,
        $langWorkDates, $langTcScheduleInfo, $langTcSettings, $langTcSettingsInfo,
        $langTcParticipantsInfo, $langTcExternalUsersInfo, $langTcBBBOptions, $langTcBBBOptionsInfo,
        $langWebexMeetingInfo, $langWebexDurationInfo, $langWebexEndInPast;

    $BBBEndDate = Session::has('BBBEndDate') ? Session::get('BBBEndDate') : "";
    $enableEndDate = Session::has('enableEndDate') ? Session::get('enableEndDate') : ($BBBEndDate ? 1 : 0);

    $c = Database::get()->querySingle("SELECT COUNT(*) AS count FROM course_user WHERE course_id=(SELECT id FROM course WHERE code=?s)",$course_code)->count;
    if ($c > 80) {
        $c = floor($c/2); // If more than 80 course users, we suggest 50% of them
    }
    $bbb_max_part_per_room = get_config('bbb_max_part_per_room', 0);
    if (!empty($bbb_max_part_per_room) and ($c > $bbb_max_part_per_room)) {
        $c = $bbb_max_part_per_room;
        $bbb_max_part_per_room_limit = true;
    }

    if (isset($_GET['for_session'])) {
        $for_session_module = intval($_GET['for_session']);
    } else {
        $for_session_module = 0;
    }

    if ($session_id > 0 ) { // edit existing TC session
        $row = Database::get()->querySingle("SELECT * FROM tc_session WHERE id = ?d", $session_id);
        $status = ($row->active == 1 ? 1 : 0);
        $record = $row->record == "true";
        $data_external_users = [];
        $unlock_interval = $row->unlock_interval;
        $r_group = explode(",",$row->participants);
        $start_date = DateTime::createFromFormat('Y-m-d H:i:s', $row->start_date);
        $start_session = q($start_date->format('d-m-Y H:i'));
        if ($row->end_date) {
            $end_date = DateTime::createFromFormat('Y-m-d H:i:s', $row->end_date);
            $BBBEndDate = $end_date->format('d-m-Y H:i');
        } else {
            $end_date = null;
            $BBBEndDate = NULL;
        }
        $enableEndDate = Session::has('BBBEndDate') ? Session::get('BBBEndDate') : ($BBBEndDate ? 1 : 0);

        $textarea = rich_text_editor('desc', 4, 20, $row->description, options: array('id' => 'desc'));
        $value_title = q($row->title);
        $value_session_users = $row->sessionUsers;
        $external_users = trim($row->external_users ?? '');
        if ($external_users) {
            if (!($data_external_users = @json_decode($external_users))) {
                $data_external_users = array_map(function ($item) {
                    return [$item, ''];
                }, explode(',', $external_users));
            }
        }
        if (!empty($row->options)) {
            $options = unserialize($row->options);
            $options_show = "show";
        } else {
            $options = NULL;
            $options_show = "";
        }
        $google_meet_link = $microsoft_teams_link = $zoom_link = $webex_link = $row->meeting_id;

        $checked_muteOnStart = isset($options['muteOnStart']) ? 'checked' : '';
        $checked_lockSettingsDisableMic = isset($options['lockSettingsDisableMic']) ? 'checked' : '';
        $checked_lockSettingsDisableCam = isset($options['lockSettingsDisableCam']) ? 'checked' : '';
        $checked_webcamsOnlyForModerator = isset($options['webcamsOnlyForModerator']) ? 'checked' : '';
        $checked_lockSettingsDisablePrivateChat = isset($options['lockSettingsDisablePrivateChat']) ? 'checked' : '';
        $checked_lockSettingsDisablePublicChat = isset($options['lockSettingsDisablePublicChat']) ? 'checked' : '';
        $checked_lockSettingsDisableNote = isset($options['lockSettingsDisableNote']) ? 'checked' : '';
        $checked_lockSettingsHideUserList = isset($options['lockSettingsHideUserList']) ? 'checked' : '';
        $checked_hideParticipants = isset($options['hideParticipants']) ? 'checked' : '';

        $submit_name = 'update_tc_session';
        $submit_id = "<input type=hidden name = 'id' value=" . getIndirectReference($session_id) . ">";
        $meeting_id_input = $row->meeting_id;
    } else { // new TC meeting
        $meeting_id_input = '';
        $status = 1;
        $unlock_interval = '10';
        $r_group = array();
        $start_date = new DateTime;
        $start_session = $start_date->format('d-m-Y H:i');
        $end_date = new DateTime;
        $BBBEndDate = $end_date->format('d-m-Y H:i');
        $textarea = rich_text_editor('desc', 4, 20, '', options: array('id' => 'desc'));
        $value_title = '';
        if ($tc_type == 'jitsi') {
            $value_session_users = 30; // jitsi recommended value
        } else {
            $value_session_users = $c;
        }
        $data_external_users = [];
        $submit_name = 'new_tc_session';
        $submit_id = '';
        $google_meet_link = $zoom_link = $webex_link = $microsoft_teams_link = '';
        $record = get_config('bbb_recording', 1);
        $checked_muteOnStart = get_config('bbb_muteOnStart', 0) ? 'checked' : '';
        $checked_lockSettingsDisableMic = get_config('bbb_DisableMic', 0) ? 'checked' : '';
        $checked_lockSettingsDisableCam = get_config('bbb_DisableCam', 0) ? 'checked' : '';
        $checked_webcamsOnlyForModerator = get_config('bbb_webcamsOnlyForModerator', 0) ? 'checked' : '';
        $checked_lockSettingsDisablePrivateChat = get_config('bbb_DisablePrivateChat', 0) ? 'checked' : '';
        $checked_lockSettingsDisablePublicChat = get_config('bbb_DisablePublicChat', 0) ? 'checked' : '';
        $checked_lockSettingsDisableNote = get_config('bbb_DisableNote', 0) ? 'checked' : '';
        $checked_lockSettingsHideUserList = get_config('bbb_HideUserList', 0) ? 'checked' : '';
        $checked_hideParticipants = get_config('bbb_hideParticipants', 0) ? 'checked' : '';
        if (!empty($checked_muteOnStart) or !empty($checked_lockSettingsDisableMic) or
           !empty($checked_lockSettingsDisableCam) or !empty($checked_webcamsOnlyForModerator) or
           !empty($checked_lockSettingsDisablePrivateChat) or !empty($checked_lockSettingsDisablePublicChat) or
           !empty($checked_lockSettingsDisableNote) or !empty($checked_lockSettingsHideUserList) or
           !empty($checked_hideParticipants)) {
            $options_show = "show";
        } else {
            $options_show = "";
        }
    }

    switch ($tc_type) {
        case 'jitsi':
        case 'googlemeet':
        case 'zoom':
        case 'webex':
        case 'microsoftteams':
            $sql = Database::get()->querySingle("SELECT id, hostname FROM tc_servers WHERE `type` = ?s AND enabled = 'true'", $tc_type);
            $server_id = $sql->id;
            $hostname = $sql->hostname;
            break;
        case 'bbb':
            $server_id = Database::get()->querySingle("SELECT id FROM tc_servers WHERE `type` = 'bbb'
                                                AND enabled = 'true' ORDER BY FIELD(enable_recordings, 'true', 'false'), weight ASC LIMIT 1")->id;
            break;
        default:
            return;
    }

    // Is this a session whose meeting is managed via the Webex API?
    $webex_api = $tc_type == 'webex' && ($session_id > 0 ? is_webex_api_session($row) : webex_api_enabled());
    $webex_host = '';
    if ($webex_api) {
        if ($session_id > 0) {
            $webex_host = webex_session_options($row)['webexHost'] ?? '';
        } else {
            $webex_host = require_webex_host_email($uid);
            $record = false;
            $BBBEndDate = (clone $start_date)->modify('+1 hour')->format('d-m-Y H:i');
        }
        $posted = Session::get('tc_session_form');
        if ($posted) { // the form was submitted but could not be saved
            $value_title = q($posted['title']);
            $textarea = rich_text_editor('desc', 4, 20, $posted['desc'], options: ['id' => 'desc']);
            $start_session = q($posted['start_session']);
            $BBBEndDate = q($posted['BBBEndDate'] ?? '');
            $unlock_interval = $posted['minutes_before'];
            $status = $posted['status'];
            $record = ($posted['record'] ?? '') == 'true';
            $value_session_users = q($posted['sessionUsers']);
            $r_group = $posted['groups'] ?? [];
            $data_external_users = json_decode($posted['external_users'] ?? '') ?: [];
        }
    }

    if (isset($_GET['choice']) and $_GET['choice'] == 'edit') {
        $disabled = 'disabled';
    } else {
        $disabled = '';
    }

    // accordion section header, same design as the assignment / exercise / course forms
    $accordion_item = function ($id, $icon, $title, $info, $show = '') {
        return "<div class='accordion-item'>
            <h2 class='accordion-header'>
                <button class='accordion-button' type='button' data-bs-toggle='collapse' data-bs-target='#$id'
                        aria-expanded='" . ($show ? 'true' : 'false') . "' aria-controls='$id'>
                    <span class='accordion-icon'><i class='$icon'></i></span>
                    <span class='accordion-title'>
                        <span class='accordion-title-text'>$title</span>
                        <small class='accordion-subtitle'>$info</small>
                    </span>
                </button>
            </h2>
            <div id='$id' class='accordion-collapse collapse $show'>
                <div class='accordion-body'>";
    };
    $accordion_item_end = "</div></div></div>";

    $tool_content .= "
    <style>
        #tcAccordion .accordion-button.accordion-button-static { cursor: default; }
        #tcAccordion .accordion-button.accordion-button-static::after { display: none !important; content: none !important; }
    </style>
    <div class='d-lg-flex gap-4 mt-4'>
    <div class='flex-grow-1'><div class='form-wrapper form-edit rounded' style='padding: 0px !important; border: 0px !important; background-color: transparent !important;'>
        <form class='form-horizontal' role='form' name='sessionForm' action='$_SERVER[SCRIPT_NAME]?course=$course_code&tc_type=$tc_type&for_session_module=$for_session_module' method='post' >
        <fieldset><legend class='mb-0' aria-label='$langForm'></legend>
        <div class='accordion exercise-accordion' id='tcAccordion'>
        <div class='accordion-item'>
            <h2 class='accordion-header'>
                <button class='accordion-button accordion-button-static' type='button' tabindex='-1'>
                    <span class='accordion-icon'><i class='fa-solid fa-file-lines'></i></span>
                    <span class='accordion-title'>
                        <span class='accordion-title-text'>$langBasicItems</span>
                        <small class='accordion-subtitle'>$langTcBasicInfo</small>
                    </span>
                </button>
            </h2>
            <div id='tcBasic' class='accordion-collapse'>
                <div class='accordion-body'>";

        if ($tc_type == 'googlemeet') { // google meet
            $tool_content .= "<div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langGoToGoogleMeetLink</span></div>";
            $tool_content .= "<div class='form-group col-sm-12 d-flex justify-content-center'><a class='btn submitAdminBtn' href='https://meet.google.com/' target='_blank' aria-label='$langOpenNewTab'>$langGoToGoogleMeetLinkText</a></div>";

            $tool_content .= "<div class='form-group mb-4'>
                <label for='title_id' class='col-12 control-label-notes'>$langLink:</label>
                <div class='col-12'>
                    <input id='title_id' class='form-control' type='text' name='google_meet_link' value='$google_meet_link' placeholder='$langLink Google Meet' size='50' $disabled>
                </div>
            </div>";
        }

        if ($tc_type == 'microsoftteams') { // Microsoft Teams
            $tool_content .= "<div class='alert alert-info'>$langGoToMicrosoftTeamsLink</div>";
            $tool_content .= "<div class='form-group col-sm-12 d-flex justify-content-center'><a class='btn submitAdminBtn' href='https://teams.live.com/' target='_blank' aria-label='$langOpenNewTab'>$langGoToMicrosoftTeamsLinkText</a></div>";

            $tool_content .= "<div class='form-group mb-4'>
                            <label for='microsoft_teams_link_id' class='col-sm-12 control-label-notes'>$langLink:</label>
                            <div class='col-sm-12'>
                                <input id='microsoft_teams_link_id' class='form-control' type='text' name='microsoft_teams_link' value='$microsoft_teams_link' placeholder='$langLink Microsoft Teams' size='50' $disabled>
                            </div>
                        </div>";
        }

        if ($tc_type == 'zoom') { // zoom
            $client = new Client();
            $db = Database::get();
            $zoomApiRepo = new Repository($client);
            if ($zoomApiRepo->isEnabled()) {
                $zoomUserRepo = new ZoomUserRepository($client, $zoomApiRepo);
                $user = $db->querySingle("SELECT * FROM `user` WHERE id = " . $uid);

                if (empty($user->email)) {
                    Session::Messages($langZoomUserNotFound, 'alert-warning');
                    redirect_to_home_page("modules/tc/index.php?course=$course_code&zoom_not_registered=1");
                }

                if (!$zoomUserRepo->userExists($user->email)) {
                    Session::Messages("$langZoomUserNotRegistered <strong>" . q($user->email) . "</strong>", 'alert-warning');
                    redirect_to_home_page("modules/tc/index.php?course=$course_code&zoom_not_registered=1");
                }
            } else {
                if (isset($_GET['add'])) {
                    $tool_content .= "<div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langGoToZoomLink</span></div>";
                    $tool_content .= "<div class='form-group col-sm-12 d-flex justify-content-center'><a class='btn submitAdminBtn' href='$hostname' target='_blank' aria-label='$langOpenNewTab'>$langGoToZoomLinkText</a></div>";
                }
                $tool_content .= "<div class='form-group mb-4'>
                    <label for='zoom_link_id' class='col-12 control-label-notes'>$langLink:</label>
                    <div class='col-12'>
                        <input id='zoom_link_id' class='form-control' type='text' name='zoom_link' value='$zoom_link' placeholder='Zoom $langLink' size='50' $disabled>
                    </div>
                </div>";
            }
        }

        if ($webex_api) { // webex, using the API
            $tool_content .= "<div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>" .
                sprintf($langWebexMeetingInfo, '<strong>' . q($webex_host) . '</strong>') . "</span></div>";
        } elseif ($tc_type == 'webex') { // webex, using a link entered by the user
            if (isset($_GET['add'])) {
                $tool_content .= "<div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langGoToWebexLink</span></div>";
                $tool_content .= "<div class='form-group col-sm-12 d-flex justify-content-center'><a class='btn submitAdminBtn' href='$hostname' target='_blank' aria-label='$langOpenNewTab'>$langGoToWebexLinkText</a></div>";
            }
            $tool_content .= "<div class='form-group mb-4'>
                <label for='webex_link_id' class='col-sm-12 control-label-notes'>$langLink:</label>
                <div class='col-12'>
                    <input id='webex_link_id' class='form-control' type='text' name='webex_link' value='$webex_link' placeholder='Webex $langLink' size='50' $disabled>
                </div>
            </div>";
        }

        $tool_content .= "<div class='form-group'>
            <label for='title' class='col-12 control-label-notes'>$langTitle: <span class='asterisk Accent-200-cl'>(*)</span></label>
            <div class='col-12'>
                <input class='form-control' type='text' name='title' id='title' value='$value_title' placeholder='$langTitle' size='50'>
            </div>
        </div>
        <div class='form-group mt-4'>
            <label for='desc' class='col-sm-12 control-label-notes'>$langUnitDescr</label>
            <div class='col-sm-12'>
                $textarea
            </div>
        </div>
        $accordion_item_end
        " . $accordion_item('tcSchedule', 'fa-regular fa-calendar', $langWorkDates, $langTcScheduleInfo, $webex_api ? 'show' : '') . "
        <div class='form-group'>
            <label for='start_session' class='col-sm-12 control-label-notes'>$langStart</label>
            <div class='col-sm-12'>
                <input class='form-control' type='text' name='start_session' id='start_session' value='$start_session'>
            </div>
        </div>";
        if ($webex_api) { // end date is required
            $tool_content .= "<div class='form-group mt-4'>
                <label for='BBBEndDate' class='col-sm-12 control-label-notes'>$langNewBBBSessionEnd <span class='asterisk Accent-200-cl'>(*)</span></label>
                <div class='col-sm-12'>
                    <input type='hidden' name='enableEndDate' value='1'>
                    <input class='form-control' name='BBBEndDate' id='BBBEndDate' type='text' value='$BBBEndDate' aria-describedby='webexDurationInfo' aria-required='true'>
                    <span class='help-block' id='webexDurationInfo'>$langWebexDurationInfo</span>
                </div>
            </div>";
        } else {
            $tool_content .= "<div class='input-append date form-group".(Session::getError('BBBEndDate') ? " has-error" : "")." mt-4' id='enddatepicker' data-date='$BBBEndDate' data-date-format='dd-mm-yyyy'>
                <label for='BBBEndDate' class='col-sm-12 control-label-notes'>$langNewBBBSessionEnd</label>
                <div class='col-sm-12'>
                    <div class='input-group'>
                        <span class='input-group-addon'>
                            <label class='label-container' aria-label='$langSelect'>
                            <input class='mt-0' type='checkbox' id='enableEndDate' name='enableEndDate' value='1'".($enableEndDate ? ' checked' : '').">
                            <span class='checkmark'></span></label>
                        </span>
                        <span class='add-on2'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                        <input class='form-control mt-0' name='BBBEndDate' id='BBBEndDate' type='text' value='$BBBEndDate'".($enableEndDate ? '' : ' disabled').">
                    </div>
                    <span class='help-block'>".(Session::hasError('BBBEndDate') ? Session::getError('BBBEndDate') : "&nbsp;&nbsp;&nbsp;<i class='fa fa-share fa-rotate-270'></i> $langBBBEndHelpBlock")."</span>
                </div>
            </div>";
        }
        $tool_content .= "
        <div class='form-group mt-4'>
            <label for='minutes_before' class='col-sm-12 control-label-notes'>$langBBBSessionAvailable</label>
            <div class='col-sm-12'>" . selection(array(10 => '10', 15 => '15', 30 => '30'), 'minutes_before', $unlock_interval, "id='minutes_before'") . "
                $langBBBMinutesBefore
            </div>
        </div>
        $accordion_item_end
        " . $accordion_item('tcSettings', 'fa-solid fa-sliders', $langTcSettings, $langTcSettingsInfo) . "
        <div class='form-group'>
            <div class='col-sm-12 control-label-notes mb-2'>$langNewBBBSessionStatus:</div>
            <div class='col-sm-12'>
                    <div class='radio mb-2'>
                      <label>
                        <input type='radio' id='active_button' name='status' value='1' " . (($status==1) ? "checked" : "") . ">
                        $langVisible
                      </label>
                      <label style='margin-left: 10px;'>
                        <input type='radio' id='inactive_button' name='status' value='0' " . (($status==0) ? "checked" : "") .">
                       $langInvisible
                      </label>
                    </div>
            </div>
        </div>";
        $en_recordings = has_enable_recordings($server_id);
        if ($en_recordings == 'true' && ($tc_type != 'webex' || $webex_api)) {
            $tool_content .= "<div class='form-group mt-4'>
                <div class='col-sm-12 control-label-notes mb-2'>$langBBBRecord</div>
                <div class='col-sm-12'>
                    <div class='radio mb-2'>
                      <label>
                        <input type='radio' id='user_button' name='record' value='true' " . (($record == true) ? 'checked' : '') . ">
                        $langYes
                      </label>
                    </div>
                    <div class='radio mb-2'>
                      <label>
                        <input type='radio' id='group_button' name='record' value='false' " . (($record == false) ? 'checked' : '') . ">
                       $langNo
                      </label>
                    </div>
                </div>
            </div>";
        }
        $tool_content .= "<div class='form-group mt-4'>
            <label for='sessionUsers' class='col-sm-12 control-label-notes'>$langBBBSessionMaxUsers</label>
            <div class='col-sm-12'>
                <input class='form-control' type='number' min='1' pattern='\d+' name='sessionUsers' id='sessionUsers' value='$value_session_users'>";
        if ($tc_type == 'bbb') {
            if (isset($bbb_max_part_per_room_limit)) {
                $tool_content .= " $langBBBMaxPartPerRoom: <strong>$bbb_max_part_per_room</strong>";
            } else {
                $tool_content .= " $langBBBSessionSuggestedUsers: <strong>$c</strong> ($langBBBSessionSuggestedUsers2)";
            }
        } elseif ($tc_type == 'jitsi') {
            $tool_content .= " $langBBBMaxPartPerRoom: <strong>30</strong>";
        }


        $tool_content .= "
            </div>
        </div>
        <div class='form-group mt-4'>
            <div class='col-sm-12 control-label-notes mb-2'>$langAnnouncements</div>
            <div class='col-sm-12'>
                     <div class='checkbox'>
                     <label class='label-container' aria-label='$langSelect'>
                        <input type='checkbox' name='addAnnouncement' value='1'><span class='checkmark'></span>$langBBBAnnDisplay
                      </label>
                    </div>
            </div>
        </div>
        $accordion_item_end";
        $tool_content .= $accordion_item('tcParticipants', 'fa-solid fa-users', $langParticipants, $langTcParticipantsInfo);
        $tool_content .= "<div class='form-group'>
                <label for='select-groups' class='col-sm-12 control-label-notes'>$langParticipants</label>
                <div class='col-sm-12'>
                <select name='groups[]' multiple='multiple' class='form-control' id='select-groups'>";

        if (empty($r_group) or (count($r_group)>=1 and in_array("0", $r_group))) {
            $tool_content .= "<option value='0' selected><h2>$langAllUsers</h2></option>";
        } else {
            $tool_content .= "<option value='0'><h2>$langAllUsers</h2></option>";
        }

        // select available course groups (if exist)
        $res = Database::get()->queryArray("SELECT `group`.`id`,`group`.`name` FROM `group`
                                                    RIGHT JOIN course ON group.course_id=course.id
                                                    WHERE course.code=?s ORDER BY UPPER(NAME)", $course_code);
        foreach ($res as $r) {
            if (isset($r->id)) {
                $tool_content .= "<option value= '_{$r->id}'";
                if (in_array(("_{$r->id}"), $r_group)) {
                    $found_selected = true;
                    $tool_content .= ' selected';
                }
                $tool_content .= ">" . q($r->name) . "</option>";
            }
        }
        //select all users from this course except yourself
        $sql = "SELECT u.id user_id, CONCAT(u.surname,' ', u.givenname) AS name, u.username
                            FROM user u, course_user cu
                            WHERE cu.course_id = ?d
                            AND cu.user_id = u.id
                            AND cu.status != ?d
                            AND u.id != ?d
                            GROUP BY u.id, name, u.username
                            ORDER BY UPPER(u.surname), UPPER(u.givenname)";
        $res = Database::get()->queryArray($sql, $course_id, USER_GUEST, $uid);
        foreach ($res as $r) {
            if (isset($r->user_id)) {
                $tool_content .= "<option value='{$r->user_id}'";
                if (in_array(("$r->user_id"), $r_group)) {
                    $found_selected = true;
                    $tool_content .= ' selected';
                }
                $tool_content .= ">" . q($r->name) . " (".q($r->username).")</option>";
            }
        }

        $tool_content .= "</select>
                </div>
            </div>";


        $tool_content .= "<div class='form-group mt-4'>
            <div class='col-sm-10 col-sm-offset-2'>
                     <div class='checkbox'>
                     <label class='label-container' aria-label='$langSelect'>
                        <input type='checkbox' name='notifyUsers' value='1'><span class='checkmark'></span>$langBBBNotifyUsers
                      </label>
                    </div>
            </div>
        </div>
        $accordion_item_end
        " . $accordion_item('tcExternalUsers', 'fa-solid fa-user-plus', $langBBBExternalUsers, $langTcExternalUsersInfo) . "
        <div class='form-group'>
            <div class='col-sm-12 control-label-notes'>$langBBBExternalUsers:</div>
            <div class='col-sm-12'>
                <table id='user-list' class='table'>
                    <thead>
                        <tr>
                            <th  class='col-sm-1'>$langSelect</th>
                            <th  class='col-sm-5'>$langProfEmail</th>
                            <th  class='col-sm-4'>$langSurnameName</th>
                            <th  class='col-sm-1'>$langLink</th>
                            <th  class='col-sm-1'>$langDelete</th>
                        </tr>
                    </thead>
                    <tbody>

                    </tbody>
                </table>
                <input id='external_users' name='external_users' type='hidden' value=''>
                <input id='mailinglist' name='mailinglist' type='hidden' value=''>
                <input id='meeting_id_input' name='meeting_id_input' type='hidden' value='$meeting_id_input'>
            </div>

        </div>

        <div class='form-group mt-4'>
            <div class='col-sm-2'></div>

            <div class='col-sm-12'>
                <div class='form-group mt-4'>
                    <div class='col-sm-12'>
                        <label for='newExtEmail' class='control-label-notes'>$langProfEmail:</label>
                    </div>

                    <div class='col-sm-12'>
                        <input class='form-control' type='text' name='newExtEmail' id='newExtEmail' size='10'>
                    </div>
                </div>

                <div class='form-group mt-4'>
                    <div class='col-sm-12'>
                        <label for='newExtName' class='control-label-notes'>$langSurnameName:</label>
                    </div>
                    <div class='col-sm-12'>
                        <input class='form-control' type='text' name='newExtName' id='newExtName' size='10'>
                    </div>
                </div>

                <div class='form-group mt-4'>
                    <div class='col-sm-6'>
                        <div class='btn btn-primary newExtUserAdd'>
                            $langInsertUserInfo
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <div class='form-group mt-4'>
            <div class='col-sm-10 col-sm-offset-2'>
                     <div class='checkbox'>
                     <label class='label-container' aria-label='$langSelect'>
                        <input type='checkbox' name='notifyExternalUsers' value='1'><span class='checkmark'></span>$langBBBNotifyExternalUsers
                      </label>
                    </div>
            </div>
        </div>
        $accordion_item_end";
    // bbb specific additional options
    if ($tc_type == 'bbb') {
        $tool_content .= $accordion_item('MoreInfo', 'fa-solid fa-video', $langTcBBBOptions, $langTcBBBOptionsInfo, $options_show) . "
                            <div class='form-group'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='muteOnStart' $checked_muteOnStart value='1'><span class='checkmark'></span>$langBBBmuteOnStart
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='lockSettingsDisableMic' $checked_lockSettingsDisableMic value='1'><span class='checkmark'></span>$langBBBlockSettingsDisableMic
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='lockSettingsDisableCam' $checked_lockSettingsDisableCam value='1'><span class='checkmark'></span>$langBBBlockSettingsDisableCam
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='webcamsOnlyForModerator' $checked_webcamsOnlyForModerator value='1'><span class='checkmark'></span>$langBBBwebcamsOnlyForModerator
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='lockSettingsDisablePrivateChat' $checked_lockSettingsDisablePrivateChat value='1'><span class='checkmark'></span>$langBBBlockSettingsDisablePrivateChat
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='lockSettingsDisablePublicChat' $checked_lockSettingsDisablePublicChat value='1'><span class='checkmark'></span>$langBBBlockSettingsDisablePublicChat
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='lockSettingsDisableNote' $checked_lockSettingsDisableNote value='1'><span class='checkmark'></span>$langBBBlockSettingsDisableNote
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                         <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='lockSettingsHideUserList' $checked_lockSettingsHideUserList value='1'><span class='checkmark'></span>$langBBBlockSettingsHideUserList
                                          </label>
                                        </div>
                                </div>
                            </div>
                            <div class='form-group mt-4'>
                                <div class='col-sm-10 col-sm-offset-2'>
                                     <div class='checkbox'>
                                         <label class='label-container' aria-label='$langSelect'>
                                            <input type='checkbox' name='hideParticipants' $checked_hideParticipants value='1'><span class='checkmark'></span>$langBBBHideParticipants
                                         </label>
                                    </div>
                                </div>
                            </div>
                        $accordion_item_end
                        ";
        }

    $tool_content .= "
        </div>
        $submit_id
        <div class='form-group mt-5'>
            <div class='col-sm-10 col-sm-offset-2'>
                <input class='btn btn-primary' type='submit' name='$submit_name' value='$langSubmit'>
            </div>
        </div>
        </fieldset>
         ". generate_csrf_token_form_field() ."
        </form></div></div>
        <div class='d-none d-lg-block'>
                    <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
                </div></div>";

    $tool_content .= "<script type='text/javascript'>
        //<![CDATA[
            var chkValidator  = new Validator('sessionForm');
            chkValidator.addValidation('title', 'req', '".js_escape($langBBBAlertTitle)."');
            chkValidator.addValidation('sessionUsers', 'req', '".js_escape($langBBBAlertMaxParticipants)."');
            chkValidator.addValidation('sessionUsers', 'numeric', '".js_escape($langBBBAlertMaxParticipants)."');

            " . ($webex_api ? "
            // Webex limits: the end date is required and the duration is limited
            (function () {
                const parseDate = function (value) {
                    const m = /^(\d{1,2})-(\d{1,2})-(\d{4}) (\d{1,2}):(\d{2})\$/.exec(value.trim());
                    return m ? new Date(m[3], m[2] - 1, m[1], m[4], m[5]) : null;
                };
                const formatDate = function (date) {
                    const pad = n => String(n).padStart(2, '0');
                    return pad(date.getDate()) + '-' + pad(date.getMonth() + 1) + '-' + date.getFullYear() +
                        ' ' + pad(date.getHours()) + ':' + pad(date.getMinutes());
                };
                const startInput = $('#start_session'), endInput = $('#BBBEndDate');
                let start = parseDate(startInput.val());
                // keep the duration when the start changes
                startInput.on('change', function () {
                    const newStart = parseDate(startInput.val()), end = parseDate(endInput.val());
                    if (newStart && start && end && end > start) {
                        endInput.val(formatDate(new Date(end.getTime() + (newStart - start))));
                        endInput.datetimepicker('update');
                    }
                    start = newStart || start;
                });
                chkValidator.addAddnlValidationFunction(function () {
                    const from = parseDate(startInput.val()), to = parseDate(endInput.val());
                    const minutes = from && to ? (to - from) / 60000 : 0;
                    let message = '';
                    if (minutes < " . WebexRepository::MIN_DURATION . " || minutes > " . WebexRepository::MAX_DURATION . ") {
                        message = '" . js_escape($langWebexDurationInfo) . "';
                    } else if (" . ($session_id > 0 ? 'false' : 'to <= new Date()') . ") {
                        message = '" . js_escape($langWebexEndInPast) . "';
                    }
                    if (message) {
                        $('#tcSchedule').collapse('show');
                        alert(message);
                        return false;
                    }
                    return true;
                });
            })();
            " : '') . "

            // Set input with id #external_users with user data from sql
            let usrDataArray = " . json_encode($data_external_users) . ";
            if (usrDataArray.length > 0) {
                usrDataArray.forEach((element, index) => {
                    let newRow = $('<tr data-id=\"'+index+'\">');
                    let checkboxCell = $('<td class=\"col-sm-1 text-center\">').html('<div class=\"checkbox\"><label class=\"label-container\"><input type=\"checkbox\" onclick=\"mailList(this)\" class=\"checkbox_extUsers\" id=\"user-' + index + '\"><span class=\"checkmark\"></span></label></div>');
                    let emailCell = $('<td class=\"col-sm-5\">').html('<strong class=\"usermail\">'+element[0]+'</strong>');
                    let nameCell = $('<td class=\"col-sm-4\">').html('<strong class=\"username\">'+element[1]+'</strong>');
                    let copyCell = $('<td class=\"col-sm-1\">').html('<i class=\"fa fa-copy\" onclick=\"copyLinkToClipboard(this)\" data-url=\"$urlServer\"></i>');
                    let deleteCell = $('<td class=\"col-sm-1\">')
                        .html('<span><i onclick=\"deleteUserRow(this)\" class=\"fa fa-times Accent-200-cl\"></i></span>')
                        .find('i.fa-times').data('email', element[0]);
                    newRow.append(checkboxCell, emailCell, nameCell, copyCell, deleteCell);
                    $('#user-list').append(newRow);
                });
                $('#external_users').val(JSON.stringify(usrDataArray));
            }

            // function delete row and remove from usrDataArray on click
            function deleteUserRow(spanElement) {
                let email = $(spanElement).data('email');
                usrDataArray = usrDataArray.filter(subarray => subarray[0] !== email);
                $('#external_users').val(JSON.stringify(usrDataArray));
                $(spanElement).closest('tr').remove();
            }

            // Check if mail is valid
            function isValidEmail(email) {
                var emailPattern = /^[\+a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,4}$/;
                return emailPattern.test(email);
            }

            // function for creating url and copy to clipboard
            function copyLinkToClipboard(element) {
                let meeting_id = $('#meeting_id_input').val();

                if (meeting_id.length > 0) {
                    let usermailElement = $(element).closest('tr').find('.usermail');
                    let email = usermailElement.text();
                    let urlServer = '$urlServer';
                    let course_code = '$course_code';
                    let copyUrl = urlServer +'modules/tc/ext.php?course='+course_code+'&meeting_id='+meeting_id+ '&username='+email;

                    var tempInput = $('<input>');
                    $('body').append(tempInput);
                    tempInput.val(copyUrl).select();
                    document.execCommand('copy');
                    tempInput.remove();
                    alert('URL copied to clipboard')
                } else {
                    alert('Save first');
                }
            }

            //function for adding/removing to mail list
            function mailList(checkbox) {

              let email = $(checkbox).closest('tr').find('.usermail').text().trim();
              let mailingListInput = $('#mailinglist');

              let currentEmails = mailingListInput.val().split(',');
              let index = currentEmails.indexOf(email);

              if (checkbox.checked) {
                // Add email
                if (index === -1) {
                  currentEmails.push(email);
                }
              } else {
                // Remove email
                if (index !== -1) {
                  currentEmails.splice(index, 1);
                }
              }

              mailingListInput.val(currentEmails.filter(email => email !== '').join(','));
            }

            $(function () {

                // Open the accordion section that contains a validation error
                const \$errorPanel = $('#tcAccordion .accordion-collapse').has('.has-error').first();
                if (\$errorPanel.length) {
                    \$errorPanel.addClass('show');
                    $('[data-bs-target=\"#' + \$errorPanel.attr('id') + '\"]').attr('aria-expanded', 'true');
                }

                $('#newExtEmail, #newExtName').on('keypress', function(event) {
                    if (event.keyCode === 13) {
                        event.preventDefault();
                        $('.newExtUserAdd').click();
                    }
                });

                let userData = [];

                $('.newExtUserAdd').click(function() {

                    let userEmail = $('#newExtEmail').val();
                    let userName = $('#newExtName').val();

                    if (userEmail !== '') {
                        let emailExists = false;
                        $('#user-list tbody tr').each(function() {
                            let existingEmail = $(this).find('.usermail').text();
                            if (existingEmail === userEmail) {
                              emailExists = true;
                              return false;
                            }
                        });

                        if (emailExists) {
                            alert('Email already exists.');
                        } else {
                            if (isValidEmail(userEmail)) {

                                // push new mail and name to usrDataArray, then change #external_users
                                usrDataArray.push([userEmail, userName])
                                $('#external_users').val(JSON.stringify(usrDataArray));

                                let lastRow = $('#user-list tbody tr:last-child');
                                let lastRowId = lastRow.data('id');
                                let newId = lastRowId + 1;

                                let newRow = $('<tr data-id=\"'+newId+'\">');

                                let checkboxCell = $('<td class=\"col-sm-1 text-center\">').html('<div class=\"checkbox\"><label class=\"label-container\"><input type=\"checkbox\" onclick=\"mailList(this)\" class=\"checkbox_extUsers\" id=\"user-' + newId + '\" checked><span class=\"checkmark\"></span></label></div>');
                                let emailCell = $('<td class=\"col-sm-5\">').html('<strong class=\"usermail\">' + userEmail + '</strong>');
                                let nameCell = $('<td class=\"col-sm-4\">').html('<strong class=\"username\">' + userName + '</strong>');
                                let copyCell = $('<td class=\"col-sm-4\">').html('<i class=\"fa fa-copy\" onclick=\"copyLinkToClipboard(this)\" data-url=\"$course_code\"></i>');
                                let deleteCell = $('<td class=\"col-sm-1\">').html('<span><i onclick=\"deleteUserRow(this)\" data-email=\"'+userEmail+'\" class=\"fa fa-times Accent-200-cl\"></i></span>');

                                newRow.append(checkboxCell, emailCell, nameCell, copyCell, deleteCell);
                                $('#user-list tbody').append(newRow);
                                $('#newExtEmail').val('');
                                $('#newExtName').val('');

                                let mailingListInput = $('#mailinglist');
                                let currentEmails = mailingListInput.val().split(',');
                                currentEmails.push(userEmail);
                                currentEmails = currentEmails.filter(email => email.trim() !== '');
                                let updatedMailingList = currentEmails.join(',');
                                mailingListInput.val(updatedMailingList);

                            } else {
                              alert('email \"' + userEmail + '\" is not valid');
                            }
                        }
                    } else {
                        alert('Email is required');
                    }
                });

            });

        //]]></script>";
}

function show_zoom_registration() {
    global $tool_content, $course_code, $urlServer, $langRegistration;

    $registrationUrl = $urlServer . 'modules/tc/index.php?course=' . $course_code . '&register_zoom_user=1';

    $tool_content .= "  <div class='row'>
                            <div class='col-xs-12'>
                                <div class='panel panel-default'>
                                    <div class='panel-body'>
                                        <div class='inner-heading'>
                                            <div class='row'>
                                                <div class='col-sm-7'>
                                                    <strong>Εγγραφή Χρήστη στην Υπηρεσία UoA Zoom</strong>
                                                </div>
                                            </div>
                                        </div>
                                        <div class='res-table-wrapper'>
                                            <div class='row res-table-row'>
                                                <div class='col-sm-12'>
                                                    <div style='margin-top: 5px;'>
                                                        <span>Resister new or existing zoom user under the uoa zoom account.</span>
                                                        <div class='row'>
                                                            <a href='$registrationUrl' class='btn btn-success' style='margin: 20px'>$langRegistration</a>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>";
}

function register_zoom_user()
{
    global $uid, $course_code, $langZoomSuccessRegister;

    $client = new Client();
    $zoomUser = new ZoomUser(new ZoomUserRepository($client, new Repository($client)));
    $eclassUser = Database::get()->querySingle("SELECT * FROM `user` WHERE id = " . $uid);
    $zoomUser->create($eclassUser);
    Session::Messages($langZoomSuccessRegister, 'alert-success');
    redirect_to_home_page("modules/tc/index.php?course=$course_code");
}

/**
 * @brief check if the Zoom meeting of a session was created via the Zoom API.
 * Otherwise `meeting_id` is the meeting link entered by the user.
 * @param object $session tc_session row
 * @return bool
 */
function is_zoom_api_session($session): bool
{
    return ctype_digit((string) $session->meeting_id) && !empty($session->options);
}

/**
 * @brief get the link by which participants (not hosts) join the Zoom meeting of a session
 * @param string $hostname
 * @param object $session tc_session row
 * @return string
 */
function zoom_participant_link($hostname, $session): string
{
    if (is_zoom_api_session($session)) {
        return rtrim($hostname, '/') . '/j/' . $session->meeting_id . '?pwd=' . $session->mod_pw;
    }
    return $session->meeting_id;
}

/**
 * @brief get a Zoom API client for a session, if its meeting can be managed via the API
 * @param object $session tc_session row
 * @return Repository|null
 */
function zoom_session_repository($session): ?Repository
{
    if (!$session || !is_zoom_api_session($session)) {
        return null;
    }
    $server = Database::get()->querySingle("SELECT `type` FROM tc_servers WHERE id = ?d", $session->running_at);
    if (!$server || $server->type != 'zoom') {
        return null;
    }
    $repository = new Repository(new Client());
    return $repository->isEnabled() ? $repository : null;
}

/**
 * @brief apply the changes of a session to its Zoom meeting. Does nothing for other session types.
 * @param object $session tc_session row, as it was before the update
 * @param array $new_values any of title, description, start_date, record
 * @return bool false if Zoom could not be updated
 */
function update_zoom_meeting($session, $new_values): bool
{
    $repository = zoom_session_repository($session);
    if (!$repository) {
        return true;
    }
    $changes = [];
    foreach ($new_values as $field => $value) {
        $old_value = $session->$field;
        if ($field == 'start_date') {
            $changed = strtotime((string) $value) != strtotime((string) $old_value);
        } else {
            $changed = (string) $value !== (string) $old_value;
        }
        if ($changed) {
            $changes[$field] = $value;
        }
    }
    if (!$changes) {
        return true;
    }
    try {
        $repository->updateMeeting($session->meeting_id, $changes);
        return true;
    } catch (Exception $e) {
        error_log("Zoom API: update of meeting $session->meeting_id failed: " . $e->getMessage());
        return false;
    }
}

/**
 * @brief delete the Zoom meeting of a session. Does nothing for other session types.
 * @param object $session tc_session row
 * @return bool false if the meeting could not be deleted from Zoom
 */
function delete_zoom_meeting($session): bool
{
    $repository = zoom_session_repository($session);
    if (!$repository) {
        return true;
    }
    try {
        $repository->deleteMeeting($session->meeting_id);
        return true;
    } catch (Exception $e) {
        error_log("Zoom API: deletion of meeting $session->meeting_id failed: " . $e->getMessage());
        return false;
    }
}

/**
 * @brief check if new Webex sessions are created via the Webex API
 * @return bool
 */
function webex_api_enabled(): bool
{
    return (new WebexRepository(new Client()))->isEnabled();
}

/**
 * @brief check if the Webex meeting of a session was created via the Webex API.
 * Otherwise `meeting_id` is the meeting link entered by the user.
 * @param object $session tc_session row
 * @return bool
 */
function is_webex_api_session($session): bool
{
    return preg_match('/^[0-9a-f]{32}$/', (string) $session->meeting_id)
        && isset(webex_session_options($session)['webexHost']);
}

/**
 * @brief get the details of a meeting created via the Webex API
 * @param object $session tc_session row
 * @return array webexHost: e-mail of the host, webexHostUid: their user id, webexLink: generic link of the meeting
 */
function webex_session_options($session): array
{
    $options = $session->options ? @unserialize($session->options, ['allowed_classes' => false]) : [];
    return is_array($options) ? $options : [];
}

/**
 * @brief get the e-mail by which a user is known to Webex, or redirect with an error message if it can't be used
 * @param int $user_id
 * @param string $error_path page to redirect to, by default the list of sessions
 * @return string
 */
function require_webex_host_email($user_id, $error_path = ''): string
{
    global $course_code, $urlAppend, $langWebexNoEmail, $langWebexEmailNotVerified;

    $email = uid_to_email($user_id);
    if (!$email) {
        $error = $langWebexNoEmail;
    } elseif (get_config('email_verification_required') && get_mail_ver_status($user_id) != EMAIL_VERIFIED) {
        // otherwise they could create meetings in the name of someone else
        $error = sprintf($langWebexEmailNotVerified, '<strong>' . q($email) . '</strong>',
            "{$urlAppend}modules/auth/mail_verify_change.php?from_profile=true");
    } else {
        return $email;
    }
    Session::Messages($error, 'alert-warning');
    redirect_to_home_page($error_path ?: "modules/tc/index.php?course=$course_code");
}

/**
 * @brief create a Webex meeting hosted by a user
 * @param int $user_id
 * @param string $host_email as returned by require_webex_host_email()
 * @param array $values title, description, start_date, end_date, record of the session
 * @return array values for fields meeting_id, mod_pw and options of table tc_session
 * @throws Exception with an error message to display (HTML)
 */
function create_webex_meeting($user_id, $host_email, $values): array
{
    global $langWebexHostNotFound, $langWebexCreateMeetingError;

    $error = webex_dates_error($values['start_date'], $values['end_date'], true);
    if ($error) {
        throw new Exception($error);
    }
    try {
        $meeting = (new WebexRepository(new Client()))->createMeeting($host_email, $values);
    } catch (Exception $e) {
        error_log('Webex API: creation of meeting failed: ' . $e->getMessage());
        throw new Exception($e->getCode() == 404 ?
            sprintf($langWebexHostNotFound, '<strong>' . q($host_email) . '</strong>') :
            $langWebexCreateMeetingError . ' ' . q($e->getMessage()));
    }
    return [$meeting->id, $meeting->password ?? '', serialize([
        'webexHost' => $host_email,
        'webexHostUid' => $user_id,
        'webexLink' => $meeting->webLink ?? ''])];
}

/**
 * @brief check the dates of a session against the limits of Webex meetings
 * @param string|null $start_date
 * @param string|null $end_date
 * @param bool $is_new
 * @return string error message, empty if they are valid
 */
function webex_dates_error($start_date, $end_date, $is_new): string
{
    global $langWebexDurationInfo, $langWebexEndInPast;

    $minutes = $end_date ? (strtotime($end_date) - strtotime($start_date)) / 60 : 0;
    if ($minutes < WebexRepository::MIN_DURATION || $minutes > WebexRepository::MAX_DURATION) {
        return $langWebexDurationInfo;
    }
    return $is_new && strtotime($end_date) <= time() ? $langWebexEndInPast : '';
}

/**
 * @brief return to the session form with an error message, keeping the submitted data
 * @param string $error
 * @param string $form_params
 */
function redirect_to_webex_form($error, $form_params)
{
    global $course_code;

    Session::Messages($error, 'alert-danger');
    Session::flash('tc_session_form', $_POST);
    redirect_to_home_page("modules/tc/index.php?course=$course_code&tc_type=webex&$form_params");
}

/**
 * @brief apply the changes of a session to its Webex meeting. Does nothing for other session types.
 * @param object $session tc_session row, as it was before the update
 * @param array $new_values any of title, description, start_date, end_date, record
 * @return bool false if Webex could not be updated
 */
function update_webex_meeting($session, $new_values): bool
{
    if (!$session || !is_webex_api_session($session)) {
        return true;
    }
    $values = [];
    $changed = false;
    foreach (['title', 'description', 'start_date', 'end_date', 'record'] as $field) {
        $values[$field] = $old_value = (string) $session->$field;
        if (array_key_exists($field, $new_values)) {
            $values[$field] = (string) $new_values[$field];
            if (str_ends_with($field, '_date')) {
                $changed = $changed || strtotime($values[$field]) != strtotime($old_value);
            } else {
                $changed = $changed || $values[$field] !== $old_value;
            }
        }
    }
    if (!$changed || strtotime($values['end_date']) <= time()) { // a session in the past can't be joined anyway
        return true;
    }
    if ($session->id_session) { // the Sessions module stores titles as HTML
        $values['title'] = html_entity_decode($values['title'], ENT_QUOTES);
    }
    $repository = new WebexRepository(new Client());
    try {
        $repository->updateMeeting($session->meeting_id, webex_session_options($session)['webexHost'], $values);
        return true;
    } catch (Exception $e) {
        error_log("Webex API: update of meeting $session->meeting_id failed: " . $e->getMessage());
        return false;
    }
}

/**
 * @brief delete the Webex meeting of a session. Does nothing for other session types.
 * @param object $session tc_session row
 * @return bool false if the meeting could not be deleted from Webex
 */
function delete_webex_meeting($session): bool
{
    if (!$session || !is_webex_api_session($session)) {
        return true;
    }
    delete_webex_attendance_webhook($session);
    $repository = new WebexRepository(new Client());
    try {
        $repository->deleteMeeting($session->meeting_id, webex_session_options($session)['webexHost']);
        return true;
    } catch (Exception $e) {
        error_log("Webex API: deletion of meeting $session->meeting_id failed: " . $e->getMessage());
        return false;
    }
}

/**
 * @brief get a personal link for joining the Webex meeting of a session. The caller must have checked the user's access.
 * @param object $session tc_session row
 * @param string $email
 * @param string $name
 * @param bool $as_host start the meeting or take over the host role. Only for moderators.
 * @return string
 * @throws Exception
 */
function webex_join_link($session, $email, $name, $as_host = false): string
{
    return (new WebexRepository(new Client()))->getJoinLink($session->meeting_id,
        webex_session_options($session)['webexHost'], $session->mod_pw, $email, $name, $as_host);
}

/**
 * @brief message for users who can't get a personal link because of a problem with the Webex API,
 * with the details they need to join without it. The caller must have checked the user's access.
 * @param object $session tc_session row
 * @return string
 */
function webex_join_error_message($session): string
{
    global $langWebexJoinError;

    $link = q(webex_session_options($session)['webexLink'] ?? '');
    return sprintf($langWebexJoinError, "<a href='$link'>$link</a>", '<strong>' . q($session->mod_pw) . '</strong>');
}

/**
 * @brief get the e-mail to give to Webex for a user joining a meeting. Webex requires one, so a neutral address
 * is used if the user has none, or if it isn't verified and so may belong to someone else.
 * @param int $user_id
 * @return string
 */
function webex_participant_email($user_id): string
{
    global $urlServer;

    $email = uid_to_email($user_id);
    if ($email && (!get_config('email_verification_required') || get_mail_ver_status($user_id) == EMAIL_VERIFIED)) {
        return $email;
    }
    return "user$user_id@" . parse_url($urlServer, PHP_URL_HOST);
}

/**
 * @brief record the e-mail given to an external service for a user joining a session,
 * so that the user can be identified in the attendance reported by the service
 * @param object $session tc_session row
 * @param int $user_id
 * @param string $email
 */
function record_tc_join($session, $user_id, $email): void
{
    Database::get()->query("INSERT INTO tc_join (session_id, user_id, email) VALUES (?d, ?d, ?s)
        ON DUPLICATE KEY UPDATE `date` = NOW()", $session->id, $user_id, $email);
}

/**
 * @brief run a function while holding a lock on a session, so that changes of its options don't overwrite each other
 * @param int $session_id
 * @param callable $function called with the tc_session row, as read after acquiring the lock
 * @throws Exception
 */
function with_tc_session_lock($session_id, callable $function): void
{
    Database::get()->withLock("tc_session_$session_id", 20, function () use ($session_id, $function) {
        $session = Database::get()->querySingle("SELECT * FROM tc_session WHERE id = ?d", $session_id);
        if ($session) {
            $function($session);
        }
    });
}

/**
 * @brief store the details of a meeting created via the Webex API
 * @param object $session tc_session row
 * @param array $options as returned by webex_session_options()
 */
function save_webex_session_options($session, array $options): void
{
    $session->options = serialize($options);
    Database::get()->query("UPDATE tc_session SET options = ?s WHERE id = ?d", $session->options, $session->id);
}

/**
 * @brief get the address to which Webex notifies the platform that the meeting of a session has ended.
 * Its token is accepted until WEBEX_ATTENDANCE_GRACE after the end of the session.
 * @param object $session tc_session row
 * @return string
 */
function webex_webhook_url($session): string
{
    global $urlServer;

    return "{$urlServer}modules/tc/webex_webhook.php?id=$session->id&token=" .
        token_generate("webex webhook $session->id", true);
}

/**
 * @brief check the token of a notification sent to webex_webhook_url()
 * @param object $session tc_session row
 * @param string $token
 * @return bool
 */
function is_valid_webex_webhook_token($session, $token): bool
{
    $ts_valid_time = strtotime($session->end_date) + WEBEX_ATTENDANCE_GRACE - hexdec(explode('-', $token)[0]);
    return $ts_valid_time > 0 && token_validate("webex webhook $session->id", $token, $ts_valid_time);
}

/**
 * @brief get the key with which Webex signs the notifications about a session
 * @param object $session tc_session row
 * @return string
 */
function webex_webhook_secret($session): string
{
    return token_generate("webex webhook secret $session->id");
}

/**
 * @brief have Webex notify the platform when the meeting of a session ends, to update its attendance.
 * Does nothing if this has already been done. Failures are only logged.
 * @param object $session tc_session row of a session created via the Webex API
 */
function create_webex_attendance_webhook($session): void
{
    if (isset(webex_session_options($session)['webexWebhook'])) {
        return;
    }
    try {
        with_tc_session_lock($session->id, function ($session) {
            $options = webex_session_options($session);
            if (isset($options['webexWebhook'])) { // created while waiting for the lock
                return;
            }
            $repository = new WebexRepository(new Client());
            $meeting = $repository->getMeeting($session->meeting_id, $options['webexHost']);
            $options['webexMeetingNumber'] = (string) $meeting->meetingNumber;
            $options['webexWebhook'] = $repository->createMeetingEndedWebhook($options['webexMeetingNumber'],
                $options['webexHost'], webex_webhook_url($session), webex_webhook_secret($session));
            save_webex_session_options($session, $options);
        });
    } catch (Exception $e) {
        error_log("Webex API: creation of webhook for meeting $session->meeting_id failed: " . $e->getMessage());
    }
}

/**
 * @brief stop the notifications about the meeting of a session. Failures are only logged.
 * @param object $session tc_session row, with the lock on it held if it continues to exist
 * @return bool false if the webhook could not be deleted
 */
function delete_webex_attendance_webhook($session): bool
{
    $options = webex_session_options($session);
    if (!isset($options['webexWebhook'])) {
        return true;
    }
    try {
        (new WebexRepository(new Client()))->deleteWebhook($options['webexWebhook']);
    } catch (Exception $e) {
        error_log("Webex API: deletion of webhook for meeting $session->meeting_id failed: " . $e->getMessage());
        return false;
    }
    unset($options['webexWebhook']);
    save_webex_session_options($session, $options);
    return true;
}

/**
 * @brief update the attendance of a session from the participants reported by Webex, replacing what was recorded
 * before. Users are identified by the e-mail they were given when joining via the platform; the host also by their own.
 * Participants who can't be identified are left out.
 * @param object $session tc_session row of a session created via the Webex API
 * @param string $instance_id an instance of the meeting to include, even if Webex doesn't list it yet
 * @return bool true if no participant is still in the meeting
 * @throws Exception
 */
function import_webex_attendance($session, $instance_id = ''): bool
{
    require_once 'modules/attendance/functions.php';

    $options = webex_session_options($session);
    $repository = new WebexRepository(new Client());
    $instance_ids = array_column($repository->getMeetingInstances($session->meeting_id, $options['webexHost']), 'id');
    if ($instance_id && !in_array($instance_id, $instance_ids)) {
        $instance_ids[] = $instance_id;
    }
    $participants = [];
    foreach ($instance_ids as $id) {
        $participants = array_merge($participants, $repository->getMeetingParticipants($id, $options['webexHost']));
    }

    $user_ids = []; // e-mail => ids of the users who joined with it
    foreach (Database::get()->queryArray("SELECT user_id, email FROM tc_join WHERE session_id = ?d", $session->id) as $row) {
        $user_ids[mb_strtolower($row->email)][] = $row->user_id;
    }
    $host_email = mb_strtolower($options['webexHost']);
    if (!isset($user_ids[$host_email])) { // the host may have started the meeting from Webex
        $user_ids[$host_email][] = $options['webexHostUid'];
    }

    // a participant is listed once per connection
    $all_left = true;
    $connections = []; // user id => [[joined, left]...] as timestamps
    foreach ($participants as $participant) {
        $joined = strtotime($participant->joinedTime ?? '');
        $left = isset($participant->leftTime) ? strtotime($participant->leftTime) : false;
        if (!$left || ($participant->state ?? '') != 'end') {
            $all_left = false;
            $left = time();
        }
        foreach ($user_ids[mb_strtolower($participant->email ?? '')] ?? [] as $user_id) {
            if ($joined) {
                $connections[$user_id][] = [$joined, max($joined, $left)];
            }
        }
    }

    // total time of each user, without counting simultaneous connections twice
    $attendance = []; // user id => [first joined, last left, seconds]
    foreach ($connections as $user_id => $list) {
        sort($list);
        $seconds = 0;
        [$start, $end] = $list[0];
        foreach ($list as [$joined, $left]) {
            if ($joined > $end) {
                $seconds += $end - $start;
                $start = $joined;
            }
            $end = max($end, $left);
        }
        $attendance[$user_id] = [$list[0][0], $end, $seconds + $end - $start];
    }

    Database::get()->transaction(function () use ($session, $attendance) {
        Database::get()->query("DELETE FROM tc_attendance WHERE meetingid = ?s", $session->meeting_id);
        Database::get()->query("DELETE FROM tc_log WHERE meetingid = ?s", $session->meeting_id);
        foreach ($attendance as $user_id => [$joined, $left, $seconds]) {
            $user = Database::get()->querySingle("SELECT username, CONCAT(surname, ' ', givenname) AS fullname
                FROM user WHERE id = ?d", $user_id);
            if (!$user) {
                continue;
            }
            // as in BBB sessions, where each minute in which a user is present counts
            Database::get()->query("INSERT INTO tc_attendance (meetingid, bbbuserid, totaltime, `date`) VALUES (?s, ?s, ?d, ?t)",
                $session->meeting_id, $user->username, max(1, (int) ceil($seconds / 60)), date('Y-m-d H:i:s', $left));
            Database::get()->query("INSERT INTO tc_log (`date`, meetingid, bbbuserid, fullName, `type`) VALUES (?t, ?s, ?s, ?s, 'webex')",
                date('Y-m-d H:i:s', $joined), $session->meeting_id, $user->username, $user->fullname);
        }
        return Database::TRANSACTION_SUCCESS;
    });
    foreach (array_keys($attendance) as $user_id) {
        update_attendance_book($user_id, $session->id, GRADEBOOK_ACTIVITY_TC);
    }
    return $all_left;
}

/**
 * @brief update the attendance of the Webex sessions that have ended, in case a notification from Webex was missed
 * or came before its reports were complete. Notifications are stopped once everyone has left a session, or
 * WEBEX_ATTENDANCE_GRACE after its end. Failures are only logged.
 * @param int $course_id 0 for the sessions of all courses
 */
function finish_webex_attendance($course_id = 0): void
{
    $sql = "SELECT id FROM tc_session WHERE options LIKE ?s AND end_date < NOW() - INTERVAL ?d SECOND";
    $params = ['%"webexWebhook"%', WEBEX_REPORT_DELAY];
    if ($course_id) {
        $sql .= ' AND course_id = ?d';
        $params[] = $course_id;
    }
    $sessions = Database::get()->queryArray($sql, $params);
    foreach ($sessions as $row) {
        try {
            with_tc_session_lock($row->id, function ($session) {
                if (!isset(webex_session_options($session)['webexWebhook'])) {
                    return;
                }
                $all_left = import_webex_attendance($session);
                if ($all_left || strtotime($session->end_date) + WEBEX_ATTENDANCE_GRACE < time()) {
                    delete_webex_attendance_webhook($session);
                }
            });
        } catch (Exception $e) {
            error_log("Webex API: update of attendance in session $row->id failed: " . $e->getMessage());
        }
    }
}

/**
 * @brief join the Webex meeting of a session created via the API, as the current user.
 * Redirects to Webex, unless the user has to choose how to join.
 *
 * Moderators start the meeting under their own name. If it is already in progress, starting it
 * again takes the host role from whoever has it, so moderators other than its owner are asked first.
 * @param object $session tc_session row
 * @return string page contents
 */
function join_webex_session($session): string
{
    global $course_id, $course_code, $uid, $urlAppend, $langBBBDisabled,
        $langBBBNotStarted, $langBBBHasEnded, $langNoAccessPrivilages, $langWebexInProgress,
        $langWebexJoinAsParticipant, $langWebexJoinAsHost;

    $now = date('Y-m-d H:i:s');
    $can_join = false;
    if ($session->course_id != $course_id || !is_tc_participant($session)) {
        $error = $langNoAccessPrivilages;
    } elseif ($session->active != '1' || !is_active_tc_server('webex', $course_id)) {
        $error = $langBBBDisabled;
    } elseif (date_diff_in_minutes($session->start_date, $now) > $session->unlock_interval) {
        $error = $langBBBNotStarted;
    } elseif ($session->end_date && strtotime($session->end_date) < time()) {
        $error = $langBBBHasEnded;
    } else {
        $can_join = true;
    }
    if (!$can_join) {
        Session::Messages($error, 'alert-danger');
        redirect_to_home_page("modules/tc/index.php?course=$course_code");
    }

    $options = webex_session_options($session);
    $role = $_GET['role'] ?? '';
    try {
        if (!is_tc_moderator($session) || $role == 'participant') {
            $as_host = false;
        } elseif ($role == 'host' || $uid == $options['webexHostUid']) {
            $as_host = true;
        } elseif ((new WebexRepository(new Client()))->isMeetingInProgress($session->meeting_id, $options['webexHost'])) {
            $url = "{$urlAppend}modules/tc/index.php?course=$course_code&amp;choice=do_join&amp;meeting_id=$session->meeting_id&amp;role=";
            return "<div class='col-12'>
                <div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i><span>$langWebexInProgress</span></div>
                <div class='d-flex gap-2 flex-wrap'>
                    <a class='btn submitAdminBtn' href='{$url}participant'>$langWebexJoinAsParticipant</a>
                    <a class='btn cancelAdminBtn' href='{$url}host'>$langWebexJoinAsHost</a>
                </div>
            </div>";
        } else {
            $as_host = true;
        }
        $email = webex_participant_email($uid);
        record_tc_join($session, $uid, $email);
        $link = webex_join_link($session, $email, "$_SESSION[givenname] $_SESSION[surname]", $as_host);
    } catch (Exception $e) {
        error_log("Webex API: joining meeting $session->meeting_id failed: " . $e->getMessage());
        return "<div class='col-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>" .
            webex_join_error_message($session) . "</span></div></div>";
    }
    create_webex_attendance_webhook($session);
    redirect($link);
}

/**
 * @brief check if the current user can moderate a session: they are an editor,
 * or the consultant of the session of the Sessions module it belongs to
 * @param object $session tc_session row
 * @return bool
 */
function is_tc_moderator($session): bool
{
    global $is_editor, $is_consultant, $uid;

    if ($is_editor) {
        return true;
    }
    return $is_consultant && $session->id_session &&
        Database::get()->querySingle("SELECT id FROM mod_session WHERE id = ?d AND course_id = ?d AND creator = ?d",
            $session->id_session, $session->course_id, $uid);
}

/**
 * @brief check if a session is addressed to the current user: they are a moderator,
 * in its participants or in a participating group, or it is for all users
 * @param object $session tc_session row
 * @return bool
 */
function is_tc_participant($session): bool
{
    global $course_code, $uid;

    // Always allow access to editor switched to student view
    if (is_tc_moderator($session) || (isset($_SESSION['student_view']) && $_SESSION['student_view'] == $course_code)) {
        return true;
    }
    $participants = explode(',', $session->participants);
    if (in_array('0', $participants) || in_array("$uid", $participants)) {
        return true;
    }
    $groups = Database::get()->queryArray("SELECT group_id FROM group_members WHERE user_id = ?d", $uid);
    foreach ($groups as $group) {
        if (in_array("_$group->group_id", $participants)) {
            return true;
        }
    }
    return false;
}

/**
 * @brief insert scheduled session data into database
 * @param string $tc_type
 * @param type $title
 * @param type $desc
 * @param type $start_session
 * @param type $BBBEndDate
 * @param type $status
 * @param type $notifyUsers
 * @param type $notifyExternalUsers
 * @param type $addAnnouncement
 * @param type $minutes_before
 * @param type $external_users
 * @param type $record
 * @param type $sessionUsers
 * @param type $options
 * @param type $update // true == add, false == update
 * @param type $session
 */
function add_update_tc_session($tc_type, $title, $desc, $start_session, $BBBEndDate, $status, $notifyUsers, $notifyExternalUsers, $addAnnouncement, $minutes_before, $external_users, $record, $sessionUsers, $options, $update, $session_id = '')
{

    global $langBBBScheduledSession, $langBBBScheduleSessionInfo, $langZoomErrorUserNotFound,
           $langZoomUpdateMeetingError, $langWebexUpdateMeetingError,
           $langBBBScheduleSessionInfo2, $langBBBScheduleSessionInfo3,
           $langBBBScheduleSessionInfoJoin, $langTheU, $langNotFound,
           $langDescription, $course_code, $course_id, $urlServer, $uid, $is_admin;

    $desc = purify($desc);

    // Groups of participants per session
    $r_group = '';
    if (isset($_POST['groups']) and count($_POST['groups']) > 0) {
        if (in_array("0", $_POST['groups'])) {
            $r_group = '0';
        } else {
            foreach ($_POST['groups'] as $group) {
                $r_group .= "$group" .',';
            }
            $r_group = mb_substr($r_group, 0, -1); // remove last `comma` character
        }
    } else {
        $r_group = '0';
    }

    if (isset($update) and $update) { // update existing BBB session
        $old_session = Database::get()->querySingle("SELECT * FROM tc_session WHERE id = ?d", $session_id);
        if ($tc_type == 'zoom' && !empty($old_session->options)) {
            $options = $old_session->options;
        } elseif (is_webex_api_session($old_session)) {
            $options = $old_session->options;
            $error = webex_dates_error($start_session, $BBBEndDate, false);
            if ($error) {
                redirect_to_webex_form($error, 'choice=edit&id=' . getIndirectReference($session_id));
            }
        }

        Database::get()->querySingle("UPDATE tc_session SET title = ?s, description = ?s, start_date = ?t, end_date = ?t,
                                        public = ?s, active = ?s, unlock_interval = ?d, external_users = ?s,
                                        participants = ?s, record = ?s, sessionUsers = ?d, options = ?s WHERE id=?d",
                                $title, $desc, $start_session, $BBBEndDate, 1, $status, $minutes_before,
                                $external_users, $r_group, $record, $sessionUsers, $options, $session_id);

        if (!update_zoom_meeting($old_session, ['title' => $title, 'description' => $desc,
                                                'start_date' => $start_session, 'record' => $record])) {
            Session::Messages($langZoomUpdateMeetingError, 'alert-warning');
        }
        if (!update_webex_meeting($old_session, ['title' => $title, 'description' => $desc, 'record' => $record,
                                                 'start_date' => $start_session, 'end_date' => $BBBEndDate])) {
            Session::Messages($langWebexUpdateMeetingError, 'alert-warning');
        }

        // logging
        Log::record($course_id, MODULE_ID_TC, LOG_MODIFY, array('id' => $session_id,
                                                                'title' => $title,
                                                                'desc' => html2text($desc)));

        $q = Database::get()->querySingle("SELECT meeting_id, title, mod_pw, att_pw FROM tc_session WHERE id = ?d", $session_id);
    } else { // new TC session
        // check if course uses specific tc_server
        $t = Database::get()->querySingle("SELECT tc_servers.id FROM tc_servers JOIN course_external_server
                            ON tc_servers.id = external_server
                            WHERE course_id = ?d
                                AND`type` = ?s
                                AND enabled = 'true'
                            ORDER BY weight
                                ASC", $course_id, $tc_type);
        if ($t) {
            $server_id = $t->id;
        } else { // else course will use default tc_server
            $server_id = Database::get()->querySingle("SELECT id FROM tc_servers WHERE `type` = ?s and enabled = 'true' ORDER BY weight ASC", $tc_type)->id;
        }

        $session_module_id = $_GET['for_session_module'] ?? 0;

        if ($tc_type == 'bbb') {
            $q = Database::get()->query("INSERT INTO tc_session
                SET course_id = ?d,
                    title = ?s,
                    description = ?s,
                    start_date = ?t,
                    end_date = ?t,
                    public = 1,
                    active = ?s,
                    running_at = ?d,
                    meeting_id = ?s,
                    mod_pw = ?s,
                    att_pw = ?s,
                    unlock_interval = ?s,
                    external_users = ?s,
                    participants = ?s,
                    record = ?s,
                    sessionUsers = ?s,
                    options = ?s,
                    id_session = ?d",
                $course_id, $title, $desc, $start_session, $BBBEndDate,
                $status, $server_id,
                generateRandomString(), generateRandomString(), generateRandomString(),
                $minutes_before, $external_users, $r_group, $record, $sessionUsers, $options, $session_module_id);
        } elseif ($tc_type == 'jitsi') {
            $meeting_id = $course_code . "_" . generateRandomString();
            $q = Database::get()->query("INSERT INTO tc_session
                SET course_id = ?d,
                    title = ?s,
                    description = ?s,
                    start_date = ?t,
                    end_date = ?t,
                    public = 1,
                    active = ?s,
                    running_at = ?d,
                    meeting_id = ?s,
                    mod_pw = ?s,
                    att_pw = ?s,
                    unlock_interval = ?s,
                    external_users = ?s,
                    participants = ?s,
                    record = 'false',
                    sessionUsers = ?s",
                $course_id, $title, $desc, $start_session, $BBBEndDate,
                $status, $server_id,
                $meeting_id, '' , '' ,
                $minutes_before, $external_users, $r_group, $sessionUsers);
        } elseif ($tc_type == 'googlemeet') {
            $meeting_id = $options;
            $q = Database::get()->query("INSERT INTO tc_session
                SET course_id = ?d,
                    title = ?s,
                    description = ?s,
                    start_date = ?t,
                    end_date = ?t,
                    public = 1,
                    active = ?s,
                    running_at = ?d,
                    meeting_id = ?s,
                    mod_pw = ?s,
                    att_pw = ?s,
                    unlock_interval = ?s,
                    external_users = ?s,
                    participants = ?s,
                    record = 'false',
                    sessionUsers = ?s",
                $course_id, $title, $desc, $start_session, $BBBEndDate,
                $status, $server_id,
                $meeting_id, '', '' ,
                $minutes_before, $external_users, $r_group, $sessionUsers);
        } elseif ($tc_type == 'microsoftteams') {
            $meeting_id = $options;
            $q = Database::get()->query("INSERT INTO tc_session
                SET course_id = ?d,
                    title = ?s,
                    description = ?s,
                    start_date = ?t,
                    end_date = ?t,
                    public = 1,
                    active = ?s,
                    running_at = ?d,
                    meeting_id = ?s,
                    mod_pw = ?s,
                    att_pw = ?s,
                    unlock_interval = ?s,
                    external_users = ?s,
                    participants = ?s,
                    record = 'false',
                    sessionUsers = ?s",
                $course_id, $title, $desc, $start_session, $BBBEndDate,
                $status, $server_id,
                $meeting_id, '', '' ,
                $minutes_before, $external_users, $r_group, $sessionUsers);
        } elseif ($tc_type == 'zoom') {

            if (!$is_admin && (empty(uid_to_email($uid)) || empty(uid_to_name($uid)))) {
                Session::Messages("$langTheU $langNotFound", 'alert-danger');
                redirect_to_home_page();
            }

            // init zoom repository
            $guzzleClient = new Client();
            $zoomRepo = new Repository($guzzleClient);

            // check if zoom api is enabled
            if ($zoomRepo->isEnabled()) {
                $zoomUserRepo = new ZoomUserRepository($guzzleClient, $zoomRepo);
                $zoomUser = new ZoomUser($zoomUserRepo);
                $zoomUser->get($uid);

            if (empty($zoomUser->id)) {
                Session::Messages($langZoomErrorUserNotFound, 'alert-warning');
                redirect_to_home_page($_SERVER['HTTP_REFERER'], true);
            }

            $zoomMeeting = new Service($zoomRepo, $zoomUser);
            $meeting = $zoomMeeting->create($title , $desc, $start_session, $record);
            $options = serialize($meeting->start_url);

            $q = Database::get()->query("INSERT INTO tc_session
                SET course_id = ?d,
                    title = ?s,
                    description = ?s,
                    start_date = ?t,
                    end_date = ?t,
                    public = 1,
                    active = ?s,
                    running_at = ?d,
                    meeting_id = ?s,
                    mod_pw = ?s,
                    att_pw = ?s,
                    unlock_interval = ?s,
                    external_users = ?s,
                    participants = ?s,
                    record = ?s,
                    sessionUsers = ?s,
                    options = ?s,
                    id_session = ?d",
                $course_id, $title, $desc, $start_session, $BBBEndDate,
                $status, $server_id,
                $meeting->id, $meeting->encrypted_password, '' ,
                $minutes_before, $external_users, $r_group, $record, $sessionUsers, $options, $session_module_id);
            } else {
                $meeting_id = $options;
                $q = Database::get()->query("INSERT INTO tc_session
                    SET course_id = ?d,
                        title = ?s,
                        description = ?s,
                        start_date = ?t,
                        end_date = ?t,
                        public = 1,
                        active = ?s,
                        running_at = ?d,
                        meeting_id = ?s,
                        mod_pw = ?s,
                        att_pw = ?s,
                        unlock_interval = ?s,
                        external_users = ?s,
                        participants = ?s,
                        record = ?s,
                        sessionUsers = ?s,
                        id_session = ?d",
                    $course_id, $title, $desc, $start_session, $BBBEndDate,
                    $status, $server_id,
                    $meeting_id, '', '' ,
                    $minutes_before, $external_users, $r_group, $record, $sessionUsers, $session_module_id);
            }

        } elseif ($tc_type == 'webex') {
            if (webex_api_enabled()) {
                $webex_host = require_webex_host_email($uid);
                try {
                    [$meeting_id, $meeting_password, $options] = create_webex_meeting($uid, $webex_host, [
                        'title' => $title,
                        'description' => $desc,
                        'start_date' => $start_session,
                        'end_date' => $BBBEndDate,
                        'record' => $record]);
                } catch (Exception $e) {
                    redirect_to_webex_form($e->getMessage(), 'add=1&for_session=' . intval($session_module_id));
                }
            } else { // link entered by the user
                $meeting_id = $options;
                $meeting_password = '';
                $record = 'false';
                $options = null;
            }
            $q = Database::get()->query("INSERT INTO tc_session
                SET course_id = ?d,
                    title = ?s,
                    description = ?s,
                    start_date = ?t,
                    end_date = ?t,
                    public = 1,
                    active = ?s,
                    running_at = ?d,
                    meeting_id = ?s,
                    mod_pw = ?s,
                    att_pw = '',
                    unlock_interval = ?s,
                    external_users = ?s,
                    participants = ?s,
                    record = ?s,
                    sessionUsers = ?s,
                    options = ?s,
                    id_session = ?d",
                $course_id, $title, $desc, $start_session, $BBBEndDate,
                $status, $server_id, $meeting_id, $meeting_password,
                $minutes_before, $external_users, $r_group, $record, $sessionUsers, $options, $session_module_id);
        }

        // logging
        Log::record($course_id, MODULE_ID_TC, LOG_INSERT, [
            'id' => $q->lastInsertID,
            'title' => $_POST['title'],
            'desc' => html2text($_POST['desc']),
            'tc_type' => $tc_type]);

        $q = Database::get()->querySingle("SELECT meeting_id, title, mod_pw, att_pw FROM tc_session WHERE id = ?d", $q->lastInsertID);
    }
    $new_meeting_id = $q->meeting_id;
    $new_title = $q->title;
    $new_mod_pw = $q->mod_pw;
    $new_att_pw = $q->att_pw;
    // if we have to notify users for new session
    $start_date = strtotime($start_session);
    $now = time();
    $header_title = $langBBBScheduleSessionInfo . ' <em>' . q($title) . '</em> ' .
        ($start_date < $now?
            $langBBBScheduleSessionInfo3:
            ($langBBBScheduleSessionInfo2 . ' ' . q(format_locale_date($start_date))));
    if ($notifyUsers == "1") {
        if (isset($_POST['groups']) and count($_POST['groups']) > 0) {
            $recipients = array();
            if ($_POST['groups'][0] === '0') { // all users
                $result = Database::get()->queryArray("SELECT cu.user_id, u.email FROM course_user cu
                                                        JOIN user u ON cu.user_id=u.id
                                                    WHERE cu.course_id = ?d
                                                    AND u.email <> ''
                                                    AND u.email IS NOT NULL", $course_id);

            } else {
                $placeholders = '';
                $r_group = [];
                foreach ($_POST['groups'] as $group) {
                    if (str_starts_with($group, '_')) { // find group users (if any)
                        $g_id = intval((substr($group, 1, strlen($group))));
                        $q = Database::get()->queryArray("SELECT user_id FROM group_members WHERE group_id = ?d", $g_id);
                        if ($q) {
                            foreach ($q as $row) {
                                $r_group[] = $row->user_id;
                            }
                        }
                        $placeholders = implode(', ', array_fill(0, count($r_group), '?d'));
                    } else {
                        $r_group[] = $group;
                        $placeholders = implode(', ', array_fill(0, count($r_group), '?s'));
                    }
                }
                $result = Database::get()->queryArray("SELECT course_user.user_id, user.email
                                                            FROM course_user, user
                                                       WHERE course_id = ?d AND user.id IN ($placeholders) AND
                                                             course_user.user_id = user.id", $course_id, $r_group);

            }
            foreach($result as $row) {
                $emailTo = $row->email;
                $user_id = $row->user_id;
                // we check if email notification are enabled for each user
                if (get_user_email_notification($user_id) && filter_var($emailTo, FILTER_VALIDATE_EMAIL)) {
                    //and add user to recipients
                    $recipients[] = $emailTo;
                }
            }
            if (count($recipients) > 0) {
                $emailsubject = $langBBBScheduledSession;
                if ($tc_type != 'bbb') {
                    $bbblink = $urlServer . "modules/tc/index.php?course=$course_code&amp;choice=do_join&amp;meeting_id=$new_meeting_id";
                } else {
                    $bbblink = $urlServer . "modules/tc/index.php?course=$course_code&amp;choice=do_join&amp;meeting_id=$new_meeting_id&amp;title=" . urlencode($new_title) . "&amp;att_pw=$new_att_pw";
                }
                $emailheader = "
                    <div id='mail-header'>
                        <div>
                            <div id='header-title'>$header_title</div>
                        </div>
                    </div>";

                $emailmain = "
                <div id='mail-body'>
                    <div><b>$langDescription:</b></div>
                    <div id='mail-body-inner'>
                        $desc
                        <br><br>$langBBBScheduleSessionInfoJoin:<br><a href='$bbblink'>$bbblink</a>
                    </div>
                </div>
                ";

                $emailcontent = $emailheader . $emailmain;
                $emailbody = html2text($emailcontent);
                // Notify course users for new tc session
                send_mail_multipart("$_SESSION[givenname] $_SESSION[surname]", $_SESSION['email'], '', $recipients, $emailsubject, $emailbody, $emailcontent);
            }
        }
    }

    // Notify external users for new tc session
    if ($notifyExternalUsers) {
        $emailsubject = $langBBBScheduledSession;
        $emailheader = "
            <div id='mail-header'>
                <div>
                    <div id='header-title'>$header_title</div>
                </div>
            </div>";
        if (is_array($notifyExternalUsers)) {
            $recipients = $notifyExternalUsers;
        } elseif (isset($external_users)) {
            $recipients = explode(',', $external_users);
        } else {
            $recipients = [];
        }
        foreach ($recipients as $recipient) {
            if (valid_email($recipient)) {
                $bbblink = $urlServer . "modules/tc/ext.php?course=$course_code&amp;meeting_id=$new_meeting_id&amp;username=" . urlencode($recipient) . "&amp;token=" . token_generate($recipient . $new_meeting_id);
                $emailmain = "
                    <div id='mail-body'>
                        <div><b>$langDescription:</b></div>
                        <div id='mail-body-inner'>
                            $desc
                            <br><br>$langBBBScheduleSessionInfoJoin:<br><a href='$bbblink'>$bbblink</a>
                        </div>
                    </div>";

                $emailcontent = $emailheader . $emailmain;
                $emailbody = html2text($emailcontent);
                send_mail_multipart("$_SESSION[givenname] $_SESSION[surname]", $_SESSION['email'], '', $recipient, $emailsubject, $emailbody, $emailcontent);
            }
        }
    }

    if ($addAnnouncement == '1') { // add announcement
        $orderMax = Database::get()->querySingle("SELECT MAX(`order`) AS maxorder FROM announcement
                                                   WHERE course_id = ?d", $course_id)->maxorder;
        $order = $orderMax + 1;
        Database::get()->querySingle("INSERT INTO announcement
            (content, title, `date`, course_id, `order`, visible)
            VALUES (?s, ?s, " . DBHelper::timeAfter() . ", ?d, ?d, 1)",
                $langBBBScheduleSessionInfo . " \"" . q($title) . "\" " .
                $langBBBScheduleSessionInfo2 . " " . $start_session,
                $langBBBScheduledSession, $course_id, $order);
    }

}


/**
 ** @brief Initial display. List of all tc sessions
 */
function tc_session_details() {

    global $course_id, $tool_content, $is_editor, $course_code, $uid,
        $langParticipants,$langConfirmDelete, $langHasExpiredS,
        $langNote, $langBBBNoteEnableJoin, $langTitle, $langWillEnd,
        $langActivate, $langDeactivate, $langEditChange, $langDelete, $langParticipate,
        $langNoBBBSesssions, $langBBBNotServerAvailableStudent,
        $langBBBNotServerAvailableTeacher, $langWillStart,
        $langBBBImportRecordings, $langAllUsers, $langDuration, $langBBBNoServerForRecording,
        $langFrom, $langTill, $langBBBHideParticipants, $langSettingSelect, $langOpenNewTab;

    $options = [];
    if (!is_enabled_tc_server($course_id)) { // check availability
        if ($is_editor) {
            $tool_content .= "<div class='col-sm-12'><div class='alert alert-danger'><i class='fa-solid fa-circle-xmark fa-lg'></i><span>$langBBBNotServerAvailableTeacher</span></div></div>";

        } else {
            $tool_content .= "<div class='col-sm-12'><div class='alert alert-danger'><i class='fa-solid fa-circle-xmark fa-lg'></i><span>$langBBBNotServerAvailableStudent</span></div></div>";
        }
    }

    load_js('trunk8');

    $activeClause = $is_editor? '': "AND active = '1'";
    $result = Database::get()->queryArray("SELECT * FROM tc_session WHERE course_id = ?s $activeClause
                                                ORDER BY start_date DESC", $course_id);
    if ($result) {
        if ((!$is_editor) and (!is_enabled_tc_server($course_id))) {
            $tool_content .= "<div class='col-sm-12'><div class='alert alert-info'><label>$langNote</label>: $langBBBNoteEnableJoin</div></div>";
        }
        $headingsSent = false;
        $headings = "
                       <div class='col-sm-12'>
                         <div class='table-responsive'>
                           <table class='table-default'>
                             <thead><tr class='list-header'>
                               <th>$langTitle</th>
                               <th>$langDuration</th>
                               <th>$langParticipants</th>";
        if ($is_editor) {
            $headings .= "<th aria-label='$langSettingSelect'>".icon('fa-gears')."</th>";
        }
        $headings .= "</tr></thead>";

        foreach ($result as $row) {
            if (!is_null($row->options)) {
                $options = unserialize($row->options);
            }
            if ($is_editor or empty($options['hideParticipants'])) {
                $participants = '';
                // Get participants
                $r_group = explode(",",$row->participants);
                foreach ($r_group as $participant_uid) {
                    if ($participants) {
                        $participants .= ', ';
                    }
                    $participant_uid = str_replace("'", '', $participant_uid);
                    if (preg_match('/^_/', $participant_uid)) {
                        $participants .= gid_to_name(str_replace("_", '', $participant_uid));
                    } else {
                        if ($participant_uid == 0) {
                            $participants .= $langAllUsers;
                        } else {
                            $participants .= q(uid_to_name($participant_uid, 'fullname'));
                        }
                    }
                }
                $participants = "<span class='trunk8'>$participants</span>";
            } else {
                $participants = "<span class='trunk8'>$langBBBHideParticipants</span>";
            }
            $id = $row->id;
            $title = $row->title;
            $start_date = $row->start_date;
            $end_date = $row->end_date;
            $starttimeLabel = '';
            if (date_diff_in_minutes($start_date, date('Y-m-d H:i:s')) > 0) {
                $starttimeLeft = date_diff_in_minutes($start_date, date('Y-m-d H:i:s'));
                $starttimeLabel .= "<br><span><small class='label label-warning'>$langWillStart " .
                    format_time_duration($starttimeLeft * 60) .
                    "</small></span>";
            }

            if ($end_date) {
                $timeLeft = date_diff_in_minutes($end_date, date('Y-m-d H:i:s'));
                $timeLabel = format_locale_date(strtotime($end_date));
            } else {
                $timeLeft = date_diff_in_minutes($start_date, date('Y-m-d H:i:s'));
                $timeLabel = '&nbsp;&nbsp;&nbsp;-&nbsp;&nbsp;&nbsp;';
            }
            if ($timeLeft > 0 and date_diff_in_minutes($start_date, date('Y-m-d H:i:s')) < 0) {
                $timeLabel .= "<br><span><small class='label label-warning'>$langWillEnd " .
                    format_time_duration($timeLeft * 60) .
                    "</small></span>";
            } elseif (isset($end_date) and ($timeLeft < 0)) {
                $timeLabel .= "<br><span><small class='label label-danger'>$langHasExpiredS</small></span>";
            }
            $meeting_id = $row->meeting_id;
            $att_pw = $row->att_pw;
            $mod_pw = $row->mod_pw;
            $record = $row->record;
            $server_id = $row->running_at;
            $desc = isset($row->description)? $row->description: '';
            $tc_type = Database::get()->querySingle("SELECT `type` FROM tc_servers WHERE id = ?d", $server_id)->type;
            $canJoin = FALSE;
            if (($row->active == '1') and (date_diff_in_minutes($start_date, date('Y-m-d H:i:s')) < $row->unlock_interval)
                    and is_active_tc_server($tc_type, $course_id)) {
                $canJoin = TRUE;
            }
            if (isset($end_date) and ($timeLeft < 0)) {
                $canJoin = FALSE;
            }

            if ($canJoin) {
                if($is_editor) {
                    if ($tc_type == 'jitsi' or $tc_type == 'googlemeet' or $tc_type == 'zoom' or $tc_type == 'webex') {
                        $joinLink = "<a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;choice=do_join&amp;meeting_id=" . urlencode($meeting_id) . "' target='_blank' aria-label='$langOpenNewTab'>" . q($title) . "</a>";
                    } else {
                        $joinLink = "<a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;choice=do_join&amp;meeting_id=" . urlencode($meeting_id) . "&amp;title=".urlencode($title)."&amp;att_pw=".urlencode($att_pw)."&amp;mod_pw=".urlencode($mod_pw)."' target='_blank' aria-label='$langOpenNewTab'>" . q($title) . "</a>";
                    }
                } else {
                    if ($tc_type == 'jitsi' or $tc_type == 'googlemeet' or $tc_type == 'zoom' or $tc_type == 'webex') {
                        $joinLink = "<a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;choice=do_join&amp;meeting_id=" . urlencode($meeting_id) . "' target='_blank' aria-label='$langOpenNewTab'>" . q($title) . "</a>";
                    } else {
                        $joinLink = "<a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;choice=do_join&amp;meeting_id=" . urlencode($meeting_id) . "&amp;title=".urlencode($title)."&amp;att_pw=".urlencode($att_pw)."' target='_blank' aria-label='$langOpenNewTab'>" . q($title) . "</a>";
                    }
                }
            } else {
                $joinLink = q($title);
            }

            if ($record == 'false' or has_enable_recordings($server_id) == 'false') {
                $warning_message_record = "<span class='fa fa-info-circle' data-bs-toggle='tooltip' data-bs-placement='bottom' title='$langBBBNoServerForRecording'></span>";
            } else {
                $warning_message_record = '';
            }

            if ($is_editor) {
                if (!$headingsSent) {
                    $tool_content .= $headings;
                    $headingsSent = true;
                }
                $tool_content .= '<tr' . ($row->active? '': " class='not_visible'") . ">
                    <td>
                        <div class='table_td'>
                            <div class='table_td_header clearfix'>$joinLink $warning_message_record</div>
                            <div class='table_td_body'>
                                $desc
                            </div>
                        </div>
                    </td>
                    <td>
                        <div>
                            <span class='text-success'>$langFrom</span>: ".format_locale_date(strtotime($start_date))."$starttimeLabel<br/>
                        </div>
                        <div>
                            <span class='text-danger'>$langTill</span>: $timeLabel</br></br>
                        </div>
                    </td>

                    <td style='width: 20%'>$participants</td>
                    <td class='option-btn-cell text-end'>".
                        action_button(array(
                            array(  'title' => $langEditChange,
                                    'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;id=" . getIndirectReference($id) . "&amp;choice=edit&amp;tc_type=$tc_type",
                                    'icon' => 'fa-edit'),
                            array(  'title' => $langBBBImportRecordings,
                                    'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;id=" . getIndirectReference($row->id) . "&amp;choice=import_video",
                                    'icon' => "fa-edit",
                                    'show' => $tc_type == 'bbb'),
                            array(  'title' => $langParticipate,
                                    'url' => "tcuserduration.php?course=$course_code&amp;id=$row->id",
                                    'icon' => "fa-clock",
                                    'show' => $tc_type == 'bbb' || is_webex_api_session($row)),
                            array(  'title' => $row->active? $langDeactivate : $langActivate,
                                    'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;id=" . getIndirectReference($row->id) . "&amp;choice=do_".
                                             ($row->active? 'disable' : 'enable'),
                                    'icon' => $row->active ? 'fa-eye': 'fa-eye-slash'),
                            array(  'title' => $langDelete,
                                    'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;id=" . getIndirectReference($row->id) . "&amp;choice=do_delete",
                                    'icon' => 'fa-xmark',
                                    'class' => 'delete',
                                    'confirm' => $langConfirmDelete)
                            )) .
                    "</td></tr>";
            } else {
                $access = is_tc_participant($row);

                if ($access) {
                    if (!$headingsSent) {
                        $tool_content .= $headings;
                        $headingsSent = true;
                    }
                    $tool_content .= "<tr>
                        <td>
                        <div class='table_td'>
                            <div class='table_td_header clearfix'>$joinLink $warning_message_record</div>
                            <div class='table_td_body'>
                                $desc
                            </div>
                        </div>
                    </td>
                    <td>
                        <div style='padding-top: 7px;'>
                            <span class='text-success'>$langFrom</span>: ". format_locale_date(strtotime($start_date)) ."$starttimeLabel<br/>
                        </div>
                        <div style='padding-top: 7px;'>
                            <span class='text-danger'>$langTill</span>: $timeLabel</br></br>
                        </div>
                    </td>
                    <td style='width: 20%'>$participants</td>";
                    $tool_content .= "</tr>";
                }
            }
        }
        if ($headingsSent) {
            $tool_content .= "</table></div></div>";
        }

        if (!$is_editor and !$headingsSent) {
            $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoBBBSesssions</span></div></div>";
        }
    } else {
        $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langNoBBBSesssions</span></div></div>";
    }
}

/**
 * @brief disable tc session
 * @param type $id
 * @return type
 */
function disable_tc_session($id)
{
    global $langBBBUpdateSuccessful, $course_code;

    Database::get()->querySingle("UPDATE tc_session set active='0' WHERE id=?d",$id);

    Session::Messages($langBBBUpdateSuccessful, 'alert-success');
    redirect_to_home_page("modules/tc/index.php?course=$course_code");
}

/**
 * @brief enable tc session
 * @param type $id
 * @return type
 */
function enable_tc_session($id)
{
    global $langBBBUpdateSuccessful, $course_code;

    Database::get()->querySingle("UPDATE tc_session SET active='1' WHERE id=?d",$id);

    Session::Messages($langBBBUpdateSuccessful, 'alert-success');
    redirect_to_home_page("modules/tc/index.php?course=$course_code");
}


/**
 * @brief delete tc session
 * @param type $id
 * @return type
 */
function delete_tc_session($id)
{
    global $langBBBDeleteSuccessful, $langZoomDeleteMeetingError, $langWebexDeleteMeetingError, $course_code, $course_id;

    $tc_session = Database::get()->querySingle("SELECT * FROM tc_session WHERE id = ?d", $id);
    $tc_title = $tc_session->title;
    if (!delete_zoom_meeting($tc_session)) {
        Session::Messages($langZoomDeleteMeetingError, 'alert-warning');
    }
    if (!delete_webex_meeting($tc_session)) {
        Session::Messages($langWebexDeleteMeetingError, 'alert-warning');
    }
    Database::get()->querySingle("DELETE FROM tc_session WHERE id = ?d", $id);
    Log::record($course_id, MODULE_ID_TC, LOG_DELETE, array('id' => $id,
                                                            'title' => $tc_title));

    Session::Messages($langBBBDeleteSuccessful, 'alert-success');
    redirect_to_home_page("modules/tc/index.php?course=$course_code");
}

/**
 * @brief create bbb meeting
 * @param type $title
 * @param type $meeting_id
 * @param type $mod_pw
 * @param type $att_pw
 * @param type $record
 * @param type $options
 */
function create_bbb_meeting($title, $meeting_id, $mod_pw, $att_pw, $record, $options)
{
    global $langBBBCreationRoomError, $langBBBConnectionError, $course_code,
        $langBBBWelcomeMsg, $langBBBConnectionErrorOverload, $course_id, $urlServer;

    // get list of servers ordered by load balancing settings
    $servers = get_bbb_servers($record);

    if (is_array($servers) and count($servers) > 0) {
        $participants = get_tc_participants($meeting_id);
        // check if course uses a specific server
        $q = Database::get()->querySingle("SELECT external_server FROM course_external_server WHERE course_id = ?d", $course_id);
        if ($q) {
            $run_to = $q->external_server;
            if (in_array($run_to, $servers)) { // check if server is enabled

                // Reorder servers to put specific server on top.
                // Even if $record is 'true', recording will not be enabled if server has disabled recordings.
                $tmp[0] = $run_to;
                $i=1;
                foreach ($servers as $server) {
                    if ($server != $run_to) {
                        $tmp[$i] = $server;
                        $i++;
                    }
                }
                $servers = $tmp;
            }
        }

        foreach ($servers as $server_id) {
            if (is_bbb_server_available($server_id, $participants)) {
                $run_to = $server_id;
                Database::get()->query("UPDATE tc_session SET running_at = ?d WHERE meeting_id = ?s", $run_to, $meeting_id);
                break;
            } else {
                $run_to = -1; // no bbb server available
            }
        }
    } else {
        $run_to = -1; // no bbb server exists
    }
    if ($run_to == -1) {
        Session::Messages($langBBBConnectionErrorOverload, 'alert-danger');
        redirect_to_home_page("modules/tc/index.php?course=$course_code");
    } else { // create the meeting
        $res = Database::get()->querySingle("SELECT * FROM tc_servers WHERE id=?d AND `type`='bbb'", $run_to);
        $salt = $res->server_key;
        $bbb_url = $res->api_url;
        $duration = 0;
        $r = Database::get()->querySingle("SELECT end_date FROM tc_session WHERE meeting_id = ?s", $meeting_id);
        if ($r->end_date) {
            $now = new DateTime('now');
            $end = new DateTime($r->end_date);
            $interval = $now->diff($end);
            $duration = $interval->y * 365 * 24 * 60 + $interval->m * 31 * 24 * 60 + $interval->d * 24 * 60 + $interval->h * 60 + $interval->i + ($interval->s >= 30? 1: 0);
        }

        $bbb_max_duration = get_config('bbb_max_duration', 0);
        if ($bbb_max_duration > 0 and ($duration === 0 or $duration > $bbb_max_duration)) {
            $duration = $bbb_max_duration;
        }

        $bbb = new BigBlueButton($salt, $bbb_url);

        if (isset($course_code) and $course_code) {
            $logoutUrl = $urlServer . 'modules/tc/index.php?course=' . $course_code;
        } else {
            $logoutUrl = '';
        }

        $muteOnStart = isset($options['muteOnStart']) ? "true" : "false";
        $lockSettingsDisableMic = isset($options['lockSettingsDisableMic']) ? "true" : "false";
        $lockSettingsDisableCam = isset($options['lockSettingsDisableCam']) ? "true" : "false";
        $webcamsOnlyForModerator = isset($options['webcamsOnlyForModerator']) ? "true" : "false";
        $lockSettingsDisablePrivateChat = isset($options['lockSettingsDisablePrivateChat']) ? "true" : "false";
        $lockSettingsDisablePublicChat = isset($options['lockSettingsDisablePublicChat']) ? "true" : "false";
        $lockSettingsDisableNote = isset($options['lockSettingsDisableNote']) ? "true" : "false";
        $lockSettingsHideUserList = isset($options['lockSettingsHideUserList']) ? "true" : "false";

        $creationParams = array(
            'meetingId' => $meeting_id, // REQUIRED
            'meetingName' => $title, // REQUIRED
            'attendeePw' => $att_pw, // Match this value in getJoinMeetingURL() to join as attendee.
            'moderatorPw' => $mod_pw, // Match this value in getJoinMeetingURL() to join as moderator.
            'welcomeMsg' => $langBBBWelcomeMsg,
            'dialNumber' => '', // The main number to call into. Optional.
            'voiceBridge' => '', // PIN to join voice. Optional.
            'webVoice' => '', // Alphanumeric to join voice. Optional.
            'logoutUrl' => $logoutUrl,
            'maxParticipants' => '-1', // Optional. -1 = unlimited. Not supported in BBB. [number]
            'record' => $record, // New. 'true' will tell BBB to record the meeting.
            'duration' => $duration, // Default = 0 which means no set duration in minutes. [number]
            'muteOnStart' => $muteOnStart, // Default = false. true will mute all users when the meeting starts
            'lockSettingsDisableMic' => $lockSettingsDisableMic, // Default = false. true will disable viewer's mic
            'lockSettingsDisableCam' => $lockSettingsDisableCam, // Default = false. true will prevent viewers from sharing their camera in the meeting
            'webcamsOnlyForModerator' => $webcamsOnlyForModerator, // Default = false. With true, webcams shared by viewers will only appear to moderators
            'lockSettingsDisablePrivateChat' => $lockSettingsDisablePrivateChat, // Default = false. true will disable private chats for viewers
            'lockSettingsDisablePublicChat' => $lockSettingsDisablePublicChat, // Default = false. true will disable public chat for viewers
            'lockSettingsDisableNote' => $lockSettingsDisableNote, // Default = false. true will disable shared notes for viewers
            'lockSettingsHideUserList' => $lockSettingsHideUserList, // Default = false. true will hide viewer's list for viewers
            //'meta_category' => '', // Use to pass additional info to BBB server. See API docs.
        );

        // Create the meeting and get back a response:
        $result = $bbb->createMeetingWithXmlResponseArray($creationParams);
        // If it's all good, then we've interfaced with our BBB php api OK:
        if ($result == null) {
            // If we get a null response, then we're not getting any XML back from BBB.
            Session::Messages($langBBBConnectionError, 'alert-danger');
            redirect_to_home_page("modules/tc/index.php?course=$course_code");
        }
        if ($result['returncode'] != 'SUCCESS') {
            Session::Messages($langBBBCreationRoomError, 'alert-danger');
            redirect_to_home_page("modules/tc/index.php?course=$course_code");
        }
    }
}


/**
 * @brief create join as moderator link
 * @param type $meeting_id
 * @param type $mod_pw
 * @param type $att_pw
 * @param type $surname
 * @param type $name
 * @return string
 */
function bbb_join_moderator($meeting_id, $mod_pw, $att_pw, $surname, $name) {

    $res = Database::get()->querySingle("SELECT running_at FROM tc_session WHERE meeting_id = ?s",$meeting_id);
    if ($res) {
        $running_server = $res->running_at;
    }

    $res = Database::get()->querySingle("SELECT * FROM tc_servers WHERE id=?s", $running_server);

    if ($res) {
        $salt = $res->server_key;
        $bbb_url = $res->api_url;

        // Instantiate the BBB class:
        $bbb = new BigBlueButton($salt, $bbb_url);

        $joinParams = array(
            'meetingId' => $meeting_id, // REQUIRED - We have to know which meeting to join.
            'fullName' => $surname . " " . $name,   // REQUIRED - The user display name that will show in the BBB meeting.
            'password' => $mod_pw,  // REQUIRED - Must match either attendee or moderator pass for meeting.
            'createTime' => '', // OPTIONAL - string
            'userId' => $_SESSION['uname'], // OPTIONAL - string
            'webVoiceConf' => ''    // OPTIONAL - string
        );
        // Get the URL to join meeting:

        try {
            $result = $bbb->getJoinMeetingURL($joinParams);
        }
        catch (Exception $e) {
            echo $e->getMessage();
            return $result;
        }
    }
    return $result;
}

/**
 * @brief create join as simple user link
 * @param type $meeting_id
 * @param type $att_pw
 * @param type $surname
 * @param type $name
 * @return type
 */
function bbb_join_user($meeting_id, $att_pw, $surname, $name) {

    $res = Database::get()->querySingle("SELECT running_at FROM tc_session WHERE meeting_id = ?s",$meeting_id);
    if ($res) {
        $running_server = $res->running_at;
    }

    $res = Database::get()->querySingle("SELECT * FROM tc_servers WHERE id = ?d", $running_server);

    $salt = $res->server_key;
    $bbb_url = $res->api_url;

    // Instantiate the BBB class:
    $bbb = new BigBlueButton($salt,$bbb_url);

    if (isset($_SESSION['uname'])) {
      $userId = $_SESSION['uname'];
    } else { // ext.php users
      $userId = '';
    }

    $joinParams = array(
        'meetingId' => $meeting_id, // REQUIRED - We have to know which meeting to join.
        'fullName' => $surname . " " . $name,   // REQUIRED - The user display name that will show in the BBB meeting.
        'password' => $att_pw,  // REQUIRED - Must match either attendee or moderator pass for meeting.
        'createTime' => '', // OPTIONAL - string
        'userId' => $userId, // OPTIONAL - string
        'webVoiceConf' => ''    // OPTIONAL - string
    );
    // Get the URL to join meeting:
    $result = $bbb->getJoinMeetingURL($joinParams);

    return $result;
}


/**
 * @brief Generate random strings. Used to create meeting_id, attendance password and moderator password
 * @param type $length
 * @return type
 */
function generateRandomString($length = 10) {
    return substr(str_shuffle(implode(array_merge(range(0,9), range('A', 'Z'), range('a', 'z')))), 0, $length);
}

/**
 * @brief check if session is running
 * @param type $meeting_id
 * @return boolean
 */
function bbb_session_running($meeting_id)
{
    $res = Database::get()->querySingle("SELECT running_at FROM tc_session WHERE meeting_id = ?s",$meeting_id);

    if (!isset($res->running_at)) {
        return false;
    } else {
        $running_server = $res->running_at;
    }

    $res = Database::get()->querySingle("SELECT * FROM tc_servers WHERE id=?d", $running_server);
    $enabled = $res->enabled;
    if ($enabled == 'false') {
        return false;
    }
    $salt = $res->server_key;
    $bbb_url = $res->api_url;
    if (!isset($salt) || !isset($bbb_url)) {
        return false;
    }

    // instantiate the BBB class:
    $bbb = new BigBlueButton($salt,$bbb_url);
    // Get the URL to join meeting:
    try {
        $result = $bbb->isMeetingRunningWithXmlResponseArray($meeting_id);
    }
    catch (Exception $e) {
        return false;
    }
    if ((string) $result['running'] == 'false') {
        return false;
    } else {
        return true;
    }
}

/**
 * @brief function to calculate date diff in minutes in order to enable join link
 * @param type $start_date
 * @param type $current_date
 * @return integer
 */
function date_diff_in_minutes($start_date, $current_date) {

    return round((strtotime($start_date) - strtotime($current_date)) / 60);

}

/**
 * @brief get connected number of users of BBB server
 * @param type $salt
 * @param type $bbb_url
 * @param type $ip
 * @return int
 */
function get_connected_users($salt, $bbb_url)
{

    $sum = 0;
    // instantiate the BBB class
    $bbb = new BigBlueButton($salt,$bbb_url);

    $meetings = $bbb->getMeetingsWithXmlResponseArray();
    if (!$meetings) {
        $meetings = array();
    }
    foreach ($meetings as $meeting) {
        $mid = $meeting['meetingId'];
        $pass = $meeting['moderatorPw'];
        if ($mid != null) {
            $info = $bbb->getMeetingInfoWithXmlResponseArray($bbb,$bbb_url,$salt,array('meetingId' => $mid, 'password' => $pass));
            $sum += $info['participantCount'];
        }
    }
    return $sum;

}

/**
 * @brief get number of active rooms
 * @param type $salt
 * @param type $bbb_url
 * @return int
 */
function get_active_rooms($salt, $bbb_url)
{
    $sum = 0;
    // instantiate the BBB class
    $bbb = new BigBlueButton($salt,$bbb_url);

    $meetings = $bbb->getMeetingsWithXmlResponseArray();

    if ($meetings) {
        foreach ($meetings as $meeting) {
            $mid = $meeting['meetingId'];
            $pass = $meeting['moderatorPw'];
            if ($mid != null) {
                $sum += 1;
            }
        }
    }

    return $sum;
}

/**
 * @brief get room details
 * @param type $salt
 * @param type $bbb_url
 * @return array
 */
function get_active_rooms_details($salt, $bbb_url)
{
    // instantiate the BBB class
    $bbb = new BigBlueButton($salt,$bbb_url);

    $meetings = $bbb->getMeetingsWithXmlResponseArray();
    if (!$meetings) {
        $meetings = array();
    }
    $info = array();
    foreach ($meetings as $meeting) {
        $mid = $meeting['meetingId'];
        $pass = $meeting['moderatorPw'];
        if ($mid != null) {
            $info[] = $bbb->getMeetingInfoWithXmlResponseArray($bbb, $bbb_url, $salt, array('meetingId' => $mid, 'password' => $pass));
        }
    }
    return $info;
}

/**
 * @brief display video recordings in multimedia
 * @param type $course_id
 * @param type $id
 * @param type $course_code
 * @return boolean
 */
function publish_video_recordings($course_id, $id, $course_code): bool
{
    global $langBBBImportRecordingsOK, $langBBBImportRecordingsNo, $langBBBImportRecordingsNoNew, $tool_content;

    $sessions = Database::get()->queryArray("SELECT tc_session.id, tc_session.course_id AS course_id,"
            . "tc_session.title, tc_session.description, tc_session.start_date,"
            . "tc_session.meeting_id, course.prof_names FROM tc_session "
            . "LEFT JOIN course ON tc_session.course_id=course.id WHERE course.code=?s AND tc_session.id=?d", $course_code, $id);

    $servers = Database::get()->queryArray("SELECT * FROM tc_servers WHERE enabled='true' AND `type` = 'bbb'");

    $perServerResult = array();

    if (($sessions) && ($servers)) {
        $msgID = array();
        foreach ($servers as $server) {
            $salt = $server->server_key;
            $bbb_url = $server->api_url;
            $bbb = new BigBlueButton($salt, $bbb_url);
            $sessionsCounter = 0;
            $msgID[$sessionsCounter] = 0;
            foreach ($sessions as $session) {
                $recordingParams = array(
                    'meetingId' => $session->meeting_id,
                );
                $ch = curl_init();
                $timeout = 0;
                curl_setopt ($ch, CURLOPT_URL, $bbb->getRecordingsUrl($recordingParams));
                curl_setopt ($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt ($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
                $recs = curl_exec($ch);
                if ($recs) {
                    $xml = simplexml_load_string($recs);
                    if (isset($xml->recordings->recording/*->playback->format->url*/)) {
                        foreach ($xml->recordings->recording as $recording) {
                            $format = $recording->playback->format;
                            if (!is_array($format)) {
                                $format = [$format];
                            }
                            foreach ($format as $entry) {
                                if ($entry->type != 'presentation') {
                                    continue;
                                }
                                $url = (string)$entry->url;
                                // Check if recording already in videolinks and if not insert
                                $c = Database::get()->querySingle("SELECT id FROM videolink
                                WHERE url = ?s AND course_id = ?d LIMIT 1", $url, $course_id);
                                if (!$c) {
                                    Database::get()->querySingle("INSERT INTO videolink
                                        (course_id, url, title, description, creator, publisher, date, visible, public)
                                        VALUES (?s, ?s, ?s, IFNULL(?s, '-'), ?s, ?s, ?t, ?d, ?d)",
                                            $session->course_id, $url, $session->title, strip_tags($session->description),
                                            $session->prof_names, $session->prof_names, $session->start_date, 1, 1);
                                        $msgID[$sessionsCounter] = 2;
                                    } else {
                                        $msgID[$sessionsCounter] = 1;
                                    }
                                }
                            }
                        }
                    }
                    $sessionsCounter++;
                }
            }
            $finalMsgPerSession = max($msgID);
            $perServerResult[] = $finalMsgPerSession;
        }
        $finalMsg = max($perServerResult);
        switch($finalMsg)
        {
            case 0:
                $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langBBBImportRecordingsNo</span></div></div>";
                break;
            case 1:
                $tool_content .= "<div class='col-sm-12'><div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langBBBImportRecordingsNoNew</span></div></div>";
                break;
            case 2:
                $tool_content .= "<div class='col-sm-12'><div class='alert alert-success'><i class='fa-solid fa-circle-check fa-lg'></i><span>$langBBBImportRecordingsOK</span></div></div>";
                break;
        }
    return true;
}

/**
 * @brief get number of meeting users
 * @param type $salt
 * @param type $bbb_url
 * @param type $meeting_id
 * @param type $pw
 * @return type
 */
function get_meeting_users($salt,$bbb_url,$meeting_id,$pw)
{
    global $langBBBGetUsersError, $langBBBConnectionError, $course_code;

    // Instantiate the BBB class:
    $bbb = new BigBlueButton($salt,$bbb_url);

    $infoParams = array(
        'meetingId' => $meeting_id, // REQUIRED - We have to know which meeting.
        'password' => $pw,  // REQUIRED - Must match moderator pass for meeting.
    );

    // Now get meeting info and display it:
    $result = $bbb->getMeetingInfoWithXmlResponseArray($bbb,$bbb_url,$salt,$infoParams);
    // If it's all good, then we've interfaced with our BBB php api OK:
    if ($result == null) {
        // If we get a null response, then we're not getting any XML back from BBB.
        Session::Messages($langBBBConnectionError, 'alert-danger');
        redirect("index.php?course=$course_code");
    } else {
        // We got an XML response, so let's see what it says:
        if (isset($result['messageKey'])) {
            Session::Messages($langBBBGetUsersError, 'alert-danger');
            redirect("index.php?course=$course_code");
        } else {
            return $result['participantCount'];
        }
    }
    return $result['participantCount'];
}


/**
 * @brief check if tc_server is enabled for all courses
 * @param type $tc_type
 * @return boolean
 */
function is_tc_server_enabled_for_all($tc_type) {

    $q = Database::get()->queryArray("SELECT all_courses FROM tc_servers WHERE enabled='true' AND `type` = '$tc_type'");
    if (count($q) > 0) {
       foreach ($q as $data) {
           if ($data->all_courses == 1) { // server is enabled for all courses
               return true;
           } else {
               return false;
           }
       }
    } else { // no active servers
        return false;
    }
}
/**
 * @brief find active tc server for a course
 * @param type $course_id
 * @param type $tc_type
 * @return boolean
 */
function is_active_tc_server($tc_type, $course_id) {

    $q = Database::get()->queryArray("SELECT id, all_courses FROM tc_servers WHERE enabled='true'
                                AND `type` = '$tc_type' ORDER BY weight");

    if (count($q) > 0) {
        foreach ($q as $data) {
            if ($data->all_courses == 1) { // tc_server is enabled for all courses
                return true;
            } else { // check if tc_server is enabled for specific course
                $q = Database::get()->querySingle("SELECT * FROM course_external_server
                                    WHERE course_id = ?d AND external_server = $data->id", $course_id);
                if ($q) {
                    return true;
                }
            }
        }
        return false;
    } else { // no active tc_servers
        return false;
    }
}

/**
 * @brief find if there is enabled tc server for a course
 * @param $course_id
 * @return bool
 */
function is_enabled_tc_server($course_id) {

    return (get_config('ext_bigbluebutton_enabled') && is_active_tc_server('bbb', $course_id)) ||
           (get_config('ext_googlemeet_enabled') && is_active_tc_server('googlemeet', $course_id)) ||
           (get_config('ext_jitsi_enabled') && is_active_tc_server('jitsi', $course_id)) ||
           (get_config('ext_zoom_enabled') && is_active_tc_server('zoom', $course_id)) ||
           (get_config('ext_webex_enabled') && is_active_tc_server('webex', $course_id)) ||
           (get_config('ext_microsoftteams_enabled') && is_active_tc_server('microsoftteams', $course_id));
}


/**
 * @brief find out which tc services are enabled
 * @return array of tc_services
 */
function get_enabled_tc_services() {

    $tc_services = [];
    if (get_config('ext_bigbluebutton_enabled')) {
        $tc_services[] = 'bbb';
    }
    if (get_config('ext_googlemeet_enabled')) {
        $tc_services[] = 'googlemeet';
    }
    if (get_config('ext_jitsi_enabled')) {
        $tc_services[] = 'jitsi';
    }
    if (get_config('ext_zoom_enabled')) {
        $tc_services[] = 'zoom';
    }
    if (get_config('ext_webex_enabled')) {
        $tc_services[] = 'webex';
    }
    if (get_config('ext_microsoftteams_enabled')) {
        $tc_services[] = 'microsoftteams';
    }
    return $tc_services;
}

/**
 * @brief check if bbb server is available
 * @param type $server_id
 * @param type $participants
 * @return boolean
 */
function is_bbb_server_available($server_id, $participants)
{
    global $course_id;

    //Get all course participants
    if ($participants == 0) {
        $users_to_join = Database::get()->querySingle("SELECT COUNT(*) AS count FROM course_user, user
                                WHERE course_user.course_id = ?d AND course_user.user_id = user.id", $course_id)->count;
    } else { // get specific participants
        $users_to_join = $participants;
    }

    $row = Database::get()->querySingle("SELECT id, server_key, api_url, max_rooms, max_users
                                    FROM tc_servers WHERE id = ?d AND enabled = 'true'", $server_id);
    if ($row) {
        $max_rooms = $row->max_rooms;
        $max_users = $row->max_users;
        // get connected users
        $connected_users = get_connected_users($row->server_key, $row->api_url);
        // get active rooms
        $active_rooms = get_active_rooms($row->server_key ,$row->api_url);
        //cases
        // max_users = 0 && max_rooms = 0 - UNLIMITED
        // active_rooms < max_rooms && active_users < max_users
        // active_rooms < max_rooms && max_users = 0 (UNLIMITED)
        // active_users < max_users && max_rooms = 0 (UNLIMITED)
        if (($max_rooms == 0 && $max_users == 0)
            or (($max_users >= ($users_to_join + $connected_users)) and $active_rooms <= $max_rooms)
            or ($active_rooms <= $max_rooms and $max_users == 0)
            or (($max_users >= ($users_to_join + $connected_users)) && $max_rooms == 0)) // YOU FOUND THE SERVER
            {
                return true;
            } else {
                return false;
        }
    } else {
        return false;
    }

}

/**
 * @brief get load of all enabled BBB servers
 * @return array
 */
function get_bbb_servers_load()
{
    $q = Database::get()->queryArray("SELECT * FROM tc_servers WHERE `type` = 'bbb' AND `enabled` = 'true' ORDER BY weight ASC");

    $server_count = count($q);

    if ($server_count <= 0 ) {
        return false;
    }

    // weight of all participants: they get the presentation
    $participant_weight = get_config('bbb_lb_weight_part', 1);
    // weight of audio: audio is sent to listeners. double weight due to mixing in cpu
    // Notice: listeners get audio from Kurento. Microphone/voice users get audio from Freeswitch
    // We handle it the same way (for now)
    $audio_weight = get_config('bbb_lb_weight_mic', 2);
    // weight of video: video is sent to participants. double weight due to higher bandwidth and cpu of SFU/Kurento
    $video_weight = get_config('bbb_lb_weight_camera', 2);
    // each room allocates resources. take that into account
    $room_load = get_config('bbb_lb_weight_room', 50);

    $servers = array();
    foreach ($q as $server) {
        $rooms = $tparticipants = $tlisten = $tvoice = $tvideo = $load = 0;
        $bbb_url = $server->api_url;
        $salt = $server->server_key;
        $server_id = $server->id;
        // instantiate the BBB class
        $bbb = new BigBlueButton($salt, $bbb_url);

        $meetings = $bbb->getMeetingsWithXmlResponseArray();
        // no active meetings
        if (empty($meetings)) {
            continue;
        }
        foreach ($meetings as $meeting) {
            if (!isset($meeting['meetingId'])) {
                continue;
            }
            $rooms++;
            $participantCount = $meeting['participantCount'];
            if ($participantCount == 0) {
                continue;
            }
            $listenerCount = $meeting['listenerCount'];
            $voiceParticipantCount = $meeting['voiceParticipantCount'];
            $videoCount = $meeting['videoCount'];
            $moderatorCount = $meeting['moderatorCount'];

            // presentation is going to all participants
            $presentation_load = $participantCount * $participant_weight;

            // voice is mixed. streams_in: voicePart / streams_out: listenPart
            $audio_load = ($voiceParticipantCount + $listenerCount) * $audio_weight;

            // each camera by default generates a stream to all participants
            $video_load = $videoCount * $participantCount * $video_weight;

            // unless cameras are locked to be shown only to moderators/professors
            // first check if meeting is local to us
            $res = Database::get()->querySingle("SELECT tc_session.options FROM tc_session
                WHERE meeting_id = ?s AND running_at = ?d",
                $meeting['meetingId'], $server_id);
            if (!empty($res->options)) {
                $options = unserialize($res->options);
                if (isset($options['lockSettingsDisableCam'])) {
                    $video_load = $videoCount * $moderatorCount * $video_weight;
                }
            }

            $tparticipants += $participantCount;
            $tlisten += $listenerCount;
            $tvoice += $voiceParticipantCount;
            $tvideo += $videoCount;
            $load += $presentation_load + $audio_load + $video_load + $room_load;
        }

        if ($server->enable_recordings == 'true') {
            $enable_recordings = 1;
        } else {
            $enable_recordings = 0;
        }

        $servers[] = array(
            'id' => $server->id,
            'weight' => $server->weight,
            'rooms' => $rooms,
            'participants' => $tparticipants,
            'listeners' => $tlisten,
            'voice' => $tvoice,
            'video' => $tvideo,
            'load' => $load,
            'enable_recordings' => $enable_recordings,
        );

    }
    return $servers;
}

/**
 * @brief get load of all enabled BBB servers
 * @return array indexed by server id in DB
 */
function get_bbb_servers_load_by_id()
{
    $servers = get_bbb_servers_load();
    if (empty($servers)) {
        return false;
    }

    foreach ($servers as $server) {
        $arr[$server['id']]['id'] = $server['id'];
        $arr[$server['id']]['weight'] = $server['weight'];
        $arr[$server['id']]['rooms'] = $server['rooms'];
        $arr[$server['id']]['participants'] = $server['participants'];
        $arr[$server['id']]['listeners'] = $server['listeners'];
        $arr[$server['id']]['voice'] = $server['voice'];
        $arr[$server['id']]['video'] = $server['video'];
        $arr[$server['id']]['load'] = $server['load'];
        $arr[$server['id']]['enable_recordings'] = $server['enable_recordings'];
    }
    return $arr;
}

/**
 * @brief sort servers based on load balancing algorithm
 * @param string $record sort servers by recording capability
 * @return array
 */
function get_bbb_servers($record = 'false')
{
    $servers = get_bbb_servers_load();
    if (!$servers) {
        return false;
    }

    if (count($servers) == 1) {
        $servers_ids[0] = $servers[0]['id'];
        return $servers_ids;
    }

    $weight = array_column($servers, 'weight');
    $load = array_column($servers, 'load');
    $rooms = array_column($servers, 'rooms');
    $participants = array_column($servers, 'participants');
    $listeners = array_column($servers, 'listeners');
    $microphones = array_column($servers, 'voice');
    $cameras = array_column($servers, 'video');
    $enable_recordings = array_column($servers, 'enable_recordings');

    $record_sort = ($record=='true') ? SORT_DESC : SORT_ASC;

    $bbb_lb_algo = get_config('bbb_lb_algo', 'wo');

    switch ($bbb_lb_algo) {
        // weighted least load. Sort first by recording, then by weight and last by load
        case 'wll':
            array_multisort($enable_recordings, $record_sort, SORT_NUMERIC, $weight, SORT_ASC, SORT_NUMERIC, $load, SORT_ASC, SORT_NUMERIC, $servers);
            break;
        // weighted least rooms, Sort first by recording, then by weight and last by #rooms
        case 'wlr':
            array_multisort($enable_recordings, $record_sort, SORT_NUMERIC, $weight, SORT_ASC, SORT_NUMERIC, $rooms, SORT_ASC, SORT_NUMERIC, $servers);
            break;
        // weighted least connections. Sort first by recording, then by weight and last by #participants
        case 'wlc':
            array_multisort($enable_recordings, $record_sort, SORT_NUMERIC, $weight, SORT_ASC, SORT_NUMERIC, $participants, SORT_ASC, SORT_NUMERIC, $servers);
            break;
        // weighted least microphones. Sort first by recording, then by weight and last by #microphones
        case 'wlm':
            array_multisort($enable_recordings, $record_sort, SORT_NUMERIC, $weight, SORT_ASC, SORT_NUMERIC, $microphones, SORT_ASC, SORT_NUMERIC, $servers);
            break;
        // weighted least cameras. Sort first by recording, then by weight and last by #cameras
        case 'wlv':
            array_multisort($enable_recordings, $record_sort, SORT_NUMERIC, $weight, SORT_ASC, SORT_NUMERIC, $cameras, SORT_ASC, SORT_NUMERIC, $servers);
            break;
        // Default. Sort by recording and then by weight only. No distribution of load. Each server fills based
        // max number of rooms and max number of participants. Then we move to next server
        default:
            array_multisort($enable_recordings, $record_sort, SORT_NUMERIC, $weight, SORT_ASC, SORT_NUMERIC, $servers);
            break;
    }

    foreach ($servers as $server) {
       $servers_ids[] = $server['id'];
    }

    return $servers_ids;
}

/**
 * @brief check if tc server has recordings enabled
 * @param type $server_id
 * @return type
 */
function has_enable_recordings($server_id) {

    $result = Database::get()->querySingle("SELECT enable_recordings FROM tc_servers WHERE id = ?d", $server_id)->enable_recordings;

    return $result;
}

/**
 * @brief get tc title given its meeting id
 * @param type $meeting_id
 * @return type
 */
function get_tc_title($meeting_id) {

    global $course_id;

    $result = Database::get()->querySingle("SELECT title FROM tc_session
                    WHERE meeting_id = ?s AND course_id = ?d", $meeting_id, $course_id)->title;

    return $result;

}

/**
 * @brief get encoded tc meeting id given its db id
 * @param type $id
 * @return type
 */
function get_tc_meeting_id($id) {

    $result = Database::get()->querySingle("SELECT meeting_id FROM tc_session
                    WHERE id = ?d", $id)->meeting_id;

    return $result;
}

/**
 * @brief get tc meeting id given its encoded meeting id
 * @param type $meeting_id
 * @return type
 */
function get_tc_id($meeting_id) {
    $result = Database::get()->querySingle("SELECT id FROM tc_session
                    WHERE meeting_id = ?s", $meeting_id)->id;

    return $result;

}


/**
 * @brief get tc meeting session users
 * @param $meeting_id
 * @return int
 */
function get_tc_participants($meeting_id) {
    $result = Database::get()->querySingle("SELECT sessionUsers FROM tc_session
                    WHERE meeting_id = ?s", $meeting_id)->sessionUsers;

    return $result;
}


function get_tc_link($tc_id) {

    global $is_editor, $urlServer, $course_code;

    $tc_link = '';
    $tc_session_data = Database::get()->querySingle("SELECT * FROM tc_session WHERE id = ?d", $tc_id);
    $tc_server_data = Database::get()->querySingle("SELECT * FROM tc_servers WHERE id = ?d", $tc_session_data->running_at);
    $tc_type = $tc_server_data->type;

    switch ($tc_type) {
        case 'webex':
            if (is_webex_api_session($tc_session_data)) {
                $tc_link = $urlServer . "modules/tc/index.php?course=$course_code&choice=do_join&meeting_id=$tc_session_data->meeting_id";
            } else {
                $tc_link = $tc_session_data->meeting_id;
            }
            break;
        case 'googlemeet':
        case 'microsoftteams':
            $tc_link = $tc_session_data->meeting_id;
            break;
        case 'jitsi':
            $tc_link = $tc_server_data->hostname . $tc_session_data->meeting_id;
            break;
        case 'zoom':
            if (!empty($tc_server_data->webapp) && $tc_server_data->webapp == 'api') {
                if ($is_editor) {
                    $tc_link = unserialize($tc_session_data->options);
                } else {
                    $tc_link = zoom_participant_link($tc_server_data->hostname, $tc_session_data);
                }
            } else {
                $tc_link = $tc_session_data->meeting_id;
            }
            break;
        case 'bbb':
            if ($is_editor) {
                $tc_link = $urlServer . "modules/tc/index.php?course=$course_code&choice=do_join&meeting_id=$tc_session_data->meeting_id&title$tc_session_data->title&att_pw=$tc_session_data->att_pw&mod_pw=$tc_session_data->mod_pw";
            } else {
                $tc_link = $urlServer . "modules/tc/index.php?course=$course_code&choice=do_join&meeting_id=$tc_session_data->meeting_id&title$tc_session_data->title&att_pw=$tc_session_data->att_pw";
            }
            break;
    }

    return $tc_link;
}
