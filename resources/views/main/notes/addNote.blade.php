
@extends('layouts.default')

@section('content')
    <main id="main" class="col-12 main-section">
        <div class='{{ $container }} main-container'>
            <div class="row m-auto">
                <div class="col_maincontent_active">
                    @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])
                    @include('layouts.partials.legend_view')
                    @include('layouts.partials.show_alert')
                </div>

                <div class='row'>
                    <div class='col-lg-6 col-12'>
                        <div class='form-wrapper form-edit rounded border-0 px-0'>
                            <form class='form-horizontal' role='form' method='post' action='{{ $_SERVER['SCRIPT_NAME'] }}' onsubmit="return checkrequired(this, 'antitle');">
                                <legend class='mb-0' aria-label='{{ trans('langForm') }}'></legend>
                                <div class='form-group' @class(['has-error' => Session::getError('newTitle') ])>
                                    <label for='newTitle' class='col-sm-12 control-label-notes'>{{ trans('langTitle') }} <span class='asterisk Accent-200-cl'>(*)</span></label>
                                    <div class='col-sm-12'>
                                        <input name='newTitle' type='text' class='form-control' id='newTitle' @if (isset($note)) value='{{ $note->title }}' @endif placeholder='{{ trans('langTitle') }}'>
                                        @if (Session::hasError('newTitle'))
                                            <span class="help-block Accent-200-cl">{{ Session::getError('newTitle') }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div class='form-group mt-4'>
                                    <label for='newContent' class='col-sm-12 control-label-notes'>{{ trans('langNoteBody') }}</label>
                                    <div class='col-sm-12'>
                                        {!! $rich_text_editor !!}
                                    </div>
                                </div>
                                <div class='form-group mt-4'>
                                    <label for='refobjgentype' class='col-sm-12 control-label-notes'>{{ trans('langReferencedObject') }}</label>
                                    <div class='col-sm-12'>
                                        {!! References::build_object_reference_fields(isset($note) ? $note->reference_obj_module : null, isset($note) ? $note->reference_obj_course : null, isset($note) ? $note->reference_obj_type : null, isset($note) ? $note->reference_obj_id : null) !!}
                                    </div>
                                </div>
                                <div class='form-group mt-5 d-flex justify-content-end align-items-center gap-2'>
                                    <input class='btn submitAdminBtn' type='submit' name='submitNote' value='{{ trans('langAdd') }}'>
                                    <a class='btn cancelAdminBtn' href='{{ $_SERVER['SCRIPT_NAME'] }}'>{{ trans('langCancel') }}</a>
                                </div>
                                @if (isset($note))
                                    <input type='hidden' name='id' value='{{ getIndirectReference($note->id) }}'>
                                @endif
                                {!! generate_csrf_token_form_field() !!}
                            </form>
                        </div>
                    </div>
                    <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                        <img class='form-image-modules' src='{!! get_form_image() !!}' alt='{{ trans('langImgFormsDes') }}'>
                    </div>
                </div>

            </div>
        </div>
    </main>

@endsection
