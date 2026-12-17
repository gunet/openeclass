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

                    <div class='d-lg-flex gap-4 mt-4'>
                        <div class='flex-grow-1'>
                            <div class='form-wrapper form-edit rounded'>
                                <form class='form-horizontal' role='form' action='{{ $_SERVER['SCRIPT_NAME'] }}?course={{ $course_code }}' method='post'>
                                    <legend class='mb-0' aria-label='{{ trans('langForm') }}'></legend>
                                        <div class='form-group'>
                                            <div class='col-sm-12'>
                                                <div class='radio mb-2'>
                                                    <label>
                                                        <input type='radio' name='group_reg' value='0' @if ($multi_reg == 0) checked @endif>{{ trans('langGroupAllowRegistration') }}
                                                    </label>
                                                </div>
                                                <div class='radio mb-2'>
                                                    <label>
                                                        <input type='radio' name='group_reg' value='2' {!! $checked_category_reg !!} >{{ trans('langGroupAllowCategoryRegistration') }}
                                                    </label>
                                                </div>
                                                <div class='radio'>
                                                    <label>
                                                        <input type='radio' name='group_reg' value='1' @if ($multi_reg == 1) checked @endif>{{ trans('langGroupAllowMultipleRegistration') }}
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class='form-group mt-2'>
                                            <div class='col-sm-12'>
                                                <div class='checkbox'>
                                                    <label class='label-container' aria-label='{{ trans('langSelect') }}'>
                                                        <input type='checkbox' name='student_desc' value='1' @if ($student_desc) checked @endif>
                                                        <span class='checkmark'></span>
                                                        {{ trans('langGroupAllowStudentGroupDescription') }}
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class='form-group mt-5'>
                                            <div class='col-12 d-flex justify-content-end align-items-center'>
                                                {!!
                                                    form_buttons(array(
                                                        array(
                                                            'class' => 'submitAdminBtn',
                                                            'text' => trans('langSubmit'),
                                                            'name' => 'submit',
                                                            'value'=> trans('langSubmit')
                                                        ),
                                                        array(
                                                            'class' => 'cancelAdminBtn ms-1',
                                                            'href' => "index.php?course=$course_code"
                                                        )
                                                    ))
                                                !!}
                                            </div>
                                        </div>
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