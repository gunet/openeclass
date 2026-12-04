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

use Mpdf\MpdfException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$require_current_course = true;
if (!isset($_GET['from_session_view']) && !isset($_GET['dumppoll_session'])) {
    $require_course_reviewer = true;
}
require_once '../../include/baseTheme.php';
require_once 'include/course_settings.php';
require_once 'modules/questionnaire/functions.php';
require_once 'modules/session/functions.php';

if (!isset($_GET['pid'])) {
    redirect_to_home_page();
} else {
    $pid = intval($_GET['pid']);
}

// Session view: only the coordinator / consultant of the session (the session is required),
// and the export is restricted to the answers of this session.
$sessionViewId = 0;
if (isset($_GET['from_session_view']) or isset($_GET['dumppoll_session'])) {
    $sessionViewId = intval($_GET['session'] ?? 0);
    if (!coordinator_or_consultant_actions($sessionViewId)) {
        forbidden();
    }
    $is_course_reviewer = true;
}

if (!$is_course_reviewer) {
    forbidden();
}

$full = isset($_GET['full']) && $_GET['full'];

$p = Database::get()->querySingle("SELECT pid, name, anonymized FROM poll WHERE course_id = ?d AND pid = ?d", $course_id, $pid);
if (!$p) {
    redirect_to_home_page("modules/questionnaire/index.php?course=$course_code");
}

$spreadsheet = new Spreadsheet();
$spreadsheet->setValueBinder(poll_export_value_binder()); // no formula injection from answers
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle($langResults);
$sheet->getDefaultColumnDimension()->setWidth(30);
$out_filename = $course_code . '_poll_results_' . ($full ? 'full_' : '') . $p->name;
$course_title = course_id_to_title($course_id);

