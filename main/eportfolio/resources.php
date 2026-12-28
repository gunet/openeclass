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

$require_login = false;
$guest_allowed = true;

require_once '../../include/baseTheme.php';
require_once 'main/eportfolio/eportfolio_functions.php';
require_once 'include/lib/forcedownload.php';
require_once 'include/lib/fileDisplayLib.inc.php';
require_once 'modules/group/group_functions.php';
require_once 'modules/sharing/sharing.php';
require_once 'modules/progress/process_functions.php';

$head_content .= "
<script>
    document.addEventListener('DOMContentLoaded', function () {
        $('#warning_user_collection').on('click', function () {
            const oneWeek = 7 * 24 * 60 * 60;
            document.cookie = 'hide_warning_user_collection=1; max-age=' + oneWeek + '; path=/; SameSite=Lax';
        });
        $('#warning_user_bio').on('click', function () {
            const oneWeek = 7 * 24 * 60 * 60;
            document.cookie = 'hide_warning_user_bio=1; max-age=' + oneWeek + '; path=/; SameSite=Lax';
        });
    });
</script>
";

$visibility_vars = array(
    EPF_VISIBLE_PUBLIC => array(
        'fa_icon' => 'fa-globe',
        'fa_icon_title' => $langOpenToRegisteredUsers,
        'users_selected' => "",
        'public_selected' => "selected",
        'private_selected' => ""
    ),
    EPF_VISIBLE_USERS => array(
        'fa_icon' => 'fa-users',
        'fa_icon_title' => $langOpenToRegisteredUsers,
        'users_selected' => "selected",
        'public_selected' => "",
        'private_selected' => ""
    ),
    EPF_VISIBLE_PRIVATE => array(
        'fa_icon' => 'fa-lock',
        'fa_icon_title' => $langProfileInfoPrivate,
        'users_selected' => "",
        'public_selected' => "",
        'private_selected' => "selected"
    )
);

if (!get_config('eportfolio_enable')) {
    $tool_content = "<div class='alert alert-danger alert-dismissible'><i class='fa-solid fa-circle-xmark fa-lg'></i><span>$langePortfolioDisabled</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>";
    if ($session->status == 0) {
        draw($tool_content, 0);
    } else {
        draw($tool_content, 1);
    }
    exit;
}

if (isset($_GET['token'])) {
    $eportf_user = Database::get()->querySingle("SELECT id FROM user WHERE eportfolio_token = ?s", $_GET['token']);
    if (empty($eportf_user)) {
        redirect_to_home_page();
        exit;
    } else {
        $id = $eportf_user->id;
        if (isset($_SESSION['uid']) && ($id == $_SESSION['uid'])) {
            $toolName = $langMyePortfolio;
            $pageName = $langResourcesCollection;
        } else {
            $toolName = $langUserePortfolio.' - '.$langResourcesCollection;
            $pageName = q(uid_to_name($id));
        }
    }
} else {
    if ($session->status == 0) {
        redirect_to_home_page();
        exit;
    } else {
        $id = $uid;
        $toolName = $langUserePortfolio.' - '.$langResourcesCollection;
    }
}

if ($uid == $id) {
    $navigation[] = array("url" => "{$urlAppend}main/profile/display_profile.php", "name" => $langMyProfile);
    $navigation[] = array("url" => "{$urlAppend}main/eportfolio/index.php", "name" => $langMyePortfolio);
}

