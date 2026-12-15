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
 * @file user_report.php
 * @brief Shows reports made by a user or all users of a session.
 * Data from table 'session resources'
 */

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$require_current_course = true;
$require_login = true;

require_once '../../include/baseTheme.php';
require_once 'include/course_settings.php';
require_once 'modules/progress/process_functions.php';
require_once 'functions.php';

check_activation_of_collaboration();

if(isset($_GET['session'])){
    $data['sessionID'] = $sessionID = intval($_GET['session'] ?? 0);
}elseif(isset($_GET['id'])){
    $data['sessionID'] = $sessionID = intval($_GET['id'] ?? 0);
}

session_exists($sessionID);
check_user_belongs_in_session($sessionID);

$sessionTitle = title_session($course_id,$sessionID);
$navigation[] = array('url' => 'index.php?course=' . $course_code, 'name' => $langSession);
$navigation[] = array('url' => 'session_space.php?course=' . $course_code . "&session=" . $sessionID , 'name' => $sessionTitle);
$pageName = $langUserReferences;

// Consultant notes about participants: consultants only, about participants of this session.
if (isset($_POST['delete_material']) || isset($_POST['add_material']) || isset($_GET['material_pdf'])) {
    if (!$is_consultant) {
        forbidden();
    }
    $material_user = intval(isset($_GET['material_pdf']) ? ($_GET['uMaterial'] ?? 0) : ($_POST['aboutU'] ?? 0));
    if (!in_array($material_user, array_map('intval', session_participants_ids($sessionID)))) {
        forbidden();
    }
    if (!isset($_GET['material_pdf'])) {
        if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    }
}

