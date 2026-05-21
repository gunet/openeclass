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

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method not allowed']);
    exit;
}

if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'invalid token']);
    exit;
}

$file = $_POST['file'] ?? '';
$decoded = json_decode($file);
if (!is_object($decoded)
        || !isset($decoded->name, $decoded->id, $decoded->size, $decoded->drivename)) {
    http_response_code(400);
    echo json_encode(['error' => 'malformed file']);
    exit;
}

CloudDriveManager::setFileUploadPending($file);
echo json_encode(['ok' => true]);