$userdata = Database::get()->querySingle("SELECT surname, givenname, eportfolio_enable, eportfolio_token
                                          FROM user WHERE id = ?d", $id);

if ($userdata) {
    if ($uid == $id) {

        if (isset($_POST['visibility']) && !in_array($_POST['visibility'], [EPF_VISIBLE_PUBLIC, EPF_VISIBLE_USERS, EPF_VISIBLE_PRIVATE])) {
            Session::flash('message', $langGeneralError);
            Session::flash('alert-class', 'alert-danger');
            redirect_to_home_page("main/eportfolio/resources.php");
            exit;
        }

        if (isset($_GET['toggle_val'])) {
            if ($_GET['toggle_val'] == 'on') {
                Database::get()->query("UPDATE user SET eportfolio_enable = ?d WHERE id = ?d", 1, $id);
            } elseif ($_GET['toggle_val'] == 'off') {
                Database::get()->query("UPDATE user SET eportfolio_enable = ?d WHERE id = ?d", 0, $id);
            }
            redirect_to_home_page("main/eportfolio/resources.php");
        }

        if ($userdata->eportfolio_enable == 0) {
            $tool_content .= "<div class='col-12'><div class='alert alert-warning alert-dismissible'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langePortfolioDisableWarning</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div></div>";
        }

        if (isset($_GET['view']) && $_GET['view'] == 'public') {
            $view_str = "?view=public";
            $preview_info_div = "<div class='col-12'><div class='alert alert-info alert-dismissible'><i class='fa-solid fa-circle-info fa-lg'></i><span>
                    $langePortfolioPreviewAsGuest</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div></div>";
        } elseif (isset($_GET['view']) && $_GET['view'] == 'registered') {
            $view_str = "?view=registered";
            $preview_info_div = "<div class='col-12'><div class='alert alert-info alert-dismissible'><i class='fa-solid fa-circle-info fa-lg'></i><span>
                    $langePortfolioPreviewAsRegistered</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div></div>";
        } else {
            $view_str = "";
            $preview_info_div = "";
        }

        $action_bar = action_bar(array(
            array('title' => $langSee,
                    'icon' => 'fa-solid fa-binoculars',
                    'level' => 'primary',
                    'options' => array(
                        array('class' => '', 'title' => $langNotRegistered,
                              'url' => "{$urlAppend}main/eportfolio/resources.php?view=public",
                              'icon' => 'fa-solid fa-globe'),
                        array('class' => '', 'title' => $langRegisteredUsers,
                              'url' => "{$urlAppend}main/eportfolio/resources.php?view=registered",
                              'icon' => 'fa-solid fa-users'),
                        array('class' => '', 'title' => $langUser,
                              'url' => "{$urlAppend}main/eportfolio/resources.php",
                              'icon' => 'fa-solid fa-lock'),
                )),
            array('title' => $userdata->eportfolio_enable ? $langViewHide : $langViewShow,
                'url' => $userdata->eportfolio_enable ? "{$urlAppend}main/eportfolio/index.php?toggle_val=off" : "{$urlAppend}main/eportfolio/index.php?toggle_val=on",
                'icon' => $userdata->eportfolio_enable ? 'fa-eye-slash' : 'fa-eye',
                'level' => 'primary'),
            array('title' => $langBio,
                'url' => "{$urlAppend}main/eportfolio/index.php?action=get_bio",
                'icon' => 'fa-solid fa-book-open',
                'level' => 'primary',
                'show' => file_exists("$webDir/courses/eportfolio/userbios/$id/bio.pdf")),
            array('title' => $langUploadBio,
                'url' => "{$urlAppend}main/eportfolio/bio_upload.php",
                'icon' => 'fa-upload'),
            array('title' => $langEditChange,
                'url' => "{$urlAppend}main/eportfolio/edit_eportfolio.php",
                'icon' => 'fa-edit' ),
        ));
        $tool_content .= $action_bar;


        if (!isset($_COOKIE['hide_warning_user_collection'])) {
        $tool_content .= "<div class='col-12'><div id='warning_user_collection' class='alert alert-info alert-dismissible'><i class='fa-solid fa-circle-info fa-lg'></i><span>
                            $langePortfolioCollectionUserInfo</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                          </div></div>";
        }
        
        if (!file_exists("$webDir/courses/eportfolio/userbios/$id/bio.pdf") && !isset($_COOKIE['hide_warning_user_bio'])) {
            $tool_content .= "<div class='col-12'><div id='warning_user_bio' class='alert alert-warning alert-dismissible'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>
                    $langePortfolioAddCVPrompt</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>";
        }

        $tool_content .= $preview_info_div;

        if (isset($_GET['action']) && $_GET['action'] == 'add') {
            if (isset($_GET['type']) && isset($_GET['rid'])) {
                $rtype = $_GET['type'];
                $rid = intval($_GET['rid']);
                
                $resourceExists = Database::get()->querySingle("SELECT id FROM eportfolio_resource WHERE user_id = ?d AND resource_id = ?d AND resource_type = ?s", $uid, $rid, $rtype);
                if ($resourceExists) {
                    Session::flash('message', $langResourceExists);
                    Session::flash('alert-class', 'alert-warning');
                } else {
                    if ($rtype == 'blog') {
                        $post = Database::get()->querySingle("SELECT * FROM blog_post WHERE id = ?d AND user_id = ?d", $rid, $uid);
                        if ($post) {
                            if ($post->course_id > 0) {
                                $course_status = Database::get()->querySingle("SELECT visible FROM course WHERE id = ?d", $post->course_id)->visible;
                                $module_status = Database::get()->querySingle("SELECT visible FROM course_module WHERE course_id = ?d AND module_id = ?d", $post->course_id, MODULE_ID_BLOG)->visible;
                                if ($course_status != COURSE_INACTIVE AND $module_status) {
                                    $course_post_proceed = TRUE;
                                } else {
                                    $course_post_proceed = FALSE;
                                }
                            }

                            if ($course_post_proceed || ($post->course_id == 0 && get_config('personal_blog'))) {
                                if ($post->user_id == $uid){
                                    if ($post->course_id == 0) { //personal blog post
                                        $course_title = '';
                                    } else {
                                        $course_title = Database::get()->querySingle("SELECT title FROM course WHERE id = ?d", $post->course_id)->title;
                                    }
                                }
                                $data = array('title' => $post->title, 'content' => $post->content, 'timestamp' => $post->time);
                                $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                                $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                                Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                        VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid,$rid,'blog',$post->course_id,$course_title,serialize($data),$visibility,$reflection_comments);
                                Session::flash('message', $langePortfolioResourceAdded);
                                Session::flash('alert-class', 'alert-success');
                                $tool_content .= "
                                                <div class='col-12'>
                                                    <div class='alert alert-success alert-dismissible fade show' role='alert'><i class='fa-solid fa-circle-check fa-lg'></i><span>$langePortfolioResourceAdded</span></div>
                                                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='$langClose'></button>
                                                </div>";
                            }
                        } else {
                            Session::flash('message', $langGeneralError);
                            Session::flash('alert-class', 'alert-danger');
                        }
                        redirect_to_home_page("main/eportfolio/resources.php");
                    } elseif ($rtype == 'work_submission') {
                        $submission = Database::get()->querySingle("SELECT * FROM assignment_submit WHERE assignment_id = ?d AND uid = ?d", $rid, $uid);
                        if($submission) {
                            $work = Database::get()->querySingle("SELECT * FROM assignment WHERE id = ?d", $submission->assignment_id);
                            $course_status = Database::get()->querySingle("SELECT visible FROM course WHERE id = ?d", $work->course_id)->visible;
                            $module_status = Database::get()->querySingle("SELECT visible FROM course_module WHERE course_id = ?d AND module_id = ?d", $work->course_id, MODULE_ID_ASSIGN)->visible;
                            if ($module_status AND $course_status != COURSE_INACTIVE) {
                                if ( ($submission->group_id == 0 && $submission->uid == $uid) ||
                                    ($submission->group_id != 0 && array_key_exists($submission->group_id, user_group_info($uid, $work->course_id))) ) {

                                    $course_info = Database::get()->querySingle("SELECT title,code FROM course WHERE id = ?d", $work->course_id);
                                    $course_title = $course_info->title;
                                    $course_code =  $course_info->code;

                                    $data = array('title' => $work->title, 'descr' => $work->description, 'subm_date' => $submission->submission_date,
                                                'max_grade' => $work->max_grade, 'subm_text' => $submission->submission_text, 'grade' => $submission->grade,
                                                'group_id' => $submission->group_id);

                                    //create dir for user
                                    if (!file_exists($webDir."/courses/eportfolio/work_submissions/".$uid)) {
                                        @mkdir($webDir."/courses/eportfolio/work_submissions/".$uid, 0777);
                                    }

                                    //assignment file
                                    if (!empty($work->file_path)) {
                                        $ass_file_path_explode = explode("/", $work->file_path);
                                        $ass_file_extension = pathinfo($webDir.'courses/'.$course_code.'/work/'.$ass_file_path_explode[0].'/'.rawurlencode($ass_file_path_explode[1]), PATHINFO_EXTENSION);
                                        $ass_source = $urlServer.'courses/'.$course_code.'/work/admin_files/'.$ass_file_path_explode[0].'/'.rawurlencode($ass_file_path_explode[1]);
                                        $ass_dest = 'courses/eportfolio/work_submissions/'.$uid.'/'.uniqid().'.'.$ass_file_extension;
                                        copy($ass_source,$ass_dest);
                                        $data['assignment_file'] = $ass_dest;
                                    } else {
                                        $data['assignment_file'] = $work->file_path;
                                    }

                                    //submission file
                                    if (!empty($submission->file_path)) {
                                        $subm_file_path_explode = explode("/", $submission->file_path);
                                        $subm_file_extension = pathinfo($webDir.'courses/'.$course_code.'/work/'.$subm_file_path_explode[0].'/'.rawurlencode($subm_file_path_explode[1]), PATHINFO_EXTENSION);
                                        $subm_source = $urlServer.'courses/'.$course_code.'/work/'.$subm_file_path_explode[0].'/'.rawurlencode($subm_file_path_explode[1]);
                                        $subm_dest = 'courses/eportfolio/work_submissions/'.$uid.'/'.uniqid().'.'.$subm_file_extension;
                                        copy($subm_source,$subm_dest);
                                        $data['submission_file'] = $subm_dest;
                                    } else {
                                        $data['submission_file'] = $submission->file_path;
                                    }

                                    $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                                    $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                                    Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                        VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid,$rid,'work_submission',$work->course_id,$course_title,serialize($data),$visibility,$reflection_comments);
                                    Session::flash('message', $langePortfolioResourceAdded);
                                    Session::flash('alert-class', 'alert-success');
                                }
                            }
                        } else {
                            Session::flash('message', $langGeneralError);
                            Session::flash('alert-class', 'alert-danger');
                        }
                        redirect_to_home_page("main/eportfolio/resources.php");
                    } elseif ($rtype == 'mydocs') {
                        if (($session->status == USER_TEACHER && get_config('mydocs_teacher_enable')) || ($session->status == USER_STUDENT && get_config('mydocs_student_enable'))) {
                            $document = Database::get()->querySingle("SELECT * FROM document WHERE id = ?d AND subsystem = ?d AND subsystem_id = ?d AND format <> ?s", $rid, MYDOCS, $uid, '.dir');

                            if ($document) {
                                $data = array('title' => $document->title, 'filename' => $document->filename, 'comment' => $document->comment,
                                            'subject' => $document->subject, 'description' => $document->description, 'date' => $document->date,
                                            'date_modified' => $document->date_modified, 'format' => $document->format);

                                //create dir for user
                                if (!file_exists($webDir."/courses/eportfolio/mydocs/".$uid)) {
                                    @mkdir($webDir."/courses/eportfolio/mydocs/".$uid, 0777);
                                }

                                if ($document->extra_path) {
                                    $data['extra_path'] = $document->extra_path;
                                } else {
                                    $file_source = $urlServer.'courses/mydocs/'.$uid.$document->path;
                                    $path_extension = pathinfo($file_source, PATHINFO_EXTENSION);
                                    $file_dest = 'courses/eportfolio/mydocs/'.$uid.'/'.uniqid().'.'.$path_extension;
                                    copy($file_source,$file_dest);
                                    $data['file_path'] = $file_dest;
                                }

                                $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                                $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                                Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                        VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid, $rid, 'mydocs', 0 ,'', serialize($data), $visibility,$reflection_comments);

                                Session::flash('message', $langePortfolioResourceAdded);
                                Session::flash('alert-class', 'alert-success');
                            }
                        } else {
                            Session::flash('message', $langGeneralError);
                            Session::flash('alert-class', 'alert-danger');
                        }
                        redirect_to_home_page("main/eportfolio/resources.php");
                    } elseif ($rtype == 'external_achievements') {
                        if (($session->status == USER_TEACHER && get_config('mydocs_teacher_enable')) || ($session->status == USER_STUDENT && get_config('mydocs_student_enable'))) {
                            $document = Database::get()->querySingle("SELECT * FROM document WHERE id = ?d AND subsystem = ?d AND subsystem_id = ?d AND format <> ?s", $rid, MYDOCS, $uid, '.dir');

                            if ($document) {
                                $data = array('title' => $document->title, 'filename' => $document->filename, 'comment' => $document->comment,
                                            'subject' => $document->subject, 'description' => $document->description, 'date' => $document->date,
                                            'date_modified' => $document->date_modified, 'format' => $document->format);

                                //create dir for user
                                if (!file_exists($webDir."/courses/eportfolio/mydocs/".$uid)) {
                                    @mkdir($webDir."/courses/eportfolio/mydocs/".$uid, 0777);
                                }

                                if ($document->extra_path) {
                                    $data['extra_path'] = $document->extra_path;
                                } else {
                                    $file_source = $urlServer.'courses/mydocs/'.$uid.$document->path;
                                    $path_extension = pathinfo($file_source, PATHINFO_EXTENSION);
                                    $file_dest = 'courses/eportfolio/mydocs/'.$uid.'/'.uniqid().'.'.$path_extension;
                                    copy($file_source,$file_dest);
                                    $data['file_path'] = $file_dest;
                                }

                                $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                                $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                                $data['description'] = (!empty($_POST['external_achievement_descr'])) ? $_POST['external_achievement_descr'] : '';
                                Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                        VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid, $rid, 'external_achievements', 0 ,'', serialize($data), $visibility,$reflection_comments);

                                Session::flash('message', $langePortfolioResourceAdded);
                                Session::flash('alert-class', 'alert-success');
                            }
                        } else {
                            Session::flash('message', $langGeneralError);
                            Session::flash('alert-class', 'alert-danger');
                        }
                        redirect_to_home_page("main/eportfolio/resources.php");
                    } elseif ($rtype == 'my_badges') {
                        $userBadge = Database::get()->querySingle("SELECT id,completed_criteria,total_criteria,assigned FROM user_badge WHERE user = ?d AND badge = ?d", $uid, $rid);
                        if ($userBadge && $userBadge->completed_criteria == $userBadge->total_criteria) {
                            $badgeInfo = Database::get()->querySingle("SELECT * FROM badge WHERE id = ?d", $rid);
                            $data = array('title' => $badgeInfo->title, 'issuer' => $badgeInfo->issuer, 'description' => $badgeInfo->description, 
                                        'icon' => $badgeInfo->icon, 'course_id' => course_id_to_title($badgeInfo->course_id),
                                        'date_created' => $badgeInfo->created, 'date_expired' => $badgeInfo->expires, 'assigned' => $userBadge->assigned, 'badgeId' => $rid);
    
                            $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                            $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                            Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                                    VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid, $rid, 'my_badges', $badgeInfo->course_id ,course_id_to_title($badgeInfo->course_id), serialize($data), $visibility, $reflection_comments);
    
                            Session::flash('message', $langePortfolioResourceAdded);
                            Session::flash('alert-class','alert-success');
                        } elseif ($userBadge && $userBadge->completed_criteria < $userBadge->total_criteria) {
                            Session::flash('message', $langNoCompleted);
                            Session::flash('alert-class', 'alert-warning');
                        }
                        redirect_to_home_page("main/mycertificates.php");
                    } elseif ($rtype == 'external_badges') {
                        $userBadge = Database::get()->querySingle("SELECT * FROM user_badge_external WHERE user_id = ?d AND id = ?d", $uid, $rid);
                        if ($userBadge) {
                            $data = array('title' => $userBadge->title, 'issuer' => $userBadge->issuer, 'description' => $userBadge->description, 
                                        'icon' => $userBadge->image_url, 'issued_on' => $userBadge->issued_on, 'badgeId' => $rid);
    
                            $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                            $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                            Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                                    VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid, $rid, 'external_badges', 0, '', serialize($data), $visibility, $reflection_comments);
    
                            Session::flash('message', $langePortfolioResourceAdded);
                            Session::flash('alert-class','alert-success');
                        } else {
                            Session::flash('message', $langGeneralError);
                            Session::flash('alert-class', 'alert-warning');
                        }
                        redirect_to_home_page("main/profile/display_profile.php");
                    } elseif ($rtype == 'my_certificates') {
                        $userCertificate = Database::get()->querySingle("SELECT id,completed_criteria,total_criteria FROM user_certificate WHERE user = ?d AND `certificate` = ?d", $uid, $rid);
                        if ($userCertificate && $userCertificate->completed_criteria == $userCertificate->total_criteria) {
                            $certificateInfo = Database::get()->querySingle("SELECT * FROM `certificate` WHERE id = ?d", $rid);
                            $data = array('title' => $certificateInfo->title, 'issuer' => $certificateInfo->issuer, 'description' => $certificateInfo->description, 
                                        'template' => $certificateInfo->template, 'message' => $certificateInfo->message, 'course_id' => course_id_to_title($certificateInfo->course_id),
                                        'date_created' => $certificateInfo->created, 'date_expired' => $certificateInfo->expires, 'certificateId' => $rid);

                            $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                            $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                            Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                    VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid, $rid, 'my_certificates', $certificateInfo->course_id ,course_id_to_title($certificateInfo->course_id), serialize($data), $visibility, $reflection_comments);
                            Session::flash('message', $langePortfolioResourceAdded);
                            Session::flash('alert-class','alert-success');
                        } elseif ($userCertificate && $userCertificate->completed_criteria < $userCertificate->total_criteria) {
                            Session::flash('message', $langNoCompleted);
                            Session::flash('alert-class', 'alert-warning');
                        }
                        redirect_to_home_page("main/mycertificates.php");
                    } elseif ($rtype == 'note') {
                        $note = Database::get()->querySingle("SELECT * FROM note WHERE id = ?d AND user_id = ?d", $rid, $uid);
                        if($note && get_config('enable_quick_note')) {
                            $data = array('title' => $note->title, 'content' => $note->content, 'date_time' => $note->date_time);
                            $visibility = (isset($_POST['visibility'])) ? intval($_POST['visibility']) : EPF_VISIBLE_PUBLIC;
                            $reflection_comments = (!empty($_POST['reflection_comments'])) ? $_POST['reflection_comments'] : '';
                            if (empty($note->reference_obj_course)) {
                                Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type,course_id,course_title,data,visibility,reflection_comments)
                                    VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid, $rid, 'note', 0, '', serialize($data), $visibility,$reflection_comments);
                            } else {
                                Database::get()->query("INSERT INTO eportfolio_resource (user_id,resource_id,resource_type, course_id,course_title,data,visibility,reflection_comments)
                                    VALUES (?d,?d,?s,?d,?s,?s,?d,?s)", $uid, $rid, 'note', $note->reference_obj_course, course_id_to_title($note->reference_obj_course), serialize($data),$visibility,$reflection_comments);
                            }
                            Session::flash('message', $langePortfolioResourceAdded);
                            Session::flash('alert-class','alert-success');
                        } else {
                            Session::flash('message', $langGeneralError);
                            Session::flash('alert-class', 'alert-danger');
                        }
                        redirect_to_home_page("main/eportfolio/resources.php");
                    }
                }
            }
        } elseif (isset($_GET['action']) && $_GET['action'] == 'remove' && isset($_GET['er_id'])) {

            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
                csrf_token_error();
            }

            $er_id = intval($_GET['er_id']);
            $info = Database::get()->querySingle("SELECT resource_type, data FROM eportfolio_resource WHERE user_id = ?d AND id = ?d", $uid, $er_id);
            if ($info) {
                if ($info->resource_type == 'work_submission') {
                    $data_array = unserialize($info->data, ['allowed_classes' => false]);
                    @unlink($webDir.'/'.$data_array["assignment_file"]);
                    @unlink($webDir.'/'.$data_array["submission_file"]);
                } elseif ($info->resource_type == 'mydocs') {
                    $data_array = unserialize($info->data, ['allowed_classes' => false]);
                    @unlink($webDir.'/'.$data_array["file_path"]);
                }
                Database::get()->query("DELETE FROM eportfolio_resource WHERE id = ?d", $er_id);
                Session::flash('message', $langePortfolioResourceRemoved);
                Session::flash('alert-class', 'alert-success');
                if (isset($_GET['mycertsview'])) {
                    redirect_to_home_page("main/mycertificates.php");
                } else {
                    redirect_to_home_page("main/eportfolio/resources.php");
                }
            } else {
                Session::flash('message', $langGeneralError);
                Session::flash('alert-class', 'alert-danger');
                if (isset($_GET['mycertsview'])) {
                    redirect_to_home_page("main/mycertificates.php");
                } else {
                    redirect_to_home_page("main/eportfolio/resources.php");
                }
            }
        }

        //visibility settings form submitted
        if(!isset($_GET['view']) && isset($_POST['resource_type']) && isset($_POST['resource_id']) && isset($_POST['visibility'])) {

            if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
                csrf_token_error();
            }

            $q = Database::get()->querySingle("SELECT id FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND resource_id = ?d",
                $uid, $_POST['resource_type'], intval($_POST['resource_id'])); 
            if ($q) {
                Database::get()->query("UPDATE eportfolio_resource SET visibility = ?d WHERE user_id = ?d AND resource_type = ?s AND resource_id = ?d",
                intval($_POST['visibility']), $uid, $_POST['resource_type'], intval($_POST['resource_id']));
            }
        }
    } else {
        if ($userdata->eportfolio_enable == 0) {
            $tool_content = "<div class='col-sm-12'><div class='alert alert-danger alert-dismissible'><i class='fa-solid fa-circle-xmark fa-lg'></i><span>$langUserePortfolioDisabled</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div></div>";
            if ($session->status == 0) {
                draw($tool_content, 0);
            } else {
                draw($tool_content, 1);
            }
            exit;
        }

        $action_bar = action_bar(array(
                array('title' => $langBio,
                      'url' => "{$urlAppend}main/eportfolio/index.php?action=get_bio&amp;token=$userdata->eportfolio_token",
                      'icon' => 'fa-solid fa-book-open',
                      'level' => 'primary-label',
                      'show' => file_exists("$webDir/courses/eportfolio/userbios/$id/bio.pdf")),
                array('title' => $langBack,
                      'url' => "{$urlAppend}main/eportfolio/index.php?token=$userdata->eportfolio_token",
                      'icon' => 'fa-reply',
                      'level' => 'primary-label')
            ));
        $tool_content .= $action_bar;
    }

    if (!isset($_SESSION['uid'])) {
        $visibility_query = "visibility=".EPF_VISIBLE_PUBLIC;
    } else {
        if ($_SESSION['uid'] == $id) {
            $visibility_query = "visibility<=".EPF_VISIBLE_PRIVATE;
            if (isset($_GET['view'])) { //preview mode
                if ($_GET['view']=='public') {
                    $visibility_query = "visibility=".EPF_VISIBLE_PUBLIC;
                } elseif ($_GET['view']=='registered') {
                    $visibility_query = "visibility<=".EPF_VISIBLE_USERS;
                }
            }
        } else {
            $visibility_query = "visibility<=".EPF_VISIBLE_USERS;
        }
    }

    if (isset($_GET['action']) && $_GET['action'] == 'get') {
        if (isset($_GET['type']) && isset($_GET['er_id'])) {
            if ($_GET['type'] == 'assignment' || $_GET['type'] == 'submission') {
                $info = Database::get()->querySingle("SELECT data FROM eportfolio_resource WHERE user_id = ?d
                                    AND resource_type = ?s AND id = ?d AND ".$visibility_query, $id, 'work_submission', intval($_GET['er_id']));
                if ($info) {
                    $data_array = unserialize($info->data, ['allowed_classes' => false]);
                    if ($_GET['type'] == 'assignment') {
                        $file_info = $data_array['assignment_file'];
                    } elseif ($_GET['type'] == 'submission') {
                        $file_info = $data_array['submission_file'];
                    }
                    if (!empty($file_info)) {
                        $file = str_replace('\\', '/', $webDir)."/".$file_info;
                        $extension = pathinfo($file, PATHINFO_EXTENSION);
                        if (file_exists($file)) {
                            send_file_to_client($file, 'file.'.$extension, null, true);
                        }
                    }
                }
            } elseif ($_GET['type'] == 'mydocs') {
                $info = Database::get()->querySingle("SELECT data FROM eportfolio_resource WHERE user_id = ?d
                                    AND resource_type = ?s AND id = ?d AND ".$visibility_query, $id, 'mydocs', intval($_GET['er_id']));

                if ($info) {
                    $data_array = unserialize($info->data, ['allowed_classes' => false]);
                    $file = str_replace('\\', '/', $webDir)."/".$data_array['file_path'];
                    $extension = pathinfo($file, PATHINFO_EXTENSION);
                    send_file_to_client($file, 'file.'.$extension, null, true);
                }
            } elseif ($_GET['type'] == 'external_achievements') {
                $info = Database::get()->querySingle("SELECT data FROM eportfolio_resource WHERE user_id = ?d
                                    AND resource_type = ?s AND id = ?d AND ".$visibility_query, $id, 'external_achievements', intval($_GET['er_id']));

                if ($info) {
                    $data_array = unserialize($info->data, ['allowed_classes' => false]);
                    $file = str_replace('\\', '/', $webDir)."/".$data_array['file_path'];
                    $extension = pathinfo($file, PATHINFO_EXTENSION);
                    send_file_to_client($file, 'file.'.$extension, null, true);
                }
            }
        }
    }

    if (isset($_GET['action']) && $_GET['action'] == 'showBlogPost' && isset($_GET['er_id'])) {
        $post = Database::get()->querySingle("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND id = ?d AND ".$visibility_query, $id, 'blog', intval($_GET['er_id']));
        if ($post) {
            $data = unserialize($post->data, ['allowed_classes' => false]);
            if (!empty($post->course_title)) {
                $post->course_title = $langCourse.': '.q($post->course_title);
            } else {
                $post->course_title = $langUserBlog;
            }

            $reflection_comments = (!empty($post->reflection_comments) && ($post->user_id == $uid)) ? $langReflectionComment.':"'.q($post->reflection_comments).'"' : '';

            $tool_content .= "<div class='card panelCard card-default px-lg-4 py-lg-3 mb-3'>
                                    <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>                                                                                 
                                            <h2 class='text-heading-h3'>".q($data['title'])."</h2>
                                            <div>
                                                ". action_button(array(
                                                                    array(
                                                                            'title' => $langePortfolioRemoveResource,
                                                                            'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=blog&amp;er_id=".$post->id,
                                                                            'icon' => 'fa-xmark',
                                                                            'class' => 'delete',
                                                                            'confirm' => $langePortfolioSureToRemoveResource,
                                                                            'form-fields' => generate_csrf_token_form_field(),
                                                                            'show' => ($post->user_id == $uid)
                                                                    )))."
                                            </div>                                           
                                    </div>
                                    <div class='card-body'>
                                        <p>" . format_locale_date(strtotime($data['timestamp'])) . "</p><br><br>".standard_text_escape($data['content'])."
                                    </div>
                                    <div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                        
                                            <div class='small-text'>$post->course_title</div>                                        
                                    </div>
                                    <div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                       
                                        <div class='small-text'><em>$reflection_comments</em></div>
                                    </div>
                                </div>";
        }

        if ($session->status == 0) {
            draw($tool_content, 0);
        } else {
            draw($tool_content, 1);
        }
        exit;
    }

    $blog_posts = Database::get()->queryArray("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND $visibility_query ORDER BY time_added DESC", $id, 'blog');
    $submissions = Database::get()->queryArray("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND $visibility_query ORDER BY time_added DESC", $id, 'work_submission');
    $docs = Database::get()->queryArray("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND $visibility_query ORDER BY time_added DESC", $id, 'mydocs');
    $myBadges = Database::get()->queryArray("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND (resource_type = ?s OR resource_type = ?s) AND $visibility_query ORDER BY time_added DESC", $id, 'my_badges', 'external_badges');
    $myCertificates = Database::get()->queryArray("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND $visibility_query ORDER BY time_added DESC", $id, 'my_certificates');
    $notes = Database::get()->queryArray("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND $visibility_query ORDER BY time_added DESC", $id, 'note');
    $external_achievements = Database::get()->queryArray("SELECT * FROM eportfolio_resource WHERE user_id = ?d AND resource_type = ?s AND $visibility_query ORDER BY time_added DESC", $id, 'external_achievements');

    //hide tabs when there are no resources
    if (!$blog_posts && !$submissions && !$external_achievements && !$docs && !$myBadges && !$myCertificates && !$notes) {
        $tool_content .= "<div class='col-12'><div class='alert alert-warning alert-dismissible'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langePortfolioNoResInCollection</span><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div></div>";
    } else {

        $active_class = ' class="nav-item"';

        if ($myCertificates) {
            $myCertificates_li = '<li class="nav-item" role="presentation"><button id="certificatestab" class="nav-link active" data-bs-toggle="tab" data-bs-target="#mycertificates">'.$langCertificates.'</button></li>';
            if ($active_class != '') {
                $myCertificates_div_class = 'tab-pane fade show active';
            } else {
                $myCertificates_div_class = 'tab-pane fade';
            }
            $active_class = '';
        } else {
            $myCertificates_li = '';
        }

        if ($myBadges) {
            $myBadges_li = '<li class="nav-item" role="presentation"><button id="badgestab" class="nav-link" data-bs-toggle="tab" data-bs-target="#mybadges">'.$langBadges.'</button></li>';
            if ($active_class != '') {
                $myBadges_div_class = 'tab-pane fade show active';
            } else {
                $myBadges_div_class = 'tab-pane fade';
            }
            $active_class = '';
        } else {
            $myBadges_li = '';
        }

        if ($external_achievements) {
            $external_achievements_li = '<li class="nav-item" role="presentation"><button id="externalachievementstab" class="nav-link" data-bs-toggle="tab" data-bs-target="#externalachievements">'.$langExternalAchievements.'</button></li>';
            if ($active_class != '') {
                $external_achievements_div_class = 'tab-pane fade show active';
            } else {
                $external_achievements_div_class = 'tab-pane fade';
            }
            $active_class = '';
        } else {
            $external_achievements_li = '';
        }

        if ($submissions) {
            $work_li = '<li class="nav-item" role="presentation"><button id="worktab" class="nav-link" data-bs-toggle="tab" data-bs-target="#works">'.$langWorks.'</button></li>';
            if ($active_class != '') {
                $work_div_class = 'tab-pane fade show active';
            } else {
                $work_div_class = 'tab-pane fade';
            }
            $active_class = '';
        } else {
            $work_li = '';
        }

        if ($docs) {
            $mydocs_li = '<li class="nav-item" role="presentation"><button id="docstab" class="nav-link" data-bs-toggle="tab" data-bs-target="#mydocs">'.$langDoc.'</button></li>';
            if ($active_class != '') {
                $mydocs_div_class = 'tab-pane fade show active';
            } else {
                $mydocs_div_class = 'tab-pane fade';
            }
            $active_class = '';
        } else {
            $mydocs_li = '';
        }

        if ($blog_posts) {
            $blog_li = '<li class="nav-item" role="presentation"><button id="blogtab" class="nav-link" data-bs-toggle="tab" data-bs-target="#blog">'.$langBlogPosts.'</button></li>';
            if ($active_class != '') {
                $blog_div_class = 'tab-pane fade show active';
            } else {
                $blog_div_class = 'tab-pane fade';
            }
            $active_class = '';
        } else {
            $blog_li = '';
        }

        if ($notes) {
            $notes_li = '<li class="nav-item" role="presentation"><button id="notestab" class="nav-link" data-bs-toggle="tab" data-bs-target="#notes">'.$langNotes.'</button></li>';
            if ($active_class != '') {
                $notes_div_class = 'tab-pane fade show active';
            } else {
                $notes_div_class = 'tab-pane fade';
            }
            $active_class = '';
        } else {
            $notes_li = '';
        }

        $tool_content .= '<div class="col-12"><ul class="nav nav-tabs" role="tablist">
                            '.$myCertificates_li.'
                            '.$myBadges_li.'
                            '.$external_achievements_li.'
                            '.$work_li.'
                            '.$mydocs_li.'
                            '.$blog_li.'
                            '.$notes_li.'
                          </ul></div>';
        $tool_content .= '<div class="col-12"><div class="tab-content pb-4">';

        //show my certificates collection
        if ($myCertificates) {
            $tool_content .= '<div id="mycertificates" role="tabpanel" class="'.$myCertificates_div_class.'" aria-labelledby="mycertificatestab">';
            $tool_content .= "<div class='mt-3'>";

            foreach ($myCertificates as $mycertificate) {
                $data = unserialize($mycertificate->data, ['allowed_classes' => false]);
                if (!empty($mycertificate->course_title)) {
                    $mycertificate->course_title = $langCourse.': '.q($mycertificate->course_title);
                } else {
                    $mycertificate->course_title = $langCertificates;
                }
                $identifier = Database::get()->querySingle("SELECT identifier FROM certified_users WHERE cert_id = ?d AND template_id = ?d AND user_id = ?d", $mycertificate->resource_id, $data['template'], $mycertificate->user_id)->identifier;

                if(!isset($_GET['view']) && ($mycertificate->user_id == $uid)) {
                    $title_vis_icon = "<span>&nbsp;
                                            <i class=\"fa ".$visibility_vars[$mycertificate->visibility]['fa_icon']."\"
                                                role=\"button\"
                                                style=\"cursor:pointer;\"
                                                data-bs-toggle=\"modal\"
                                                data-bs-target=\"#modal_my_certificates_".$mycertificate->resource_id."\"
                                                data-bs-placement=\"top\"
                                                title=\"".$visibility_vars[$mycertificate->visibility]['fa_icon_title']."\">
                                            </i>
                                        </span>";

                    $vis_modal_form = '<div class="modal fade" id="modal_my_certificates_'.$mycertificate->resource_id.'" tabindex="-1" aria-labelledby="my_certificatesModalLabel_'.$mycertificate->resource_id.'" aria-hidden="true">
                    <div class="modal-dialog">
                      <div class="modal-content">
                        <div class="modal-header">
                          <h5 class="modal-title" id="my_certificatesModalLabel_'.$mycertificate->resource_id.'">'.$langePortfolioFieldsVisibilitySettings.' - '.q($data['title']).'</h5>
                          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.$langClose.'"></button>
                        </div>
                        <div class="modal-body">
                          <form name="vis_form_my_certificates_'.$mycertificate->resource_id.'" action="" method="post">'
                            .generate_csrf_token_form_field().'
                            <input type="hidden" name="resource_type" value="my_certificates">
                            <input type="hidden" name="resource_id" value="'.$mycertificate->resource_id.'">
                            <div class="mb-3">
                                <select class="form-select" name="visibility">
                                <option value="'.EPF_VISIBLE_PUBLIC.'" '.$visibility_vars[$mycertificate->visibility]['public_selected'].'>'.$langPublicePortfolioField.'</option>
                                <option value="'.EPF_VISIBLE_USERS.'" '.$visibility_vars[$mycertificate->visibility]['users_selected'].'>'.$langOpenToRegisteredUsers.'</option>
                                <option value="'.EPF_VISIBLE_PRIVATE.'" '.$visibility_vars[$mycertificate->visibility]['private_selected'].'>'.$langProfileInfoPrivate.'</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">'.$langSubmit.'</button>
                          </form>
                        </div>
                      </div>
                    </div>
                  </div>';
                } else {
                    $title_vis_icon = "";
                    $vis_modal_form = "";
                }

                $reflection_comments = (!empty($mycertificate->reflection_comments) && ($mycertificate->user_id == $uid)) ? $langReflectionComment.':"'.q($mycertificate->reflection_comments).'"' : '';
                $cert_date = format_locale_date(strtotime($data['date_created'] ?? ''), null, false);
                $cert_url = "{$urlServer}main/out.php?i={$identifier}";
                
                $certFilename = '';
                $cert_file = '';
                $certTemplate = unserialize($mycertificate->data, ['allowed_classes' => false]);
                if ($certTemplate) {
                    $certFilename = Database::get()->querySingle("SELECT `filename` FROM certificate_template WHERE id = ?d", $certTemplate['template'])->filename;
                    if (!str_contains($certFilename, '.html')) { // new way
                        $cert_file = getFilenames(true, $certTemplate['template'], 'thumbnail');
                    } else { // old way
                        $f = explode('.html', $certFilename);
                        if (count($f) > 0) {
                            $cert_file = $urlServer . "courses/user_progress_data/cert_templates/" . $f[0] . "_thumbnail.png";
                        }
                    }
                }

                $tool_content .= $vis_modal_form."
                <div class='reward-list-card'>
                    <div class='d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                        <div class='d-flex justify-content-start align-items-center gap-3'>
                            <div style='width: 100px; height: 100px;'>
                                <img style='min-width: 100px; height: 100px;' src='{$cert_file}' alt='" . $data['title'] . "'>
                            </div>
                            <div>
                                <div style='margin-bottom:4px;line-height:1.3;'><strong style='font-size:16px;font-weight:600;'>".q($data['title'])."</strong>".$title_vis_icon."</div>
                                <div class='text_muted_cl' style='font-size:13px;'>".q($data['issuer'] ?? '')." &bull; {$cert_date}</div>
                                ".($reflection_comments ? "<div style='font-size:12px;color:#9ca3af;font-style:italic;margin-top:4px;'>{$reflection_comments}</div>" : "")."
                            </div>
                        </div>
                        <div class='d-flex align-items-center justify-content-end gap-2' onclick='event.stopPropagation();'>
                            ".action_button(array(
                                array(
                                    'title' => $langePortfolioRemoveResource,
                                    'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=my_certificates&amp;er_id=".$mycertificate->id,
                                    'icon' => 'fa-xmark',
                                    'class' => 'delete',
                                    'confirm' => $langePortfolioSureToRemoveResource,
                                    'form-fields' => generate_csrf_token_form_field(),
                                    'show' => ($mycertificate->user_id == $uid)
                                )))."
                            <a href='{$cert_url}' target='_blank' class='btn submitAdminBtn text-decoration-none text-nowrap'>$langSee</a>
                        </div>
                    </div>
                </div>";
            }
            $tool_content .= "
                            </div>
                          </div>";
        }

        //show mybadges collection
        if ($myBadges) {
            $tool_content .= '<div id="mybadges" role="tabpanel" class="'.$myBadges_div_class.'" aria-labelledby="mybadgestab">';
            $tool_content .= "<div class='mt-3'>";

            foreach ($myBadges as $mybadge) {
                $data = unserialize($mybadge->data, ['allowed_classes' => false]);
                if (!empty($mybadge->course_title)) {
                    $mybadge->course_title = $langCourse.': '.q($mybadge->course_title);
                } else {
                    $mybadge->course_title = $langBadges;
                }

                if ($mybadge->resource_type == "external_badges") {
                    $ext_badge_str = "(".$langExternalBadge.") ";
                } else {
                    $ext_badge_str = "";
                }

                if(!isset($_GET['view']) && ($mybadge->user_id == $uid)) {
                    $title_vis_icon = "<span>&nbsp;
                                            <i class=\"fa ".$visibility_vars[$mybadge->visibility]['fa_icon']."\"
                                                role=\"button\"
                                                style=\"cursor:pointer;\"
                                                data-bs-toggle=\"modal\"
                                                data-bs-target=\"#modal_".$mybadge->resource_type."_".$mybadge->resource_id."\"
                                                data-bs-placement=\"top\"
                                                title=\"".$visibility_vars[$mybadge->visibility]['fa_icon_title']."\">
                                            </i>
                                        </span>";

                    $vis_modal_form = '<div class="modal fade" id="modal_'.$mybadge->resource_type.'_'.$mybadge->resource_id.'" tabindex="-1" aria-labelledby="'.$mybadge->resource_type.'ModalLabel_'.$mybadge->resource_id.'" aria-hidden="true">
                    <div class="modal-dialog">
                      <div class="modal-content">
                        <div class="modal-header">
                          <h5 class="modal-title" id="'.$mybadge->resource_type.'ModalLabel_'.$mybadge->resource_id.'">'.$langePortfolioFieldsVisibilitySettings.' - '.q($data['title']).'</h5>
                          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.$langClose.'"></button>
                        </div>
                        <div class="modal-body">
                          <form name="vis_form_'.$mybadge->resource_type.'_'.$mybadge->resource_id.'" action="" method="post">'
                            .generate_csrf_token_form_field().'
                            <input type="hidden" name="resource_type" value="'.$mybadge->resource_type.'">
                            <input type="hidden" name="resource_id" value="'.$mybadge->resource_id.'">
                            <div class="mb-3">
                                <select class="form-select" name="visibility">
                                <option value="'.EPF_VISIBLE_PUBLIC.'" '.$visibility_vars[$mybadge->visibility]['public_selected'].'>'.$langPublicePortfolioField.'</option>
                                <option value="'.EPF_VISIBLE_USERS.'" '.$visibility_vars[$mybadge->visibility]['users_selected'].'>'.$langOpenToRegisteredUsers.'</option>
                                <option value="'.EPF_VISIBLE_PRIVATE.'" '.$visibility_vars[$mybadge->visibility]['private_selected'].'>'.$langProfileInfoPrivate.'</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">'.$langSubmit.'</button>
                          </form>
                        </div>
                      </div>
                    </div>
                  </div>';
                } else {
                    $title_vis_icon = "";
                    $vis_modal_form = "";
                }

                $reflection_comments = (!empty($mybadge->reflection_comments) && ($mybadge->user_id == $uid)) ? $langReflectionComment.':"'.q($mybadge->reflection_comments).'"' : '';

                // Resolve badge image
                if ($mybadge->resource_type == 'my_badges') {
                    $badge_img_src = "{$urlServer}" . BADGE_TEMPLATE_PATH . get_badge_filename($data['badgeId']);
                    $badge_img_attr = "";
                } elseif (!empty($data['icon'])) {
                    $badge_img_src = $data['icon'];
                    $badge_img_attr = "onerror='this.src=\"{$urlServer}resources/img/game/badge.png\"'";
                } else {
                    $badge_img_src = "{$urlServer}resources/img/game/badge.png";
                    $badge_img_attr = "";
                }

                $badge_link   = '';
                // Resolve date/issuer/description per type
                if ($mybadge->resource_type == 'my_badges') {
                    $badge_date   = format_locale_date(strtotime($data['assigned']), null, false);
                    $badge_issuer = q($data['issuer'] ?? '');
                    $badge_desc   = ellipsize($data['description'] ?? '', 100);
                    if ($uid == $id) {
                        $badge_link   = "{$urlServer}modules/progress/index.php?course=".course_id_to_code($mybadge->course_id)."&badge_id=".$data['badgeId']."&u=".$mybadge->user_id;
                    }
                } else { //external badges
                    $badge_date   = !empty($data['issued_on']) ? format_locale_date(strtotime($data['issued_on']), null, false) : '';
                    $badge_issuer = !empty($data['issuer']) ? q($data['issuer']) : q($langUnknownIssuer);
                    $badge_desc   = !empty($data['description']) ? q(ellipsize($data['description'], 100)) : '';
                }

                $title_html = $badge_link
                    ? "<a href='{$badge_link}' style='color:inherit;text-decoration:none;font-size:16px;font-weight:600;'>".q($data['title'])."</a>"
                    : "<span style='font-size:16px;font-weight:600;'>".q($data['title'])."</span>";

                $tool_content .= $vis_modal_form."
                <div class='reward-list-card'>
                    <div class='d-flex flex-column flex-sm-row align-items-sm-center gap-3'>
                        <div class='reward-img-col'>
                            <img src='".q($badge_img_src)."' {$badge_img_attr} alt='badge'>
                        </div>
                        <div class='reward-title-col'>
                            <div style='margin-bottom:4px;line-height:1.3;'>{$title_html}{$ext_badge_str}{$title_vis_icon}</div>
                            <div class='text_muted_cl' style='font-size:13px;'>{$badge_issuer}".($mybadge->resource_type == 'my_badges' ? " &bull; {$mybadge->course_title}" : "").($badge_date ? " &bull; {$badge_date}" : "")."</div>
                            ".($badge_desc ? "<div style='font-size:12px;color:#9ca3af;margin-top:2px;'>{$badge_desc}</div>" : "")."
                            ".($reflection_comments ? "<div style='font-size:12px;color:#9ca3af;font-style:italic;margin-top:4px;'>{$reflection_comments}</div>" : "")."
                        </div>
                        <div class='reward-bar-col d-flex align-items-center justify-content-end gap-2' onclick='event.stopPropagation();'>
                            ".action_button(array(
                                array(
                                    'title' => $langePortfolioRemoveResource,
                                    'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=my_badges&amp;er_id=".$mybadge->id,
                                    'icon' => 'fa-xmark',
                                    'class' => 'delete',
                                    'confirm' => $langePortfolioSureToRemoveResource,
                                    'form-fields' => generate_csrf_token_form_field(),
                                    'show' => ($mybadge->user_id == $uid)
                                )))."
                        </div>
                    </div>
                </div>";
            }
            $tool_content .= "
                            </div>
                          </div>";
        }

        //show external achievements collection
        if ($external_achievements) {
            $reflection_comment_th = ($id == $uid) ? "<th>$langReflectionComment</th>" : "";

            $tool_content .= '<div id="externalachievements" role="tabpanel" class="'.$external_achievements_div_class.'" aria-labelledby="blogtab" style="padding-top:20px">';
            $tool_content .= "<div class='table-responsive'>
                                <table class='table-default'>
                                  <tbody>
                                    <tr class='list-header'>
                                      <th>$langType</th>
                                      <th>$langName</th>
                                      <th>$langDescription</th>
                                      $reflection_comment_th
                                      <th>$langDate</th>
                                      <th>$langSize</th>";
            if ($id == $uid) {
                $tool_content .= "<th class='text-end' aria-label='$langSettingSelect'>".icon('fa-gears', $langActions)."</th>";
            }

            $tool_content .= "</tr>";
            foreach ($external_achievements as $ext_achieve) {
                $data = unserialize($ext_achieve->data, ['allowed_classes' => false]);
                if (empty($data['title'])) {
                    $filename = q($data['filename']);
                } else {
                    $filename = q($data['title']);
                }
                if (isset($data['extra_path'])) {
                    $row_class = 'not_visible';
                    //prevent non-allowed protocols and strip additional html attributes
                    $url = $data['extra_path'];
                    if (is_string($url) && is_url_accepted($url) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                        $file_link = '<a href="'.q($url).'">'.$filename.'</a> '.icon('fa-external-link', $langExternalFile);
                    } else {
                        $file_link = $filename;
                    }
                    $filesize = '0 B';
                } else {
                    $row_class = 'visible';
                    $file_link = "<a href='resources.php?action=get&amp;token=".$userdata->eportfolio_token."&amp;type=external_achievements&amp;er_id=$ext_achieve->id'>$filename</a>";
                    $filesize = format_file_size(filesize($data['file_path']));
                }

                if(!isset($_GET['view']) && ($ext_achieve->user_id == $uid)) {
                    $title_vis_icon = "<span>&nbsp;
                                            <i class=\"fa ".$visibility_vars[$ext_achieve->visibility]['fa_icon']."\"
                                                role=\"button\" 
                                                style=\"cursor:pointer;\" 
                                                data-bs-toggle=\"modal\" 
                                                data-bs-target=\"#modal_myexternalachievements_".$ext_achieve->resource_id."\"
                                                data-bs-placement=\"top\"
                                                title=\"".$visibility_vars[$ext_achieve->visibility]['fa_icon_title']."\">
                                            </i>
                                        </span>";
                    
                    $vis_modal_form = '<div class="modal fade" id="modal_myexternalachievements_'.$ext_achieve->resource_id.'" tabindex="-1" aria-labelledby="myexternalachievementsModalLabel_'.$ext_achieve->resource_id.'" aria-hidden="true">
                    <div class="modal-dialog">
                      <div class="modal-content">
                  
                        <div class="modal-header">
                          <h5 class="modal-title" id="myexternalachievementsModalLabel_'.$ext_achieve->resource_id.'">'.$langePortfolioFieldsVisibilitySettings.' - '.$filename.'</h5>
                          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.$langClose.'"></button>
                        </div>
                  
                        <div class="modal-body">
                          <form name="vis_form_myexternalachievements_'.$ext_achieve->resource_id.'" action="" method="post">'
                            .generate_csrf_token_form_field().'
                            <input type="hidden" name="resource_type" value="external_achievements">
                            <input type="hidden" name="resource_id" value="'.$ext_achieve->resource_id.'">
                            <div class="mb-3">
                                <select class="form-select" name="visibility">
                                <option value="'.EPF_VISIBLE_PUBLIC.'" '.$visibility_vars[$ext_achieve->visibility]['public_selected'].'>'.$langPublicePortfolioField.'</option>
                                <option value="'.EPF_VISIBLE_USERS.'" '.$visibility_vars[$ext_achieve->visibility]['users_selected'].'>'.$langOpenToRegisteredUsers.'</option>
                                <option value="'.EPF_VISIBLE_PRIVATE.'" '.$visibility_vars[$ext_achieve->visibility]['private_selected'].'>'.$langProfileInfoPrivate.'</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">'.$langSubmit.'</button>
                          </form>
                        </div>
                  
                      </div>
                    </div>
                  </div>';
                } else {
                    $title_vis_icon = "";
                    $vis_modal_form = "";
                }

                $reflection_comment_td = ($id == $uid) ? "<td style='width:30%'><em>".q($ext_achieve->reflection_comments)."</em></td>" : "";

                $tool_content .= "<tr class='$row_class'>
                                    <td><span class='fa ".choose_image('.' . $data['format'])."'></span></td>
                                    <td>".$file_link.$title_vis_icon.$vis_modal_form."</td>
                                    <td>".q($data['description'])."</td>
                                    $reflection_comment_td
                                    <td>".format_locale_date(strtotime($data['date_modified']), 'short', false)."</td>
                                    <td>$filesize</td>
                                    <td class='text-end'>
                                       ". action_button(array(
                                                    array(
                                                            'title' => $langePortfolioRemoveResource,
                                                            'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=external_achievements&amp;er_id=".$ext_achieve->id,
                                                            'icon' => 'fa-xmark',
                                                            'class' => 'delete',
                                                            'confirm' => $langePortfolioSureToRemoveResource,
                                                            'form-fields' => generate_csrf_token_form_field(),
                                                            'show' => ($ext_achieve->user_id == $uid)
                                                    )))."
                                    </td>
                                  </tr>";
            }
            $tool_content .= "    </tbody>
                                </table>
                              </div>
                            </div>";
        }

        //show assignment submissions
        if ($submissions) {
            $tool_content .= '<div id="works" role="tabpanel" class="'.$work_div_class.'" aria-labelledby="worktab" style="padding-top:20px">';
            $tool_content .= "<div class='row row-cols-1 g-3'>";

            foreach ($submissions as $submission) {
                $tool_content .= "<div class='col'>";
                $data = unserialize($submission->data, ['allowed_classes' => false]);
                if (is_null($data['grade'])) {
                    $data['grade'] = '-';
                }
                if ($data['group_id'] == 0) {
                    $assignment_type = $langUserAssignment;
                } else {
                    $assignment_type = $langGroupAssignment;
                }

                if(!isset($_GET['view']) && ($submission->user_id == $uid)) {
                    $title_vis_icon = "<span>&nbsp;
                                            <i class=\"fa ".$visibility_vars[$submission->visibility]['fa_icon']."\"
                                                role=\"button\" 
                                                style=\"cursor:pointer;\" 
                                                data-bs-toggle=\"modal\" 
                                                data-bs-target=\"#modal_work_submission_".$submission->resource_id."\"
                                                data-bs-placement=\"top\"
                                                title=\"".$visibility_vars[$submission->visibility]['fa_icon_title']."\">
                                            </i>
                                        </span>";
                    
                    $vis_modal_form = '<div class="modal fade" id="modal_work_submission_'.$submission->resource_id.'" tabindex="-1" aria-labelledby="work_submissionModalLabel_'.$submission->resource_id.'" aria-hidden="true">
                    <div class="modal-dialog">
                      <div class="modal-content">
                  
                        <div class="modal-header">
                          <h5 class="modal-title" id="work_submissionModalLabel_'.$submission->resource_id.'">'.$langePortfolioFieldsVisibilitySettings.' - '.q($data['title']).'</h5>
                          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.$langClose.'"></button>
                        </div>
                  
                        <div class="modal-body">
                          <form name="vis_form_work_submission_'.$submission->resource_id.'" action="" method="post">'
                            .generate_csrf_token_form_field().'
                            <input type="hidden" name="resource_type" value="work_submission">
                            <input type="hidden" name="resource_id" value="'.$submission->resource_id.'">
                            <div class="mb-3">
                                <select class="form-select" name="visibility">
                                <option value="'.EPF_VISIBLE_PUBLIC.'" '.$visibility_vars[$submission->visibility]['public_selected'].'>'.$langPublicePortfolioField.'</option>
                                <option value="'.EPF_VISIBLE_USERS.'" '.$visibility_vars[$submission->visibility]['users_selected'].'>'.$langOpenToRegisteredUsers.'</option>
                                <option value="'.EPF_VISIBLE_PRIVATE.'" '.$visibility_vars[$submission->visibility]['private_selected'].'>'.$langProfileInfoPrivate.'</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">'.$langSubmit.'</button>
                          </form>
                        </div>
                  
                      </div>
                    </div>
                  </div>';
                } else {
                    $title_vis_icon = "";
                    $vis_modal_form = "";
                }

                $submission_header_content = "<h2 class='text-heading-h3'>".q($data['title']).$title_vis_icon."</h2>".$vis_modal_form;
                $submission->course_title = $langCourse.': '. q($submission->course_title);

                $submission_content = " <div class='well panel border-bottom-default mb-3'>
                                            <div class='panel-group group-section' id='accordion_$submission->id' role='tablist' aria-multiselectable='true'>
                                                <ul class='list-group list-group-flush'>
                                                    <li class='list-group-item element px-0'>";
                                $submission_content .= "<a type='button' class='accordion-btn d-flex justify-content-start align-items-start' data-bs-toggle='collapse' href='#header_more_$submission->id' aria-expanded='false' aria-controls='#header_more_$submission->id'>
                                                            <span class='fa-solid fa-chevron-down'></span>
                                                            $langMore
                                                        </a>
                                                        <div id='header_more_$submission->id' class='panel-collapse accordion-collapse collapse border-0 rounded-0 mt-3' role='tabpanel' data-bs-parent='#accordion_$submission->id'>";
                                if (!empty($data['descr'])) {
                                    $submission_content .= "<div class='mt-3'>
                                                                <p class='title-default'>".$langDescription."</p>
                                                            </div>
                                                            <div>".purify($data['descr'])."</div>";
                                }
                                    $submission_content .= "<div class='mt-3'>
                                                                <a class='link-color TextBold' href='resources.php?action=get&token=".$userdata->eportfolio_token."&amp;type=assignment&amp;er_id=$submission->id'>$langWorkFile</a>
                                                            </div>";
                                $submission_content .= "</div>
                                                    </li>
                                                </ul>";
                    $submission_content .= "</div>
                                        </div>";


                $submission_content .= "<div class='d-flex justify-content-start align-items-center gap-5 flex-wrap'>";
                $submission_content .= "<div class='mb-3'><p class='title-default'>$langSubmit</p> " . format_locale_date(strtotime($data['subm_date'])) . "</div>
                                       <div class='mb-3'><p class='title-default'>$langGradebookGrade</p> ".$data['grade']." / ".$data['max_grade']."</div>
                                       <div class='mb-3'><p class='title-default'>".$langAssignmentType."</p> ".$assignment_type."</div>";

                if (!is_null($data['subm_text'])) {
                    $submission_content .= "<div class='mb-3'><p class='title-default'>$langWorkOnlineText</p>".$data['subm_text']."</div>";
                } else {
                   $submission_content .= "<div class='mb-3'><a class='link-color TextBold' href='resources.php?action=get&amp;token=".$userdata->eportfolio_token."&amp;type=submission&amp;er_id=$submission->id'>$langWorkFile</a></div>";
                }
                $submission_content .= "</div>";
                $reflection_comments = (!empty($submission->reflection_comments) && ($submission->user_id == $uid)) ? $langReflectionComment.':"'.q($submission->reflection_comments).'"' : '';


                $submission_footer = "<div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                         
                                              <div class='small-text'>$submission->course_title</div>                                          
                                      </div>
                                      <div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                         
                                              <div class='small-text'><em>$reflection_comments</em></div>                                          
                                      </div>";
                $tool_content .= "<div class='card reward-list-card px-lg-4 py-lg-3 h-100'>
                                    <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>                                        
                                            $submission_header_content                                           
                                            <div>
                                            ". action_button(array(
                                                array(
                                                        'title' => $langePortfolioRemoveResource,
                                                        'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=work_submission&amp;er_id=".$submission->id,
                                                        'icon' => 'fa-xmark',
                                                        'class' => 'delete',
                                                        'confirm' => $langePortfolioSureToRemoveResource,
                                                        'form-fields' => generate_csrf_token_form_field(),
                                                        'show' => ($submission->user_id == $uid)
                                                )))."
                                            </div>
                                    </div>
                                    <div class='card-body'>
                                        $submission_content
                                    </div>
                                    $submission_footer
                                </div>";
                $tool_content .= "</div>";
            }
            $tool_content .= "</div>
                            </div>";
        }

        //show mydocs collection
        if ($docs) {
            $reflection_comment_th = ($id == $uid) ? "<th>$langReflectionComment</th>" : "";

            $tool_content .= '<div id="mydocs" role="tabpanel" class="'.$mydocs_div_class.'" aria-labelledby="blogtab" style="padding-top:20px">';
            $tool_content .= "<div class='table-responsive'>
                                <table class='table-default'>
                                  <tbody>
                                    <tr class='list-header'>
                                      <th>$langType</th>
                                      <th>$langName</th>
                                      $reflection_comment_th
                                      <th>$langDate</th>
                                      <th>$langSize</th>";
            if ($id == $uid) {
                $tool_content .= "<th class='text-end' aria-label='$langSettingSelect'>".icon('fa-gears', $langActions)."</th>";
            }

            $tool_content .= "</tr>";
            foreach ($docs as $doc) {
                $data = unserialize($doc->data, ['allowed_classes' => false]);
                if (empty($data['title'])) {
                    $filename = q($data['filename']);
                } else {
                    $filename = q($data['title']);
                }
                if (isset($data['extra_path'])) {
                    $row_class = 'not_visible';
                    //prevent non-allowed protocols and strip additional html attributes
                    $url = $data['extra_path'];
                    if (is_string($url) && is_url_accepted($url) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                        $file_link = '<a href="'.q($url).'">'.$filename.'</a> '.icon('fa-external-link', $langExternalFile);
                    } else {
                        $file_link = $filename;
                    }
                    $filesize = '0 B';
                } else {
                    $row_class = 'visible';
                    $file_link = "<a href='resources.php?action=get&amp;token=".$userdata->eportfolio_token."&amp;type=mydocs&amp;er_id=$doc->id'>$filename</a>";
                    $filesize = format_file_size(filesize($data['file_path']));
                }

                if(!isset($_GET['view']) && ($doc->user_id == $uid)) {
                    $title_vis_icon = "<span>&nbsp;
                                            <i class=\"fa ".$visibility_vars[$doc->visibility]['fa_icon']."\"
                                                role=\"button\" 
                                                style=\"cursor:pointer;\" 
                                                data-bs-toggle=\"modal\" 
                                                data-bs-target=\"#modal_mydocs_".$doc->resource_id."\"
                                                data-bs-placement=\"top\"
                                                title=\"".$visibility_vars[$doc->visibility]['fa_icon_title']."\">
                                            </i>
                                        </span>";
                    
                    $vis_modal_form = '<div class="modal fade" id="modal_mydocs_'.$doc->resource_id.'" tabindex="-1" aria-labelledby="mydocsModalLabel_'.$doc->resource_id.'" aria-hidden="true">
                    <div class="modal-dialog">
                      <div class="modal-content">
                  
                        <div class="modal-header">
                          <h5 class="modal-title" id="mydocsModalLabel_'.$doc->resource_id.'">'.$langePortfolioFieldsVisibilitySettings.' - '.$filename.'</h5>
                          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.$langClose.'"></button>
                        </div>
                  
                        <div class="modal-body">
                          <form name="vis_form_mydocs_'.$doc->resource_id.'" action="" method="post">'
                            .generate_csrf_token_form_field().'
                            <input type="hidden" name="resource_type" value="mydocs">
                            <input type="hidden" name="resource_id" value="'.$doc->resource_id.'">
                            <div class="mb-3">
                                <select class="form-select" name="visibility">
                                <option value="'.EPF_VISIBLE_PUBLIC.'" '.$visibility_vars[$doc->visibility]['public_selected'].'>'.$langPublicePortfolioField.'</option>
                                <option value="'.EPF_VISIBLE_USERS.'" '.$visibility_vars[$doc->visibility]['users_selected'].'>'.$langOpenToRegisteredUsers.'</option>
                                <option value="'.EPF_VISIBLE_PRIVATE.'" '.$visibility_vars[$doc->visibility]['private_selected'].'>'.$langProfileInfoPrivate.'</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">'.$langSubmit.'</button>
                          </form>
                        </div>
                  
                      </div>
                    </div>
                  </div>';
                } else {
                    $title_vis_icon = "";
                    $vis_modal_form = "";
                }

                $reflection_comment_td = ($id == $uid) ? "<td style='width:30%'><em>".q($doc->reflection_comments)."</em></td>" : "";

                $tool_content .= "<tr class='$row_class'>
                                    <td><span class='fa ".choose_image('.' . $data['format'])."'></span></td>
                                    <td>".$file_link.$title_vis_icon.$vis_modal_form."</td>
                                    $reflection_comment_td
                                    <td>".format_locale_date(strtotime($data['date_modified']), 'short', false)."</td>
                                    <td>$filesize</td>
                                    <td class='text-end'>
                                       ". action_button(array(
                                                    array(
                                                            'title' => $langePortfolioRemoveResource,
                                                            'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=my_docs&amp;er_id=".$doc->id,
                                                            'icon' => 'fa-xmark',
                                                            'class' => 'delete',
                                                            'confirm' => $langePortfolioSureToRemoveResource,
                                                            'form-fields' => generate_csrf_token_form_field(),
                                                            'show' => ($doc->user_id == $uid)
                                                    )))."
                                    </td>
                                  </tr>";
            }
            $tool_content .= "    </tbody>
                                </table>
                              </div>
                            </div>";
        }

        //show blog_posts
        if ($blog_posts) {
            $tool_content .= '<div id="blog" role="tabpanel" class="'.$blog_div_class.'" aria-labelledby="blogtab" >';
            $tool_content .= "<div class='row row-cols-1 g-3'>";

            foreach ($blog_posts as $post) {
                $tool_content .= "<div class='col'>";
                $data = unserialize($post->data, ['allowed_classes' => false]);
                if (!empty($post->course_title)) {
                    $post->course_title = $langCourse.': '.q($post->course_title);
                } else {
                    $post->course_title = $langUserBlog;
                }

                $reflection_comments = (!empty($post->reflection_comments) && ($post->user_id == $uid)) ? $langReflectionComment.':"'.q($post->reflection_comments).'"' : '';

                if(!isset($_GET['view']) && ($post->user_id == $uid)) {
                    $title_vis_icon = "<span>&nbsp;
                                            <i class=\"fa ".$visibility_vars[$post->visibility]['fa_icon']."\"
                                                role=\"button\" 
                                                style=\"cursor:pointer;\" 
                                                data-bs-toggle=\"modal\" 
                                                data-bs-target=\"#modal_blog_".$post->resource_id."\"
                                                data-bs-placement=\"top\"
                                                title=\"".$visibility_vars[$post->visibility]['fa_icon_title']."\">
                                            </i>
                                        </span>";
                    
                    $vis_modal_form = '<div class="modal fade" id="modal_blog_'.$post->resource_id.'" tabindex="-1" aria-labelledby="blogModalLabel_'.$post->resource_id.'" aria-hidden="true">
                    <div class="modal-dialog">
                      <div class="modal-content">
                  
                        <div class="modal-header">
                          <h5 class="modal-title" id="blogModalLabel_'.$post->resource_id.'">'.$langePortfolioFieldsVisibilitySettings.' - '.q($data['title']).'</h5>
                          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.$langClose.'"></button>
                        </div>
                  
                        <div class="modal-body">
                          <form name="vis_form_blog_'.$post->resource_id.'" action="" method="post">'
                            .generate_csrf_token_form_field().'
                            <input type="hidden" name="resource_type" value="blog">
                            <input type="hidden" name="resource_id" value="'.$post->resource_id.'">
                            <div class="mb-3">
                                <select class="form-select" name="visibility">
                                <option value="'.EPF_VISIBLE_PUBLIC.'" '.$visibility_vars[$post->visibility]['public_selected'].'>'.$langPublicePortfolioField.'</option>
                                <option value="'.EPF_VISIBLE_USERS.'" '.$visibility_vars[$post->visibility]['users_selected'].'>'.$langOpenToRegisteredUsers.'</option>
                                <option value="'.EPF_VISIBLE_PRIVATE.'" '.$visibility_vars[$post->visibility]['private_selected'].'>'.$langProfileInfoPrivate.'</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">'.$langSubmit.'</button>
                          </form>
                        </div>
                  
                      </div>
                    </div>
                  </div>';
                } else {
                    $title_vis_icon = "";
                    $vis_modal_form = "";
                }

                $tool_content .= "<div class='card reward-list-card px-lg-4 py-lg-3 mt-3 h-100'>
                                    <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>                                           
                                        <h2 class='text-heading-h3'>".q($data['title']).$title_vis_icon."</h2>"
                                        .$vis_modal_form.                                    
                                        "<div>
                                            ". action_button(array(
                                                array(
                                                    'title' => $langePortfolioRemoveResource,
                                                    'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=blog&amp;er_id=".$post->id,
                                                    'icon' => 'fa-xmark',
                                                    'class' => 'delete',
                                                    'confirm' => $langePortfolioSureToRemoveResource,
                                                    'form-fields' => generate_csrf_token_form_field(),
                                                    'show' => ($post->user_id == $uid)
                                                )))."
                                        </div>                                          
                                    </div>
                                    <div class='card-body'>
                                        <p class='TextBold'>$langSubmit:<span class='ms-1 small-text TextRegular'>" . format_locale_date(strtotime($data['timestamp'])) . "</span></p>
                                        ".ellipsize_html(standard_text_escape($data['content']), 500, "<strong>&nbsp;...<a href='$_SERVER[SCRIPT_NAME]?token=".$userdata->eportfolio_token."&amp;action=showBlogPost&amp;er_id=".$post->id."'> <span class='smaller'>[$langMore]</span></a></strong>")."
                                    </div>
                                    <div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                       
                                        <div class='small-text'>$post->course_title</div>
                                    </div>
                                    <div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                       
                                        <div class='small-text'><em>$reflection_comments</em></div>
                                    </div>
                                </div>";
            $tool_content .= "</div>";
            }
            $tool_content .= "
                            </div>
                          </div>";
        }

        //show personal notes
        if ($notes) {
            $tool_content .= '<div id="notes" role="tabpanel" class="'.$notes_div_class.'" aria-labelledby="notestab" >';
            $tool_content .= "<div class='row row-cols-1 g-3'>";

            foreach ($notes as $note) {
                $tool_content .= "<div class='col'>";
                $data = unserialize($note->data, ['allowed_classes' => false]);
                if (!empty($note->course_title)) {
                    $note_course_title = $langCourse.': '.q($note->course_title);
                } else {
                    $note_course_title = "";
                }

                $reflection_comments = (!empty($note->reflection_comments) && ($note->user_id == $uid)) ? $langReflectionComment.':"'.q($note->reflection_comments).'"' : '';

                if(!isset($_GET['view']) && ($note->user_id == $uid)) {
                    $title_vis_icon = "<span>&nbsp;
                                            <i class=\"fa ".$visibility_vars[$note->visibility]['fa_icon']."\"
                                                role=\"button\" 
                                                style=\"cursor:pointer;\" 
                                                data-bs-toggle=\"modal\" 
                                                data-bs-target=\"#modal_note_".$note->resource_id."\"
                                                data-bs-placement=\"top\"
                                                title=\"".$visibility_vars[$note->visibility]['fa_icon_title']."\">
                                            </i>
                                        </span>";
                    
                    $vis_modal_form = '<div class="modal fade" id="modal_note_'.$note->resource_id.'" tabindex="-1" aria-labelledby="noteModalLabel_'.$note->resource_id.'" aria-hidden="true">
                    <div class="modal-dialog">
                      <div class="modal-content">
                  
                        <div class="modal-header">
                          <h5 class="modal-title" id="noteModalLabel_'.$note->resource_id.'">'.$langePortfolioFieldsVisibilitySettings.' - '.q($data['title']).'</h5>
                          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.$langClose.'"></button>
                        </div>
                  
                        <div class="modal-body">
                          <form name="vis_form_note_'.$note->resource_id.'" action="" method="post">'
                            .generate_csrf_token_form_field().'
                            <input type="hidden" name="resource_type" value="note">
                            <input type="hidden" name="resource_id" value="'.$note->resource_id.'">
                            <div class="mb-3">
                                <select class="form-select" name="visibility">
                                <option value="'.EPF_VISIBLE_PUBLIC.'" '.$visibility_vars[$note->visibility]['public_selected'].'>'.$langPublicePortfolioField.'</option>
                                <option value="'.EPF_VISIBLE_USERS.'" '.$visibility_vars[$note->visibility]['users_selected'].'>'.$langOpenToRegisteredUsers.'</option>
                                <option value="'.EPF_VISIBLE_PRIVATE.'" '.$visibility_vars[$note->visibility]['private_selected'].'>'.$langProfileInfoPrivate.'</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">'.$langSubmit.'</button>
                          </form>
                        </div>
                  
                      </div>
                    </div>
                  </div>';
                } else {
                    $title_vis_icon = "";
                    $vis_modal_form = "";
                }

                $tool_content .= "<div class='card reward-list-card px-lg-4 py-lg-3 mt-3 h-100'>
                                    <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>                                           
                                        <h2 class='text-heading-h3'>".q($data['title']).$title_vis_icon."</h2>"
                                        .$vis_modal_form.                                  
                                        "<div>
                                            ". action_button(array(
                                                array(
                                                    'title' => $langePortfolioRemoveResource,
                                                    'url' => "$_SERVER[SCRIPT_NAME]?action=remove&amp;type=note&amp;er_id=".$note->id,
                                                    'icon' => 'fa-xmark',
                                                    'class' => 'delete',
                                                    'confirm' => $langePortfolioSureToRemoveResource,
                                                    'form-fields' => generate_csrf_token_form_field(),
                                                    'show' => ($note->user_id == $uid)
                                                )))."
                                        </div>                                          
                                    </div>
                                    <div class='card-body'>
                                        <p class='TextBold'>$langSubmit:<span class='ms-1 small-text TextRegular'>" . format_locale_date(strtotime($data['date_time'])) . "</span></p>
                                        ".standard_text_escape($data['content'])."
                                    </div>
                                    <div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                       
                                        <div class='small-text'>$note_course_title</div>                                       
                                    </div>
                                    <div class='card-footer border-0 d-flex justify-content-start align-items-center'>                                       
                                        <div class='small-text'><em>$reflection_comments</em></div>
                                    </div>
                                </div>";
            $tool_content .= "</div>";
            }
            $tool_content .= "
                            </div>
                          </div>";
        }

        if ($userdata->eportfolio_enable == 1) {
            $social_share = "<div class='col-12 mt-5'><div class='shadow-sm p-3 rounded float-end rounded-pill'>".print_sharing_links($urlServer."main/resources.php?token=$userdata->eportfolio_token", $langUserePortfolio)."</div></div>";
        } else {
            $social_share = '';
        }

        $tool_content .= $social_share.'</div></div>';
    }
}

$head_content .= eportfolio_alert_css();

if ($uid == $id) {
    draw($tool_content, 1, null, $head_content);
} else {
    draw($tool_content, 0, null, $head_content);
}

function cmp($obj1, $obj2)
{
    $data1 = unserialize($obj1->data, ['allowed_classes' => false]);
    if (array_key_exists('subm_date', $data1)) {
        $key = 'subm_date';
    } elseif (array_key_exists('timestamp', $data1)) {
        $key = 'timestamp';
    } elseif (array_key_exists('date_modified', $data1)) {
        $key = 'date_modified';
    }
    $data1 = strtotime($data1[$key]);
    $data2 = unserialize($obj2->data, ['allowed_classes' => false]);
    $data2 = strtotime($data2[$key]);

    if ($data1 < $data2)
        return true;
    else
        return false;
}
