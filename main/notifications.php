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

$require_login = true;

require_once '../include/baseTheme.php';
require_once 'portfolio_functions.php';
require_once 'main/notifications/notifications.inc.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$json_obj = array(
    'messages' => getSidebarMessages(),
    'notifications_courses' => getCoursesNotifications(),
    'header_notifications' => getHeaderNotifications(),
    'langNotificationsExist' => $langNotificationsExist,
);

echo json_encode($json_obj, JSON_UNESCAPED_UNICODE);

function getCoursesNotifications(): array
{
    global $modules, $icons_map, $urlAppend, $langCourseUnits;

    $notifications_arr = array();
    $notification_content = array();

    if (isset($_GET['courseIDs']) and count($_GET['courseIDs']) > 0) {
        foreach ($_GET['courseIDs'] as $id) {
            if (isset($_SESSION['notifications'][$id]) and time() - $_SESSION['notifications'][$id]['ts'] < 300) {
                $notifications_arr[$id] = $_SESSION['notifications'][$id]['content'];
            } else {
                $existNotification = 0;
                $notifications = get_course_notifications($id);
                $course_code = course_id_to_code($id);

                $notification_content['notification_content'] = "
                    <div class='panel panelCard card-default border-0 mt-2'>
                        <div class='card-body p-lg-2 p-3'>
                            <div class='d-flex justify-content-start align-items-center gap-4 flex-wrap'>";
                foreach ($notifications as $n) {
                    if (isset($n->unit_id)) {
                        $notification_content['notification_content'] .= "
                                <a type='button' class='btn btn-sm btn-portfolio-notifications text-decoration-none position-relative link-color' 
                                    href='" . $urlAppend . "modules/units/index.php?course=" . $course_code . "&id=" . $n->unit_id . "'
                                    data-bs-toggle='tooltip' data-bs-placement='bottom' data-bs-original-title='$langCourseUnits' aria-label='$langCourseUnits'>
                                    <i class='fa-regular fa-file fa-md'></i>
                                    <span class='position-absolute top-0 start-100 translate-middle badge rounded-pill Accent-200-bg vsmall-text'>
                                        $n->notcount
                                        <span class='visually-hidden'></span>
                                    </span>
                                </a>";
                        $existNotification++;
                    }  else {
                        $modules_array = (isset($modules[$n->module_id])) ? $modules : '';
                        if (isset($modules_array[$n->module_id]['image']) && isset($icons_map['icon_map'][$n->module_id])) {
                            $sideBarCourseNotifyIcon = $icons_map['icon_map'][$n->module_id];
                            $sideBarCourseNotifyCount = $n->notcount;
                            $sideBarCourseNotifyTitle = q($modules_array[$n->module_id]['title']);
                            $sideBarCourseNotifyURL = $urlAppend . 'modules/' . $modules_array[$n->module_id]['link'] . '/index.php?course=' . $course_code;
                            $notification_content['notification_content'] .= "
                                <a type='button' class='btn btn-sm btn-portfolio-notifications text-decoration-none position-relative link-color' href='$sideBarCourseNotifyURL'
                                    data-bs-toggle='tooltip' data-bs-placement='bottom' data-bs-original-title='$sideBarCourseNotifyTitle' aria-label='$sideBarCourseNotifyTitle'>
                                    <i class='$sideBarCourseNotifyIcon fa-md'></i>
                                    <span class='position-absolute top-0 start-100 translate-middle badge rounded-pill Accent-200-bg vsmall-text'>
                                        $sideBarCourseNotifyCount
                                        <span class='visually-hidden'></span>
                                    </span>
                                </a>";
                            $existNotification++;
                        }
                    }
                }
                if ($existNotification == 0) {
                    $notification_content['notification_content'] .= '';
                    $notification_content['notifications_exist'] = false;
                } else {
                    $notification_content['notifications_exist'] = true;
                }
                $notification_content['notification_content'] .= "
                            </div>
                        </div>
                    </div>";
                $_SESSION['notifications'][$id]['content'] = $notifications_arr[$id] = $notification_content;
                $_SESSION['notifications'][$id]['ts'] = time();
            }
        }
    }

    return $notifications_arr;
}

/**
 * @brief Header bell: the user's notifications per course with a breakdown per kind, built from
 *        get_course_notifications() (course tools and unread course messages) and get_user_notifications()
 *        (unread personal messages, course_id = 0). The course part is cached in the session for 5 minutes;
 *        action::record() and reading a course message drop that cache.
 * @return array ['total' => int, 'courses' => [['id', 'title', 'url', 'count',
 *               'items' => [['label', 'count', 'url', 'icon', 'module_id'], ...]], ...]]
 */
