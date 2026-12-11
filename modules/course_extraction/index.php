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

$require_current_course = true;
$require_course_admin = true;
$require_login = true;

require_once '../../include/baseTheme.php';

$up = new Permissions();
if (!$up->has_course_backup_permission()) {
    Session::Messages($langCheckCourseAdmin, 'alert-danger');
    redirect_to_home_page('courses/' . $course_code);
}

$toolName = $langCourseInfo;
$pageName = $langCourseExtraction;
$navigation[] = array('url' => "../course_info/index.php?course=$course_code", 'name' => $langCourseInfo);

$allowedModuleTypes = [
    'document' => 'document',
    'announcements' => 'announcement',
    'glossary' => 'glossary',
    'exercise' => 'exercise',
    'learnPath' => 'learnPath',
    'h5p' => 'h5p',
    'video' => 'video',
    'request' => 'request',
    'gradebook' => 'gradebook',
    'work' => 'work',
    'questionnaire' => 'questionnaire',
    'ebook' => 'ebook',
    'blog' => 'blog',
    'groups' => 'groups',
    'attendance' => 'attendance',
    'progress' => 'progress',
    'sticky_notes' => 'sticky_notes',
    'forum' => 'forum',
    'chat' => 'chat',
    'link' => 'link',
    'wiki' => 'wiki',
    'wall' => 'wall',
];

$compositeModuleTypes = [
    'video' => ['video', 'videolink'],
    'progress' => ['certificate', 'badge'],
];

function getExtractionResourceCreatedAt($db, string $moduleType, int $itemId, int $courseId): ?string
{
    if ($moduleType === 'wall') {
        $row = $db->querySingle(
            "SELECT `timestamp` AS ts FROM `wall_post` WHERE id = ?d AND course_id = ?d",
            $itemId,
            $courseId
        );
        return ($row && !empty($row->ts)) ? date('Y-m-d H:i:s', (int) $row->ts) : null;
    }

    $dateQueries = [
        'document'     => ['table' => 'document',           'pk' => 'id',      'col' => '`date`'],
        'announcement' => ['table' => 'announcement',       'pk' => 'id',      'col' => '`date`'],
        'glossary'     => ['table' => 'glossary',           'pk' => 'id',      'col' => 'datestamp'],
        'exercise'     => ['table' => 'exercise',           'pk' => 'id',      'col' => 'start_date'],
        'video'        => ['table' => 'video',              'pk' => 'id',      'col' => '`date`'],
        'videolink'    => ['table' => 'videolink',          'pk' => 'id',      'col' => '`date`'],
        'request'      => ['table' => 'request',            'pk' => 'id',      'col' => 'open_date'],
        'gradebook'    => ['table' => 'gradebook',          'pk' => 'id',      'col' => 'start_date'],
        'work'         => ['table' => 'assignment',         'pk' => 'id',      'col' => 'submission_date'],
        'questionnaire'=> ['table' => 'poll',               'pk' => 'pid',     'col' => 'creation_date'],
        'blog'         => ['table' => 'blog_post',          'pk' => 'id',      'col' => '`time`'],
        'attendance'   => ['table' => 'attendance',         'pk' => 'id',      'col' => 'start_date'],
        'certificate'  => ['table' => 'certificate',        'pk' => 'id',      'col' => 'created'],
        'badge'        => ['table' => 'badge',              'pk' => 'id',      'col' => 'created'],
        'sticky_notes' => ['table' => 'sticky_notes_topic', 'pk' => 'id',      'col' => 'created_at'],
        'chat'         => ['table' => 'conference',         'pk' => 'conf_id', 'col' => '`start`'],
    ];

    if (!isset($dateQueries[$moduleType])) {
        return null;
    }

    $cfg = $dateQueries[$moduleType];
    $row = $db->querySingle(
        "SELECT {$cfg['col']} AS dt FROM `{$cfg['table']}` WHERE `{$cfg['pk']}` = ?d AND course_id = ?d",
        $itemId,
        $courseId
    );

    return ($row && !empty($row->dt)) ? (string) $row->dt : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');

    if (!isset($_POST['token']) || !validate_csrf_token($_POST['token'])) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Invalid CSRF token']);
        exit;
    }

    $action = $_POST['action'] ?? '';
    $tabKey = $_POST['module'] ?? '';
    $rawItems = $_POST['items'] ?? [];

    if (!in_array($action, ['add', 'remove'], true) || !isset($allowedModuleTypes[$tabKey]) || !is_array($rawItems) || empty($rawItems)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid parameters']);
        exit;
    }

    $parsedItems = [];
    foreach ($rawItems as $raw) {
        $raw = (string) $raw;
        if (isset($compositeModuleTypes[$tabKey]) && strpos($raw, ':') !== false) {
            [$subType, $subId] = explode(':', $raw, 2);
            if (!in_array($subType, $compositeModuleTypes[$tabKey], true) || (int) $subId <= 0) {
                continue;
            }
            $parsedItems[] = [$subType, (int) $subId];
        } elseif ((int) $raw > 0) {
            $parsedItems[] = [$allowedModuleTypes[$tabKey], (int) $raw];
        }
    }

    if (empty($parsedItems)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'No valid items']);
        exit;
    }

    $db = Database::get();
    foreach ($parsedItems as [$moduleType, $itemId]) {
        if ($action === 'add') {
            $createdAt = getExtractionResourceCreatedAt($db, $moduleType, $itemId, $course_id);
            $db->query(
                "INSERT IGNORE INTO course_extraction_items (course_id, module_type, item_id, user_id, created_at, added_at)
                 VALUES (?d, ?s, ?d, ?d, ?t, NOW())",
                $course_id,
                $moduleType,
                $itemId,
                $uid,
                $createdAt
            );
        } else {
            $db->query(
                "DELETE FROM course_extraction_items
                 WHERE course_id = ?d AND module_type = ?s AND item_id = ?d",
                $course_id,
                $moduleType,
                $itemId
            );
        }
    }

    echo json_encode(['status' => 'ok', 'count' => count($parsedItems)]);
    exit;
}

