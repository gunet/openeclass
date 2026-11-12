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

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once 'PeriodType.php';
require_once 'ElementTypes.php';

/**
 * @brief learning analytics home page
 */
function display_learning_analytics() {
    global $course_id, $course_code, $tool_content, $langAnalyticsNoAnalytics, $langActive, $langInactive,
    $langAnalyticsTotalAnalytics, $langAnalyticsViewPerUserGeneral, $langModify, $langEditItems, $langDeactivate,
    $langActivate, $langDelete, $langAnalyticsConfirm, $langMonitoringScenarios, $langAdd, $langDetail;

    $sql_data = Database::get()->queryArray("SELECT id, title, description, active, start_date, end_date, created, periodType FROM analytics WHERE courseID= ?d", $course_id);
    if (count($sql_data) == 0) {
        $results = "<div class='text-center text-muted'>$langAnalyticsNoAnalytics</div>";
    } else {
        $results = "";
        $results .= "<div class='table-responsive'>";
        $results .= "<table class='table-default'><tbody>";
        foreach ($sql_data as $data) {
            $id = $data->id;
            $active = $data->active;
            $active_vis = $data->active ? "text-success" : "text-danger";
            $active_msg = $data->active ? $langActive : $langInactive;
            $title = $data->title;
            $description = $data->description;

            $results .= "
            <tr>
                <td>
                    <p class='TextBold'><a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;mode=showDetails'>$title</a>&nbsp;<span class='$active_vis text-nowrap'>($active_msg)</span></p>
                    <p>$description</p>
                </td>
                <td class='text-end'>".
                    action_button(array(
                        array('title' => $langDetail,
                                'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;mode=showDetails",
                                'icon' => 'fa-info-circle'),
                        array('title' => $langModify,
                                'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;edit_analytics=1",
                                'icon' => 'fa-edit'),
                        array('title' => $langEditItems,
                                'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;mode=showDetails",
                                'icon' => 'fa-add'),
                        array('title' => $langAnalyticsTotalAnalytics,
                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;mode=courseStatistics",
                            'icon' => 'fa-bar-chart'),
                        array('title' => $langAnalyticsViewPerUserGeneral,
                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;mode=perUser",
                            'icon' => 'fa-users'),
                        array('title' => $active ? $langDeactivate : $langActivate,
                                'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;activate=" .
                                    ($active ? '0' : '1'),
                                'icon' => $active ? 'fa-eye-slash' : 'fa-eye'),
                        array('title' => $langDelete,
                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$id&amp;delete_analytics=1",
                            'icon' => 'fa-xmark',
                            'class' => 'delete',
                            'confirm' => $langAnalyticsConfirm)
                    ))
                ."</td>
            </tr>";
        }

        $results .= "</tbody></table></div>";
    }

    $tool_content .= "

            <div class='col-12'>
                <div class='card panelCard border-0 bg-transparent shadow-none p-0 mt-3'>
                    <div class='card-header border-0 bg-transparent p-0 d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3'>
                        <h2 class='text-heading-h3 mb-0'>$langMonitoringScenarios</h2>
                        <div>
                            <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;edit_analytics=1' class='btn submitAdminBtn'>
                                <i class='fa-solid fa-plus settings-icons'></i>
                                <span class='hidden-xs TextBold ps-2'>$langAdd</span>
                            </a>
                        </div>
                    </div>
                    <div class='card-body p-0'>
                        <div class='res-table-wrapper'>
                            $results
                        </div>  
                    </div>
                </div>
            </div>";
}


/**
 * @brief display analytics result per module
 * @param $analytics_id
 */
