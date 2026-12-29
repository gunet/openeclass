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
                            <div class = 'form-wrapper form-edit rounded'>
                                <form class = 'form-horizontal' role='form' method='post' action='index.php?course={{ $course_code }}
                                    @if (isset($_GET['addcategory'])) &addcategory=1 @else &editcategory=1 @endif'>

                                    <legend class='mb-0' aria-label='{{ trans('langForm') }}'></legend>
                                    <div class='form-group' @class(['has-error' => Session::getError('categoryname') ])>
                                        <label for='CatName' class='col-sm-12 control-label-notes'>{{ trans('langCategoryName') }}
                                            <span class='asterisk Accent-200-cl'>(*)</span></label>
                                        <div class='col-sm-12'>
                                            <input id='CatName' class='form-control' type='text' name='categoryname' size='53' placeholder='{{ trans('langCategoryName') }}' @if (isset($myrow)) value='{{ $myrow->name }}' @endif>
                                            <span class='help-block Accent-200-cl'>{{ Session::getError('categoryname') }}</span>
                                        </div>
                                    </div>

                                    <div class='form-group mt-4'>
                                        <label for='CatDesc' class='col-sm-12 control-label-notes'>{{ trans('langDescription') }}</label>
                                        <div class='col-sm-12'>
                                            <textarea id='CatDesc' class='form-control' rows='5' name='description'>@if (isset($myrow)){{ $myrow->description }}@endif</textarea>
                                        </div>
                                    </div>

                                    @if (isset($_GET['editcategory']))
                                        <input type='hidden' name='id' value='{{ getIndirectReference($id) }}'>
                                    @endif

                                    <div class='form-group mt-5'>
                                        <div class='col-12 d-flex justify-content-end align-items-center'>
                                            <input type='submit' class='btn submitAdminBtn' name='submitCategory' value='{{ trans('langSubmit') }}'>
                                            <a href='index.php?course={{ $course_code }}' class='btn cancelAdminBtn ms-2'>{{ trans('langCancel') }}</a>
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
@endsection
