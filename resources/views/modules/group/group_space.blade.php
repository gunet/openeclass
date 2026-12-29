@extends('layouts.default')

@section('content')
    <div class='{{ $container }} module-container py-lg-0'>
        <div class="course-wrapper d-lg-flex align-items-lg-strech w-100">

            @include('layouts.partials.left_menu')

            <div class="col_maincontent_active">
                <div class="row">
                    @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                    @include('layouts.partials.legend_view')

                    @include('layouts.partials.show_alert')

                    <div id='operations_container'>
                        {!! $action_bar !!}
                    </div>

                    @if (isset($_GET['group_as'])) {{-- group assignment submissions --}}
                        @if (count($result) > 0)
                            <div class='row'>
                                <div class='col-sm-12'>
                                    <div class='table-responsive'>
                                        <table class='table-default'>
                                            <thead>
                                                <tr class='list-header'>
                                                    <th style='width:45%;'>{{ trans('langTitle') }}</th>
                                                    <th>{{ trans('langSubmShort') }}</th>
                                                    <th>{{ trans('langNogrShort') }}</th>
                                                    <th>{{ trans('langGroupWorkDeadline_of_Submission') }}</th>
                                                </tr>
                                            </thead>
                                            @foreach ($result as $row)
                                                <tr @class(['not_visible' => !$row->active])>
                                                    <td>
                                                        <a href='../work/index.php?course={{ $course_code }}&id={{ $row->id }}'>{{ $row->title }}</a>
                                                        <br>
                                                        <small class='text-muted'>
                                                             @if ($row->group_submissions) {{ trans('langGroupAssignment') }} @else {{ trans('langUserAssignment') }} @endif
                                                        </small>
                                                    </td>
                                                    <td>
                                                        {{ assignment_submissions($row->id) }}
                                                    </td>
                                                    <td>
                                                        {{ assignment_ungraded_submissions($row->id) }}
                                                    </td>
                                                    <td>
                                                        @if (intval($row->deadline)) {{ format_locale_date(strtotime($row->deadline)) }} @else {{ trans('langNoDeadline') }} @endif
                                                        @if ($row->time > 0)
                                                            <br><span><small class='label label-warning'>{{ trans('langDaysLeft') }} {{ format_time_duration($row->time) }}</small></span>
                                                        @elseif (intval($row->deadline))
                                                            <br><span><small class='label label-danger'>{{ trans('langHasExpiredS') }}</small></span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </table>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class='col-sm-12'>
                                <div class='alert alert-warning'>
                                    <i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>{{ trans('langNoAssign') }}</span>
                                </div>
                            </div>
                        @endif
                    @else {{-- display group settings --}}
                        <div class='col-12'>
                            <div class='row row-cols-1 row-cols-lg-2 g-4'>
                                <div class='col-xl-7 col-lg-6 col-12'>
                                    <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
                                        <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                                            <h2 class='text-heading-h3'>
                                                {{ $group_name }}
                                            </h2>
                                        </div>
                                        <div class='card-body'>
                                            <p class='form-label'>
                                                {{ trans('langGroupTutor') }}
                                            </p>
                                            @if ($tutors)
                                                <ul>
                                                    @foreach ($tutors as $t)
                                                        <li class='mt-2'>{!! $t !!} </li>
                                                    @endforeach
                                               </ul>
                                            @else
                                                <p class='small-text'>
                                                    {{ trans('langNoInfoAvailable') }}
                                                </p>
                                            @endif

                                            <p class='form-label mt-4'>
                                                {{ trans('langDescription') }}
                                            </p>
                                            <p class='small-text'>
                                                @if (empty($group_description))
                                                    {{ trans('langNoInfoAvailable') }}
                                                @else
                                                    {!! trim($group_description) !!}
                                                @endif
                                            </p>
                                            <div class='card-footer d-flex justify-content-end align-items-center border-0 pb-3'>
                                                @if ($max_members > 0)
                                                    <span class='badge Primary-600-bg'>{{ trans('langGroupMembersNum') }}:&nbsp;{{ $member_count }}/{{ $max_members }}</span>
                                                @else
                                                    <span class='badge Primary-600-bg'>{{ trans('langGroupMembersNum') }}:&nbsp;{{ $member_count }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class='col-xl-5 col-lg-6 d-none d-lg-block'>
                                    <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
                                        <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                                            <h2 class='text-heading-h3'>{{ trans('langTools') }}</h2>
                                        </div>
                                        <div class='card-body'>
                                            <ul class='list-group list-group-flush list-group-groups'>
                                                @if ($is_editor)
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='group_edit.php?course={{ $course_code }}&group_id={{ $group_id }}&from=group'>
                                                            <span class='fa fa-edit pt-0 pe-1'></span>{{ trans('langModify') }}
                                                        </a>
                                                    </li>
                                                @endif

                                                @if ($has_forum and $forum_id <> 0)
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='../forum/viewforum.php?course={{ $course_code }}&forum={{ $forum_id }}'>
                                                            <span class='fa fa-comments pt-0 pe-1'></span>{{ trans('langForums') }}
                                                        </a>
                                                    </li>
                                                @endif

                                                @if ($documents)
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='document.php?course={{ $course_code }}&group_id={{ $group_id }}'>
                                                            <span class='fa fa-folder-open pt-0 pe-1'></span>{{ trans('langGroupDocumentsLink') }}
                                                        </a>
                                                    </li>
                                                @endif

                                                @if ($wiki && isset($is_collaborative_course) && !$is_collaborative_course)
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='../wiki/index.php?course={{ $course_code }}&gid={{ $group_id }}'>
                                                            <span class='fa-solid fa-won-sign pt-0 pe-1'></span>{{ trans('langWiki') }}
                                                        </a>
                                                    </li>
                                                @endif

                                                @if (visible_module(MODULE_ID_ASSIGN))
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='{{ $_SERVER['SCRIPT_NAME'] }}?course={{ $course_code }}&group_id={{ $group_id }}&group_as=1'>
                                                            <span class='fa fa-globe pt-0 pe-1'></span>{{ trans('langGroupAssignments') }}
                                                        </a>
                                                    </li>
                                                @endif


                                                @if ($is_editor or $is_tutor or $student_to_student_allow)
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='../message/index.php?course={{ $course_code  }}&upload=1&type=cm&group_id={{ $group_id }}'>
                                                            <span class='fa fa-envelope pt-0 pe-1'></span>{{ trans('langEmailGroup') }}
                                                        </a>
                                                    </li>
                                                @endif

                                                @if ($is_editor)
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='muladduser.php?course={{ $course_code }}&group_id={{ $group_id }}'>
                                                            <span class='fa fa-plus-circle pt-0 pe-1'></span>{{ trans('langAddManyUsers') }}
                                                        </a>
                                                    </li>
                                                @endif

                                                @if($is_editor)
                                                    <li class='mb-3'>
                                                        <a class='d-flex justify-content-start align-items-start' href='dumpgroup.php?course={{ $course_code }}&group_id={{ $group_id }}'>
                                                            <span class='fa-solid fa-file-zipper pt-0 pe-1'></span>{{ trans('langDumpExcel') }}
                                                        </a>
                                                    </li>
                                                @endif

                                                @if ($booking && get_config('individual_group_bookings'))
                                                    @if ($is_editor or $is_tutor)
                                                        <li>
                                                            <a class='d-flex justify-content-start align-items-start' href='date_available.php?course={{ $course_code }}&group_id={{ $group_id }}'>
                                                                <span class='fa-solid fa-calendar-days pt-0 pe-1'></span>{{ trans('langAddAvailableDateForGroupAdmin') }}
                                                            </a>
                                                        </li>
                                                    @else
                                                        <li>
                                                            <a class='d-flex justify-content-start align-items-start' href='date_available.php?course={{ $course_code }}&group_id={{ $group_id }}&show_tutor=1'>
                                                                <span class='fa-solid fa-calendar-days pt-0 pe-1'></span>{{ trans('langBookings') }}
                                                            </a>
                                                        </li>
                                                    @endif
                                                @endif

                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($is_editor or $public_users_list) {{-- display group users --}}
                            @if (count($members) > 0)
                                <div class='col-12 mt-4'>
                                    <div class='card panelCard card-default px-lg-4 py-lg-3 h-100'>
                                        <div class='card-header border-0 d-flex justify-content-between align-items-center'>
                                            <h2 class='text-heading-h3'>{{ trans('langGroupMembersInfo') }}</h2>
                                        </div>
                                        <div class='card-body'>
                                            <ul class='list-group list-group-flush'>
                                                <li class='list-group-item element'>
                                                    <div class='row'>
                                                        @if ($is_editor or $is_tutor)
                                                            <div class='col-4 TextBold' style='font-size:14px;'>{{ trans('langSurnameName') }}</div>
                                                            <div class='col-4 TextBold' style='font-size:14px;'>{{ trans('langAm') }}</div>
                                                            <div class='col-4 TextBold' style='font-size:14px;'>{{ trans('langEmail') }}</div>
                                                        @else
                                                            <div class='col-12 TextBold' style='font-size:14px;'>{{ trans('langSurnameName') }}</div>
                                                        @endif
                                                    </div>
                                                </li>
                                                @foreach ($members as $member)
                                                    <li class='list-group-item element'>
                                                        <div class='row'>
                                                            @if ($is_editor or $is_tutor)
                                                                <div class='col-4'>
                                                                    <div>
                                                                        {!! display_user($member->id) !!}
                                                                    </div>
                                                                    @if ($member->description)
                                                                            <div class='mt-2'>
                                                                                {!! $member->description !!} &nbsp;&nbsp;
                                                                            <a href='{{ $urlAppend }}modules/group/group_description.php?course={{ $course_code }}&group_id={{ $group_id }}&editByEditor=1&u={{ $member->id }}'>
                                                                                <span class='fa-solid fa-edit fa-md' data-bs-toogle='tooltip' data-bs-placement='bottom' title='{{ trans('langEdit') }}'></span>
                                                                            </a>&nbsp;&nbsp;
                                                                            <a href='{{ $urlAppend }}modules/group/group_description.php?course={{ $course_code }}&group_id={{ $group_id }}&delete=true&editByEditor=1&u={{ $member->id }}' aria-label='{{ trans('langDelete') }}' role='button'>
                                                                                <span class='Accent-200-cl fa-solid fa-xmark link-delete' title='{{ trans('langDelete') }}' data-bs-toggle='tooltip' data-bs-placement='bottom'></span>
                                                                            </a>
                                                                        </div>
                                                                    @else
                                                                        <div class='mt-2'>
                                                                            <a class='TextBold' href='{{ $urlAppend }}modules/group/group_description.php?course={{ $course_code }}&group_id={{ $group_id }}&editByEditor=1&u={{ $member->id }}'>
                                                                                {{ trans('langAddDescription') }}
                                                                            </a>
                                                                        </div>
                                                                    @endif
                                                                </div>
                                                                <div class='col-4'>
                                                                    @if ($member->am)
                                                                        {{ $member->am }}
                                                                    @else
                                                                        -
                                                                    @endif
                                                                </div>
                                                                <div class='col-4'>
                                                                    @if ($member->email)
                                                                        <a href='mailto:{{ $member->email }}'>{{ $member->email }}</a>
                                                                    @else
                                                                        -
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </li>
                                                        @else
                                                            <div class='col-12 small-text'>
                                                                {!! display_user($member->id, false, true) !!}
                                                                @if ($member->description)
                                                                    <br>{{ $member->description }}
                                                                @endif
                                                            </div>
                                                        @endif
                                                @endforeach
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class='col-sm-12 mt-4'>
                                    <div class='alert alert-warning'>
                                        <i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>{{ trans('langGroupNoneMasc') }}</span>
                                    </div>
                                </div>
                            @endif
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection