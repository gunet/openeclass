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
 * Eclass notes manipulation library as a common base for various modules
 *
 * @version 1.0
 * @absract
 * This class mainly contains static methods, so it could be defined simply
 * as a namespace.
 * However, it is created as a class for a possible need of instantiation of
 * note objects in the future. Another scenario could be the creation
 * of a set of abstract methods to be implemented separately per module.
 *
 */

require_once 'include/log.class.php';
require_once 'modules/search/classes/ConstantsUtil.php';
require_once 'modules/search/classes/SearchEngineFactory.php';

class Notes {

    /********  Basic set of functions to be called from inside **************
     *********** notes module that manipulate note items ********************/

    /**
     * Get note details given the note id
     * @param int $noteid id in table note
     * @return array note tuple
     */
    public static function get_note($noteid)
    {
        global $uid;
        return Database::get()->querySingle("SELECT * FROM note WHERE id = ?d AND user_id = ?d", $noteid, $uid);
    }

    /**
     * Get notes with details for a given user
     * @param int $user_id if empty the session user is assumed
     * @return array of user notes with details
     */
    public static function get_user_notes($user_id = NULL): array
    {
        global $uid;
        if(is_null($user_id)){
            $user_id = $uid;
        }
        return Database::get()->queryArray("SELECT * FROM note WHERE user_id = ?d  ORDER BY `order` DESC", $user_id);
    }

    /**
     * Get note count for a given user
     * @param int $user_id if empty the session user is assumed
     * @return int
     */
    public static function count_user_notes($user_id = NULL): int
    {
        global $uid;
        if(is_null($user_id)){
            $user_id = $uid;
        }
        return Database::get()->querySingle("SELECT COUNT(*) AS count FROM note WHERE user_id = ?d", $user_id)->count;
    }


    /**
     * Insert new note and logs the action
     * @param string $title note title
     * @param text $content note body
     * @param string $reference_obj_id refernced object by note containing object type (from $ref_object_types) and object id (is in the corresponding db table), e.g., video_link:5
     * @return int $noteid which is the id of the new note
     */
    public static function add_note($title, $content, $reference_obj_id = NULL){
        global $uid;
        $refobjinfo = References::get_ref_obj_field_values($reference_obj_id);
        $orderMax = Database::get()->querySingle("SELECT MAX(`order`) AS maxorder FROM note
                                               WHERE user_id = ?d", $uid)->maxorder;
        $order = $orderMax + 1;
        // insert
        $noteid = Database::get()->query("INSERT INTO note
                                     SET content = ?s,
                                         title = ?s,
                                         user_id = ?d, 
                                         `order` = ?d,
                                         reference_obj_module = ?d,
                                         reference_obj_type = ?s,
                                         reference_obj_id = ?d,
                                         reference_obj_course = ?d", purify($content), $title, $uid, $order, $refobjinfo['objmodule'], $refobjinfo['objtype'], $refobjinfo['objid'], $refobjinfo['objcourse'])->lastInsertID;
        $searchEngine = SearchEngineFactory::create();
        $searchEngine->indexResource(ConstantsUtil::REQUEST_STORE, ConstantsUtil::RESOURCE_NOTE, $noteid);
        Log::record(0, MODULE_ID_NOTES, LOG_INSERT, array('user_id' => $uid, 'id' => $noteid,
        'title' => $title,
        'content' => ellipsize_html(canonicalize_whitespace(strip_tags($content)), 50, '+')));
        return $noteid;
    }

    /**
     * Update existing note and logs the action
     * @param int $noteid id in table note
     * @param string $title note title
     * @param text $content note body
     * @param string $reference_obj_id refernced object by note. It contains the object type (from $ref_object_types) and object id (id in the corresponding db table), e.g., video_link:5
     */
    public static function update_note($noteid, $title, $content, $reference_obj_id = NULL): void
    {
        global $uid;
        $refobjinfo = References::get_ref_obj_field_values($reference_obj_id);
        Database::get()->query("UPDATE note SET title = ?s, content = ?s, reference_obj_module = ?d, reference_obj_type = ?s, reference_obj_id = ?d, reference_obj_course = ?d WHERE id = ?d", $title, purify($content), $refobjinfo['objmodule'], $refobjinfo['objtype'], $refobjinfo['objid'], $refobjinfo['objcourse'], $noteid);
        $searchEngine = SearchEngineFactory::create();
        $searchEngine->indexResource(ConstantsUtil::REQUEST_STORE, ConstantsUtil::RESOURCE_NOTE, $noteid);
        Log::record(0, MODULE_ID_NOTES, LOG_MODIFY, array('user_id' => $uid, 'id' => $noteid,
        'title' => $title,
        'content' => ellipsize_html(canonicalize_whitespace(strip_tags($content)), 50, '+')));
    }


    /**
     * Deletes an existing note and logs the action
     * @param int $noteid id in table note
     */
    public static function delete_note($noteid): void
    {
        global $uid;

        $note = Database::get()->querySingle("SELECT title, content FROM note WHERE id = ?d ", $noteid);
        $content = ellipsize_html(canonicalize_whitespace(strip_tags($note->content)), 50, '+');
        Database::get()->query("DELETE FROM note WHERE id = ?d", $noteid);
        $searchEngine = SearchEngineFactory::create();
        $searchEngine->indexResource(ConstantsUtil::REQUEST_REMOVE, ConstantsUtil::RESOURCE_NOTE, $noteid);
        Log::record(0, MODULE_ID_NOTES, LOG_DELETE, array('user_id' => $uid, 'id' => $noteid,
            'title' => $note->title,
            'content' => $content));
    }

    /** Get notes associated with a course generally or with specific items of the course
     * @param int $cid the course id
     * @return array array of notes
     */
    public static function get_all_course_notes($cid = NULL){
       global $uid, $course_id;
       if(is_null($cid)){
           $cid = $course_id;
       }
       return Database::get()->queryArray("SELECT * FROM note WHERE user_id = ?d AND reference_obj_course = ?d ", $uid, $cid);
    }
}
