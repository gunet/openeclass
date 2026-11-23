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

session_start();
require_once 'clouddrive.php';

$drive = CloudDriveManager::getSessionDrive();
$parentDir = isset($_GET['driveId']) ? $_GET['driveId'] : '';

$nodes = array();
foreach ($drive->getFiles($parentDir) as $file) {
    if ($file->isFolder()) {
        $nodes[] = array(
            'text'     => $file->name(),
            'type'     => 'folder',
            'children' => true,
            'driveId'  => $file->id(),
        );
    } else {
        $nodes[] = array(
            'text'     => $file->name(),
            'type'     => 'file',
            'children' => false,
            'data'     => array('file' => $file->toJSON()),
        );
    }
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($nodes);
