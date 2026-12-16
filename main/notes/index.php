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


/*
 * Notes Component
 *
 * @version 2.0
 * @abstract This component displays personal user notes and offers several operations on them.
 * The user can:
 * 1. Add new notes
 * 2. Delete notes (one by one or all at once)
 * 3. Modify existing notes
 * 4. Re-arrange the order of her notes
 * 5. Associate notes with courses and course objects
 */

$require_login = true;
$require_valid_uid = true;
$require_help = true;
$helpTopic = 'portfolio';
$helpSubTopic = 'my_notes';

include '../../include/baseTheme.php';
require_once 'include/lib/modalboxhelper.class.php';
require_once 'include/lib/references.class.php';
require_once 'main/notes/notes.class.php';

if (!get_config('enable_quick_note')) {
    redirect_to_home_page();
}

$toolName = $langPortfolio;
$pageName = $langNotes;

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_POST['toReorder'])) {
        reorder_table('note', 'user_id', $uid, getDirectReference($_POST['toReorder']), (isset($_POST['prevReorder'])) ? getDirectReference($_POST['prevReorder']) : null );
        exit;
    }
}


ModalBoxHelper::loadModalBox();
load_js('tools.js');
load_js('references.js');
load_js('trunk8');
load_js('sortable');

/* submit form: new or updated note */
if (isset($_POST['submitNote'])) {

    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) csrf_token_error();
    $v = new Valitron\Validator($_POST);
    $v->rule('required', array('newTitle'));
    $v->labels(array(
        'newTitle' => "$langTheField $langTitle"
    ));
    if($v->validate()) {
        $newTitle = $_POST['newTitle'];
        $newContent = $_POST['newContent'];
        if (isset($_POST['refobjid'])) {
            $refobjid = ($_POST['refobjid'] == "0") ? $_POST['refcourse'] : $_POST['refobjid'];
        } else {
            $refobjid = null;
        }
        if (!empty($_POST['id'])) { //existing note
            $id = intval(getDirectReference($_POST['id']));
            Notes::update_note($id, $newTitle, $newContent, $refobjid);
            Session::flash('message', $langNoteModify);
            Session::flash('alert-class', 'alert-success');
            redirect_to_home_page('main/notes/index.php');
        } else { // new note
            $id = Notes::add_note($newTitle, $newContent, $refobjid);
            Session::flash('message', $langNoteAdd);
            Session::flash('alert-class', 'alert-success');
            redirect_to_home_page('main/notes/index.php');
        }
    } else {
        $new_or_modify = empty($_POST['id']) ? "addNote=1" : "modify=$_POST[id]";
        Session::flashPost()->Messages($langFormErrors)->Errors($v->errors());
        redirect_to_home_page("main/notes/index.php?$new_or_modify");
    }
} // end of if $submit

/* delete */
if (isset($_GET['delete'])) {
    $thisNoteId = intval(getDirectReference($_GET['delete']));
    Notes::delete_note($thisNoteId);
    Session::flash('message', $langNoteDel);
    Session::flash('alert-class', 'alert-success');
    redirect_to_home_page("main/notes/index.php");
}

/* display form */
if (isset($_GET['addNote']) or isset($_GET['modify'])) {
    $navigation[] = array('url' => "index.php", 'name' => $langNotes);
    if (isset($_GET['modify'])) {
        $langAdd = $pageName = $langModifNote;
        $modify = intval(getDirectReference($_GET['modify']));
        $note = Notes::get_note($modify);
    } else {
        $note = null;
        $pageName = $langAddNote;
    }

    $data['note'] = $note;
    $data['rich_text_editor'] = rich_text_editor('newContent', 4, 20, isset($note) ? $note->content : '', options: array('id' => 'newContent'));

    view('main.notes.addNote', $data);

} elseif (isset($_GET['nid'])) {
    $note = Notes::get_note(getDirectReference($_GET['nid']));
    $navigation[] = array("url" => "$_SERVER[SCRIPT_NAME]", "name" => $langNotes);
    $pageName = q($note->title);

    $data['action_button'] =
            action_button(array(
                array('title' => $langEditChange,
                    'url' => "$_SERVER[SCRIPT_NAME]?modify=".getIndirectReference($note->id),
                    'icon' => 'fa-edit'),
                array('title' => $langDelete,
                    'url' => "$_SERVER[SCRIPT_NAME]?delete=".getIndirectReference($note->id),
                    'confirm' => $langSureToDelNote,
                    'class' => 'delete',
                    'icon' => 'fa-xmark'),
                array('title' => $langAddResePortfolio,
                    'url' => "$urlServer"."main/eportfolio/resources.php?action=add&amp;type=note&amp;rid=".$note->id,
                    'icon' => 'fa-star',
                    'show' => (get_config('eportfolio_enable') && $note->user_id==$uid))
            ));

    $data['note'] = $note;
    view('main.notes.note', $data);
} else {
    /* display notes */
    $data['action_bar']= action_bar(array(
                array('title' => $langAddNote,
                    'url' => "$_SERVER[SCRIPT_NAME]?addNote=1",
                    'icon' => 'fa-plus-circle',
                    'level' => 'primary-label',
                    'button-class' => 'btn-success')
            ));


    if (isset($_GET['course'])) {
        $notelist = Notes::get_all_course_notes(course_code_to_id($_GET['course']));
    } else {
        $notelist = Notes::get_user_notes();
    }
    $data['noteNumber'] = Notes::count_user_notes();
    $data['notelist'] = $notelist;

    view('main.notes.index', $data);
}
add_units_navigation(TRUE);