function display_general_lists($analytics_id) {
    global $course_id, $course_code, $tool_content, $head_content, $langDetail,
           $langMessage, $langAnalyticsAdvancedLevel, $langAnalyticsMiddleLevel, $langAnalyticsCriticalLevel,
           $langSurnameName, $langActions, $langNoResult,
           $langDisplay, $langResults2, $langDisplayed, $langTill, $langFrom2, $langTotalResults, $langSearchFrom, $langSearch;

    load_js('datatables');

    $head_content .= "
    <script type='text/javascript'>
        $(document).ready(function() {
            $('.analytics-element-table').each(function() {
                if (!$.fn.DataTable.isDataTable(this)) {
                    $(this).DataTable({
                        'sPaginationType': 'full_numbers',
                        'bSort': true,
                        'order': [[0, 'asc']],
                        'columnDefs': [
                            { 'orderable': false, 'targets': -1 }
                        ],
                        'oLanguage': {
                            'sLengthMenu': '$langDisplay _MENU_ $langResults2',
                            'sZeroRecords': '$langNoResult',
                            'sInfo': '$langDisplayed _START_ $langTill _END_ $langFrom2 _TOTAL_ $langTotalResults',
                            'sInfoEmpty': '$langDisplayed 0 $langTill 0 $langFrom2 0 $langTotalResults',
                            'sInfoFiltered': '($langSearchFrom _MAX_ $langTotalResults)',
                            'sSearch': '$langSearch:',
                            'oPaginate': {
                                'sFirst': '&laquo;',
                                'sPrevious': '&lsaquo;',
                                'sNext': '&rsaquo;',
                                'sLast': '&raquo;'
                            }
                        }
                    });
                }
            });

            $(document).on('shown.bs.collapse', '.panel-collapse', function () {
                $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
            });
        });
    </script>";

    $analytics_elements = Database::get()->queryArray("SELECT * FROM analytics_element WHERE analytics_id= ?d", $analytics_id);

    foreach ($analytics_elements as $analytics_element) {
        $message_advanced = $message_middle = $message_critical = '';
        $good_results = $middle_results = $bad_results = '';
        $module_id = $analytics_element->module_id;
        $resource = $analytics_element->resource;
        $analytics_element_id = $analytics_element->id;
        $upper_threshold = $analytics_element->upper_threshold;
        $lower_threshold = $analytics_element->lower_threshold;

        $users = Database::get()->queryArray("SELECT u.id, u.givenname as givenname, u.surname as surname, cu.user_id as userid 
                FROM course_user AS cu INNER JOIN user as u on cu.user_id=u.id 
                WHERE course_id = ?d 
                AND u.status = " . USER_STUDENT ."", $course_id);

        $critical = array();
        $middle = array();
        $advanced = array();
        foreach ($users as $user) {
            $user_result = Database::get()->querySingle("SELECT SUM(value) AS value FROM user_analytics WHERE user_id=?d and analytics_element_id = ?d", $user->id, $analytics_element_id);
            $val = floatval($user_result->value ?? 0);
            if ($val >= $upper_threshold) {
                array_push($advanced, array('id' => $user->id, 'givenname' => $user->givenname, 'surname' => $user->surname));
            } else if ($val <= $lower_threshold) {
                array_push($critical, array('id' => $user->id, 'givenname' => $user->givenname, 'surname' => $user->surname));
            } else {
                array_push($middle, array('id' => $user->id, 'givenname' => $user->givenname, 'surname' => $user->surname));
            }
        }

        if (count($critical) > 0) {
            $message_critical = $langAnalyticsCriticalLevel;
            $bad_results = "<div class='table-responsive mt-2 mb-4'>";
            $bad_results .= "<table class='table-default analytics-element-table' id='table_critical_$analytics_element_id'>";
            $bad_results .= "<thead><tr class='list-header'><th>$langSurnameName</th><th class='text-end'>$langActions</th></tr></thead><tbody>";
            foreach ($critical as $crit) {
                $userid = $crit['id'];
                $bad_results .= "<tr>
                    <td>". display_user($userid) ."</td>
                    <td class='text-end'>
                        " . action_button(
                            array(
                                array('title' => $langDetail,
                                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;user_id=$userid",
                                        'icon' => 'fa-regular fa-user'
                                ),
                                array('title' => $langMessage,
                                    'url' => "../message/index.php?course=$course_code&upload=1&type=cm&user_id=$userid",
                                    'icon' => 'fa-envelope'
                                )
                            )) 
                        . "
                    </td>
                </tr>";
            }
            $bad_results .= "</tbody></table></div>";
        }

        if (count($middle) > 0) {
            $message_middle = $langAnalyticsMiddleLevel;
            $middle_results = "<div class='table-responsive mt-2 mb-4'>";
            $middle_results .= "<table class='table-default analytics-element-table' id='table_middle_$analytics_element_id'>";
            $middle_results .= "<thead><tr class='list-header'><th>$langSurnameName</th><th class='text-end'>$langActions</th></tr></thead><tbody>";
            foreach ($middle as $mid) {
                $userid = $mid['id'];
                $middle_results .= "<tr>
                    <td>". display_user($userid) ."</td>
                    <td class='text-end'>
                        " . action_button(
                            array(
                                array('title' => $langDetail,
                                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;user_id=$userid",
                                        'icon' => 'fa-regular fa-user'
                                ),
                                array('title' => $langMessage,
                                    'url' => "../message/index.php?course=$course_code&upload=1&type=cm&user_id=$userid",
                                    'icon' => 'fa-envelope'
                                )
                            )) 
                        . "
                    </td>
                </tr>";
            }
            $middle_results .= "</tbody></table></div>";
        }

        if (count($advanced) > 0) {
            $message_advanced = $langAnalyticsAdvancedLevel;
            $good_results = "<div class='table-responsive mt-2 mb-4'>";
            $good_results .= "<table class='table-default analytics-element-table' id='table_advanced_$analytics_element_id'>";
            $good_results .= "<thead><tr class='list-header'><th>$langSurnameName</th><th class='text-end'>$langActions</th></tr></thead><tbody>";
            foreach ($advanced as $adv) {
                $userid = $adv['id'];
                $good_results .= "<tr>
                    <td>". display_user($userid) ."</td>
                    <td class='text-end'>
                        " . action_button(
                            array(
                                array('title' => $langDetail,
                                        'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;user_id=$userid",
                                        'icon' => 'fa-regular fa-user'
                                ),
                                array('title' => $langMessage,
                                    'url' => "../message/index.php?course=$course_code&upload=1&type=cm&user_id=$userid",
                                    'icon' => 'fa-envelope'
                                )
                            )) 
                        . "
                    </td>
                </tr>";
            }
            $good_results .= "</tbody></table></div>";
        }

        $advanced_count = count($advanced);
        $middle_count = count($middle);
        $critical_count = count($critical);

        $tool_content .= "
                <div class='col-12 mt-4'>
                    <div class='card panelCard card-default'>      
                        <div class='card-body'>         
                            <div class='panel'>
                                <div class='panel-group group-section px-0' id='accordionDes$module_id'>
                                    <ul class='list-group list-group-flush'>
                                        <li class='list-group-item px-0 bg-transparent'>
                                            <div class='d-flex justify-content-between'>
                                                <a class='accordion-btn d-flex flex-column align-items-start flex-md-row align-items-md-center justify-content-between w-100 py-2 text-decoration-none' role='button' data-bs-toggle='collapse' href='#LearnAnalyticsResource$module_id' aria-expanded='false' aria-controls='LearnAnalyticsResource$module_id'>
                                                    <div class='d-flex align-items-center gap-2'>
                                                        <i class='fa-solid fa-chevron-down settings-icon'></i>
                                                        <span class='fw-bold'>" . get_resource_info($resource, $module_id) . "</span>
                                                    </div>
                                                    <div class='d-flex flex-column align-items-start flex-md-row align-items-md-center gap-2 ms-md-auto me-3 mt-2 mt-md-0'>
                                                        <span class='badge bg-success-subtle text-success border border-success-subtle px-2 py-1 me-1' style='font-size: 0.825rem;'>
                                                            <i class='fa-solid fa-arrow-up me-1'></i>$langAnalyticsAdvancedLevel: $advanced_count
                                                        </span>
                                                        <span class='badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 me-1' style='font-size: 0.825rem;'>
                                                            <i class='fa-solid fa-minus me-1'></i>$langAnalyticsMiddleLevel: $middle_count
                                                        </span>
                                                        <span class='badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1' style='font-size: 0.825rem;'>
                                                            <i class='fa-solid fa-arrow-down me-1'></i>$langAnalyticsCriticalLevel: $critical_count
                                                        </span>
                                                    </div>
                                                </a>
                                            </div>
                                            <div class='panel-collapse accordion-collapse collapse border-0 rounded-0 mt-3' id='LearnAnalyticsResource$module_id' data-bs-parent='#accordionDes$module_id'>
                                                " . ($advanced_count > 0 ? "<div class='text-heading-h6 text-success'>$message_advanced</div><div class='res-table-wrapper'>$good_results</div>" : "") . "
                                                " . ($middle_count > 0 ? "<div class='text-heading-h6 text-warning'>$message_middle</div><div class='res-table-wrapper'>$middle_results</div>" : "") . "
                                                " . ($critical_count > 0 ? "<div class='text-heading-h6 text-danger'>$message_critical</div><div class='res-table-wrapper'>$bad_results</div>" : "") . "
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>";
    }
}


/**
 * @brief display learning analytics elements
 * @param $analytics_id
 */
function display_analytics_elements($analytics_id) {

    global $tool_content, $course_code, $langAdd, $langAnalyticsNoElements,
           $langAnalyticsType, $langAnalyticsGradeLimits, $langAnalyticsThresholds,
           $langAnalyticsWeight, $langAnalyticsCriticalLevel, $langAnalyticsAdvancedLevel,
           $langModify, $langDelete, $langAnalyticsConfirmDeletion,
           $langAnalyticsParameters;

    $buttons = array();
    foreach (ElementTypes::elements() as $elementType) {
        $type = $elementType['link'];
        array_push( $buttons,
                array('title' => $elementType['title'],
                    'url' => "$_SERVER[SCRIPT_NAME]?analytics_id=$analytics_id&amp;edit_analytics_element=true&amp;elementType=$type",
                    'icon' => $elementType['icon'],
                    'class' => ''));
    }

    $addParametersBtn = action_button($buttons,
        array(
            'secondary_title' => $langAdd,
            'secondary_icon' => 'fa-plus',
            'secondary_btn_class' => 'submitAdminBtn'

    ));

    $sql_data = Database::get()->queryArray("SELECT id, upper_threshold, lower_threshold, min_value, max_value, weight, resource, module_id FROM analytics_element WHERE analytics_id=?d", $analytics_id);
    if (count($sql_data) == 0) {
        $results = "<p class='text-center text-muted'>$langAnalyticsNoElements</p>";
    } else {
        $results ="<div class='col-12'><div class='table-responsive'><table class='table-default'>
                    <thead><tr class='list-header'>
                        <th>
                            $langAnalyticsType
                        </th>
                        <th>
                            $langAnalyticsGradeLimits
                        </th>
                        <th>
                            $langAnalyticsThresholds
                        </th>
                        <th>
                            $langAnalyticsWeight
                        </th>
                        <th>
                            <i class='fa fa-cogs'></i>
                        </th>
                    </tr></thead>";
        foreach ($sql_data as $result) {
            $id = $result->id;
            $lower_threshold = $result->lower_threshold;
            $upper_threshold = $result->upper_threshold;
            $min_value = $result->min_value;
            $max_value = $result->max_value;
            $weight = $result->weight;
            $resource = $result->resource;
            $module_id = $result->module_id;
            $results .= "
                <tr>
                    <td>
                       <em>
                            " . get_resource_info($resource, $module_id) .
                        "</em>
                    </td>
                    <td>
                        <span class='text-danger'>$min_value</span> - <span class='text-success'>$max_value</span>
                    </td>
                    <td>
                        <span class='text-danger'>$langAnalyticsCriticalLevel: $min_value - $lower_threshold</span><br/>
                        <span class='text-success'>$langAnalyticsAdvancedLevel: $upper_threshold - $max_value</span>
                    </td>
                    <td>$weight</td>
                    <td class='text-end'>".
                        action_button(array(
                            array('title' => $langModify,
                                'icon' => 'fa-edit',
                                'url' => "$_SERVER[SCRIPT_NAME]?analytics_element_id=$id&amp;edit_analytics_element=true&amp;analytics_id=$analytics_id" ,
                                'class' => ''
                            ),
                            array('title' => $langDelete,
                                'icon' => 'fa-xmark',
                                'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;analytics_element_id=$id&amp;delete_analytics_element=1",
                                'confirm' => $langAnalyticsConfirmDeletion,
                                'class' => 'delete'))).
                    "</td>
                </tr>";
        }

        $results .= "</table></div></div>";
    }

    $tool_content .= "
        <div class='col-12'>
            <div class='card panelCard card-default'>
                <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                    
                       
                        <h2 class='text-heading-h3'>$langAnalyticsParameters</h2>
                        
                        <div>
                            $addParametersBtn
                        </div>
                    
                </div>
                <div class='card-body'>
                    <div class='table-responsive mt-0'>
                        $results
                    </div>  
                </div>
            </div>
        </div>";
}