$selectedRows = Database::get()->queryArray(
    "SELECT module_type, item_id FROM course_extraction_items WHERE course_id = ?d",
    $course_id
);
$selectedMap = [];
foreach ($selectedRows as $sr) {
    $selectedMap[$sr->module_type . ':' . (int) $sr->item_id] = true;
}

$data['action_bar'] = action_bar([
    [
        'title' => $langCourseExtractionCreateZip,
        'url' => "extract_course.php?course=$course_code&" . generate_csrf_token_link_parameter(),
        'icon' => 'fa-file-zipper',
        'button-class' => 'btn-success',
        'level' => 'primary-label'
    ],
    [
        'title' => $langBack,
        'url' => "../course_info/index.php?course=$course_code",
        'icon' => 'fa-reply',
        'level' => 'primary'
    ]
], false);

$data['form_url'] = $_SERVER['SCRIPT_NAME'] . "?course=" . $course_code;

// Documents (main course documents: subsystem = 0)
$documents = Database::get()->queryArray(
    "SELECT id, path, filename, title, format, date_modified, visible
     FROM document
     WHERE course_id = ?d AND subsystem = 0
     ORDER BY path ASC",
    $course_id
);

// Announcements
$announcements = Database::get()->queryArray(
    "SELECT id, title, content, `date`, visible
     FROM announcement
     WHERE course_id = ?d
     ORDER BY `order` DESC, `date` DESC",
    $course_id
);

// Glossary
$glossary = Database::get()->queryArray(
    "SELECT g.id, g.term, g.definition, g.datestamp, gc.name AS category_name
     FROM glossary g
     LEFT JOIN glossary_category gc ON g.category_id = gc.id
     WHERE g.course_id = ?d
     ORDER BY g.`order` ASC, g.term ASC",
    $course_id
);

// Exercises
$exercises = Database::get()->queryArray(
    "SELECT id, title, description, type, active, start_date, end_date
     FROM exercise
     WHERE course_id = ?d
     ORDER BY id DESC",
    $course_id
);

// Learning Paths
$learnPaths = Database::get()->queryArray(
    "SELECT learnPath_id, name, comment, visible, `rank`
     FROM lp_learnPath
     WHERE course_id = ?d
     ORDER BY `rank` ASC",
    $course_id
);