if(isset($_POST['delete_material'])){

    Database::get()->query("DELETE FROM session_user_material 
                            WHERE course_id = ?d
                            AND session_id = ?d
                            AND user_id = ?d", $course_id, $sessionID, $_POST['aboutU']);

    Session::flash('message',$langDelMaterialSuccess);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page("modules/session/user_report.php?course=$course_code&session=$sessionID");

}

if(isset($_GET['material_pdf'])){
    $m = Database::get()->querySingle("SELECT content FROM session_user_material 
                                        WHERE course_id = ?d
                                        AND session_id = ?d
                                        AND user_id = ?d", $course_id, $sessionID, intval($_GET['uMaterial']));

    pdf_user_material_output($sessionID, $m->content, intval($_GET['uMaterial']));
}

if(isset($_POST['add_material'])){

    if (isset($_POST['aboutSession']) && isset($_GET['session']) && $_POST['aboutSession'] != $_GET['session']) {
        Session::flash('message', $langForbidden);
        Session::flash('alert-class', 'alert-warning');
        redirect_to_home_page("modules/session/index.php?course=$course_code");
    }

    $existsMaterial = Database::get()->querySingle("SELECT * FROM session_user_material
                                                    WHERE course_id = ?d
                                                    AND session_id = ?d
                                                    AND user_id = ?d", $course_id, $sessionID, $_POST['aboutU']);

    if(!$existsMaterial){
        Database::get()->query("INSERT INTO session_user_material 
                                SET content = ?s,
                                course_id = ?d,
                                session_id = ?d,
                                user_id = ?d",purify($_POST['addContent'] ?? ''), $course_id, $sessionID, $_POST['aboutU']);
    }else{
        Database::get()->query("UPDATE session_user_material SET content = ?s
                                WHERE course_id = ?d
                                AND session_id = ?d
                                AND user_id = ?d",purify($_POST['addContent'] ?? ''), $course_id, $sessionID, $_POST['aboutU']);
    }

    Session::flash('message',$langRegDone);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page("modules/session/user_report.php?course=$course_code&session=$sessionID");
}

if (isset($_GET['u'])) { //  stats per user
    if ($is_simple_user) { // security check
        Session::flash('message',$langCheckCourseAdmin);
        Session::flash('alert-class', 'alert-danger');
        redirect_to_home_page("courses/$course_code/");
    }

    $navigation[] = array('url' => 'user_report.php?course=' . $course_code . "&session=" . $sessionID , 'name' => $langUserReferences);
    $pageName = participant_name($_GET['u']);

    $user_information = user_reference($sessionID, $course_id, $_GET['u']);

    $tool_content .= "
    <div class='col-12'>
        <div class='card panelCard border-card-left-default px-lg-4 py-lg-3'>
            <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>                            
                    <h2 class='text-heading-h3'>$langAttendance</h2>";
                    if(($is_consultant or $is_course_reviewer) && !isset($_GET['format'])){
                        $tool_content .= "<div class='d-flex gap-2'>";
                        $tool_content .= "<a class='btn submitAdminBtn' href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;session=$sessionID&amp;u=$_GET[u]&amp;format=pdf' target='_blank' aria-label='$langOpenNewTab'>$langDumpPDF</a>";
                        $tool_content .= "<a class='btn submitAdminBtn' href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;session=$sessionID&amp;u=$_GET[u]&amp;format=excel'>$langDumpExcel</a>";
                        $tool_content .= "</div>";
                    }
    $tool_content .= "
            </div>
            <div class='card-body'>
                <ul class='list-group list-group-flush'>";

                        $tool_content .= "<li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langName</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . q($user_information['username']) . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langTitle</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . $user_information['title'] . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langConsultant</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . $user_information['tutor'] . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langType</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . $user_information['type'] . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langDate</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . $user_information['date'] . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langStartSession</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . $user_information['start_date'] . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langFinishSession</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . $user_information['end_date'] . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element completed_resources'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langCompletionResources</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . session_completed_resources_by_user($sessionID, $course_id, intval($_GET['u'])) . "
                                                </div>
                                            </div>
                                        </li>

                                        <li class='list-group-item element'>
                                            <div class='row row-cols-1 row-cols-md-2 g-1'>
                                                <div class='col-md-3 col-12'>
                                                    <strong class='title-default'>$langPercentageSessionCompletion</strong>
                                                </div>
                                                <div class='col-md-9 col-12 title-default-line-height'>
                                                    " . $user_information['percentage'] . "%
                                                </div>
                                            </div>
                                        </li>

                </ul>
            </div>
        </div>
    </div>";


    if (isset($_GET['format']) and $_GET['format'] == 'pdf') { // pdf format
        pdf_session_output($sessionID, intval($_GET['u']));
    } elseif (isset($_GET['format']) and $_GET['format'] == 'excel') {
        require_once 'modules/session/user_report_dump.php';
    } else {
        draw($tool_content, 2);
    }

} else if (!$is_simple_user) {

    $tool_content .= "
        <div class='col-sm-12'>
            <div class='table-responsive'>
                <table class='table-default'>
                    <thead>
                        <tr class='list-header'>
                            <th>$langSurnameName</th>
                            <th>$langPercentageSessionCompletion</th>
                            <th aria-label='$langSettingSelect'>" . icon('fa-gears') . "</th>
                            <th aria-label='$langSettingSelect'></th>
                        </tr>
                    </thead>";


    $result = users_session($sessionID);
    if (count($result) > 0) {
        foreach ($result as $row) {
            $tool_content .= "<tr>";
                $tool_content .= "<td>
                                    <p>
                                        <img class='user-icon-filename' src='".user_icon($row->id, IMAGESIZE_SMALL)."' alt='$langUser:".q(participant_name($row->id))."'>
                                        <span>" . q(participant_name($row->id)) . "</span>
                                    </p>
                                 </td>";
                $tool_content .= "<td>$row->percentage</td>";
                $tool_content .= "<td class='text-center'>" . icon('fa-line-chart', $langShowReportUserCurrentSession, "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;u=$row->id&amp;session=$sessionID") . "</td>";
                $tool_content .= "<td class='text-center'>
                                    <a class='link-color' data-bs-toggle='modal' href='#materialForUser{$row->id}' aria-label='$langMaterialForUser'>
                                        <span class='fa-solid fa-newspaper' data-bs-toggle='tooltip' data-bs-placement='bottom' data-bs-original-title='$langMaterialForUser'>
                                    </a>
                                  </td>";
            $tool_content .= "</tr>";


            $contentToModify = "";
            $materialToPdf = "";
            $materialToDelete = "";
            $tutorSession = 0;
            $action_msg = "$langAdd";

            if($is_consultant && !$is_coordinator){
                $tutorSession = $uid;
            }elseif($is_coordinator){
                $tutorSession = Database::get()->querySingle("SELECT creator FROM mod_session WHERE id = ?d", $sessionID)->creator;
            }

            // $contentInfo = Database::get()->queryArray("SELECT content FROM session_user_material 
            //                                             WHERE course_id = ?d
            //                                             AND session_id IN (SELECT id FROM mod_session WHERE creator = ?d)
            //                                             AND user_id = ?d", $course_id, $tutorSession, $row->id);

            $contentInfo = Database::get()->queryArray("SELECT content FROM session_user_material 
                                                        WHERE course_id = ?d
                                                        AND session_id = ?d
                                                        AND user_id = ?d", $course_id, $sessionID, $row->id);

            if(count($contentInfo) > 0){
                foreach($contentInfo as $c){
                    if(!empty($c->content)){
                        $contentToModify = $c->content;
                    }
                }
            }



            if(!empty($contentToModify)){
                $action_msg = "$langModify";
                $materialToPdf = "<a class='btn successAdminBtn' href='$_SERVER[SCRIPT_NAME]?course={$course_code}&session={$sessionID}&material_pdf=true&uMaterial={$row->id}' target='_blank'>$langDumpPDF</a>";
                $materialToDelete = "<a class='btn deleteAdminBtn' href='#deleteMaterialForUser{$row->id}' data-bs-toggle='modal' target='_blank'>$langDelete</a>";
            }

            $not_display = "";
            if($is_course_reviewer && !$is_consultant){
                $materialToPdf = "";
                $materialToDelete = "";
                $not_display = "d-none";
            }

            $tool_content .= "
            <div class='modal fade' id='materialForUser{$row->id}' tabindex='-1' aria-labelledby='materialForUser{$row->id}Label' aria-hidden='true'>
                <form method='post' action='$_SERVER[SCRIPT_NAME]?course={$course_code}&session={$sessionID}'>
                    <div class='modal-dialog modal-lg modal-success'>
                        <div class='modal-content'>
                            <div class='modal-header'>
                                <div class='modal-title'>
                                    <div class='icon-modal-default'><i class='fa-solid fa-cloud-arrow-up fa-xl Neutral-500-cl'></i></div>
                                    <h2 class='modal-title-default text-center mb-0 mt-2' id='materialForUser{$row->id}Label'>$langMaterialForUser</h2>
                                </div>
                            </div>
                            <div class='modal-body text-center'>
                                <input type='hidden' name='aboutU' value='{$row->id}' />
                                <input type='hidden' name='aboutSession' value='{$sessionID}' />
                                " . generate_csrf_token_form_field() . "
                                <input type='hidden' name='aboutTutor' value='{$tutorSession}' />
                                " . rich_text_editor('addContent', 4, 20, $contentToModify, options: array('id' => 'addContent')) . "
                            </div>
                            <div class='modal-footer d-flex justify-content-center align-items-center'>
                                <a class='btn cancelAdminBtn' href='' data-bs-dismiss='modal'>$langCancel</a>
                                <button type='submit' class='btn submitAdminBtnDefault $not_display' name='add_material'>$action_msg</button>
                                $materialToPdf
                                $materialToDelete
                            </div>
                        </div>
                    </div>
                </form>
            </div>";

            $tool_content .= "
            <div class='modal fade' id='deleteMaterialForUser{$row->id}' tabindex='-1' aria-labelledby='deleteMaterialForUser{$row->id}Label' aria-hidden='true'>
                <form method='post' action='$_SERVER[SCRIPT_NAME]?course={$course_code}&session={$sessionID}'>
                    <div class='modal-dialog modal-md modal-danger'>
                        <div class='modal-content'>
                            <div class='modal-header'>
                                <div class='modal-title'>
                                    <div class='icon-modal-default'><i class='fa-regular fa-trash-can fa-xl Accent-200-cl'></i></div>
                                    <h2 class='modal-title-default text-center mb-0' id='deleteMaterialForUser{$row->id}Label'>$langConfirmDelete</h2>
                                </div>
                            </div>
                            <div class='modal-body text-center'>
                                <input type='hidden' name='aboutU' value='{$row->id}' />
                                <input type='hidden' name='aboutTutor' value='{$tutorSession}' />
                                " . generate_csrf_token_form_field() . "
                            </div>
                            <div class='modal-footer d-flex justify-content-center align-items-center'>
                                <a class='btn cancelAdminBtn' href='' data-bs-dismiss='modal'>$langCancel</a>
                                <button type='submit' class='btn deleteAdminBtn' name='delete_material'>$langDelete</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>";



        }

 $tool_content .= "</table>
            </div>
        </div>";
    }else{
        $tool_content .= "<tr>
                            <td>&#8722;</td>
                            <td>&#8722;</td>
                            <td>&#8722;</td>
                          </tr>
                        </table></div></div>";
    }

     draw($tool_content, 2);

}


/**
 * @brief Take user information for surrent session
 * @param int $sid
 */

 function users_session($sid){

    require_once 'modules/progress/process_functions.php';

    global $course_id;

    $result = array();

    $result = Database::get()->queryArray("SELECT user.id,user.givenname,user.surname FROM mod_session_users
                                           LEFT JOIN user ON mod_session_users.participants=user.id
                                           WHERE mod_session_users.is_accepted = ?d
                                           AND mod_session_users.session_id = ?d", 1, $sid);

    if(count($result) > 0){
        $sql_badge = Database::get()->querySingle("SELECT id FROM badge WHERE course_id = ?d AND session_id = ?d", $course_id, $sid);
        if ($sql_badge) {
            $badge_id = $sql_badge->id;
        }
        foreach($result as $r){
            if(!is_remote_session($course_id,$sid)){
                check_session_completion_by_meeting_completed($sid,$r->id);
            }elseif(is_remote_session($course_id,$sid)){
                check_session_completion_by_tc_completed($sid,$r->id);
            }

            check_session_progress($sid,$r->id);
            check_session_completion_without_activities($sid);
            check_session_completion_with_expired_time($sid);
            if(isset($badge_id)){
                $per = get_cert_percentage_completion_by_user('badge',$badge_id,$r->id);
            }else{
                $per = 0;
            }

            $r->percentage = "
                <div class='progress' style='width:200px;'>
                    <div class='progress-bar' role='progressbar' style='width: $per%;' aria-valuenow='$per' aria-valuemin='0' aria-valuemax='100'>$per%</div>
                </div>
            ";
        }
    }

    return $result;
 }

/**
 * @brief Take user information for surrent session
 * @param int $cid
 * @param int $sid
 * @param int $u
 */
 function user_reference($sid,$cid,$u){

    global $langIndividualSession, $langGroupSession, $langNotRemote, $langRemote,
           $langDate, $langPercentageSessionCompletion, $langTools, $langRefernce,
           $langUserHasCompleted, $langNotUploadedDeliverable, $langCommentsByConsultant,
           $langNoCommentsAvailable, $langCompletedSessionWithoutActivity, 
           $langCompletedSessionMeeting, $langAutomaticCompletion;

    $session_info = Database::get()->querySingle("SELECT * FROM mod_session WHERE course_id = ?d AND id = ?d",$cid, $sid);
    $user_name = participant_name($u);
    $titleSession = title_session($cid,$sid);
    $typeSession = is_remote_session($cid,$sid) ? "$langRemote" : "$langNotRemote";
    $sql_badge = Database::get()->querySingle("SELECT id FROM badge WHERE course_id = ?d AND session_id = ?d", $cid, $sid);
    $criteria = "";
    $tools_completed = [];
    $tools_completed_msg = "";
    $comments_by_consultant = [];
    if ($sql_badge) {
        $badge_id = $sql_badge->id;
        $badge_criteria = Database::get()->queryArray("SELECT id,activity_type,resource FROM badge_criterion WHERE badge = ?d",$badge_id);
        if(count($badge_criteria) > 0){
            $titleCr = "";
            $criteria .= "<ul>";
            foreach($badge_criteria as $c){
                if($c->activity_type == 'document-submit'){
                    $tDoc = Database::get()->querySingle("SELECT * FROM session_resources WHERE res_id = ?d AND session_id = ?d",$c->resource,$sid);
                    if($tDoc){
                        $titleDoc = q($tDoc->title ?? $langTools." : ".$titleSession);
                        $titleCr = $titleDoc;
                        $completion = Database::get()->querySingle("SELECT is_completed,deliverable_comments FROM session_resources 
                                                                    WHERE doc_id = ?d AND from_user = ?d AND session_id = ?d",$c->resource, $u, $sid);
                        if($completion && $completion->is_completed){
                            $commentByConsultant = (!empty($completion->deliverable_comments)) ? $completion->deliverable_comments : "$langNoCommentsAvailable";
                            $tools_completed[] = $titleDoc . "<div style='margin-top:5px;'><strong style='text-decoration: underline;'>" . $langCommentsByConsultant . "</strong></div><ul><li style='margin-bottom:20px;'>" . $commentByConsultant . "</li></ul>";
                        }
                    }
                }elseif($c->activity_type == 'tc-completed'){
                    $tc = Database::get()->querySingle("SELECT * FROM session_resources WHERE res_id = ?d",$c->resource);
                    if($tc){
                        $titleTc = q($tc->title ?? $langTools." : ".$titleSession);
                        $titleCr = $titleTc;
                        $completion = Database::get()->querySingle("SELECT id FROM user_badge_criterion 
                                                                    WHERE user = ?d AND badge_criterion = ?d", $u, $c->id);
                        if($completion){
                            $tools_completed[] = $titleTc;
                        }
                    }
                }elseif($c->activity_type == 'noactivity'){
                    $titleCr = $langCompletedSessionWithoutActivity;
                    $tools_completed[] = $titleCr;
                }elseif($c->activity_type == 'meeting-completed'){
                    $titleCr = $langCompletedSessionMeeting;
                    $tools_completed[] = $titleCr;
                }elseif($c->activity_type == 'autocomplete'){
                    $titleCr = $langAutomaticCompletion;
                    $tools_completed[] = $titleCr;
                }
                $criteria .= "<li>$titleCr</li>";
            }
            $criteria .= "</ul>";

        }
    }

    if(count($tools_completed) > 0){
        foreach($tools_completed as $t){
            $tools_completed_msg .= "<ul><li>$t</li></ul>";
        }
    }else{
        $tools_completed_msg = "$langNotUploadedDeliverable";
    }

    if(!is_remote_session($cid,$sid)){
        check_session_completion_by_meeting_completed($sid,$u);
    }elseif(is_remote_session($cid,$sid)){
        check_session_completion_by_tc_completed($sid,$u);
    }

    check_session_progress($sid,$u);
    check_session_completion_without_activities($sid);
    check_session_completion_with_expired_time($sid);
    if(isset($badge_id)){
        $per = get_cert_percentage_completion_by_user('badge',$badge_id,$u);
    }else{
        $per = 0;
    }

    $infoTutor = Database::get()->querySingle("SELECT user.id,user.givenname,user.surname,mod_session.creator FROM mod_session
                                                    LEFT JOIN user ON user.id=mod_session.creator
                                                    WHERE mod_session.course_id = ?d
                                                    AND mod_session.id = ?d", $cid, $sid);

    $userInfo = [
        'username' => $user_name,
        'title' => $titleSession,
        'tutor' => q($infoTutor->givenname) . '&nbsp;' . q($infoTutor->surname),
        'type' => $typeSession,
        'date' => format_locale_date(strtotime($session_info->start), 'short', false),
        'start_date' => date("H:i", strtotime($session_info->start)),
        'end_date' => date("H:i", strtotime($session_info->finish)),
        'percentage' => $per,
        'tools' => $criteria,
        'has_completed' => $tools_completed_msg

    ];

    return $userInfo;
 }


/**
 * @brief output to pdf file
 * @return void
 * @throws \Mpdf\MpdfException
 */
function pdf_session_output($sid, $user_id) {
    global $currentCourseName, $course_id, $course_code;

    $sessionTitle = title_session($course_id,$sid);
    $sessionParticipant = uid_to_name($user_id);

    $pdf_title = $course_code . '__' . $sessionTitle . '__' . $sessionParticipant;
    $course_title = q("$currentCourseName");
    $module_type_title = q($sessionTitle);
    html_to_pdf($pdf_title, $course_title, $module_type_title);


    // $pdf_content = "
    //     <!DOCTYPE html>
    //     <html lang='el'>
    //     <head>
    //       <meta charset='utf-8'>
    //       <title>" . q("$currentCourseName") . "</title>
    //       <style>
    //         * { font-family: 'opensans'; }
    //         body { font-family: 'opensans'; font-size: 10pt; }
    //         small, .small { font-size: 8pt; }
    //         h1, h2, h3, h4 { font-family: 'roboto'; margin: .8em 0 0; }
    //         h1 { font-size: 16pt; }
    //         h2 { font-size: 12pt; border-bottom: 1px solid black; }
    //         h3 { font-size: 10pt; color: #158; border-bottom: 1px solid #158; }
    //         th { text-align: left; border-bottom: 1px solid #999; }
    //         td { text-align: left; }
    //         .text-success { color: #228B22; }
    //         .text-danger { color: #D22B2B; }
    //       </style>
    //     </head>
    //     <body>
    //     <h2> " . get_config('site_name') . " - " . q($currentCourseName) . "</h2>
    //     <h2> " . q($sessionTitle) . "</h2>";

    // // Array containing icons
    // $searchVal = array('&#10004;', '&#x2718;');
    // // Array containing replace icons with strings
    // $replaceVal = array('<strong class="text-success">' . $langHasParticipatedInTool . '</strong>', '<strong class="text-danger">' . $langHasNotParticipatedInTool . '</strong>');

    // $output = str_replace($searchVal, $replaceVal, $tool_content);

    // $pdf_content .= $output;
    // $pdf_content .= "</body></html>";

    // $defaultConfig = (new Mpdf\Config\ConfigVariables())->getDefaults();
    // $fontDirs = $defaultConfig['fontDir'];
    // $defaultFontConfig = (new Mpdf\Config\FontVariables())->getDefaults();
    // $fontData = $defaultFontConfig['fontdata'];

    // $image_height_header = setting_get(SETTING_COURSE_IMAGE_PRINT_HEADER_WIDTH, $course_id);
    // $image_height_footer = setting_get(SETTING_COURSE_IMAGE_PRINT_FOOTER_WIDTH, $course_id);
    // // for old courses
    // if ($image_height_header > 50) {
    //     $image_height_header = 20;
    // }
    // if ($image_height_footer > 50) {
    //     $image_height_footer = 15;
    // }
    // $mpdf = new Mpdf\Mpdf([
    //     'margin_top' => $image_height_header + 20,     // mm
    //     'margin_bottom' => $image_height_footer + 10,  // mm
    //     'tempDir' => _MPDF_TEMP_PATH,
    //     'fontDir' => array_merge($fontDirs, [ $webDir . '/template/modern/fonts' ]),
    //     'fontdata' => $fontData + [
    //             'opensans' => [
    //                 'R' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-regular.ttf',
    //                 'B' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-700.ttf',
    //                 'I' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-italic.ttf',
    //                 'BI' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-700italic.ttf'
    //             ],
    //             'roboto' => [
    //                 'R' => 'roboto-v15-latin_greek_cyrillic_greek-ext-regular.ttf',
    //                 'I' => 'roboto-v15-latin_greek_cyrillic_greek-ext-italic.ttf',
    //             ]
    //         ]
    // ]);

    
    // $mpdf->SetHTMLHeader(get_platform_logo());
    // $footerHtml = '
    // <div>
    //     <table width="100%" style="border: none;">
    //         <tr>
    //             <td style="text-align: left;">{DATE j-n-Y}</td>
    //             <td style="text-align: right;">{PAGENO} / {nb}</td>
    //         </tr>
    //     </table>
    // </div>
    // ' . get_platform_logo('','footer') . '';
    // $mpdf->SetHTMLFooter($footerHtml);
    // $mpdf->SetCreator(course_id_to_prof($course_id));
    // $mpdf->SetAuthor(course_id_to_prof($course_id));
    // $mpdf->WriteHTML($pdf_content);
    // $pdfTitle = $course_code . '__' . $sessionTitle . '__' . $sessionParticipant;
    // $mpdf->Output("$pdfTitle.pdf", 'I'); // 'D' or 'I' for download / inline display
    // exit;
}


/**
 * @brief output to pdf file for materials
 * @return void
 * @throws \Mpdf\MpdfException
 */
function pdf_user_material_output($sid,$content_m,$user_n) {
    global $currentCourseName, $webDir, $course_id, $course_code, 
           $language, $langMaterialForUser, $langConsultant;

    $sessionTitle = title_session($course_id,$sid);
    $start_finish = Database::get()->querySingle("SELECT `start`,finish FROM mod_session WHERE id = ?d AND course_id = ?d", $sid, $course_id);
    $startSession = date('d-m-Y H:i', strtotime($start_finish->start));
    $finishSession = date('H:i', strtotime($start_finish->finish));
    $nameUser = participant_name($user_n);
    $infoConsultant = Database::get()->querySingle("SELECT user.id,user.givenname,user.surname,mod_session.creator FROM mod_session
                                                    LEFT JOIN user ON user.id=mod_session.creator
                                                    WHERE mod_session.course_id = ?d
                                                    AND mod_session.id = ?d", $course_id, $sid);


    $pdf_title = "$course_code user_material";
    $course_title = q("$currentCourseName");
    $module_type_title = q($sessionTitle) . '____' . $startSession .'-' . $finishSession . '____' . $langConsultant . ': ' . q($infoConsultant->givenname . ' ' . $infoConsultant->surname) . '____' . $langMaterialForUser . ': ' . q($nameUser);
    html_to_pdf($pdf_title, $course_title, $module_type_title, $content_m);

    
    // $pdf_mcontent = "
    //     <!DOCTYPE html>
    //     <html lang='el'>
    //     <head>
    //       <meta charset='utf-8'>
    //       <title>" . q("$currentCourseName") . "</title>
    //       <style>
    //         * { font-family: 'opensans'; }
    //         body { font-family: 'opensans'; font-size: 10pt; }
    //         small, .small { font-size: 8pt; }
    //         h1, h2, h3, h4 { font-family: 'roboto'; margin: .8em 0 0; }
    //         h1 { font-size: 16pt; }
    //         h2 { font-size: 12pt; border-bottom: 1px solid black; }
    //         h3 { font-size: 10pt; color: #158; border-bottom: 1px solid #158; }
    //       </style>
    //     </head>
    //     <body>
    //     <h2> " . get_config('site_name') . " - " . q($currentCourseName) . "</h2>
    //     <h2> " . q($sessionTitle) . "&nbsp;&nbsp;&nbsp;($startSession - $finishSession)</h2>
    //     <h2 class='text-heading-h3'>$langConsultant:&nbsp;&nbsp;$infoConsultant->givenname&nbsp;$infoConsultant->surname</h2>
    //     <h2 class='text-heading-h3'>$langMaterialForUser:&nbsp;&nbsp;" . q($nameUser) . "<h2>";

    // $pdf_mcontent .= $content_m;

    // $pdf_mcontent .= "</body></html>";

    // $defaultConfig = (new Mpdf\Config\ConfigVariables())->getDefaults();
    // $fontDirs = $defaultConfig['fontDir'];
    // $defaultFontConfig = (new Mpdf\Config\FontVariables())->getDefaults();
    // $fontData = $defaultFontConfig['fontdata'];

    // $image_height_header = setting_get(SETTING_COURSE_IMAGE_PRINT_HEADER_WIDTH, $course_id);
    // $image_height_footer = setting_get(SETTING_COURSE_IMAGE_PRINT_FOOTER_WIDTH, $course_id);
    // // for old courses
    // if ($image_height_header > 50) {
    //     $image_height_header = 20;
    // }
    // if ($image_height_footer > 50) {
    //     $image_height_footer = 15;
    // }
    // $mpdf = new Mpdf\Mpdf([
    //     'margin_top' => $image_height_header + 20,     // mm
    //     'margin_bottom' => $image_height_footer + 10,  // mm
    //     'tempDir' => _MPDF_TEMP_PATH,
    //     'fontDir' => array_merge($fontDirs, [ $webDir . '/template/modern/fonts' ]),
    //     'fontdata' => $fontData + [
    //             'opensans' => [
    //                 'R' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-regular.ttf',
    //                 'B' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-700.ttf',
    //                 'I' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-italic.ttf',
    //                 'BI' => 'open-sans-v13-greek_cyrillic_latin_greek-ext-700italic.ttf'
    //             ],
    //             'roboto' => [
    //                 'R' => 'roboto-v15-latin_greek_cyrillic_greek-ext-regular.ttf',
    //                 'I' => 'roboto-v15-latin_greek_cyrillic_greek-ext-italic.ttf',
    //             ]
    //         ]
    // ]);

    // $mpdf->SetHTMLHeader(get_platform_logo());
    // $footerHtml = '
    // <div>
    //     <table width="100%" style="border: none;">
    //         <tr>
    //             <td style="text-align: left;">{DATE j-n-Y}</td>
    //             <td style="text-align: right;">{PAGENO} / {nb}</td>
    //         </tr>
    //     </table>
    // </div>
    // ' . get_platform_logo('','footer') . '';
    // $mpdf->SetHTMLFooter($footerHtml);
    // $mpdf->SetCreator(course_id_to_prof($course_id));
    // $mpdf->SetAuthor(course_id_to_prof($course_id));
    // $mpdf->WriteHTML($pdf_mcontent);
    // $mpdf->Output("$course_code user_material.pdf", 'I'); // 'D' or 'I' for download / inline display
    // exit;
}