/**
 * Learning Analytics information
 * @param $analytics_id
 */
function display_analytics_information($analytics_id) {
    global $course_id, $course_code, $tool_content, $langActive, $langInactive, $langModify, $langDescription,
    $langAnalyticsTimeFrame, $langFrom, $langTill, $langAnalyticsCalculation;

    $sql_data = Database::get()->querySingle("SELECT a.id as id, a.title as title, a.description as description, a.active as active, a.start_date as start_date, a.end_date as end_date, a.created as created, a.periodtype as periodType FROM analytics as a WHERE a.courseID= ?d AND a.id = ?d", $course_id, $analytics_id);

    $title = $sql_data->title;
    $description = $sql_data->description;
    $active_vis = $sql_data->active ? "text-success TextExtraBold text-uppercase" : "text-danger TextExtraBold text-uppercase";
    $active_msg = $sql_data->active ? $langActive : $langInactive;
    $start_date = format_locale_date(strtotime($sql_data->start_date), 'short', false);
    $end_date = format_locale_date(strtotime($sql_data->end_date), 'short', false);
    $periodTypes = PeriodType::periodType();
    $periodType = isset($periodTypes[$sql_data->periodType]) ? $periodTypes[$sql_data->periodType]['title'] : '-';

    $tool_content .= "
        <div class='col-12'>
            <div class='card panelCard card-default px-lg-4 py-lg-3'>
                <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                    
                        <h2 class='text-heading-h3'>
                            $title<span class='$active_vis small-text ms-1'>($active_msg)</span>
                        </h2>
                        <div>
                            <a href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;edit_analytics=1' class='btn submitAdminBtn'>"
                                    . "<i class='fa-solid fa-pencil settings-icons'></i><span class='hidden-xs TextBold ps-2'>$langModify</span>
                            </a>
                        </div>
                   
                </div>
                <div class='card-body'>
                    
                        <div class='row row-cols-1 row-cols-md-3 g-md-4 g-3'>
                            <div class='col-12'>
                                <div class='title-default mb-1 pn-info-title-sct'>$langDescription</div>
                                <div class='pn-info-text-sct'>$description</div>
                            </div>
                            <div class='col'>
                                <div class='title-default mb-1 pn-info-title-sct'>$langAnalyticsTimeFrame</div>
                                <div class='pn-info-text-sct'>$langFrom $start_date $langTill $end_date</div>
                            </div>
                            <div class='col'>
                                <div class='title-default mb-1 pn-info-title-sct'>$langAnalyticsCalculation</div>
                                <div class='pn-info-text-sct'>$periodType</div>
                            </div>
                        </div>
                    
                </div>
            </div>
        </div>";
}

/**
 * @brief display learning analytics per user
 * @param $analytics_id
 * @param $startdate
 * @param $enddate
 * @param $previous
 * @param $next
 * @param $orderby
 * @param $reverse
 * @param $period
 * @param $download
 */
function display_analytics_peruser($analytics_id, $startdate, $enddate, $previous, $next, $orderby, $reverse, $period, $download) {

    global $tool_content, $head_content, $course_id, $course_code, $langAnalyticsNoUsersToDisplay, $langSurnameName, $langPercentage, $langAnalyticsStatus,
    $langAnalyticsAdvancedLevel, $langAnalyticsMiddleLevel, $langAnalyticsCriticalLevel, $langDetail, $langMessage, $langBack, $langNext,
    $langDisplay, $langResults2, $langNoResult, $langDisplayed, $langTill, $langFrom2, $langTotalResults, $langSearchFrom, $langSearch;

    load_js('datatables');

    $head_content .= "
    <script type='text/javascript'>
        $(document).ready(function() {
            var oTable = $('#analytics_per_user_table').DataTable({
                'sPaginationType': 'full_numbers',
                'bSort': true,
                'order': [[0, 'asc']],
                'columnDefs': [
                    { 'orderable': false, 'targets': -1 }
                ],
                'oLanguage': {
                    'sLengthMenu': '$langDisplay _MENU_ $langResults2',
                    'sZeroRecords': '$langNoResult',
                    'sInfo': '$langDisplayed _START_ $langTill _END_ $langFrom2 _TOTAL_ $langTotalResults',
                    'sInfoEmpty': '$langDisplayed 0 $langTill 0 $langFrom2 0 $langTotalResults',
                    'sInfoFiltered': '($langSearchFrom _MAX_ $langTotalResults)',
                    'sSearch': '$langSearch:',
                    'oPaginate': {
                        'sFirst': '&laquo;',
                        'sPrevious': '&lsaquo;',
                        'sNext': '&rsaquo;',
                        'sLast': '&raquo;'
                    }
                }
            });
        });
    </script>";

    $sql_data = Database::get()->queryArray("SELECT u.givenname AS givenname, 
                                u.surname AS surname, cu.user_id AS userid 
                                FROM course_user AS cu INNER JOIN user AS u on cu.user_id=u.id 
                                WHERE course_id = ?d 
                                AND cu.status = " . USER_STUDENT . "", $course_id);

    if(count($sql_data) == 0) {
        $results = "<div><p class='text-center text-muted'>$langAnalyticsNoUsersToDisplay</p>";
    } else {
        $backclass = '';
        if (is_null($previous)) {
            $backclass = 'display:none;';
        }
        $nextclass = '';
        if (is_null($next)) {
            $nextclass = 'display:none;';
        }

        $results = "
        <div class='table-responsive mt-0'>
            <table class='table-default anaylitics-table-per-user' id='analytics_per_user_table'>
            <thead>
                <tr class='list-header'>
                    <th class='text-nowrap'>
                        $langSurnameName
                    </th>
                    <th class='text-nowrap'>
                        $langPercentage
                    </th>
                    <th>
                        $langAnalyticsStatus
                    </th>
                    <th class='text-end no-sort'>
                        <div class='d-flex justify-content-end align-items-center gap-2'>
                            <a style='min-width: 30px; height: 30px; $backclass' class='btn btn-sm submitAdminBtn' aria-label='$langBack' href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;period=$previous'><i class='fa fa-arrow-circle-left fa-fw' aria-hidden='true'></i></a>
                            " . format_locale_date(strtotime($startdate), 'short', false) . " &mdash; " . format_locale_date(strtotime($enddate), 'short', false)  . "
                            <a style='min-width: 30px; height: 30px; $nextclass' class='btn btn-sm submitAdminBtn' aria-label='$langNext' href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;period=$next'><i class='fa fa-arrow-circle-right fa-fw' aria-hidden='true'></i></a>
                        </div>
                    </th>
                </tr>
            </thead>";

        $peruserarray = array();

        foreach ($sql_data as $data) {
            $userid = $data->userid;
            $values = compute_general_analytics_foruser($userid, $analytics_id, $startdate, $enddate);
            $percentage = $values['percentage'];

            $results .="<tr>
                            <td>
                                <div>". display_user($userid). "</div>
                            </td>
                            <td>
                                <div class='lb-progress-wrap'>
                                    <div class='lb-progress-bar-outer'>
                                        <div class='lb-progress-bar-inner' style='width:$percentage%'></div>
                                    </div>
                                    <div class='lb-progress-footer'>
                                        <span class='lb-progress-pct'>$percentage%</span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div>
                                    <span class='text-success'>$langAnalyticsAdvancedLevel: " . $values['text-success'] . "</span><br/>
                                    <span class='text-warning'>$langAnalyticsMiddleLevel: " . $values['text-warning'] . "</span><br/>
                                    <span class='text-danger'>$langAnalyticsCriticalLevel: " . $values['text-danger'] . "</span>
                                </div>
                            </td>
                            <td class='text-end'>" . action_button(
                                array(
                                    array('title' => $langDetail,
                                            'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;user_id=$userid&amp;period=$period",
                                            'icon' => 'fa-regular fa-user'
                                        ),
                                    array('title' => $langMessage,
                                        'url' => "../message/index.php?course=$course_code&upload=1&type=cm&user_id=$userid",
                                        'icon' => 'fa-envelope'
                                        )
                                )
                            ) . "</td>
                        </tr>";
        }

        $results .= "</table></div>";
    }
    $analytics_title = Database::get()->querySingle("SELECT title FROM analytics WHERE id=?d", $analytics_id);

    if ($download) {
        dump_analytics($peruserarray, $analytics_title->title);
    }

    $tool_content .= "
        <div class='col-12 mt-4'>                 
            <div class='card panelCard card-default px-lg-4 py-lg-3'>
                <div class='card-header border-0 d-flex justify-content-between align-items-center'>             
                    <h2 class='text-heading-h3'>$analytics_title->title</h2>
                </div>
                <div class='card-body'>
                     $results
                </div>
            </div>
        </div>";

}