function getHeaderNotifications(): array
{
    global $uid, $urlAppend, $modules, $langCourseUnits, $langDropBox, $langNotificationsPersonalMessages;

    if (empty($uid) or !get_config('user_notifications') or !get_config('enable_header_notifications')) {
        return ['total' => 0, 'courses' => []];
    }

    if (isset($_SESSION['header_notifications']) and time() - $_SESSION['header_notifications']['ts'] < 300) {
        $courses = $_SESSION['header_notifications']['content']['courses'];
    } else {
        $courses = [];
        foreach (array_merge(getUserCourses($uid), getUserCourses($uid, 1)) as $course) {
            $count = 0;
            $items = [];
            $unitsCount = 0;
            foreach (get_course_notifications($course->course_id) ?? [] as $n) {
                $notcount = (int) $n->notcount;
                if ($notcount <= 0) {
                    continue;
                }
                $count += $notcount;
                if (isset($n->unit_id)) {
                    // new resources in course units: one entry for all units of the course
                    $unitsCount += $notcount;
                } elseif (isset($modules[$n->module_id])) {
                    $items[] = [
                        'label' => $modules[$n->module_id]['title'],
                        'count' => $notcount,
                        'url' => $urlAppend . 'modules/' . $modules[$n->module_id]['link'] . '/index.php?course=' . urlencode($course->code),
                        'icon' => $modules[$n->module_id]['image'] ?? 'fa-regular fa-bell',
                        'module_id' => (int) $n->module_id,
                    ];
                }
            }
            if ($unitsCount > 0) {
                $items[] = [
                    'label' => $langCourseUnits,
                    'count' => $unitsCount,
                    'url' => $urlAppend . 'courses/' . $course->code . '/',
                    'icon' => 'fa-regular fa-file',
                    'module_id' => MODULE_ID_UNITS,
                ];
            }
            if ($count > 0) {
                $courses[] = [
                    'id' => (int) $course->course_id,
                    'title' => $course->title,
                    'url' => $urlAppend . 'courses/' . $course->code . '/',
                    'count' => $count,
                    'items' => $items,
                ];
            }
        }
        $_SESSION['header_notifications'] = ['ts' => time(), 'content' => ['courses' => $courses]];
    }

    // unread personal messages (not cached, so they disappear as soon as they are read), first in the list
    foreach (get_user_notifications() ?? [] as $n) {
        if ($n->course_id != 0 or $n->module_id != MODULE_ID_MESSAGE) {
            continue;
        }
        $url = $urlAppend . 'modules/message/index.php';
        array_unshift($courses, [
            'id' => 0,
            'title' => $langNotificationsPersonalMessages,
            'url' => $url,
            'count' => (int) $n->notcount,
            'items' => [[
                'label' => $modules[MODULE_ID_MESSAGE]['title'] ?? $langDropBox,
                'count' => (int) $n->notcount,
                'url' => $url,
                'icon' => $modules[MODULE_ID_MESSAGE]['image'] ?? 'fa-regular fa-envelope',
                'module_id' => MODULE_ID_MESSAGE,
            ]],
        ]);
    }

    $total = 0;
    foreach ($courses as $course) {
        $total += $course['count'];
    }

    return ['total' => $total, 'courses' => $courses];
}

function getSidebarMessages() {
    global $uid, $urlServer, $langFrom, $langDropboxNoMessage, $langMailSubject, $langCourse;

    $message_content = '';

    $mbox = new Mailbox($uid, 0);
    $msgs = $mbox->getInboxMsgs('');

    $msgs = array_filter($msgs, function ($msg) { return !$msg->is_read; });
    if (!count($msgs)) {
        $message_content .= "<li class='list-item no-messages'>" .
                            "<span class='item-wholeline'>" .
                                $langDropboxNoMessage .
                            "</span>" .
                         "</li>";
    } else {
        foreach ($msgs as $message) {
            if ($message->course_id > 0) {
                $course_title = q(ellipsize(course_id_to_title($message->course_id), 30));
            } else {
                $course_title = '';
            }

            $message_date = format_locale_date($message->timestamp);
            $message_content .= "<li class='list-item'>
                            <span class='item-wholeline'>
                                <div class='text-title'>$langFrom: " .
                                    display_user($message->author_id, false, false) . "<br>
                                    $langMailSubject: <a href='{$urlServer}modules/message/index.php?mid=$message->id'>" .
                                        q($message->subject) . "</a>
                                </div>";
                                    if ($course_title) {
                                       $message_content .= "<div class='text-grey'>$langCourse: $course_title</div>";
                                    }
                                $message_content .= "<div>$message_date</div>
                                </span>
                            </li>";
        }
    }
    return $message_content;
}
