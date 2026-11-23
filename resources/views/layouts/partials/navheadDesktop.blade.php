@php
    $hasGradebook = false;
    if (isset($_SESSION['uid'])) {
        $courseWithGradebookCount = Database::get()->querySingle("SELECT COUNT(gradebook.id) as count
            FROM gradebook_users
            JOIN gradebook ON gradebook_users.gradebook_id = gradebook.id
            JOIN course ON gradebook.course_id = course.id
            JOIN course_user ON course.id = course_user.course_id AND course_user.user_id = gradebook_users.uid
            JOIN course_module ON course.id = course_module.course_id
            WHERE gradebook_users.uid = ?d
              AND gradebook.active = 1
              AND course.visible <> " . COURSE_INACTIVE . "
              AND (course.start_date IS NULL OR course.start_date < " . DBHelper::timeAfter() . ") 
              AND (course.end_date IS NULL OR course.end_date > " . DBHelper::timeAfter() . ")
              AND course_module.module_id = " . MODULE_ID_GRADEBOOK . "
              AND course_module.visible <> 0", $_SESSION['uid'])->count;
        $hasGradebook = $courseWithGradebookCount > 0;
    }
@endphp
<header>
    <div id="bgr-cheat-header" class="navbar navbar-eclass py-0 fixed-top">
        <div class='{{ $container }} header-container py-0'>

            <div class='d-none d-lg-block w-100 header-large-screen'>
                <div class='col-12 h-100 d-flex justify-content-between align-items-center gap-5'>
                    <nav class='d-flex justify-content-start align-items-center h-100' aria-label="{{ trans('langHeaderLinks') }}">

                        @if($enable_box_logo)
                            <div class='box-logo d-flex justify-content-center align-items-center px-3'>
                                <a href="@if($_SESSION['provider'] !== 'lti_publish'){{ $urlAppend }}@endif" aria-label="{{ trans('langHomePage') }}">
                                    <img class="eclass-nav-icon m-auto d-block" src="{{ $logo_img }}" alt="{{ trans('langLogo') }}"/>
                                </a>
                            </div>
                        @else
                            <a class='me-lg-4 me-xl-5' href="@if($_SESSION['provider'] !== 'lti_publish'){{ $urlAppend }}@endif" aria-label="{{ trans('langHomePage') }}">
                                <img class="eclass-nav-icon m-auto d-block" src="{{ $logo_img }}" alt="{{ trans('langLogo') }}"/>
                            </a>
                        @endif

                        @unless(isset($_SESSION['safe_exam_browser_view']))
                            @if($_SESSION['provider'] !== 'lti_publish')
                                <ul class="container-items nav">
                                    @if(!get_config('hide_login_link'))
                                        <li class="nav-item" aria-label="{{ trans('langHome') }}">
                                            <a id="link-home" class="nav-link menu-item mx-lg-2 @if (!isset($_SESSION['uid']) && empty($pageName)) active2 @endif" href="{{ $urlServer }}?show_home=true" aria-label="{{ trans('langHome') }}">
                                                {{ trans('langHome') }}
                                            </a>
                                        </li>
                                    @endif
                                    @if (!isset($_SESSION['uid']))
                                        <li class="nav-item" aria-label="{{ trans('langRegistration') }}">
                                            <a id="link-register" class="nav-link menu-item mx-lg-2 @if(get_config('registration_link')=='hide') d-none @endif" href="{{ $urlServer }}modules/auth/registration.php" aria-label="{{ trans('langRegistration') }}">
                                                {{ trans('langRegistration') }}
                                            </a>
                                        </li>
                                        @if (!get_config('dont_display_courses_menu'))
                                            <li class="nav-item" aria-label="{{ trans('langCourses') }}">
                                                <a id="link-lessons" class="nav-link menu-item mx-lg-2" href="{{ $urlServer }}modules/auth/listfaculties.php" aria-label="{{ trans('langCourses') }}">
                                                    {{ trans('langCourses') }}
                                                </a>
                                            </li>
                                        @endif
                                    @endif
                                    @if (isset($_SESSION['uid']))
                                        <li class="nav-item" aria-label="{{ trans('langPortfolio') }}">
                                            <a id="link-portfolio" class="nav-link menu-item mx-lg-2" href="{{ $urlServer }}main/portfolio.php" aria-label="{{ trans('langPortfolio') }}">
                                                {{ trans('langPortfolio') }}
                                            </a>
                                        </li>
                                        @if (!get_config('dont_display_courses_menu') or $is_admin)
                                        <li class="nav-item" aria-label="{{ trans('langCourses') }}">
                                            <a id="link-lessons" class="nav-link menu-item mx-lg-2" href="{{ $urlServer }}modules/auth/courses.php" aria-label="{{ trans('langCourses') }}">
                                                {{ trans('langCourses') }}
                                            </a>
                                        </li>
                                        @endif
                                    @endif
                                    @if (!get_config('dont_display_faq_menu'))
                                        @if (faq_exist())
                                            <li class="nav-item" aria-label="{{ trans('langFaqAbbrev') }}">
                                                <a id="link-faq" class="nav-link menu-item mx-lg-2 " href="{{$urlAppend}}info/faq.php" aria-label="{{ trans('langFaqAbbrev') }}">
                                                    {{ trans('langFaqAbbrev') }}
                                                </a>
                                            </li>
                                        @endif
                                    @endif
                                </ul>
                            @endif
                        @endunless
                    </nav>
                        <div class='d-flex justify-content-end align-items-center h-100 pe-0 gap-3'>
                            @unless(isset($_SESSION['safe_exam_browser_view']))
                                @if (get_config('enable_search'))
                                <div class='h-100 d-flex justify-content-start align-items-center'>
                                    <div class='h-40px'>
                                        @if(isset($course_code) and $course_code)
                                            <form id='submitSearch' class="d-flex justify-content-start align-items-center h-40px gap-2" action='{{ $urlAppend }}modules/search/search_incourse.php?all=true' method='post' role='search'>
                                        @else
                                            <form id='submitSearch' class="d-flex justify-content-start align-items-center h-40px gap-2" action='{{ $urlAppend }}modules/search/search.php' method='post' role='search'>
                                        @endif
                                        <div>
                                            <a id="btn-search" role="button" class="btn d-flex justify-content-center align-items-center bg-transparent border-0 p-0 rounded-0" name="quickSearch" aria-label="{{ trans('langSearch') }}">
                                                <i class="fa-solid fa-magnifying-glass fa-lg"></i>
                                            </a>
                                        </div>
                                        <input id="search_terms" type="text" class="inputSearch form-control rounded-0 px-0" placeholder='{{ trans('langSearch') }}...' name="search_terms" aria-label="{{ trans('langSearch') }}"/>
                                        </form>
                                    </div>
                                </div>
                            @endif
                            @if(!isset($_SESSION['uid']) && count($session->active_ui_languages) > 1)
                                <div class='h-40 d-flex justify-content-start align-items-center split-left'>
                                    <div class="d-flex justify-content-start align-items-center h-40px">
                                        {!! lang_selections_Desktop('idLangSelectionDesktop') !!}
                                    </div>
                                </div>
                            @endif
                            @if(isset($_SESSION['uid']) && $_SESSION['provider'] !== 'lti_publish')
                                @include('layouts.partials.header_notifications')
                            @endif
                            @if(isset($_SESSION['uid']) && get_config('enable_search'))
                                <div class='split-content'></div>
                            @endif
                            @endunless
                            <div class='user-menu-content h-100 d-flex justify-content-start align-items-center'>
                                <div class='d-flex justify-content-start align-items-center h-80px'>
                                    @if(!isset($_SESSION['uid']) and !get_config('dont_display_login_link'))
                                        <div class='d-flex justify-content-center align-items-center split-left h-40px @if(isset($_SESSION['safe_exam_browser_view'])) pe-none opacity-50 @endif'>
                                            @if($authCase)
                                                @if(!empty($authNameEnabled))
                                                    @if($authNameEnabled == 'cas')
                                                        <a class='header-login-text' href="{{ $urlServer }}modules/auth/cas.php">
                                                            {{ trans('langUserLogin') }}
                                                        </a>
                                                    @else
                                                        <a class='header-login-text' href="{{ $urlServer }}secure/">
                                                            {{ trans('langUserLogin') }}
                                                        </a>
                                                    @endif
                                                @endif
                                            @else
                                                <a class='header-login-text' href="{{ $urlServer }}main/login_form.php">
                                                    {{ trans('langUserLogin') }}
                                                </a>
                                            @endif
                                        </div>
                                    @elseif(!isset($_SESSION['uid']) and !get_config('dont_display_login_link'))
                                        @if(!empty($authNameEnabled))
                                            <div class='d-flex justify-content-center align-items-center split-left h-40px @if(isset($_SESSION['safe_exam_browser_view'])) pe-none opacity-50 @endif'>
                                                @if($authNameEnabled == 'cas')
                                                    <a class='header-login-text' href="{{ $urlServer }}modules/auth/cas.php">
                                                        {{ trans('langUserLogin') }}
                                                    </a>
                                                @else
                                                    <a class='header-login-text' href="{{ $urlServer }}secure/">
                                                        {{ trans('langUserLogin') }}
                                                    </a>
                                                @endif
                                            </div>
                                        @endif
                                    @endif
                                    @if(isset($_SESSION['uid']))
                                        <div class='d-flex justify-content-end p-0 h-80px'>
                                            <div class="btn-group" role="group" aria-label="{{ trans('langOpenUserMenu') }}">
                                                <div class="btn-group" role="group">
                                                    @if($_SESSION['provider'] !== 'lti_publish')
                                                    <button id="btnGroupDrop1" type="button" class="btn user-menu-btn rounded-0 d-flex justify-content-center align-items-center gap-2 rounded-0" data-bs-toggle="dropdown" aria-expanded="false">
                                                            @if(user_icon($_SESSION['uid'], IMAGESIZE_LARGE, true) !== false)
                                                                <img class="user-icon-filename" src="{{ user_icon($_SESSION['uid'], IMAGESIZE_LARGE) }}" alt="{{ trans('langProfileImage') }}:{{ $uname }}">
                                                            @else
                                                                <span class='name-initials TextBold fs-6'>
                                                                    {{ isset($_SESSION['givenname']) ? mb_strtoupper(mb_substr(trim($_SESSION['givenname']), 0, 1, 'UTF-8'), 'UTF-8') : '' }}
                                                                    {{ isset($_SESSION['surname']) ? mb_strtoupper(mb_substr(trim($_SESSION['surname']), 0, 1, 'UTF-8'), 'UTF-8') : '' }}
                                                                </span>
                                                            @endif
                                                                <i class="fa-solid fa-chevron-down ms-1"></i>
                                                    </button>
                                                    <div class="m-0 p-3 dropdown-menu dropdown-menu-end contextual-menu contextual-menu-user" aria-labelledby="btnGroupDrop1">
                                                        <ul class="list-group list-group-flush @if(isset($_SESSION['safe_exam_browser_view'])) pe-none opacity-50 @endif">

                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-start gap-2 px-1 pe-none">
                                                                    <img class="user-icon-filename" src="{{ user_icon($_SESSION['uid'], IMAGESIZE_LARGE) }}" alt="{{ trans('langProfileImage') }}:{{ $uname }}">
                                                                    <div>
                                                                        <h2 class='text-heading-h4 truncate-text username-text mb-0'>{{ $_SESSION['givenname'] }}&nbsp;{{ $_SESSION['surname'] }}</h2>
                                                                        <p class='small-text username-paragraph'>{{ $_SESSION['uname'] }}</p>
                                                                    </div>

                                                                </a>
                                                            </li>
                                                            @if ((isset($is_admin) and $is_admin) or
                                                                (isset($is_power_user) and $is_power_user) or
                                                                (isset($is_usermanage_user) and ($is_usermanage_user)) or
                                                                (isset($is_departmentmanage_user) and $is_departmentmanage_user))
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0"
                                                                            href="{{ $urlAppend }}modules/admin/index.php">
                                                                            <i class="fa-solid fa-gear settings-icons"></i>
                                                                            {{ trans('langAdminTool') }}
                                                                    </a>
                                                                </li>
                                                            @endif
                                                            @if ((isset($_SESSION['status']) && $_SESSION['status'] == USER_TEACHER) or $is_power_user or $is_departmentmanage_user)
                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/create_course/create_course.php">
                                                                    <i class="fa-solid fa-circle-plus settings-icons"></i>
                                                                    {{ trans('langCourseCreate') }}
                                                                </a>
                                                            </li>
                                                            @endif
                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/portfolio.php">
                                                                    <i class="fa-solid fa-house settings-icons"></i>
                                                                    {{ trans('langMyPortfolio') }}
                                                                </a>
                                                            </li>
                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/profile/display_profile.php">
                                                                    <i class="fa-solid fa-user settings-icons"></i>
                                                                    {{ trans('langMyProfile') }}
                                                                </a>
                                                            </li>

                                                            @if (get_config('enable_user_theme_customization'))
                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/profile/theme_settings.php">
                                                                    <i class="fa-solid fa-palette settings-icons"></i>
                                                                    {{ trans('langThemeSettings')}}
                                                                </a>
                                                            </li>
                                                            @endif

                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/my_courses.php">
                                                                    <i class="fa-solid fa-book-open settings-icons"></i>
                                                                    {{ trans('langMyCourses') }}
                                                                </a>
                                                            </li>
                                                            @if (isset($_SESSION['status']) && $_SESSION['status'] == USER_STUDENT && get_config('eclass_prof_reg'))
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/auth/formuser.php">
                                                                        <i class="fa-regular fa-hand"></i>
                                                                        {{ trans('langMyRequests') }}
                                                                    </a>
                                                                </li>
                                                            @endif
                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/announcements/myannouncements.php">
                                                                    <i class="fa-regular fa-bell settings-icons"></i>
                                                                    {{ trans('langMyAnnouncements') }}
                                                                </a>
                                                            </li>
                                                            @if (get_config('enable_quick_note'))
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/notes/index.php">
                                                                        <i class="fa-regular fa-file-lines settings-icons"></i>
                                                                        {{ trans('langNotes') }}
                                                                    </a>
                                                                </li>
                                                            @endif
                                                            @if (get_config('eportfolio_enable'))
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/eportfolio/index.php">
                                                                        <i class="fa-regular fa-address-card settings-icons"></i>
                                                                        {{ trans('langMyePortfolio') }}
                                                                    </a>
                                                                </li>
                                                            @endif
                                                            @if((isset($collaboration_platform) and !$collaboration_platform) or is_null($collaboration_platform))
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/usage/index.php?t=u">
                                                                        <i class="fa-solid fa-chart-line settings-icons"></i>
                                                                        {{ trans('langMyStats') }}
                                                                    </a>
                                                                </li>
                                                                @if (get_config('personal_blog'))
                                                                    <li>
                                                                        <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/blog/index.php?user_id={{$uid}}&token={{ token_generate('personal_blog'.$uid) }}">
                                                                            <i class="fa-solid fa-globe settings-icons"></i>
                                                                            {{ trans('langMyBlog') }}
                                                                        </a>
                                                                    </li>
                                                                @endif
                                                            @endif
                                                            <li>
                                                            <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}modules/message/index.php">
                                                                    <i class="fa-regular fa-envelope settings-icons"></i>
                                                                    {{ trans('langMyDropBox') }}
                                                                </a>
                                                            </li>
                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/personal_calendar/index.php">
                                                                    <i class="fa-regular fa-calendar settings-icons"></i>
                                                                    {{ trans('langMyAgenda') }}
                                                                </a>
                                                            </li>
                                                            @if((isset($collaboration_platform) and !$collaboration_platform) or is_null($collaboration_platform))
                                                                @if(get_config('disable_user_widgets') != 1)
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/my_widgets.php">
                                                                        <i class="fa-solid fa-layer-group settings-icons"></i>
                                                                        {{ trans('langMyWidgets') }}
                                                                    </a>
                                                                </li>
                                                                @endif
                                                                @if($hasGradebook)
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/gradebookUserTotal/index.php">
                                                                        <i class="fa-solid fa-a settings-icons" aria-hidden="true"></i>
                                                                        {{ trans('langGradeTotal') }}
                                                                    </a>
                                                                </li>
                                                                @endif
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/mycertificates.php">
                                                                        <i class="fa-solid fa-award settings-icons"></i>
                                                                        {{ trans('langMyCertificates') }}
                                                                    </a>
                                                                </li>
                                                            @endif
                                                            @php
                                                                $openBadgesAppNav = ExtAppManager::getApp('openbadges');
                                                                $openBadgesEnabledNav = $openBadgesAppNav && $openBadgesAppNav->isEnabled();
                                                            @endphp
                                                            @if ($openBadgesEnabledNav)
                                                            <li>
                                                                <a class="list-group-item d-flex justify-content-start align-items-center gap-2 py-0" href="{{ $urlAppend }}main/mybackpacks.php">
                                                                    <i class="fa-regular fa-file settings-icons"></i>
                                                                    {{ trans('langMyBackpacks') }}
                                                                </a>
                                                            </li>
                                                            @endif
                                                            @if (($session->status == USER_TEACHER and get_config('mydocs_teacher_enable')) or ($session->status == USER_STUDENT and get_config('mydocs_student_enable')) or ($session->status == ADMIN_USER and get_config('mydocs_teacher_enable')))
                                                                <li>
                                                                    <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/mydocs/index.php"><i class="fa-regular fa-file settings-icons"></i> {{ trans('langMyDocs') }}</a>
                                                                </li>
                                                            @endif
                                                            <li>
                                                                <form id='logoutForm' method='post' action='{{ $urlAppend }}modules/auth/logout.php' style='height:40px;'>
                                                                    <input type='hidden' name='token' value='{{ $_SESSION['csrf_token'] }}'>
                                                                    <button class='list-group-item d-flex justify-content-start align-items-center gap-2 py-0 w-100 h-100 text-end rounded-0 logout-list-item' type='submit' name='submit'>
                                                                        <i class="fa-solid fa-arrow-right-from-bracket Accent-200-cl "></i>
                                                                        <span class='Accent-200-cl TextBold'>{{ trans('langLogout2') }}</span>
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                    @else
                                                    <div id="lti_menu_btn" class="rounded-0 d-flex justify-content-center align-items-center gap-2 rounded-0">
                                                        <img class="user-icon-filename" src="{{ user_icon($_SESSION['uid'], IMAGESIZE_LARGE) }}" alt="{{ trans('langProfileImage') }}:{{ $uname }}">
                                                        <div class="pt-1 pb-1">
                                                            <span class='TextBold user-name fs-6'>
                                                                {{ isset($_SESSION['givenname']) ? mb_strtoupper(mb_substr(trim($_SESSION['givenname']), 0, 1, 'UTF-8'), 'UTF-8') : '' }}
                                                                {{ isset($_SESSION['surname']) ? mb_strtoupper(mb_substr(trim($_SESSION['surname']), 0, 1, 'UTF-8'), 'UTF-8') : '' }}
                                                            </span>
                                                        </div>
                                                        <form action='{{ $urlAppend }}modules/auth/logout.php' method='post' class='lti-logout-form'>
                                                            <input type='hidden' name='token' value='{{ $_SESSION['csrf_token'] }}'>
                                                            <button class='btn btn-transparent p-0 border-0' style="background-color: transparent;" type='submit' name='submit' data-bs-toggle="tooltip" data-bs-placement="bottom" title="{{ trans('langLogout2') }}">
                                                                <i class="fa-solid fa-arrow-right-from-bracket Accent-200-cl"></i>
                                                            </button>
                                                        </form>
                                                        <script>
                                                            $(function() {
                                                                if (window.self !== window.top) {
                                                                    $('.lti-logout-form').hide();
                                                                }
                                                            });
                                                        </script>
                                                    </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>




            <div class='d-block d-lg-none w-100 header-small-screen'>
                <div class='col-12 h-100 d-flex justify-content-between align-items-center'>

                    <div class='d-flex justify-content-start align-items-center gap-2'>

                        @unless(isset($_SESSION['safe_exam_browser_view']))
                            <a class="p-0 small-basic-size d-flex justify-content-center align-items-center link-bars-options" type="button" role="button" data-bs-toggle="offcanvas" href="#offcanvasScrollingTools" aria-controls="offcanvasScrollingTools" aria-label="{{ trans('langOpenMenu') }}">
                                <i class="fa-solid fa-ellipsis-vertical fa-lg"></i>
                            </a>
                        @endunless

                        @if($enable_box_logo)
                        <div class='box-logo d-flex justify-content-center align-items-center px-3'>
                            <a href="@if($_SESSION['provider'] !== 'lti_publish'){{ $urlAppend }}@endif" aria-label="{{ trans('langHomePage') }}">
                                <img class="eclass-nav-icon m-auto d-block" src="{{ $logo_img }}" alt="{{ trans('langLogo') }}"/>
                            </a>
                        </div>
                        @else
                        <a class='d-flex justify-content-start align-items-center' type="button" href="{{ $urlServer }}" aria-label="{{ trans('langHomePage') }}">
                            <img class="eclass-nav-icon px-2 bg-transparent" src="{{ $logo_img_small }}" alt="{{ trans('langLogo') }}">
                        </a>
                        @endif


                    </div>

                        @if (!isset($_SESSION['uid']))
                            <div class='d-flex justify-content-start align-items-center gap-3'>
                                @unless(isset($_SESSION['safe_exam_browser_view']))
                                    {!! lang_selections_Desktop('idLangSelectionMobile') !!}
                                @endunless
                                @if(!get_config('dont_display_login_link'))
                                    <a class='header-login-text @if(isset($_SESSION['safe_exam_browser_view'])) pe-none opacity-50 @endif' href="{{ $urlAppend }}main/login_form.php">
                                        {{ trans('langUserLogin') }}
                                    </a>
                                @elseif(get_config('dont_display_login_link') and !empty($authNameEnabled))
                                    <a class='header-login-text @if(isset($_SESSION['safe_exam_browser_view'])) pe-none opacity-50 @endif' href="{{ $urlAppend }}main/login_form.php">
                                        {{ trans('langUserLogin') }}
                                    </a>
                                @endif
                            </div>
                        @endif


                        @if(isset($_SESSION['uid']))
                            <div class='d-flex justify-content-end align-items-center gap-3'>
                            @if($_SESSION['provider'] !== 'lti_publish' && !isset($_SESSION['safe_exam_browser_view']))
                                @include('layouts.partials.header_notifications')
                            @endif
                            <div>
                                <button class="btn btn-transparent p-0 dropdown-toogle d-flex justify-content-end align-items-center" type="button"
                                        id="dropdownMenuButton1" data-bs-toggle="dropdown" aria-expanded="false">
                                    @if(user_icon($_SESSION['uid'], IMAGESIZE_LARGE,true) !== false)
                                        <img class="user-icon-filename mt-0" src="{{ user_icon($_SESSION['uid'], IMAGESIZE_LARGE) }}" alt="{{ trans('langProfileImage') }}:{{ $uname }}">
                                    @else
                                        <span class='name-initials TextBold fs-6'>
                                            {{ isset($_SESSION['givenname']) ? mb_strtoupper(mb_substr(trim($_SESSION['givenname']), 0, 1, 'UTF-8'), 'UTF-8') : '' }}
                                            {{ isset($_SESSION['surname']) ? mb_strtoupper(mb_substr(trim($_SESSION['surname']), 0, 1, 'UTF-8'), 'UTF-8') : '' }}
                                        </span>
                                    @endif
                                </button>

                                <div class="m-0 py-3 px-3 dropdown-menu dropdown-menu-end contextual-menu contextual-menu-user contextual-border" aria-labelledby="dropdownMenuButton1">
                                    <ul class="list-group list-group-flush dropdown_menu_user @if(isset($_SESSION['safe_exam_browser_view'])) pe-none opacity-50 @endif">
                                        <li>
                                            <a class="list-group-item d-flex justify-content-start align-items-start gap-2 py-2 px-2 pe-none">
                                                <img class="user-icon-filename" src="{{ user_icon($_SESSION['uid'], IMAGESIZE_LARGE) }}" alt="{{ trans('langProfileImage') }}:{{ $uname }}">
                                                <div>
                                                    <h2 class='text-heading-h4 truncate-text username-text mb-0'>{{ $_SESSION['givenname'] }}&nbsp;{{ $_SESSION['surname'] }}</h2>
                                                    <p class='small-text username-paragraph'>{{ $_SESSION['uname'] }}</p>
                                                </div>

                                            </a>
                                        </li>
                                        @if ((isset($is_admin) and $is_admin) or
                                            (isset($is_power_user) and $is_power_user) or
                                            (isset($is_usermanage_user) and ($is_usermanage_user)) or
                                            (isset($is_departmentmanage_user) and $is_departmentmanage_user))
                                            <li>
                                                <a type="button" class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}modules/admin/index.php"><i class="fa-solid fa-gear settings-icons"></i>{{trans('langAdminTool')}}</a>
                                            </li>
                                        @endif

                                        @if ((isset($_SESSION['status']) && $_SESSION['status'] == USER_TEACHER) or $is_power_user or $is_departmentmanage_user)
                                            <li><a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}modules/create_course/create_course.php"><i class="fa-solid fa-circle-plus settings-icons"></i>{{ trans('langCourseCreate') }}</a></li>
                                        @endif
                                        <li>
                                            <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/portfolio.php"><i class="fa-solid fa-house settings-icons"></i>{{ trans('langMyPortfolio') }}</a>
                                        </li>
                                        <li>
                                            <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/my_courses.php"><i class="fa-solid fa-book-open settings-icons"></i>{{trans('langMyCoursesSide')}}</a>
                                        </li>
                                        @if (isset($_SESSION['status']) && $_SESSION['status'] == USER_STUDENT && get_config('eclass_prof_reg'))
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}modules/auth/formuser.php"><i class="fa-regular fa-hand"></i>{{ trans('langMyRequests') }}</a>
                                            </li>
                                        @endif
                                        <li>
                                            <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}modules/announcements/myannouncements.php"><i class="fa-regular fa-bell settings-icons"></i>{{ trans('langMyAnnouncements') }}</a>
                                        </li>
                                        @if (get_config('enable_quick_note'))
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/notes/index.php"><i class="fa-regular fa-file-lines settings-icons"></i>{{ trans('langNotes') }}</a>
                                            </li>
                                        @endif
                                        @if (get_config('eportfolio_enable'))
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/eportfolio/index.php?id={{$uid}}&token={{ token_generate('eportfolio'.$uid) }}"><i class="fa-regular fa-address-card settings-icons"></i>{{ trans('langMyePortfolio') }}</a>
                                            </li>
                                        @endif
                                        @if((isset($collaboration_platform) and !$collaboration_platform) or is_null($collaboration_platform))
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}modules/usage/index.php?t=u"><i class="fa-solid fa-chart-line settings-icons"></i>{{ trans('langMyStats') }}</a>
                                            </li>
                                            @if (get_config('personal_blog'))
                                                <li>
                                                    <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}modules/blog/index.php?user_id={{$uid}}&token={{ token_generate('personal_blog'.$uid) }}"><i class="fa-solid fa-globe settings-icons"></i>{{ trans('langMyBlog') }}</a>
                                                </li>
                                           @endif
                                        @endif
                                        <li>
                                            <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}modules/message/index.php"><i class="fa-regular fa-envelope settings-icons"></i>{{ trans('langMyDropBox') }}</a>
                                        </li>
                                        <li>
                                            <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/personal_calendar/index.php"><i class="fa-regular fa-calendar settings-icons"></i>{{ trans('langMyAgenda') }}</a>
                                        </li>
                                        <li>
                                            <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/profile/display_profile.php"><i class="fa-solid fa-user settings-icons"></i> {{ trans('langMyProfile') }}</a>
                                        </li>
                                        @if (get_config('enable_user_theme_customization'))
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/profile/theme_settings.php">
                                                    <i class="fa-solid fa-palette settings-icons"></i> {{ trans('langThemeSettings')}}
                                                </a>
                                            </li>
                                        @endif
                                        @if((isset($collaboration_platform) and !$collaboration_platform) or is_null($collaboration_platform))
                                            @if(get_config('disable_user_widgets') != 1)
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/my_widgets.php"><i class="fa-solid fa-layer-group settings-icons"></i> {{ trans('langMyWidgets') }}</a>
                                            </li>
                                            @endif
                                            @if($hasGradebook)
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/gradebookUserTotal/index.php"><i class="fa-solid fa-a settings-icons"></i> {{ trans('langGradeTotal') }}</a>
                                            </li>
                                            @endif
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/mycertificates.php"><i class="fa-solid fa-award settings-icons"></i> {{ trans('langMyCertificates') }}</a>
                                            </li>
                                        @endif
                                        @if ($openBadgesEnabledNav)
                                            <li>
                                                <a class="list-group-item d-flex
                                                justify-content-start align-items-start py-3 gap-2"
                                                 href="{{ $urlAppend }}main/mybackpacks.php"><i class="fa-solid fa-award settings-icons"></i> {{ trans('langMyBackpacks') }}</a>
                                            </li>
                                        @endif
                                        @if (($session->status == USER_TEACHER and get_config('mydocs_teacher_enable')) or ($session->status == USER_STUDENT and get_config('mydocs_student_enable')) or ($session->status == ADMIN_USER and get_config('mydocs_teacher_enable')))
                                            <li>
                                                <a class="list-group-item d-flex justify-content-start align-items-start py-3 gap-2" href="{{ $urlAppend }}main/mydocs/index.php"><i class="fa-regular fa-file settings-icons"></i> {{ trans('langMyDocs') }}</a>
                                            </li>
                                        @endif
                                        <li>
                                            <form method='post' action='{{ $urlAppend }}modules/auth/logout.php' style='height:49px;'>
                                                <input type='hidden' name='token' value='{{ $_SESSION['csrf_token'] }}'>
                                                <button type='submit' class='list-group-item d-flex justify-content-start align-items-center py-3 w-100 text-end gap-2 logout-list-item' name='submit'><i class="fa-solid fa-arrow-right-from-bracket Accent-200-cl"></i>
                                                <span class='Accent-200-cl TextBold'>{{ trans('langLogout2') }}</span>
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            </div>
                        @endif

                </div>
            </div>


            @unless(isset($_SESSION['safe_exam_browser_view']))
                <div class="offcanvas offcanvas-start d-lg-none offCanvas-Tools" tabindex="-1" id="offcanvasScrollingTools">
                    <div class="offcanvas-header">
                        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="{{ trans('langClose') }}"></button>
                    </div>
                    <div class="offcanvas-body px-4">

                        @if($enable_box_logo)
                        <div class='box-logo d-flex justify-content-center align-items-center px-3'>
                            <img class="eclass-nav-icon m-auto d-block" src="{{ $logo_img }}" alt="{{ trans('langLogo') }}"/>
                        </div>
                        @else
                        <div class='col-12 d-flex justify-content-center align-items-center' aria-label="{{ trans('langLogo') }}">
                            <img src="{{ $logo_img_small }}" alt="{{ trans('langLogo') }}">
                        </div>
                        @endif


                        @if(get_config('enable_search'))
                            <div class='col-12 mt-5'>
                                @if(isset($course_code) and $course_code)
                                    <form action="{{ $urlAppend }}modules/search/search_incourse.php?all=true">
                                @else
                                    <form action="{{ $urlAppend }}modules/search/search.php">
                                @endif
                                        <div class="input-group gap-2">
                                            <input id='search-mobile' type="text" class="form-control mt-0 rounded-2"
                                                    placeholder="{{ trans('langSearch')}}..." name="search_terms" aria-label="{{ trans('langSearch') }}">
                                            <button class="btn btn-primary btn-mobile-quick-search rounded-2" type="submit" id="search-btn-mobile" name="quickSearch" aria-label="{{ trans('langSearch') }}">
                                                <i class="fa-solid fa-magnifying-glass-arrow-right fa-lg"></i>
                                            </button>
                                        </div>

                                    </form>
                            </div>
                        @endif
                        <div class='col-12 mt-5'>

                                @if(!get_config('hide_login_link'))
                                    <p class='py-2 px-0'>
                                        <a id='homeId' class='header-mobile-link d-flex justify-content-start align-items-start gap-2 flex-wrap TextBold' type='button' href="{{ $urlServer }}?show_home=true" aria-label="{{ trans('langHome') }}">
                                            <i class="fa-solid fa-home"></i>{{ trans('langHome') }}
                                        </a>
                                    </p>
                                @endif
                                @if (!isset($_SESSION['uid']))
                                    @if(get_config('registration_link')!='hide')
                                        <p class='py-2 px-0'>
                                            <a id='registrationId' type="button" class='header-mobile-link d-flex justify-content-start align-items-start gap-2 flex-wrap TextBold' href="{{ $urlAppend }}modules/auth/registration.php" aria-label="{{ trans('langRegistration') }}">
                                                <i class="fa-solid fa-pencil"></i>{{ trans('langRegistration') }}
                                            </a>
                                        </p>
                                    @endif
                                    @if (!get_config('dont_display_courses_menu'))
                                        <p class='py-2 px-0'>
                                            <a id='coursesId' type='button' class='header-mobile-link d-flex justify-content-start align-items-start gap-2 flex-wrap TextBold' href="{{ $urlAppend }}modules/auth/listfaculties.php" aria-label="{{ trans('langCourses') }}">
                                                <i class="fa-solid fa-book"></i>{{ trans('langCourses') }}
                                            </a>
                                        </p>
                                    @endif
                                @endif
                                @if (isset($_SESSION['uid']))
                                    <p class='py-2 px-0'>
                                        <a id='portfolioId' type="button" class='header-mobile-link d-flex justify-content-start align-items-start gap-2 flex-wrap TextBold' href="{{ $urlAppend }}main/portfolio.php" aria-label="{{ trans('langPortfolio') }}">
                                            <i class="fa-solid fa-pencil"></i>{{ trans('langPortfolio') }}
                                        </a>
                                    </p>
                                    @if (!get_config('dont_display_courses_menu') or $is_admin)
                                    <p class='py-2 px-0'>
                                        <a id='coursesId' type='button' class='header-mobile-link d-flex justify-content-start align-items-start gap-2 flex-wrap TextBold' href="{{ $urlAppend }}modules/auth/courses.php" aria-label="{{ trans('langCourses') }}">
                                            <i class="fa-solid fa-book"></i>{{ trans('langCourses') }}
                                        </a>
                                    </p>
                                    @endif
                                @endif
                                @if (!get_config('dont_display_faq_menu'))
                                    @if (faq_exist())
                                        <p class='py-2 px-0'>
                                            <a id='faqId' type='button' class='header-mobile-link d-flex justify-content-start align-items-start gap-2 flex-wrap TextBold' href="{{ $urlAppend }}info/faq.php" aria-label="{{ trans('langFaq') }}">
                                                <i class="fa-solid fa-question-circle"></i>{{ trans('langFaq') }}
                                            </a>
                                        </p>
                                    @endif
                                @endif

                        </div>

                    </div>
                </div>
            @endunless

        </div>
    </div>