/**
 * @brief export learning analytics
 * @param $peruserarray
 * @param $title
 */
function dump_analytics($peruserarray, $title) {

    global $langSurname, $langName, $langPercentage, $langLearningAnalytics, $course_id,
           $langAnalyticsAdvancedLevel, $langAnalyticsMiddleLevel, $langAnalyticsCriticalLevel;

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle($langLearningAnalytics);
    $sheet->getDefaultColumnDimension()->setWidth(30);
    $filename =   $title . '_learning_analytics.xlsx';
    $course_title = course_id_to_title($course_id);

    $data[] = [ $course_title ];
    $data[] = [];
    $data[] = [ $langSurname, $langName, $langPercentage, $langAnalyticsAdvancedLevel, $langAnalyticsMiddleLevel, $langAnalyticsCriticalLevel ];

    foreach($peruserarray as $array) {
        $data[] = [ $array['surname'], $array['givenname'], $array['percentage'], $array['values']['text-success'], $array['values']['text-warning'], $array['values']['text-danger'] ];
    }
    $sheet->mergeCells("A1:F1");
    $sheet->getCell('A1')->getStyle()->getFont()->setItalic(true);
    for ($i = 1; $i <= 6; $i++) {
        $cells = [$i, 3];
        $sheet->getCell($cells)->getStyle()->getFont()->setBold(true);
    }

    // create spreadsheet
    $sheet->fromArray($data, NULL);
    // file output
    $writer = new Xlsx($spreadsheet);
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    set_content_disposition('attachment', $filename);
    $writer->save("php://output");
    exit;

}


/**
 * @brief display user learning analytics
 * @param $userid
 * @param $analytics_id
 * @param $start
 * @param $end
 * @param $previous
 * @param $next
 */
function display_analytics_user($userid, $analytics_id, $start, $end, $previous, $next) {

    global $tool_content, $course_code, $langType, $langPercentage;

    $backclass = '';
    if (is_null($previous)) {
        $backclass = 'display:none;';
    }

    $nextclass = '';
    if (is_null($next)) {
        $nextclass = 'display:none;';
    }
    $results = "
    <div class='table-responsive mt-0'>
        <table class='table-default'>
        <thead>
            <tr class='list-header'>
                <th>
                   $langType 
                </th>
                <th>
                    $langPercentage
                </th>
                <th>
                    <div class='d-flex justify-content-end align-items-center gap-2'>
                        <a style='min-width: 30px; height: 30px; $backclass' class='btn btn-sm submitAdminBtn'  href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;user_id=$userid&amp;period=$previous'><i class='fa fa-arrow-circle-left fa-fw' aria-hidden='true'></i></a>"
                        . format_locale_date(strtotime($start), 'short', false) . " &mdash; " . format_locale_date(strtotime($end), 'short', false) .
                        "<a style='min-width: 30px; height: 30px; $nextclass' class='btn btn-sm submitAdminBtn'  href='$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=perUser&amp;user_id=$userid&amp;period=$next'><i class='fa fa-arrow-circle-right fa-fw' aria-hidden='true'></i></a>
                    </div>
                </th>
            </tr>
        </thead>";

    $elements_data = Database::get()->queryArray("SELECT id, module_id, resource, upper_threshold, lower_threshold, max_value, min_value 
                                            FROM analytics_element
                                            WHERE analytics_id = ?d", $analytics_id);

    $start = $start . ' 00:00:00';
    $end   = $end . ' 23:59:59';

    foreach($elements_data as $element_data) {
        $element_id = $element_data->id;
        $module_id = $element_data->module_id;
        $resource = $element_data->resource;
        $upper_threshold = $element_data->upper_threshold;
        $lower_threshold = $element_data->lower_threshold;
        $max_value = $element_data->max_value;
        $min_value = $element_data->min_value;

        $elem_data = Database::get()->queryArray("SELECT value, updated 
                                                        FROM user_analytics
                                                        WHERE user_id = ?d
                                                        AND analytics_element_id = ?d
                                                        AND updated >= ?t
                                                        AND updated <= ?t", $userid, $element_id, $start, $end);

        $total_value = 0;

        if(count($elem_data) > 0) {
            foreach ($elem_data as $el) {
                $total_value = $total_value + $el->value;
            }
        }

        if($max_value < $total_value) {
            $total_value = $max_value;
        } else if ($min_value > $total_value) {
            $total_value = $min_value;
        }

        if($upper_threshold <= $total_value) {
            $class = "text-success";
        } else if ($lower_threshold >= $total_value) {
            $class = "text-danger";
        } else {
            $class = "text-warning";
        }

        $percentage_value = (($total_value - $min_value) * 100) / ($max_value - $min_value);
        $percentage_value = number_format($percentage_value , 2, '.', '') + 0;

        $results .="<tr'>
                        <td>
                            <div >". ElementTypes::elements()[$module_id]['title'] . "</div>
                        </td>
                        <td>
                            <div class='$class'>$percentage_value%</div>
                        </td>
                    </tr>";

    }

    $results .= "</table></div>";

    $analytics_title = Database::get()->querySingle("SELECT title FROM analytics WHERE id=?d", $analytics_id);

    $tool_content .= "
                <div class='col-12 mt-4'>
                    <div class='card panelCard card-default px-lg-4 py-lg-3'>
                        <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                            <h2 class='text-heading-h3'>$analytics_title->title</h2>
                        </div>
                        <div class='card-body'>
                            $results
                        </div>
                    </div>
                </div>";
}



function display_user_info($user_id) {
    global $tool_content, $langAnalyticsNotAvailable, $langEmail, $langAm, $langPhone;

    $user_data = Database::get()->querySingle("SELECT givenname, surname, email, am, phone FROM user WHERE id=?d", $user_id);
    $givenname = $user_data->givenname;
    $surname = $user_data->surname;

    $email = $user_data->email;
    if($email == '')
        $email = '<span class="tag-value not_visible"> - ' . $langAnalyticsNotAvailable . ' - </span>';

    $am = $user_data->am;
    if($am == '')
        $am = '<span class="tag-value not_visible"> - ' . $langAnalyticsNotAvailable . ' - </span>';
    $phone = $user_data->phone;
    if($phone == '')
        $phone = '<span class="tag-value not_visible"> - ' . $langAnalyticsNotAvailable . ' - </span>';

    $tool_content .= "
        <div class='col-12'>
            <div class='card panelCard card-default px-lg-4 py-lg-3'>
                <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                    <h2 class='text-heading-h3'>
                        $givenname $surname
                    </h2>
                </div>
                <div class='card-body'>
                    
                        <div class='row row-cols-1 row-cols-md-3 g-3 g-md-4'>
                            <div class='col'>
                                <div class='pn-info-title-sct title-default'>$langEmail</div>
                                $email
                            </div>
                            <div class='col'>
                                <div class='pn-info-title-sct title-default'>$langAm</div>
                                $am
                            </div>
                            <div class='col'>
                                <div class='pn-info-title-sct title-default'>$langPhone</div>
                                $phone
                            </div>
                        </div>
                   
                </div>
            </div>
        </div>";
}

/**
 * @brief Compute user learning analytics
 * @param $userid
 * @param $analytics_id
 * @param $start
 * @param $end
 * @return array
 */
function compute_general_analytics_foruser($userid, $analytics_id, $start, $end) {
    $toreturn = array('text-success' => 0, 'text-warning' => 0, 'text-danger' => 0,);
    $start = $start ." 00:00";
    $end = $end ." 23:59";
    $results = array();

    //Get all available elements
    $sql_elements = Database::get()->queryArray("SELECT id, upper_threshold, lower_threshold, weight, min_value, max_value 
                                        FROM analytics_element 
                                        WHERE analytics_id = ?d", $analytics_id);

    foreach ($sql_elements as $sql_element) {
        $element_id = $sql_element->id;
        $element_upper_threshold = $sql_element->upper_threshold;
        $element_lower_threshold = $sql_element->lower_threshold;
        $element_max_value = $sql_element->max_value;
        $element_min_value = $sql_element->min_value;
        $element_weight = $sql_element->weight;

        $element_result = Database::get()->querySingle("SELECT sum(value) as total 
                                                            FROM user_analytics
                                                            WHERE updated >= ?t
                                                            AND updated <= ?t
                                                            and analytics_element_id = ?d
                                                            AND user_id = ?d", $start, $end, $element_id, $userid);

        if($element_upper_threshold <= $element_result->total) {
            $status = "text-success";
        } else if ($element_lower_threshold >= $element_result->total) {
            $status =  "text-danger";
        } else {
            $status = "text-warning";
        }

        $value = 0;
        if (!is_null($element_result)) {
            $value = (($element_result->total - $element_min_value) * 100) / ($element_max_value - $element_min_value);
            if ($value>100)
                $value = 100;
            else if($value < 0)
                $value = 0;
        }
        $results[$element_id] = array('percentage' => $value, 'status' => $status, 'weight' => $element_weight);
        $toreturn[$status] = $toreturn[$status] + 1;
    }

    $sum_percentage = 0;
    $sum_weight = 0;

    foreach ($results as $result){
        $sum_percentage = $sum_percentage + ($result['weight'] * $result['percentage']);
        $sum_weight = $sum_weight + $result['weight'];
    }

    if ($sum_weight != 0)
        $toreturn['percentage'] = number_format($sum_percentage/$sum_weight, 2, '.', '') + 0;
    else
        $toreturn['percentage'] = 0;

    return $toreturn;
}

//Function to add or edit analytics
function edit_analytics_settings ($analytics_id = 0)
{
    global $tool_content, $course_code, $course_id, $language, $langCertDeadlineHelp, $head_content, $langTitle, $langDescription,
    $langActivate, $langAnalyticsCalculation, $langStart, $langAnalyticsStartDescription, $langFinish, $langAnalyticsEndDescription,
    $langSave, $langAdd, $urlAppend, $langImgFormsDes, $langCreate;

    load_js('bootstrap-datepicker');

    $head_content .= "<script type='text/javascript'>
        $(function() {
            $('#start_date').datepicker({
                    format: 'dd-mm-yyyy',
                    pickerPosition: 'bottom-right',
                    language: '".$language."',
                    autoclose: true
            });
        });

        $(function() {
            $('#end_date').datepicker({
                    format: 'dd-mm-yyyy',
                    pickerPosition: 'bottom-right',
                    language: '".$language."',
                    autoclose: true
            });
        });
        </script>";

    if ($analytics_id > 0) {
        $result = Database::get()->querySingle("SELECT a.id as id, a.title as title, a.description as description, a.active as active, a.start_date as start_date, a.end_date as end_date, a.created as created, a.periodType as periodType FROM analytics as a WHERE a.courseID= ?d AND a.id = ?d", $course_id, $analytics_id);

        $title = $result->title;
        $description = $result->description;
        $active = $result->active;
        $start_date = (!empty($result->start_date) && ($d = date_create_from_format('Y-m-d', $result->start_date))) ? date_format($d, 'd-m-Y') : '';
        $end_date = (!empty($result->end_date) && ($d = date_create_from_format('Y-m-d', $result->end_date))) ? date_format($d, 'd-m-Y') : '';
        $periodType = $result->periodType;
        $action = 'update_analytics';
        $id_input = "<input type='hidden' name='analytics_id' value='$analytics_id'>";
    } else {
        $title = isset($_SESSION['title']['data']) ? $_SESSION['title']['data'] : '';
        $description = isset($_SESSION['description']['data']) ? $_SESSION['description']['data'] : '';
        $active = isset($_SESSION['active']['data']) ? $_SESSION['active']['data'] : '';
        $start_date = isset($_SESSION['start_date']['data']) ? $_SESSION['start_date']['data'] : '';
        $end_date = isset($_SESSION['end_date']['data']) ? $_SESSION['end_date']['data'] : '';
        $periodType = isset($_SESSION['periodType']['data']) ? $_SESSION['periodType']['data'] : '';
        $action = 'insert_analytics';
        $id_input = '';
    }
    

    $title_error = '';
    if (isset($_SESSION['title']['errors'])) {
        foreach ($_SESSION['title']['errors'] as $error) {
            $title_error = "<div class='help-block text-danger'> " . $error . "</div>";
        }
    }
    $start_date_error = '';
    if (isset($_SESSION['start_date']['errors'])) {
        foreach ($_SESSION['start_date']['errors'] as $error) {
            $start_date_error = "<div class='help-block text-danger'> " . $error . "</div>";
        }
    }
    $end_date_error = '';
    if (isset($_SESSION['end_date']['errors'])) {
        foreach ($_SESSION['end_date']['errors'] as $error) {
            $end_date_error = "<div class='help-block text-danger'> " . $error . "</div>";
        }
    }
    
  
    $tool_content .= "
    <div class='d-lg-flex gap-4 mt-4'>
        <div class='flex-grow-1'>
            <div class='form-wrapper form-edit rounded'>
                <form class='form-horizontal' role='form' method='post' action='$_SERVER[SCRIPT_NAME]?course=$course_code'>
                    <div class='form-group'>
                        <label for='title' class='col-sm-12 control-label-notes'>$langTitle <span class='asterisk Accent-200-cl'>(*)</span></label>
                        <div class='col-sm-12'>
                            <input id='title' class='form-control' type='text' placeholder='$langTitle' name='title' value='$title'>
                        </div>
                        $title_error
                    </div>
                    <div class='form-group mt-4'>
                        <label for='description' class='col-sm-12 control-label-notes'>$langDescription</label>
                        <div class='col-sm-12'>
                            <textarea id='description' class='form-control' placeholder='$langDescription' name='description' rows='6'>$description</textarea>
                        </div>
                    </div>
                    <div class='form-group mt-4'>
                        <label for='typActive' class='col-sm-12 control-label-notes'>$langActivate</label>
                            <div class='col-sm-12'>";
                                $tool_content .= selection(get_activation_status(), 'active', $active, 'class="form-select" id="typActive"');
                            $tool_content .= "</div>
                    </div>
                    <div class='form-group mt-4'>
                    <label for='typPeriod' class='col-sm-12 control-label-notes'>$langAnalyticsCalculation</label>
                        <div class='col-sm-12'>";
                            $tool_content .= selection(get_period_types_array () , 'periodType', $periodType, 'class="form-select" id="typPeriod"');
                        $tool_content .= "</div>
                    </div>
                    <div class='form-group mt-4'>
                        <label for='start_date' class='col-sm-12 control-label-notes'>$langStart</label>
                        <div class='col-sm-12'>
                            <div class='input-group'>
                                <span class='add-on'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                                <input class='form-control mt-0' name='start_date' id='start_date' type='text' value='$start_date'>
                            </div>
                            <span class='help-block'>&nbsp;&nbsp;&nbsp;<i class='fa fa-share fa-rotate-270'></i>$langAnalyticsStartDescription</span>
                            $start_date_error
                        </div>
                    </div>
                    <div class='form-group mt-4'>
                        <label for='end_date' class='col-sm-12 control-label-notes'>$langFinish</label>
                        <div class='col-sm-12'>
                            <div class='input-group'>
                                <span class='add-on'><i class='fa-regular fa-calendar Neutral-600-cl'></i></span>
                                <input class='form-control mt-0' name='end_date' id='end_date' type='text' value='$end_date'>
                            </div>
                            <span class='help-block'>&nbsp;&nbsp;&nbsp;<i class='fa fa-share fa-rotate-270'></i>$langAnalyticsEndDescription</span>
                            $end_date_error
                        </div>
                    </div> $id_input
                    <div class='form-group mt-5 d-flex justify-content-end align-items-center'>
                        ".form_buttons(array(
                            array(
                                    'class' => 'submitAdminBtn',
                                    'text' => $langCreate,
                                    'name' => $action,
                                    'value'=> $langAdd
                            ),
                            array(
                                'class' => 'cancelAdminBtn ms-1',
                                'href' => "$_SERVER[SCRIPT_NAME]?course=$course_code" . ($analytics_id > 0 ? "&amp;analytics_id=$analytics_id&amp;mode=showDetails" : "")
                                )

                            ))."
                    </div>
                </form>
            </div>
        </div>
        <div class='d-none d-lg-block'>
            <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
        </div>
    </div>";
}

/**
 * @brief display form for adding analytics element
 * @param $analytics_id
 * @param null $type
 * @param int $analytics_element_id
 */
function analytics_element_form($analytics_id, $type=null, $analytics_element_id=0) {

    global $tool_content, $course_code, $langAnalyticsCriticalLevel,
           $langAnalyticsWeight, $langAnalyticsAdvancedLevel, $langSave, $langAdd,
           $langImgFormsDes, $langFrom, $langTill2;

    if ($analytics_element_id==0) {
        $resource = '';
        $upper_threshold = 0;
        $lower_threshold = 0;
        $min_value = 0;
        $max_value = 0;
        $weight = 0;
        $action = 'insert_analytics_element';
    } else {
        $result = Database::get()->querySingle("SELECT * FROM analytics_element WHERE id= ?d AND analytics_id = ?d", $analytics_element_id, $analytics_id);
        $resource = $result->resource;
        $upper_threshold = $result->upper_threshold;
        $lower_threshold = $result->lower_threshold;
        $min_value = $result->min_value;
        $max_value = $result->max_value;
        $weight = $result->weight;
        $action = 'update_analytics_element';
        $module_id = $result->module_id;
    }

    if ($type == null) {
        $elementTypeTitle = ElementTypes::elements()[$module_id]['title'];
    } else {
            foreach(ElementTypes::elements() as $element) {
                if($element['link'] == $type) {
                    $elementTypeTitle = $element['title'];
           }
        }
    }

    $tool_content .="
        <div class='d-lg-flex gap-4 mt-4'>
            <div class='flex-grow-1'>
                <div class='form-wrapper form-edit rounded'>
                    <form class='form-horizontal' role='form' method='post' action='$_SERVER[SCRIPT_NAME]?course=$course_code'>
                        <h2 class='text-heading-h3'>$elementTypeTitle</h2>
                        <input type='hidden' name='analytics_id' value='$analytics_id'>
                        <input type='hidden' name='analytics_element_id' value='$analytics_element_id'>
                        <div class='form-group mt-4'>
                            <div class='row'>
                                <div class='col-sm-12 control-label-notes mb-2'>$langAnalyticsCriticalLevel</div>
                                <div class='col-md-6 col-12'>
                                    <label for='title' class='col-sm-12 control-label'>$langFrom</label>
                                    <div class='col-sm-12'>
                                        <input id='title' class='form-control' type='number' name='min_value' value='$min_value'>
                                    </div>
                                </div>
                                <div class='col-md-6 col-12'>
                                    <label for='analyticsMaxValueId' class='col-sm-12 control-label'>$langTill2</label>
                                    <div class='col-sm-12'>
                                        <input id='analyticsMaxValueId' class='form-control' type='number' name='lower_threshold' value='$lower_threshold'>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class='form-group mt-4'>
                            <div class='row'>
                                <div class='col-sm-12 control-label-notes mb-2'>$langAnalyticsAdvancedLevel</div>
                                <div class='col-md-6 col-12'>
                                    <label for='new_title' class='col-sm-12 control-label'>$langFrom</label>
                                    <div class='col-sm-12'>
                                        <input id='new_title' class='form-control' type='number' name='upper_threshold' value='$upper_threshold'>
                                    </div>
                                </div>
                                <div class='col-md-6 col-12'>
                                    <label for='analyticsMaxValueNewId' class='col-sm-12 control-label'>$langTill2</label>
                                    <div class='col-sm-12'>
                                        <input id='analyticsMaxValueNewId' class='form-control' type='number' name='max_value' value='$max_value'>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class='form-group mt-4'>   
                            <label for='weightId' class='col-sm-12 control-label-notes'>$langAnalyticsWeight</label>
                            <div class='col-sm-12'>
                                <input id='weightId' class='form-control' type='number' placeholder='' name='weight' value='$weight'>
                            </div>
                        </div>";

                        $tool_content .= get_available_resources($type, $analytics_element_id);
                        $tool_content .= "
                        <div class='form-group mt-5 d-flex justify-content-end align-items-center'>
                            
                            
                                
                                ".form_buttons(array(
                                    array(
                                            'class' => 'submitAdminBtn',
                                            'text' => $langSave,
                                            'name' => $action,
                                            'value'=> $langAdd
                                    ),
                                    array(
                                        'class' => 'cancelAdminBtn ms-1',
                                        'href' => "$_SERVER[SCRIPT_NAME]?course=$course_code&amp;analytics_id=$analytics_id&amp;mode=showDetails"
                                        )
                                    ))."
                                
                                
                            
                            
                        </div>
                    </form>
                </div>
            </div>
            <div class='d-none d-lg-block'>
                <img class='form-image-modules' src='".get_form_image()."' alt='$langImgFormsDes'>
            </div>
        </div>";
}