// H5P Content
$h5p = Database::get()->queryArray(
    "SELECT id, title, enabled
     FROM h5p_content
     WHERE course_id = ?d
     ORDER BY id DESC",
    $course_id
);

// Videos & Video Links
$videoFiles = Database::get()->queryArray(
    "SELECT v.id, v.title, v.description, v.date, v.visible, vc.name AS category_name, 'video' AS source_type
     FROM video v
     LEFT JOIN video_category vc ON v.category = vc.id
     WHERE v.course_id = ?d
     ORDER BY v.date DESC",
    $course_id
);
$videoLinks = Database::get()->queryArray(
    "SELECT vl.id, vl.title, vl.url, vl.description, vl.date, vl.visible, vc.name AS category_name, 'videolink' AS source_type
     FROM videolink vl
     LEFT JOIN video_category vc ON vl.category = vc.id
     WHERE vl.course_id = ?d
     ORDER BY vl.date DESC",
    $course_id
);
$videos = array_merge($videoFiles, $videoLinks);
usort($videos, function ($a, $b) {
    return strcmp($b->date ?? '', $a->date ?? '');
});

// Requests
$requests = Database::get()->queryArray(
    "SELECT id, title, description, open_date, state
     FROM request
     WHERE course_id = ?d
     ORDER BY open_date DESC",
    $course_id
);

// Gradebook
$gradebooks = Database::get()->queryArray(
    "SELECT id, title, start_date, end_date, active
     FROM gradebook
     WHERE course_id = ?d
     ORDER BY id DESC",
    $course_id
);

// Assignments (Works)
$works = Database::get()->queryArray(
    "SELECT id, title, description, deadline, submission_date, active
     FROM assignment
     WHERE course_id = ?d
     ORDER BY id DESC",
    $course_id
);

// Questionnaires (Polls)
$questionnaires = Database::get()->queryArray(
    "SELECT pid, name, description, creation_date, active
     FROM poll
     WHERE course_id = ?d
     ORDER BY pid DESC",
    $course_id
);

// E-Books
$ebooks = Database::get()->queryArray(
    "SELECT id, title, visible
     FROM ebook
     WHERE course_id = ?d
     ORDER BY `order` ASC, id ASC",
    $course_id
);

// Blog Posts
$blogs = Database::get()->queryArray(
    "SELECT id, title, content, `time`, visible
     FROM blog_post
     WHERE course_id = ?d
     ORDER BY `time` DESC",
    $course_id
);

// Groups
$groups = Database::get()->queryArray(
    "SELECT id, name, description, visible
     FROM `group`
     WHERE course_id = ?d
     ORDER BY name ASC",
    $course_id
);

// Attendance
$attendances = Database::get()->queryArray(
    "SELECT id, title, start_date, end_date, active
     FROM attendance
     WHERE course_id = ?d
     ORDER BY id DESC",
    $course_id
);

// Progress (Certificates & Badges)
$certificates = Database::get()->queryArray(
    "SELECT id, title, description, active, created, 'certificate' AS source_type
     FROM certificate
     WHERE course_id = ?d
     ORDER BY id DESC",
    $course_id
);
$badges = Database::get()->queryArray(
    "SELECT id, title, description, active, created, 'badge' AS source_type
     FROM badge
     WHERE course_id = ?d
     ORDER BY id DESC",
    $course_id
);
$progress = array_merge($certificates, $badges);

// Sticky Notes (Topics)
$stickyNotes = Database::get()->queryArray(
    "SELECT id, title, description, created_at, is_active
     FROM sticky_notes_topic
     WHERE course_id = ?d
     ORDER BY created_at DESC",
    $course_id
);

// Forums
$forums = Database::get()->queryArray(
    "SELECT f.id, f.name, f.`desc`, f.visible, fc.cat_title AS category_name
     FROM forum f
     LEFT JOIN forum_category fc ON f.cat_id = fc.id
     WHERE f.course_id = ?d
     ORDER BY f.id ASC",
    $course_id
);

// Chat (Conferences)
$chats = Database::get()->queryArray(
    "SELECT conf_id, conf_title, conf_description, `start`, `status`
     FROM conference
     WHERE course_id = ?d
     ORDER BY `start` DESC",
    $course_id
);