$qlist = [];
$submit_date = [];
$anonymized = $p->anonymized;
$total_participants = Database::get()->querySingle("SELECT COUNT(*) AS total
    FROM poll_user_record WHERE pid = ?d AND
         (email_verification = 1 OR email_verification IS NULL)", $p->pid)->total;

$poll_title = $p->name . " (". $langPollTotalAnswers . ": " . $total_participants . ")";
$data[] = [ $poll_title ];
$data[] = [];

$sqlSession = '';
$args_s = [];
if ($sessionViewId > 0) {
    $sqlSession = "AND b.session_id = ?d";
    $args_s = [$sessionViewId];
} elseif (isset($_GET['dumppoll_session'])) {
    $sqlSession = "AND b.session_id = ?d";
    $args_s = [intval($_GET['session'] ?? 0)];
}

$res_per_user = '';
$sql_per_user = '';
$sql_per_user_2 = '';
$args_u = [];
// Results of a single user are never allowed for anonymized polls (de-anonymization).
if (isset($_GET['res_per_u']) && !$p->anonymized) {
    $u = intval($_GET['res_per_u']);
    $res_per_user = "AND uid = ?d";
    $sql_per_user = "AND b.uid = ?d";
    $sql_per_user_2 = "AND a.uid = ?d";
    $args_u = [$u];
}

if ($full) { // user questions results
    if ($anonymized) {
        $heading = array($langName);
    } else {
        $heading = array($langSurname, $langName, $langAm, $langUsername, $langEmail);
    }
    $heading[] = $langDate;
    $questions = Database::get()->queryArray('SELECT * FROM poll_question WHERE pid = ?d AND qtype != ?d AND has_sub_question != ?d ORDER BY q_position', $pid, 0, -1);
    $users = Database::get()->queryArray("SELECT uid AS user_identifier
                                            FROM poll_user_record
                                                WHERE pid = ?d
                                                $res_per_user
                                                AND uid != 0
                                            UNION
                                                SELECT email AS user_identifier
                                                FROM poll_user_record
                                                WHERE pid = ?d
                                                AND email_verification = 1",
                                        $pid, $args_u, $pid);

    $q_counter = 0;
    foreach ($questions as $q) {
        if ($q->qtype == QTYPE_TABLE) {
            $sub_questions = Database::get()->queryArray("SELECT answer_text,sub_question FROM poll_question_answer WHERE pqid = ?d", $q->pqid);
            if (count($sub_questions) > 0) {
                foreach ($sub_questions as $sq) {
                    $questions[] = (object) array("pqid" => $q->pqid,
                                                  "pid" => $q->pid,
                                                  "question_text" => $sq->answer_text,
                                                  "qtype" => $q->qtype,
                                                  "q_position" => $q->q_position,
                                                  "q_scale" => $q->q_scale,
                                                  "description" => $q->description,
                                                  "answer_scale" => $q->answer_scale,
                                                  "q_row" => $q->q_row,
                                                  "q_column" => $q->q_column,
                                                  "sub_question" => $sq->sub_question);
                }
            }
            unset($questions[$q_counter]);
        }
        $q_counter++;
    }

    $headingQ = [];
    foreach ($questions as $q) {
        if ($q->qtype == QTYPE_LABEL) {
            $q->question_text = strip_tags($q->question_text);
        }
        $heading[] = $q->question_text;
        $headingQ[] = (isset($q->sub_question)) ? $q->pqid . '_' . $q->sub_question : $q->pqid;
        if ($q->qtype == QTYPE_LABEL) {
            foreach ($users as $user) {
                $qlist[$user->user_identifier][$q->pqid] = '-';
            }
        } elseif ($q->qtype == QTYPE_SINGLE or $q->qtype == QTYPE_MULTIPLE) {
            $answers = Database::get()->queryArray("SELECT c.answer_text, a.aid, b.uid, b.email, a.poll_user_record_id, a.submit_date
                                FROM poll_user_record b, poll_answer_record a
                                LEFT JOIN poll_question_answer c
                                ON a.aid = c.pqaid
                                WHERE a.poll_user_record_id = b.id
                                AND (b.email_verification = 1 OR b.email_verification IS NULL)
                                AND a.qid = ?d
                                $sql_per_user
                                $sqlSession", $q->pqid, $args_u, $args_s);

            foreach ($answers as $a) {

                // Get user answers from sub-question
                if ($q->qtype == QTYPE_SINGLE && $q->has_sub_question == 1) {
                    $sub_question_id = 0;
                    $check_sub_q = Database::get()->querySingle("SELECT sub_qid FROM poll_question_answer WHERE pqaid = ?d", $a->aid)->sub_qid;
                    if ($check_sub_q > 0) {
                        $sub_question_id = $check_sub_q;
                        $sub_question_type = Database::get()->querySingle("SELECT qtype FROM poll_question WHERE pqid = ?d", $sub_question_id)->qtype;
                        if ($sub_question_type == QTYPE_SINGLE) {
                            $res = Database::get()->querySingle("SELECT poll_question_answer.answer_text FROM poll_question_answer
                                                                 LEFT JOIN poll_answer_record ON poll_question_answer.pqaid=poll_answer_record.aid
                                                                 WHERE poll_answer_record.poll_user_record_id = ?d
                                                                 AND poll_answer_record.qid = ?d", $a->poll_user_record_id, $sub_question_id)->answer_text;
                            $a->sub_q_answers = $res;
                        } elseif ($sub_question_type == QTYPE_MULTIPLE) {
                            $res = Database::get()->queryArray("SELECT poll_question_answer.answer_text FROM poll_question_answer
                                                                LEFT JOIN poll_answer_record ON poll_question_answer.pqaid=poll_answer_record.aid
                                                                WHERE poll_answer_record.poll_user_record_id = ?d
                                                                AND poll_answer_record.qid = ?d", $a->poll_user_record_id, $sub_question_id);
                            if (count($res) > 0) {
                                $resArr = [];
                                foreach ($res as $r) {
                                    $resArr[] = $r->answer_text;
                                }
                                $a->sub_q_answers = implode(',', $resArr);
                            }
                        } elseif ($sub_question_type == QTYPE_FILL) {
                            $res = Database::get()->querySingle("SELECT answer_text FROM poll_answer_record
                                                                 WHERE poll_user_record_id = ?d
                                                                 AND qid = ?d", $a->poll_user_record_id, $sub_question_id)->answer_text;
                            $a->sub_q_answers = $res;
                        }
                    }
                }

                $sub_answer_text = '';
                if (isset($a->sub_q_answers)) {
                    $sub_answer_text = "[" . $a->sub_q_answers . "]";
                }

                $answer_text = ($a->aid < 0)? $langPollUnknown: $a->answer_text . $sub_answer_text;
                $user_identifier = $a->uid ?: $a->email;
                if (isset($qlist[$user_identifier][$q->pqid])) {
                    $qlist[$user_identifier][$q->pqid] .= ', ' . $answer_text;
                } else {
                    $qlist[$user_identifier][$q->pqid] = $answer_text;
                }
                if (!isset($submit_date[$user_identifier])) {
                    $submit_date[$user_identifier] = format_locale_date(strtotime($a->submit_date), 'short');
                }
            }
        } elseif ($q->qtype == QTYPE_TABLE) {
            $answers = Database::get()->queryArray("SELECT a.answer_text, a.sub_qid,  b.uid, b.email, a.submit_date
                                                    FROM poll_answer_record a, poll_user_record b
                                                    WHERE a.qid = ?d
                                                    AND a.sub_qid = ?d
                                                    AND a.poll_user_record_id = b.id
                                                    AND (b.email_verification = 1 OR b.email_verification IS NULL)
                                                    $sql_per_user
                                                    $sqlSession
                                                    ORDER BY uid", $q->pqid, $q->sub_question, $args_u, $args_s);

            foreach ($answers as $a) {
                $answer_text = $a->answer_text;
                $user_identifier = $a->uid ?: $a->email;
                $subQuestion = $q->pqid . '_' .$a->sub_qid;
                if (isset($qlist[$user_identifier][$subQuestion])) {
                    $qlist[$user_identifier][$subQuestion] .= ', ' . $answer_text;
                } else {
                    $qlist[$user_identifier][$subQuestion] = $answer_text;
                }
                if (!isset($submit_date[$user_identifier])) {
                    $submit_date[$user_identifier] = format_locale_date(strtotime($a->submit_date), 'short');
                }
            }
        } else { // free text questions
            $answers = Database::get()->queryArray("SELECT a.answer_text, b.uid, b.email, a.submit_date
                                FROM poll_answer_record a, poll_user_record b
                                WHERE qid = ?d
                                AND a.poll_user_record_id = b.id
                                AND (b.email_verification = 1 OR b.email_verification IS NULL)
                                $sql_per_user
                                $sqlSession
                                ORDER BY uid", $q->pqid, $args_u, $args_s);
            foreach ($answers as $a) {
                $user_identifier = $a->uid ?: $a->email;
                $u_answer_text = $a->answer_text;
                if ($q->qtype == QTYPE_FILE) {
                    $arrFile = unserialize($a->answer_text, ['allowed_classes' => false]);
                    if (is_array($arrFile) && isset($arrFile['filename']) && is_string($arrFile['filename'])) {
                        $u_answer_text = basename(trim($arrFile['filename']));
                    } else {
                        $u_answer_text = '';
                    }
                }
                $qlist[$user_identifier][$q->pqid] = $u_answer_text;
                if (!isset($submit_date[$user_identifier])) {
                    $submit_date[$user_identifier] = format_locale_date(strtotime($a->submit_date), 'short');
                }
            }
        }
    }
    $k = 0;
    $data[] = $heading;
    $session_participants = [];
    if (isset($_GET['dumppoll_session'])) {
        $participants = Database::get()->queryArray("SELECT participants FROM mod_session_users
                                                     WHERE session_id = ?d 
                                                     AND is_accepted = 1
                                                     AND participants IN (SELECT uid FROM poll_user_record WHERE pid = ?d AND session_id = ?d)", $_GET['session'], $pid, $_GET['session']);
        
        if (count($participants) > 0) {
            foreach ($participants as $p) {
                $session_participants[] = $p->participants;
            }
        }
    }

    foreach ($qlist as $user_identifier => $answers) {
        // Session view
        if (isset($_GET['dumppoll_session']) && !in_array($user_identifier,$session_participants)) {
            continue;
        }
        $answers_keys = array_keys($answers);
        $result = array_diff($headingQ,$answers_keys);
        if (count($result) > 0) {
            foreach ($result as $key => $a) {
                $value = array($a => '');
                $answers = array_merge(array_slice($answers, 0, $key), $value, array_slice($answers, $key));
            }
        }

        $k++;
        if ($anonymized) {
            $user_info = [ "$langStudent $k"];
        } else {
            $user_info = get_user($user_identifier);
        }
        $user_info[] = $submit_date[$user_identifier];
        $data[] = array_merge($user_info, $answers);
    }


    $sheet->mergeCells("A1:F1");
    $sheet->getCell('A1')->getStyle()->getFont()->setItalic(true);
    for ($i = 1; $i <= 6; $i++) {
        $cells = [$i, 3];
        $sheet->getCell($cells)->getStyle()->getFont()->setBold(true);
    }

} else { // percentage results
    $questions = Database::get()->queryArray('SELECT * FROM poll_question WHERE pid = ?d AND qtype != ?d AND has_sub_question != ?d ORDER BY q_position', $p->pid, 0, -1);
    foreach ($questions as $q) {
        if ($q->qtype == QTYPE_LABEL) {
            $questions_text = strip_tags($q->question_text);
            $data[] = [ $questions_text ];
        } else {
            $questions_text = $q->question_text;
            $data[] = [ $questions_text ];
            if ($q->qtype == QTYPE_SINGLE or $q->qtype == QTYPE_MULTIPLE) {
                $answers = Database::get()->queryArray("SELECT COUNT(b.aid) AS count, b.aid, c.answer_text AS answer
                                    FROM poll_user_record a, poll_answer_record b
                                    LEFT JOIN poll_question_answer c
                                    ON b.aid = c.pqaid
                                    WHERE b.qid = ?d
                                    AND b.poll_user_record_id = a.id
                                    $sql_per_user_2
                                    AND (a.email_verification = 1 OR a.email_verification IS NULL)
                                    GROUP BY b.aid, c.answer_text", $q->pqid, $args_u);
            } else {
                $answers = Database::get()->queryArray("SELECT COUNT(a.arid) AS count, a.answer_text
                                                        FROM poll_answer_record a, poll_user_record b
                                                        WHERE a.qid = ?d
                                                        AND a.poll_user_record_id = b.id
                                                        $sql_per_user
                                                        AND (b.email_verification = 1 OR b.email_verification IS NULL)
                                                        GROUP BY a.answer_text", $q->pqid, $args_u);
            }
            $answer_counts = array();
            $answer_text = array();
            $answer_total = 0;
            foreach ($answers as $a) {
                $answer_counts[] = $a->count;
                $answer_total += $a->count;
                if ($q->qtype == QTYPE_SINGLE or $q->qtype == QTYPE_MULTIPLE) {
                    if ($a->aid < 0) {
                        $answer_text[] = $langPollUnknown;
                    } else {
                        $answer_text[] = $a->answer;
                    }
                } else {
                    $answer_text[] = get_default_scale_answer_text($a->answer_text);
                }
            }
            $data[] = [ '', $langResults, $langResults . ' (%)' ];
            foreach ($answer_counts as $i => $count) {
                $percentage = round(100 * ($count / $answer_total));
                $label = $answer_text[$i];
                $data[] = [ $label, $count, $percentage ];
            }
            $data[] = [];
        }
    }
    $sheet->mergeCells("A1:C1");
    $sheet->getCell('A1')->getStyle()->getFont()->setItalic(true);
    for ($j = 3; $j <= count($data); $j = $j+6) {
        for ($i = 1; $i <= 3; $i++) {
            $cells = [$i, $j];
            $sheet->getCell($cells)->getStyle()->getFont()->setBold(true);
        }
    }
}

// --- pdf output ---
if (isset($_GET['pdf'])) {
    try {
        create_pdf($data);
    } catch (MpdfException $e) {
        die('Error while creating pdf');
    }
} else {
    // create spreadsheet
    $sheet->fromArray($data, NULL);
    // file output
    $writer = new Xlsx($spreadsheet);
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    set_content_disposition('attachment', $out_filename . ".xlsx");
    $writer->save("php://output");
    exit;
}

/**
 * @brief create PDF output with poll results
 * @param $data
 * @return void
 * @throws MpdfException
 */
function create_pdf($data) {

    global $course_id, $currentCourseName, $webDir, $langResults, $out_filename;

    $content = '';
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            if (count($value) == 1) {
                if ($key == 0) {
                    $content .= "<h4>" . q($value[0]) . "</h4>";
                } else {
                    $content .= "<div style='margin-top: 20px;'>" . q($value[0]) . "</div>";
                }
            } else {
                foreach ($value as $k => $v) {
                    if (empty($v)) {
                        break;
                    } else {
                        switch ($k) {
                            case '0': $cnt = q($v); break;
                            case '1': $cnt = ": " . q($v) . " "; break;
                            case '2': $cnt = " (" . q($v) . "%) "; break;
                        }
                        $content .= $cnt;
                    }
                }
            }
        }
    }

    $pdf_title = "$out_filename";
    $course_title = q("$currentCourseName - $langResults");
    $module_type_title = q($langResults);
    html_to_pdf($pdf_title, $course_title, $module_type_title, $content);

    // $pdf_content = "
    //     <!DOCTYPE html>
    //     <html lang='el'>
    //     <head>
    //       <meta charset='utf-8'>
    //       <title>" . q("$currentCourseName - $langResults") . "</title>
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
    //       </style>
    //     </head>
    //     <body>
    //     <h2> " . get_config('site_name') . " - " . q($currentCourseName) . "</h2>
    //      <h2 class='text-heading-h3'>" . q($langResults) . "</h2>
    //      <p></p>";

    // $pdf_content .= $content;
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
    // $mpdf->Output("$out_filename", 'I'); // 'D' or 'I' for download / inline display
}


/**
 * @brief Get user info
 * @param $uid
 * @return array
 */
function get_user($uid) {
    global $langAnonymous;

    $info = Database::get()->querySingle('SELECT username, am, email, givenname, surname
        FROM user WHERE id = ?d', $uid);
    if ($info) {
        return array($info->surname, $info->givenname, $info->am,
            $info->username, $info->email);
    } else {
        return array($langAnonymous, '-', '-', '-', $uid);
    }
}