/**
 * @brief get available resources
 * @param $type
 * @param $analytics_element_id
 * @return string
 */
function get_available_resources($type, $analytics_element_id) {

    global $course_id, $analytics_id, $langAnalyticsResourceNotAvailable, $langAnalyticsResource;

    $resource_id = 0;
    $resource_type_id = 0;
    $resource = array();
    $resource_field = "";

    if ($analytics_element_id) {

        $result = Database::get()->querySingle("SELECT resource, module_id FROM analytics_element WHERE id = ?d", $analytics_element_id);

        $resource_id = $result->resource;
        $resource_type_id = $result->module_id;

        switch ($resource_type_id) {
            case ANALYTICS_EXERCISEGRADE:
                $result = Database::get()->queryArray("SELECT id, title FROM exercise WHERE course_id = ?d
                                            AND active = 1
                                            AND id NOT IN 
                                            (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                AND id != ?d
                                                AND module_id = " . ANALYTICS_EXERCISEGRADE . ")
                                            ORDER BY title", $course_id, $analytics_id, $analytics_element_id);
                break;
            case ANALYTICS_ASSIGNMENTGRADE:
                $result = Database::get()->queryArray("SELECT id, title FROM assignment WHERE course_id = ?d
                                            AND active = 1
                                               AND id NOT IN 
                                               (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                   AND id != ?d
                                                   AND module_id = " . ANALYTICS_ASSIGNMENTGRADE . ")
                                               ORDER BY title", $course_id, $analytics_id, $analytics_element_id);
                break;
            case ANALYTICS_ASSIGNMENTDL:
                $result = Database::get()->queryArray("SELECT id, title FROM assignment WHERE course_id = ?d
                                            AND active = 1
                                               AND id NOT IN 
                                               (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                   AND id != ?d
                                                   AND module_id = " . ANALYTICS_ASSIGNMENTDL . ")
                                               ORDER BY title", $course_id, $analytics_id, $analytics_element_id);
                break;
            case ANALYTICS_LPPERCENTAGE:
                $result = Database::get()->queryArray("SELECT learnPath_id as id, name as title FROM lp_learnPath WHERE course_id = ?d
                                            AND learnPath_id NOT IN 
                                               (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                   AND id != ?d
                                                   AND module_id = " . ANALYTICS_LPPERCENTAGE . ")
                                               ORDER BY name", $course_id, $analytics_id, $analytics_element_id);
                break;
            case ANALYTICS_FILEVIEW:
                $result = Database::get()->queryArray("SELECT id,  (CASE WHEN title IS NULL OR title=' ' THEN filename ELSE title END) as title FROM document WHERE course_id = ?d
                                            AND visible = 1
                                            AND id NOT IN 
                                            (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                AND id != ?d
                                                AND module_id = " . MODULE_ID_DOCS . ")
                                            ORDER BY title", $course_id, $analytics_id, $analytics_element_id);
                break;
            default:
                $resource_field = "<input type='hidden' name='resource' value='null'>
                                   <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
                break;
        }
    } else {
        switch ($type) {
            case 'blogposts':
                $resource_type_id = ANALYTICS_BLOGPOSTS;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'blog-comments':
                $resource_type_id = ANALYTICS_BLOGCOMMENTS;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'course-comments':
                $resource_type_id = ANALYTICS_COURSECOMMENTS;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'wall-comments':
                $resource_type_id = ANALYTICS_WALLCOMMENTS;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'blog-comments':
                $resource_type_id = ANALYTICS_COMMENTS;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'forum-posts':
                $resource_type_id = ANALYTICS_FORUMACTIVITY;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'wiki-pages':
                $resource_type_id = ANALYTICS_WIKIACTIVITY;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'dailylogins':
                $resource_type_id = ANALYTICS_DAILYLOGINS;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'hits':
                $resource_type_id = ANALYTICS_HITS;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'duration':
                $resource_type_id = ANALYTICS_DURATION;
                $resource_field = "<input type='hidden' name='resource' value='null'>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
                return $resource_field;
            case 'exercise-grade':
                $resource_type_id = ANALYTICS_EXERCISEGRADE;
                $result = Database::get()->queryArray("SELECT id, title FROM exercise WHERE course_id = ?d
                                            AND active = 1
                                            AND id NOT IN 
                                            (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                AND module_id = ?d)
                                            ORDER BY title", $course_id, $analytics_id, $resource_type_id);
                break;
            case 'assignment-grade':
                $resource_type_id = ANALYTICS_ASSIGNMENTGRADE;
                $result = Database::get()->queryArray("SELECT id, title FROM assignment WHERE course_id = ?d
                                            AND active = 1
                                            AND id NOT IN 
                                            (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                AND module_id = ?d)
                                            ORDER BY title", $course_id, $analytics_id, $resource_type_id);
                break;
            case 'assignment-dl':
                $resource_type_id = ANALYTICS_ASSIGNMENTDL;
                $result = Database::get()->queryArray("SELECT id, title FROM assignment WHERE course_id = ?d
                                            AND active = 1
                                            AND id NOT IN 
                                            (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                AND module_id = ?d)
                                            ORDER BY title", $course_id, $analytics_id, $resource_type_id);
                break;
            case 'lp-percentage':
                $resource_type_id = ANALYTICS_LPPERCENTAGE;
                $result = Database::get()->queryArray("SELECT learnPath_id as id, name as title FROM lp_learnPath WHERE course_id = ?d
                                        AND learnPath_id NOT IN 
                                            (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                AND module_id = ?d)
                                            ORDER BY name", $course_id, $analytics_id, $resource_type_id);
                break;
            case 'viewing-event':
                $resource_type_id = ANALYTICS_FILEVIEW;
                $result = Database::get()->queryArray("SELECT id,  (CASE WHEN title IS NULL OR title=' ' THEN filename ELSE title END) as title FROM document WHERE visible = 1 AND course_id = ?d
                AND id NOT IN (SELECT resource FROM analytics_element WHERE analytics_id=?d
                                                AND module_id = ?d)", $course_id, $analytics_id, $resource_type_id);
                break;
        }
    }


    foreach ($result as $row) {
        $resource[$row->id] = $row->title;
    }

    if (sizeof($resource)  == 0) {
        $resource_field = "<input type='hidden' name='resource' value='null'>
                <div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>$langAnalyticsResourceNotAvailable</span></div>
                <input type='hidden' name='module_id' value='$resource_type_id'>";
        return $resource_field;
    }

    $resource_field =  "<div class='form-group mt-3'>
                            <div class='col-sm-12 control-label-notes'>$langAnalyticsResource</div>
                            <div class='col-sm-12'>"
                            . selection($resource, 'resource', $resource_id) .
                            "</div>
                        </div>
                        <input type='hidden' name='module_id' value='$resource_type_id'>";

    return $resource_field;
}

/**
 * @return array
 */
function get_activation_status () {
    global $langInactive, $langActive;

    $status = array();
    $status[0] = $langInactive;
    $status[1] = $langActive;

    return $status;
}

/**
 * @return array
 */
function get_period_types_array () {
    $periodTypes = array();

    foreach ( PeriodType::periodType() as $key => $periodType) {
        $periodTypes[$key] = $periodType['title'];
    }
    return $periodTypes;
}


function insert_analytics($title, $description, $active, $periodType, $start_date, $end_date, $created) {
    global $course_id;

    $new_id = Database::get()->query("INSERT INTO analytics SET 
                                        courseID = ?d,
                                        title = ?s,
                                        description = ?s,
                                        active = ?d,
                                        periodType = ?d,
                                        start_date = ?t,
                                        end_date = ?t,
                                        created = ?t", $course_id, $title, $description, $active, $periodType, $start_date, $end_date, $created)->lastInsertID;

    return $new_id;
}

function update_analytics($analytics_id, $title, $description, $active, $periodType, $start_date, $end_date) {
    global $course_id;

    Database::get()->query("UPDATE analytics SET 
                                        title = ?s,
                                        description = ?s,
                                        active = ?d,
                                        periodType = ?d,
                                        start_date = ?t,
                                        end_date = ?t
                                    WHERE id = ?d AND courseID = ?d", $title, $description, $active, $periodType, $start_date, $end_date, $analytics_id, $course_id);
}

function delete_analytics($analytics_id) {
    global $course_id;

    Database::get()->query("DELETE FROM user_analytics WHERE analytics_element_id IN (SELECT id FROM analytics_element WHERE analytics_id = ?d)", $analytics_id);
    Database::get()->query("DELETE FROM analytics_element WHERE analytics_id = ?d", $analytics_id);
    Database::get()->query("DELETE FROM analytics WHERE id = ?d AND courseID = ?d", $analytics_id, $course_id);

    return TRUE;
}

function delete_analytics_element($analytics_id, $analytics_element_id) {
    global $course_id;

    $q = Database::get()->query("SELECT * FROM analytics WHERE id = ?d AND courseID = ?d", $analytics_id, $course_id);
    if ($q) {
        Database::get()->query("DELETE FROM user_analytics WHERE analytics_element_id = ?d", $analytics_element_id);
        Database::get()->query("DELETE FROM analytics_element WHERE id = ?d AND analytics_id = ?d", $analytics_element_id, $analytics_id);
        return TRUE;
    } else {
        return FALSE;
    }
}

function delete_user_analytics($analytics_element_id) {
    Database::get()->query("DELETE FROM user_analytics WHERE analytics_element_id = ?d", $analytics_element_id);

    return TRUE;
}

function switch_activation($analytics_id, $active) {
    global $course_id;

    Database::get()->query("UPDATE analytics SET active = ?d WHERE id = ?d AND courseID = ?d", $active, $analytics_id, $course_id);
}

/**
 * @brief get the title of the specific resource
 * @param $resource
 * @param $module_id
 * @return string
 */
function get_resource_title($resource, $module_id) {
    if (empty($resource)) {
        return '';
    }
    $resource_title = '';
    switch ($module_id) {
        case ANALYTICS_ASSIGNMENTGRADE:
        case ANALYTICS_ASSIGNMENTDL:
            $result = Database::get()->querySingle("SELECT title FROM assignment WHERE id = ?d", $resource);
            if ($result && !empty($result->title)) {
                $resource_title = $result->title;
            }
            break;
        case ANALYTICS_EXERCISEGRADE:
            $result = Database::get()->querySingle("SELECT title FROM exercise WHERE id = ?d", $resource);
            if ($result && !empty($result->title)) {
                $resource_title = $result->title;
            }
            break;
        case ANALYTICS_LPPERCENTAGE:
            $result = Database::get()->querySingle("SELECT name as title FROM lp_learnPath WHERE learnPath_id = ?d", $resource);
            if ($result && !empty($result->title)) {
                $resource_title = $result->title;
            }
            break;
        case ANALYTICS_FILEVIEW:
            $result = Database::get()->querySingle("SELECT (CASE WHEN title IS NULL OR title=' ' THEN filename ELSE title END) as title FROM document WHERE id = ?d", $resource);
            if ($result && !empty($result->title)) {
                $resource_title = $result->title;
            }
            break;
    }
    return $resource_title;
}

/**
 * @brief get info about resource to be displayed
 * @param $resource
 * @param $module_id
 * @return string
 */
function get_resource_info($resource, $module_id) {
    $module_title = ElementTypes::elements()[$module_id]['title'] ?? '';
    $resource_title = get_resource_title($resource, $module_id);
    if (!empty($resource_title)) {
        return $module_title . ' (' . $resource_title . ')';
    }
    return $module_title;
}

/**
 * @brief insert new analytics element
 * @param $analytics_id
 * @param $resource
 * @param $module_id
 * @param $min_value
 * @param $max_value
 * @param $lower_threshold
 * @param $upper_threshold
 * @param $weight
 * @return mixed
 */
function insert_analytics_element($analytics_id, $resource, $module_id, $min_value, $max_value, $lower_threshold, $upper_threshold, $weight) {
    global $course_id;

    $new_id = Database::get()->query("INSERT INTO analytics_element SET 
                                        analytics_id = ?d,
                                        resource = ?d,
                                        module_id = ?d,
                                        min_value = ?d,
                                        max_value = ?d,
                                        lower_threshold = ?d,
                                        upper_threshold = ?d,
                                        weight = ?d", $analytics_id, $resource, $module_id, $min_value, $max_value, $lower_threshold, $upper_threshold, $weight)->lastInsertID;

        triggerAnalytics($course_id, $module_id, $new_id, $resource, $analytics_id);
        return $new_id;
}

/**
 * @brief update existing analytics element
 * @param $analytics_id
 * @param $analytics_element_id
 * @param $resource
 * @param $module_id
 * @param $min_value
 * @param $max_value
 * @param $lower_threshold
 * @param $upper_threshold
 * @param $weight
 */
function update_analytics_element($analytics_id, $analytics_element_id, $resource, $module_id, $min_value, $max_value, $lower_threshold, $upper_threshold, $weight) {
    global $course_id;

    $q = Database::get()->query("SELECT * FROM analytics WHERE id = ?d AND courseID = ?d", $analytics_id, $course_id);
    if ($q) {
        Database::get()->query("UPDATE analytics_element SET 
                                        analytics_id = ?d,
                                        resource = ?d,
                                        module_id = ?d,
                                        min_value = ?d,
                                        max_value = ?d,
                                        lower_threshold = ?d,
                                        upper_threshold = ?d,
                                        weight = ?d
                                    WHERE id = ?d", $analytics_id, $resource, $module_id, $min_value, $max_value, $lower_threshold, $upper_threshold, $weight, $analytics_element_id);

        delete_user_analytics($analytics_element_id);
        triggerAnalytics($course_id, $module_id, $analytics_element_id, $resource, $analytics_id);
    }
}

/**
 * @param $course_id
 * @param $module_id
 * @param $analytics_element_id
 * @param $resource
 * @param $analytics_id
 */
function triggerAnalytics ($course_id, $module_id, $analytics_element_id, $resource, $analytics_id){
    require_once 'modules/analytics/ParticipationAnalyticsEvent.php';
    require_once 'modules/analytics/BlogAnalyticsEvent.php';
    require_once 'modules/analytics/ForumAnalyticsEvent.php';
    require_once 'modules/analytics/CommentsAnalyticsEvent.php';
    require_once 'modules/analytics/WikiAnalyticsEvent.php';
    require_once 'modules/analytics/ExerciseAnalyticsEvent.php';
    require_once 'modules/analytics/AssignmentAnalyticsEvent.php';
    require_once 'modules/analytics/LpAnalyticsEvent.php';
    require_once 'modules/analytics/FileViewAnalyticsEvent.php';
    require_once 'modules/analytics/Event.php';
    $data = new stdClass();
    $data->course_id = $course_id;
    $data->module_id = $module_id;
    $data->analytics_element_id = $analytics_element_id;
    $data->resource = $resource;
    $data->element_type = $module_id;

    $record = Database::get()->querySingle("SELECT start_date, end_date FROM analytics WHERE id = ?d", $analytics_id);
    $data->start_date = $record->start_date;
    $data->end_date = $record->end_date;

    switch ($module_id) {
        case ANALYTICS_BLOGPOSTS:
            BlogAnalyticsEvent::trigger(BlogAnalyticsEvent::BLOGEVENT, $data, false);
            break;
        case ANALYTICS_BLOGCOMMENTS:
            CommentsAnalyticsEvent::trigger(CommentsAnalyticsEvent::BLOGPOSTCOMMENT, $data, false);
            break;
        case ANALYTICS_COURSECOMMENTS:
            CommentsAnalyticsEvent::trigger(CommentsAnalyticsEvent::COURSECOMMENT, $data, false);
            break;
        case ANALYTICS_WALLCOMMENTS:
            CommentsAnalyticsEvent::trigger(CommentsAnalyticsEvent::WALLPOSTCOMMENT, $data, false);
            break;
        case ANALYTICS_EXERCISEGRADE:
            ExerciseAnalyticsEvent::trigger(ExerciseAnalyticsEvent::EXERCISEGRADE, $data, false);
            break;
        case ANALYTICS_ASSIGNMENTGRADE:
            AssignmentAnalyticsEvent::trigger(AssignmentAnalyticsEvent::ASSIGNMENTGRADE, $data, false);
            break;
        case ANALYTICS_ASSIGNMENTDL:
            AssignmentAnalyticsEvent::trigger(AssignmentAnalyticsEvent::ASSIGNMENTDL, $data, false);
            break;
        case ANALYTICS_FORUMACTIVITY:
            ForumAnalyticsEvent::trigger(ForumAnalyticsEvent::FORUMEVENT, $data, false);
            break;
        case ANALYTICS_WIKIACTIVITY:
            WikiAnalyticsEvent::trigger(WikiAnalyticsEvent::WIKIEVENT, $data, false);
            break;
        case ANALYTICS_FILEVIEW:
            //FileViewAnalyticsEvent::trigger(FileViewAnalyticsEvent::LOGINRECORDED, $data, false);
            break;
        case ANALYTICS_DAILYLOGINS:
            ParticipationAnalyticsEvent::trigger(ParticipationAnalyticsEvent::LOGINRECORDED, $data, false);
            break;
        case ANALYTICS_HITS:
            ParticipationAnalyticsEvent::trigger(ParticipationAnalyticsEvent::HITRECORDED, $data, false);
            break;
        case ANALYTICS_DURATION:
            ParticipationAnalyticsEvent::trigger(ParticipationAnalyticsEvent::DURATIONRECORDED, $data, false);
            break;
        case ANALYTICS_LPPERCENTAGE:
            LpAnalyticsEvent::trigger(LpAnalyticsEvent::LPPERCENTAGE, $data, false);
            break;
    }
}

/**
 * @param $analytics_id
 * @return array
 */
function get_analytics_period($analytics_id) {

    global $course_id;

    $analyticsPeriod = Database::get()->querySingle("SELECT periodType, start_date, end_date 
                                                                FROM analytics 
                                                                WHERE id = ?d AND courseID = ?d",
                                                            $analytics_id, $course_id);

    return $analyticsPeriod;
}