</header>

<script>
    let current_url = document.URL;

    if(!current_url.includes('/modules/link/index.php') && localStorage.getItem('open-category') !== null) {
        localStorage.removeItem('open-category');
    }

    localStorage.setItem("menu-item", "homepage");

    if(current_url.includes('/?redirect_home')){
        localStorage.setItem("menu-item", "homepage");
    }
    if(current_url.includes('/modules/auth/registration.php')
       || current_url.includes('/modules/auth/formuser.php')
       || current_url.includes('/modules/auth/newuser.php')
       || current_url.includes('/modules/auth/altnewuser.php')){
        localStorage.setItem("menu-item", "register");
    }
    if(current_url.includes('/modules/auth/courses.php')
        || current_url.includes('/modules/auth/listfaculties.php')
        || current_url.includes('/modules/auth/courses.php')){
        localStorage.setItem("menu-item", "lessons");
    }
    if(current_url.includes('/main/portfolio.php')){
        localStorage.setItem("menu-item", "portfolio");
    }
    if(current_url.includes('/info/faq.php')){
        localStorage.setItem("menu-item", "faq");
    }
    if(!current_url.includes('/modules/auth/registration.php')
       && !current_url.includes('/modules/auth/formuser.php')
       && !current_url.includes('/modules/auth/newuser.php')
       && !current_url.includes('/modules/auth/altnewuser.php')
       && !current_url.includes('/modules/auth/courses.php')
       && !current_url.includes('/modules/auth/listfaculties.php')
       && !current_url.includes('/modules/auth/courses.php')
       && !current_url.includes('/main/portfolio.php')
       && !current_url.includes('/info/faq.php')
       && !current_url.includes('/?redirect_home')){
            localStorage.setItem("menu-item", "none");
    }



    if(localStorage.getItem("menu-item") == "homepage"){
        $('#link-home').addClass('active');
    }
    if(localStorage.getItem("menu-item") == "register"){
        $('#link-register').addClass('active');
    }
    if(localStorage.getItem("menu-item") == "portfolio"){
        $('#link-portfolio').addClass('active');
    }
    if(localStorage.getItem("menu-item") == "lessons"){
        $('#link-lessons').addClass('active');
    }
    if(localStorage.getItem("menu-item") == "faq"){
        $('#link-faq').addClass('active');
    }

    if($('#link-register').hasClass('active') || $('#link-portfolio').hasClass('active') || $('#link-lessons').hasClass('active') || $('#link-faq').hasClass('active')){
        $('#link-home').removeClass('active2');
    }

</script>



<script type='text/javascript'>
    $(document).ready(function() {

        $('.inputSearch').on('focus',function(){
            $('.container-items').addClass('d-none');
        });
        $('#btn-search').on('click',function(){
            setTimeout(function () {
                $('.container-items').removeClass('d-none');
            }, 500);
            setTimeout(function () {
                $('#submitSearch').submit();
            }, 200);
        });
        $(".inputSearch").focusout(function(){
            setTimeout(function () {
                $('.container-items').removeClass('d-none');
            }, 500);

        });
    });
</script>
