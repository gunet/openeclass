<div class="dropdown h-40px" style='z-index:2;'>
    <button class="btn submitAdminBtnDefault manageCourseBtn float-end d-flex justify-content-center align-items-center gap-2" aria-label="{{ trans('langModifyInfo') }}" type="button" id="dropdownManageCourse" data-bs-toggle="dropdown" data-bs-display='static' aria-expanded="false" aria-haspopup="true">
            <i class="fa-solid fa-gear"></i>
            <span class='hidden-lg hidden-md hidden-xs TextBold'>{{trans('langModifyInfo')}}</span>
            <i class="fa-solid fa-chevron-down"></i>
    </button>
    <div class="m-0 p-3 dropdown-menu dropdown-menu-end contextual-menu contextual-border contextual-menu-manage-course" aria-labelledby="dropdownManageCourse">
        <ul class="list-group list-group-flush">
            @if ($is_course_admin)
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_info/index.php?course={{$coursePrivateCode}}">
                        <i class="fa-solid fa-gears settings-icons"></i>
                        {{ trans('langCourseInfo') }}
                    </a>
                </li>
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_description/index.php?course={{$coursePrivateCode}}">
                        <i class="fa-solid fa-pen-to-square settings-icons"></i>
                        {{ trans('langSyllabus') }}
                    </a>
                </li>
            @endif

            @if ($course_users)
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/user/index.php?course={{$coursePrivateCode}}">
                        <i class="fa-solid fa-user settings-icons"></i>
                        {{ trans('langUsers') }}
                    </a>
                </li>
            @endif

            @if (!$is_course_admin and $course_clone)
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_info/clone_course.php?course={{ $course_code }}">
                        <i class="fa-solid fa-archive settings-icons"></i>
                        {{ trans('langCloneCourse') }}
                    </a>
                </li>
            @endif

            @if (!$is_course_admin and $course_backup)
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_info/archive_course.php?course={{ $course_code }}&{!! generate_csrf_token_link_parameter() !!}">
                        <i class="fa-solid fa-archive settings-icons"></i>
                        {{ trans('langBackupCourse') }}
                    </a>
                </li>
            @endif

            @if ($is_course_admin or $course_backup)
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_extraction/index.php?course={{ $coursePrivateCode }}">
                        <i class="fa-solid fa-file-export settings-icons"></i>
                        {{ trans('langCourseExtraction') }}
                    </a>
                </li>
            @endif

            <li>
                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/usage/index.php?course={{$coursePrivateCode}}">
                    <i class="fa-solid fa-chart-simple settings-icons"></i>
                    {{ trans('langUsage') }}
                </a>
            </li>

            @if ($is_course_admin)
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_tools/index.php?course={{$coursePrivateCode}}">
                        <i class="fa-solid fa-screwdriver-wrench settings-icons"></i>
                        {{ trans('langTools') }}
                    </a>
                </li>
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/abuse_report/index.php?course={{$coursePrivateCode}}">
                        <i class="fa-solid fa-flag settings-icons"></i>
                        {{ trans('langAbuseReports') }}
                    </a>
                </li>
            @elseif ($course_tools)
                <li>
                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_tools/index.php?course={{$coursePrivateCode}}">
                        <i class="fa-solid fa-screwdriver-wrench settings-icons"></i>
                        {{ trans('langTools') }}
                    </a>
                </li>
            @endif

            @if(isset($is_collaborative_course) and !$is_collaborative_course)
                @if ($is_course_admin)
                    <li>
                        <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_prerequisites/index.php?course={{$coursePrivateCode}}">
                            <i class="fa-solid fa-building-columns settings-icons"></i>
                            {{trans('langCoursePrerequisites')}}
                        </a>
                    </li>
                    @if(get_config('disable_course_widgets') != 1)
                    <li>
                        <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/course_widgets/index.php?course={{$coursePrivateCode}}">
                            <i class="fa-solid fa-wand-magic-sparkles settings-icons"></i>
                            {{trans('langWidgets')}}
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/lti_consumer/index.php?course={{$coursePrivateCode}}">
                            <i class="fa-solid fa-link settings-icons"></i>
                            {{trans('langLtiConsumer')}}
                        </a>
                    </li>
                    <li>
                        <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/analytics/index.php?course={{$coursePrivateCode}}">
                            <i class="fa-solid fa-chart-line settings-icons"></i>
                            {{trans('langLearningAnalytics')}}
                        </a>
                    </li>
                @endif
            @endif
        </ul>
    </div>
</div>
