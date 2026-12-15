<?php

$require_current_course = TRUE;
$require_editor = TRUE;
require_once '../../include/baseTheme.php';
require_once 'include/lib/fileUploadLib.inc.php';

if (isset($_GET['delete_image'])) {
    if (!isset($_GET['token']) || !validate_csrf_token($_GET['token'])) {
        csrf_token_error();
    }
    //$course_code = $_GET['course'];
    $questionId = intval($_GET['questionId'] ?? 0);
    $markerId = intval($_GET['markerId'] ?? 0);
    $exerciseId = intval($_GET['exerciseId'] ?? 0);
    $htopic = DRAG_AND_DROP_MARKERS;

    $filePath = "$webDir/courses/$course_code/image/answer-$questionId-$markerId";
    if (file_exists($filePath)) {
        if (unlink($filePath)) {
            // Update marker_answer_with_image flag of marker_id
            $options = Database::get()->querySingle("SELECT options FROM exercise_question WHERE id = ?d AND course_id = ?d", $questionId, $course_id)->options;
            if ($options) {
                $finalData = [];
                $arr = explode('|', $options);
                if ($arr) {
                    foreach ($arr as $a) {
                        $data = json_decode($a, true);
                        if ($data && isset($data['marker_id'])) {
                            if ($data['marker_id'] == $markerId) {
                                // Update the field
                                $data['marker_answer_with_image'] = 0;
                            }
                            // Encode back to JSON
                            $json_str = json_encode($data);
                            $finalData[] = $json_str;
                        } else {
                            // If decoding fails or marker_id is missing, keep original string
                            $finalData[] = $a;
                        }
                    }

                    if (count($finalData) > 0) {
                        $res = implode('|', $finalData);
                        Database::get()->query("UPDATE exercise_question SET options = ?s WHERE id = ?d AND course_id = ?d", $res, $questionId, $course_id);
                    }
                }
            }
            Session::flash('message', $langImageHasBeenDeleted);
            Session::flash('alert-class', 'alert-success');
        } else {
            Session::flash('message', $langSomethingWentWrong);
            Session::flash('alert-class', 'alert-warning');
        }
    } else {
        Session::flash('message', $langFileNotFound);
        Session::flash('alert-class', 'alert-warning');
    }
    redirect_to_home_page("modules/exercise/admin.php?course=$course_code&exerciseId=$exerciseId&modifyAnswers=$questionId&htopic=$htopic&remImg=true");
}

// Upload images as predefined answers for each marker.
if (isset($_FILES['image_as_answer'])) {
    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        http_response_code(403);
        echo "Not allowed";
        exit;
    }
    $file = $_FILES['image_as_answer'];
    //$course_code = $_POST['courseCode-image'];
    $qID = intval($_POST['questionId-image'] ?? 0);
    $mID = intval($_POST['markerId-image'] ?? 0);

    // Set the directory where you want to save the uploaded images
    $targetDir = "$webDir/courses/$course_code/image/";

    // Create the directory if it doesn't exist
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    // Generate a unique filename to prevent overwriting
    $filename = 'answer' . '-' . $qID . '-' . $mID;

    // Full path to save the file
    $targetFilePath = $targetDir . $filename;
    // Validate the file
    if (isWhitelistAllowed($file['name'])) {
        // Move the uploaded file to the target directory
        if (move_uploaded_file($file['tmp_name'], $targetFilePath)) {
            echo "Image uploaded successfully: " . $filename;
        } else {
            echo "Error uploading image.";
        }
    } else {
        echo "Not allowed";
        exit;
    }
} else {
    echo "No file uploaded.";
}
