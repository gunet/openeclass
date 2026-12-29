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

                    <div class='d-lg-flex gap-4 mt-4'>
                        <div class='flex-grow-1'>
                            <div class='form-wrapper form-edit rounded'>
                                <p class='mb-4'>
                                    {!! trans('langGroupManyUsers') !!}
                                </p>
                                <form method='post' action='{{ $_SERVER['SCRIPT_NAME'] }}?course={{ $course_code }}&group_id={{ $group_id }}'>
                                    <fieldset>
                                        <legend class='mb-0' aria-label='{{ trans('langForm') }}'></legend>
                                        <div class='form-group'>
                                            <div class='col-sm-12 radio mb-2'>
                                                <label>
                                                    <input type='radio' name='type' value='uname' @if (!(Session::get('type') == 'am')) checked @endif> {{ trans('langUsername') }}
                                                </label>
                                            </div>
                                            <div class='col-sm-12 radio'>
                                                <label>
                                                    <input type='radio' name='type' value='am' @if (Session::get('type') == 'am') checked @endif> {{ trans('langAm') }}
                                                </label>
                                            </div>
                                        </div>
                                        <div class='form-group mt-4'>
                                            <textarea aria-label='{{ trans('langTypeOutMessage') }}' class='form-control' name='user_info' rows='10'>{{ Session::get('user_info') }}</textarea>
                                        </div>
                                        <div class='form-group mt-5 d-flex justify-content-end align-items-center gap-2'>
                                            <input class='btn submitAdminBtn' type='submit' name='submit' value='{{ trans('langAdd') }}'>
                                            <a href='group_space.php?course={{ $course_code }}&group_id={{ $group_id }}' class='btn cancelAdminBtn'>{{ trans('langCancel') }}</a>
                                        </div>
                                    </fieldset>
                                    {!! generate_csrf_token_form_field() !!}
                                </form>
                            </div>
                        </div>
                        <div class='d-none d-lg-block'>
                            <img class='form-image-modules' src='{{ get_form_image() }}' alt='{{ trans('langImgFormsDes') }}'>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection