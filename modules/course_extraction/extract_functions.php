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

require_once __DIR__ . '/../course_info/archive_functions.php';

/**
 * Fetch selected item IDs grouped by module_type from course_extraction_items.
 *
 * @param int $course_id
 * @return array<string, int[]>
 */
function getSelectedExtractionIdsByType(int $course_id): array
{
    $rows = Database::get()->queryArray(
        "SELECT module_type, item_id FROM course_extraction_items WHERE course_id = ?d",
        $course_id
    );

    $grouped = [];
    foreach ($rows as $row) {
        $id = (int) $row->item_id;
        if ($id > 0) {
            $grouped[$row->module_type][] = $id;
        }
    }

    return $grouped;
}

/**
 * Archive only the selected course tables in archive_course format.
 *
 * @param int $course_id
 * @param string $archivedir
 * @param array<string, int[]> $idsByType
 */
function extractTables(int $course_id, string $archivedir, array $idsByType, bool $includeDescription = false, bool $includeUnits = false, bool $includeAgenda = false): void
{
    $sql_course = "course_id = $course_id";
    $archive_conditions = [
        'course' => "id = $course_id",
        'course_settings' => $sql_course,
        'course_department' => "course = $course_id",
        'course_module' => $sql_course,
    ];

    if ($includeDescription) {
        $archive_conditions['course_description'] = $sql_course;
    }

    if ($includeUnits) {
        $archive_conditions['course_units'] = $sql_course;
        $archive_conditions['unit_resources'] = "unit_id IN (SELECT id FROM course_units WHERE course_id = $course_id)";
        $archive_conditions['unit_prerequisite'] = $sql_course;
    }

    if ($includeAgenda) {
        $archive_conditions['agenda'] = $sql_course;
    }

    $toList = static function (array $ids): string {
        return implode(',', array_map('intval', $ids));
    };

    if (!empty($idsByType['document'])) {
        $list = $toList($idsByType['document']);
        $archive_conditions['document'] = "$sql_course AND subsystem = 0 AND id IN ($list)";
    }

    if (!empty($idsByType['announcement'])) {
        $list = $toList($idsByType['announcement']);
        $archive_conditions['announcement'] = "$sql_course AND id IN ($list)";
    }

    if (!empty($idsByType['glossary'])) {
        $list = $toList($idsByType['glossary']);
        $archive_conditions['glossary'] = "$sql_course AND id IN ($list)";
        $archive_conditions['glossary_category'] = "$sql_course AND id IN (SELECT category_id FROM glossary WHERE $sql_course AND id IN ($list) AND category_id IS NOT NULL)";
    }

    if (!empty($idsByType['exercise'])) {
        $list = $toList($idsByType['exercise']);
        $archive_conditions['exercise'] = "$sql_course AND id IN ($list)";
        $archive_conditions['exercise_to_specific'] = "exercise_id IN ($list)";
        $archive_conditions['exercise_with_questions'] = "exercise_id IN ($list)";
        $archive_conditions['exercise_question'] = "$sql_course AND id IN (SELECT question_id FROM exercise_with_questions WHERE exercise_id IN ($list))";
        $archive_conditions['exercise_answer'] = "question_id IN (SELECT question_id FROM exercise_with_questions WHERE exercise_id IN ($list))";
        $archive_conditions['exercise_question_cats'] = "$sql_course AND question_cat_id IN (SELECT category FROM exercise_question WHERE $sql_course AND id IN (SELECT question_id FROM exercise_with_questions WHERE exercise_id IN ($list)))";
    }

    if (!empty($idsByType['learnPath'])) {
        $list = $toList($idsByType['learnPath']);
        $archive_conditions['lp_learnPath'] = "$sql_course AND learnPath_id IN ($list)";
        $archive_conditions['lp_rel_learnPath_module'] = "learnPath_id IN ($list)";
        $archive_conditions['lp_module'] = "$sql_course AND module_id IN (SELECT module_id FROM lp_rel_learnPath_module WHERE learnPath_id IN ($list))";
        $archive_conditions['lp_asset'] = "module_id IN (SELECT module_id FROM lp_rel_learnPath_module WHERE learnPath_id IN ($list))";
    }

    if (!empty($idsByType['h5p'])) {
        $list = $toList($idsByType['h5p']);
        $archive_conditions['h5p_content'] = "$sql_course AND id IN ($list)";
        $archive_conditions['h5p_content_dependency'] = "content_id IN ($list)";
    }

    $videoCatSubqueries = [];
    if (!empty($idsByType['video'])) {
        $list = $toList($idsByType['video']);
        $archive_conditions['video'] = "$sql_course AND id IN ($list)";
        $videoCatSubqueries[] = "SELECT category FROM video WHERE $sql_course AND id IN ($list) AND category IS NOT NULL";
    }
    if (!empty($idsByType['videolink'])) {
        $list = $toList($idsByType['videolink']);
        $archive_conditions['videolink'] = "$sql_course AND id IN ($list)";
        $videoCatSubqueries[] = "SELECT category FROM videolink WHERE $sql_course AND id IN ($list) AND category IS NOT NULL";
    }
    if (!empty($videoCatSubqueries)) {
        $archive_conditions['video_category'] = "$sql_course AND id IN (" . implode(' UNION ', $videoCatSubqueries) . ")";
    }

    if (!empty($idsByType['request'])) {
        $list = $toList($idsByType['request']);
        $archive_conditions['request'] = "$sql_course AND id IN ($list)";
        $archive_conditions['request_field_data'] = "request_id IN ($list)";
        $archive_conditions['request_action'] = "request_id IN ($list)";
    }

    if (!empty($idsByType['gradebook'])) {
        $list = $toList($idsByType['gradebook']);
        $archive_conditions['gradebook'] = "$sql_course AND id IN ($list)";
        $archive_conditions['gradebook_activities'] = "gradebook_id IN ($list)";
    }

    if (!empty($idsByType['work'])) {
        $list = $toList($idsByType['work']);
        $archive_conditions['assignment'] = "$sql_course AND id IN ($list)";
        $archive_conditions['assignment_to_specific'] = "assignment_id IN ($list)";
    }

    if (!empty($idsByType['questionnaire'])) {
        $list = $toList($idsByType['questionnaire']);
        $archive_conditions['poll'] = "$sql_course AND pid IN ($list)";
        $archive_conditions['poll_to_specific'] = "poll_id IN ($list)";
        $archive_conditions['poll_question'] = "pid IN ($list)";
        $archive_conditions['poll_question_answer'] = "pqid IN (SELECT pqid FROM poll_question WHERE pid IN ($list))";
    }

    if (!empty($idsByType['ebook'])) {
        $list = $toList($idsByType['ebook']);
        $archive_conditions['ebook'] = "$sql_course AND id IN ($list)";
        $archive_conditions['ebook_section'] = "ebook_id IN ($list)";
        $archive_conditions['ebook_subsection'] = "section_id IN (SELECT id FROM ebook_section WHERE ebook_id IN ($list))";
    }

    $commentConditions = [];
    if (!empty($idsByType['blog'])) {
        $list = $toList($idsByType['blog']);
        $archive_conditions['blog_post'] = "$sql_course AND id IN ($list)";
        $commentConditions[] = "(rtype = 'blogpost' AND rid IN ($list))";
    }

    if (!empty($idsByType['groups'])) {
        $list = $toList($idsByType['groups']);
        $archive_conditions['group'] = "$sql_course AND id IN ($list)";
        $archive_conditions['group_properties'] = $sql_course;
        $archive_conditions['group_category'] = "$sql_course AND id IN (SELECT category_id FROM `group` WHERE $sql_course AND id IN ($list) AND category_id IS NOT NULL)";
    }

    if (!empty($idsByType['attendance'])) {
        $list = $toList($idsByType['attendance']);
        $archive_conditions['attendance'] = "$sql_course AND id IN ($list)";
        $archive_conditions['attendance_activities'] = "attendance_id IN ($list)";
    }

    if (!empty($idsByType['certificate'])) {
        $list = $toList($idsByType['certificate']);
        $archive_conditions['certificate'] = "$sql_course AND id IN ($list)";
        $archive_conditions['certificate_criterion'] = "certificate IN ($list)";
    }

    if (!empty($idsByType['badge'])) {
        $list = $toList($idsByType['badge']);
        $archive_conditions['badge'] = "$sql_course AND id IN ($list)";
        $archive_conditions['badge_criterion'] = "badge IN ($list)";
    }

    if (!empty($idsByType['sticky_notes'])) {
        $list = $toList($idsByType['sticky_notes']);
        $archive_conditions['sticky_notes_topic'] = "$sql_course AND id IN ($list)";
        $archive_conditions['sticky_notes_category'] = "topic_id IN ($list)";
        $archive_conditions['sticky_notes_post'] = "topic_id IN ($list)";
    }

    if (!empty($idsByType['forum'])) {
        $list = $toList($idsByType['forum']);
        $archive_conditions['forum'] = "$sql_course AND id IN ($list)";
        $archive_conditions['forum_category'] = "$sql_course AND id IN (SELECT cat_id FROM forum WHERE $sql_course AND id IN ($list))";
        $archive_conditions['forum_topic'] = "forum_id IN ($list)";
        $archive_conditions['forum_post'] = "topic_id IN (SELECT id FROM forum_topic WHERE forum_id IN ($list))";
    }

    if (!empty($idsByType['chat'])) {
        $list = $toList($idsByType['chat']);
        $archive_conditions['conference'] = "$sql_course AND conf_id IN ($list)";
    }

    if (!empty($idsByType['link'])) {
        $list = $toList($idsByType['link']);
        $archive_conditions['link'] = "$sql_course AND id IN ($list)";
        $archive_conditions['link_category'] = "$sql_course AND id IN (SELECT category FROM link WHERE $sql_course AND id IN ($list))";
    }

    if (!empty($idsByType['wiki'])) {
        $list = $toList($idsByType['wiki']);
        $archive_conditions['wiki_properties'] = "$sql_course AND id IN ($list)";
        $archive_conditions['wiki_acls'] = "wiki_id IN ($list)";
        $archive_conditions['wiki_pages'] = "wiki_id IN ($list)";
        $archive_conditions['wiki_pages_content'] = "pid IN (SELECT id FROM wiki_pages WHERE wiki_id IN ($list))";
    }

    if (!empty($idsByType['wall'])) {
        $list = $toList($idsByType['wall']);
        $archive_conditions['wall_post'] = "$sql_course AND id IN ($list)";
        $archive_conditions['wall_post_resources'] = "post_id IN ($list)";
        $commentConditions[] = "(rtype = 'wallpost' AND rid IN ($list))";
    }

    if (!empty($commentConditions)) {
        $archive_conditions['comments'] = implode(' OR ', $commentConditions);
    }

    foreach ($archive_conditions as $table => $condition) {
        backup_table($archivedir, $table, $condition);
    }

    file_put_contents(
        "$archivedir/config_vars",
        serialize([
            'urlServer' => $GLOBALS['urlServer'],
            'urlAppend' => $GLOBALS['urlAppend'],
            'siteName' => $GLOBALS['siteName'],
            'version' => get_config('version'),
        ])
    );
}

/**
 * Add files associated with the selected extraction items to the ZipArchive.
 *
 * @param ZipArchive $zip
 * @param int $course_id
 * @param string $course_code
 * @param string $backup_date
 * @param array<string, int[]> $idsByType
 * @return bool
 */
function addSelectedExtractionFiles(ZipArchive $zip, int $course_id, string $course_code, string $backup_date, array $idsByType): bool
{
    global $webDir;

    $result = true;
    $htmlBase = "$course_code/$backup_date/html";
    $videoBase = "$course_code/$backup_date/video_files";
    $toList = static function (array $ids): string {
        return implode(',', array_map('intval', $ids));
    };

    if (!empty($idsByType['document'])) {
        $list = $toList($idsByType['document']);
        $docs = Database::get()->queryArray(
            "SELECT path, format, extra_path FROM document WHERE course_id = ?d AND subsystem = 0 AND id IN ($list)",
            $course_id
        );
        foreach ($docs as $doc) {
            if ($doc->format === '.dir' || !empty($doc->extra_path) || empty($doc->path)) {
                continue;
            }
            $src = "$webDir/courses/$course_code/document" . $doc->path;
            if (is_file($src)) {
                $result = $result && $zip->addFile($src, $htmlBase . '/document' . $doc->path);
            }
        }
    }

    if (!empty($idsByType['learnPath'])) {
        foreach ($idsByType['learnPath'] as $lpId) {
            $srcDir = "$webDir/courses/$course_code/scormPackages/path_" . (int) $lpId;
            if (is_dir($srcDir)) {
                $result = $result && addDir($zip, $srcDir, "$htmlBase/scormPackages/path_" . (int) $lpId);
            }
        }
    }

    if (!empty($idsByType['h5p'])) {
        foreach ($idsByType['h5p'] as $h5pId) {
            $srcDir = "$webDir/courses/$course_code/h5p/content/" . (int) $h5pId;
            if (is_dir($srcDir)) {
                $result = $result && addDir($zip, $srcDir, "$htmlBase/h5p/content/" . (int) $h5pId);
            }
        }
    }

    if (!empty($idsByType['work'])) {
        $list = $toList($idsByType['work']);
        $works = Database::get()->queryArray(
            "SELECT secret_directory FROM assignment WHERE course_id = ?d AND id IN ($list)",
            $course_id
        );
        foreach ($works as $work) {
            if (!empty($work->secret_directory)) {
                $srcDir = "$webDir/courses/$course_code/work/" . $work->secret_directory;
                if (is_dir($srcDir)) {
                    $result = $result && addDir($zip, $srcDir, "$htmlBase/work/" . $work->secret_directory);
                }
            }
        }
    }

    if (!empty($idsByType['ebook'])) {
        foreach ($idsByType['ebook'] as $ebookId) {
            $srcDir = "$webDir/courses/$course_code/ebook/" . (int) $ebookId;
            if (is_dir($srcDir)) {
                $result = $result && addDir($zip, $srcDir, "$htmlBase/ebook/" . (int) $ebookId);
            }
        }
    }

    if (!empty($idsByType['video'])) {
        $list = $toList($idsByType['video']);
        $videos = Database::get()->queryArray(
            "SELECT path FROM video WHERE course_id = ?d AND id IN ($list)",
            $course_id
        );
        foreach ($videos as $vid) {
            if (!empty($vid->path)) {
                $src = "$webDir/video/$course_code/" . ltrim($vid->path, '/');
                if (is_file($src)) {
                    $result = $result && $zip->addFile($src, $videoBase . '/' . ltrim($vid->path, '/'));
                }
            }
        }
    }

    return $result;
}