// Links
$links = Database::get()->queryArray(
    "SELECT l.id, l.title, l.url, l.description, lc.name AS category_name
     FROM link l
     LEFT JOIN link_category lc ON l.category = lc.id
     WHERE l.course_id = ?d
     ORDER BY l.`order` ASC, l.id DESC",
    $course_id
);

// Wiki
$wikis = Database::get()->queryArray(
    "SELECT id, title, description, visible
     FROM wiki_properties
     WHERE course_id = ?d
     ORDER BY id ASC",
    $course_id
);

// Wall
$wallPosts = Database::get()->queryArray(
    "SELECT id, content, `timestamp`, pinned
     FROM wall_post
     WHERE course_id = ?d
     ORDER BY `timestamp` DESC",
    $course_id
);

// Build normalized tab definitions for the view
$buildSimpleRows = function (array $rows, callable $mapper): array {
    return array_map($mapper, $rows);
};

$data['tabs'] = [
    [
        'key' => 'document',
        'input_name' => 'documents[]',
        'label' => $langDoc,
        'icon' => 'fa-regular fa-folder-open',
        'empty_msg' => $langNoDocuments,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($documents, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->visible,
            'icon' => $r->format === '.dir' ? 'fa-regular fa-folder' : 'fa-regular fa-file',
            'title' => $r->title ?: $r->filename,
            'subtitle' => $r->path ?? '',
            'meta' => !empty($r->date_modified) ? format_locale_date(strtotime($r->date_modified), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'announcements',
        'input_name' => 'announcements[]',
        'label' => $langAnnouncements,
        'icon' => 'fa-solid fa-bullhorn',
        'empty_msg' => $langNoAnnounce,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($announcements, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->visible,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => !empty($r->content) ? ellipsize(strip_tags($r->content), 120) : '',
            'meta' => !empty($r->date) ? format_locale_date(strtotime($r->date), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'glossary',
        'input_name' => 'glossary[]',
        'label' => $langGlossary,
        'icon' => 'fa-solid fa-book',
        'empty_msg' => $langNoGlossary,
        'col2_label' => $langGlossaryTerm,
        'col3_label' => $langCategory,
        'items' => $buildSimpleRows($glossary, fn($r) => (object) [
            'value' => $r->id,
            'visible' => true,
            'icon' => '',
            'title' => $r->term,
            'subtitle' => !empty($r->definition) ? ellipsize(strip_tags($r->definition), 120) : '',
            'meta' => $r->category_name ?? '-',
        ]),
    ],
    [
        'key' => 'exercise',
        'input_name' => 'exercises[]',
        'label' => $langExercises,
        'icon' => 'fa-solid fa-pen-to-square',
        'empty_msg' => $langNoExercises,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($exercises, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->active,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => !empty($r->start_date) ? format_locale_date(strtotime($r->start_date), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'learnPath',
        'input_name' => 'learnPaths[]',
        'label' => $langLearnPath,
        'icon' => 'fa-solid fa-diagram-project',
        'empty_msg' => $langNoLearningPath,
        'col2_label' => $langTitle,
        'col3_label' => null,
        'items' => $buildSimpleRows($learnPaths, fn($r) => (object) [
            'value' => $r->learnPath_id,
            'visible' => (bool) $r->visible,
            'icon' => '',
            'title' => $r->name,
            'subtitle' => !empty($r->comment) ? ellipsize(strip_tags($r->comment), 120) : '',
            'meta' => null,
        ]),
    ],
    [
        'key' => 'h5p',
        'input_name' => 'h5p[]',
        'label' => $langH5p,
        'icon' => 'fa-solid fa-cubes',
        'empty_msg' => $langH5pNoContent,
        'col2_label' => $langTitle,
        'col3_label' => null,
        'items' => $buildSimpleRows($h5p, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->enabled,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => '',
            'meta' => null,
        ]),
    ],
    [
        'key' => 'video',
        'input_name' => 'videos[]',
        'label' => $langVideo,
        'icon' => 'fa-solid fa-film',
        'empty_msg' => $langNoVideo,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($videos, fn($r) => (object) [
            'value' => $r->source_type . ':' . $r->id,
            'visible' => (bool) $r->visible,
            'icon' => $r->source_type === 'videolink' ? 'fa-solid fa-link' : 'fa-solid fa-film',
            'title' => $r->title,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : ($r->category_name ?? ''),
            'meta' => !empty($r->date) ? format_locale_date(strtotime($r->date), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'request',
        'input_name' => 'requests[]',
        'label' => $langRequests,
        'icon' => 'fa-regular fa-comment-dots',
        'empty_msg' => $langNoResults,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($requests, fn($r) => (object) [
            'value' => $r->id,
            'visible' => true,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => !empty($r->open_date) ? format_locale_date(strtotime($r->open_date), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'gradebook',
        'input_name' => 'gradebooks[]',
        'label' => $langGradebook,
        'icon' => 'fa-solid fa-award',
        'empty_msg' => $langNoGradebook,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($gradebooks, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->active,
            'icon' => '',
            'title' => $r->title ?: $langGradebook,
            'subtitle' => '',
            'meta' => !empty($r->start_date) ? format_locale_date(strtotime($r->start_date), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'work',
        'input_name' => 'works[]',
        'label' => $langWorks,
        'icon' => 'fa-solid fa-file-signature',
        'empty_msg' => $langNoResults,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($works, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->active,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => !empty($r->deadline) ? format_locale_date(strtotime($r->deadline), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'questionnaire',
        'input_name' => 'questionnaires[]',
        'label' => $langQuestionnaire,
        'icon' => 'fa-solid fa-square-poll-vertical',
        'empty_msg' => $langNoResults,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($questionnaires, fn($r) => (object) [
            'value' => $r->pid,
            'visible' => (bool) $r->active,
            'icon' => '',
            'title' => $r->name,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => !empty($r->creation_date) ? format_locale_date(strtotime($r->creation_date), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'ebook',
        'input_name' => 'ebooks[]',
        'label' => $langEBook,
        'icon' => 'fa-solid fa-book-open',
        'empty_msg' => $langNoEBook,
        'col2_label' => $langTitle,
        'col3_label' => null,
        'items' => $buildSimpleRows($ebooks, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->visible,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => '',
            'meta' => null,
        ]),
    ],
    [
        'key' => 'blog',
        'input_name' => 'blogs[]',
        'label' => $langBlog,
        'icon' => 'fa-solid fa-globe',
        'empty_msg' => $langNoResults,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($blogs, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->visible,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => !empty($r->content) ? ellipsize(strip_tags($r->content), 120) : '',
            'meta' => !empty($r->time) ? format_locale_date(strtotime($r->time), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'groups',
        'input_name' => 'groups[]',
        'label' => $langGroups,
        'icon' => 'fa-solid fa-users',
        'empty_msg' => $langNoResults,
        'col2_label' => $langTitle,
        'col3_label' => null,
        'items' => $buildSimpleRows($groups, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->visible,
            'icon' => '',
            'title' => $r->name,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => null,
        ]),
    ],
    [
        'key' => 'attendance',
        'input_name' => 'attendances[]',
        'label' => $langAttendance,
        'icon' => 'fa-solid fa-clipboard-user',
        'empty_msg' => $langNoAttendances,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($attendances, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->active,
            'icon' => '',
            'title' => $r->title ?: $langAttendance,
            'subtitle' => '',
            'meta' => !empty($r->start_date) ? format_locale_date(strtotime($r->start_date), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'progress',
        'input_name' => 'progress[]',
        'label' => $langProgress,
        'icon' => 'fa-solid fa-trophy',
        'empty_msg' => $langNoResults,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($progress, fn($r) => (object) [
            'value' => $r->source_type . ':' . $r->id,
            'visible' => (bool) $r->active,
            'icon' => $r->source_type === 'certificate' ? 'fa-solid fa-certificate' : 'fa-solid fa-medal',
            'title' => $r->title,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => !empty($r->created) ? format_locale_date(strtotime($r->created), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'sticky_notes',
        'input_name' => 'sticky_notes[]',
        'label' => $langStickyNotes,
        'icon' => 'fa-regular fa-note-sticky',
        'empty_msg' => $langNoStickyNotes,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($stickyNotes, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->is_active,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => !empty($r->created_at) ? format_locale_date(strtotime($r->created_at), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'forum',
        'input_name' => 'forums[]',
        'label' => $langForums,
        'icon' => 'fa-regular fa-comments',
        'empty_msg' => $langNoForums,
        'col2_label' => $langTitle,
        'col3_label' => $langCategory,
        'items' => $buildSimpleRows($forums, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->visible,
            'icon' => '',
            'title' => $r->name,
            'subtitle' => !empty($r->desc) ? ellipsize(strip_tags($r->desc), 120) : '',
            'meta' => $r->category_name ?? '-',
        ]),
    ],
    [
        'key' => 'chat',
        'input_name' => 'chats[]',
        'label' => $langChat,
        'icon' => 'fa-solid fa-comment-dots',
        'empty_msg' => $langNoChatAvailable,
        'col2_label' => $langTitle,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($chats, fn($r) => (object) [
            'value' => $r->conf_id,
            'visible' => ($r->status ?? 'active') === 'active',
            'icon' => '',
            'title' => $r->conf_title,
            'subtitle' => !empty($r->conf_description) ? ellipsize(strip_tags($r->conf_description), 120) : '',
            'meta' => !empty($r->start) ? format_locale_date(strtotime($r->start), 'short', false) : '-',
        ]),
    ],
    [
        'key' => 'link',
        'input_name' => 'links[]',
        'label' => $langLinks,
        'icon' => 'fa-solid fa-link',
        'empty_msg' => $langNoLinksExist,
        'col2_label' => $langTitle,
        'col3_label' => $langCategory,
        'items' => $buildSimpleRows($links, fn($r) => (object) [
            'value' => $r->id,
            'visible' => true,
            'icon' => 'fa-solid fa-link',
            'title' => $r->title ?: $r->url,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : $r->url,
            'meta' => $r->category_name ?? '-',
        ]),
    ],
    [
        'key' => 'wiki',
        'input_name' => 'wikis[]',
        'label' => $langWiki,
        'icon' => 'fa-brands fa-wikipedia-w',
        'empty_msg' => $langNoResults,
        'col2_label' => $langTitle,
        'col3_label' => null,
        'items' => $buildSimpleRows($wikis, fn($r) => (object) [
            'value' => $r->id,
            'visible' => (bool) $r->visible,
            'icon' => '',
            'title' => $r->title,
            'subtitle' => !empty($r->description) ? ellipsize(strip_tags($r->description), 120) : '',
            'meta' => null,
        ]),
    ],
    [
        'key' => 'wall',
        'input_name' => 'wall[]',
        'label' => $langWall,
        'icon' => 'fa-solid fa-chalkboard',
        'empty_msg' => $langNoWallPosts,
        'col2_label' => $langDescription,
        'col3_label' => $langDate,
        'items' => $buildSimpleRows($wallPosts, fn($r) => (object) [
            'value' => $r->id,
            'visible' => true,
            'icon' => $r->pinned ? 'fa-solid fa-thumbtack' : '',
            'title' => !empty($r->content) ? ellipsize(strip_tags($r->content), 120) : ('#' . $r->id),
            'subtitle' => '',
            'meta' => !empty($r->timestamp) ? format_locale_date((int) $r->timestamp, 'short', false) : '-',
        ]),
    ],
];

$data['tabs'] = array_values(array_filter($data['tabs'], fn($tab) => count($tab['items']) > 0));

foreach ($data['tabs'] as &$tab) {
    $checkedCount = 0;
    $isComposite = isset($compositeModuleTypes[$tab['key']]);
    $baseType = $allowedModuleTypes[$tab['key']];
    foreach ($tab['items'] as $item) {
        $lookupKey = $isComposite ? (string) $item->value : ($baseType . ':' . (int) $item->value);
        $item->checked = isset($selectedMap[$lookupKey]);
        if ($item->checked) {
            $checkedCount++;
        }
    }
    $tab['checked_count'] = $checkedCount;
    $tab['all_checked'] = $checkedCount > 0 && $checkedCount === count($tab['items']);
}
unset($tab);

view('modules.course_extraction.index', $data);