/**
 * Create a selective course extraction zip in archive_course format.
 *
 * @param int $course_id
 * @param string $course_code
 * @param array<string, int[]> $idsByType
 * @return string Path to the generated zip file
 */
function doExtractionArchive(int $course_id, string $course_code, array $idsByType, bool $includeDescription = false, bool $includeUnits = false, bool $includeAgenda = false): string
{
    global $webDir, $langGeneralError;

    $archiveRoot = "$webDir/courses/chatbot_context";
    file_exists($archiveRoot) or make_dir($archiveRoot);
    touch("$archiveRoot/index.html");

    $tempRoot = "$archiveRoot/.tmp_$_SESSION[csrf_token]";
    $basedir = "$tempRoot/$course_code";
    file_exists($basedir) or make_dir($basedir);

    $backup_date = date('Ymd-His');
    $backup_date_short = date('Ymd');

    $archivedir = $basedir . '/' . $backup_date;
    file_exists($archivedir) or make_dir($archivedir);

    extractTables($course_id, $archivedir, $idsByType, $includeDescription, $includeUnits, $includeAgenda);

    $zipfile = "$archiveRoot/$course_code-extraction-$backup_date_short.zip";
    if (file_exists($zipfile)) {
        unlink($zipfile);
    }

    $zip = new ZipArchive();
    if ($zip->open($zipfile, ZipArchive::CREATE) !== true) {
        Session::flash('message', $langGeneralError);
        Session::flash('alert-class', 'alert-danger');
        redirect_to_home_page('modules/course_extraction/index.php?course=' . $course_code);
    }

    $result = $zip->addGlob($archivedir . '/*', GLOB_NOSORT, [
            'remove_path' => $tempRoot
        ]) &&
        addSelectedExtractionFiles($zip, $course_id, $course_code, $backup_date, $idsByType);
    $zip->close();
    removeDir($tempRoot);

    if (!$result) {
        Session::flash('message', $langGeneralError);
        Session::flash('alert-class', 'alert-danger');
        redirect_to_home_page('modules/course_extraction/index.php?course=' . $course_code);
    }

    return $zipfile;
}
