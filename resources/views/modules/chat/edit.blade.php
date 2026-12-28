@extends('layouts.default')

@section('content')

    <div class='{{ $container }} module-container py-lg-0'>
        <div class="course-wrapper d-lg-flex align-items-lg-strech w-100">

            @include('layouts.partials.left_menu')

            <div class="col_maincontent_active">
                <div class="row">
                    @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                    @include('layouts.partials.legend_view')

                    <div id='operations_container'>
                        {!! $action_bar !!}
                    </div>

                    @include('layouts.partials.show_alert')

                    <div class='d-lg-flex gap-4 mt-4'>
                        <div class='flex-grow-1'><div class='form-wrapper form-edit rounded'>
                            <form class='form-horizontal' role='form' name='confForm' action='{{ $_SERVER['SCRIPT_NAME'] }}?course={{ $course_code }}' method='post'>
                                <div class='form-group'>
                                    <label for='title' class='col-sm-6 control-label-notes'>{{ trans('langTitle') }}<span class='asterisk Accent-200-cl'>(*)</span></label>
                                        <div class='col-sm-12'>
                                            <input class='form-control' type='text' name='title' id='title' placeholder='{{ trans('langTitle') }}' @if (isset($conf_title)) value='{{ $conf_title }}' @endif size='50' />
                                        </div>
                                    </div>
                                    <div class='form-group mt-4'>
                                        @if (!empty($aiTextGenerator))
                                            @include('layouts.partials.ai_text_generator', [
                                                'type' => 'chat_description',
                                                'titleInput' => 'title',
                                                'text_editor' => 'description',
                                                'label' => trans('langDescription'),
                                                'tooltip' => trans('langAIGenerateDescription'),
                                                'info' => trans('langAITextNotesHelp')
                                            ])
                                        @else
                                            <label for='description' class='col-sm-6 control-label-notes'>{{ trans('langDescription') }}</label>
                                        @endif
                                        <div class='col-sm-12'>
                                            {!! $rich_text_editor !!}
                                        </div>
                                    </div>
                                    <div class='form-group mt-4'>
                                        <div class='col-sm-10 col-sm-offset-2'>
                                            <div class='checkbox'>
                                                <label class='label-container' aria-label='{{ trans('langSelect') }}'>
                                                    <input type='checkbox' name='status' @if (!isset($conf_id) || $conf_status == "active") checked @endif>
                                                    <span class='checkmark'></span>
                                                    {{ trans('langViewShow') }}
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    @if ($colmooc_enabled)
                                        <div class='form-group mt-4'>
                                            <div class='col-sm-10 col-sm-offset-2'>
                                                <div class='checkbox'>
                                                    <label class='label-container' aria-label='{{ trans('langSelect') }}'>
                                                        <input type='checkbox' name='chat_activity' @if (!empty($conf_chat_activity)) checked @endif>
                                                        <span class='checkmark'></span>
                                                        {{ trans('langChatActivity') }}
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    <div class='form-group mt-4'>
                                        <div class='col-sm-12'>
                                            <label for='select-chatusers' class='col-12 control-label-notes'>
                                                {{ trans('langChatToSpecUsers') }}
                                            </label>
                                            <select name='chat_users[]' multiple class='form-control' id='select-chatusers'>
                                                <option value='0' @if (!isset($conf_id) || $conf_user_id == 0) selected @endif><h2>{{ trans('langAllUsers') }}</h2></option>
                                                {!! $html_option !!}
                                            </select>
                                        </div>
                                    </div>

                                    {!! generate_csrf_token_form_field() !!}
                                     @if (isset($conf_id))
                                        <input type='hidden' name='conference_id' value='{{ $conf_id }}'>
                                     @endif

                                    <div class='col-12 mt-5 d-flex justify-content-end align-items-center gap-2 mt-1'>
                                        <input class='btn submitAdminBtn' type='submit' name='submit' value='{{ trans('langSubmit') }}'>
                                        <a href='index.php?course={{ $course_code }}' class='btn cancelAdminBtn'>{{ trans('langCancel') }}</a>
                                    </div>

                                </form>
                            </div>
                        </div>
                        <div class='d-none d-lg-block'>
                            <img class='form-image-modules' src='{{ get_form_image() }}' alt='{{ trans('langImgFormsDes') }}'>
                        </div>
                    </div>

                    <script type="text/javascript">
                        var chkValidator  = new Validator("confForm");
                        chkValidator.addValidation("title","req","{{ trans('langChatTitleError') }}");
                    </script>

                </div>
            </div>
        </div>
    </div>

    <script type='text/javascript'>
        $(document).ready(function () {
            slimSelectFun (
                '#select-chatusers',
                '{{ js_escape(trans('langSearch')) }} ',
                '{{ js_escape(trans('langWelcomeSelect')) }}',
                '{{ js_escape(trans('langSelectAll')) }}',
                '{{ js_escape(trans('langListChoices')) }}'
            );
            $('#selectAll').click(function(e) {
                e.preventDefault();
                var stringVal = [];
                $('#select-chatusers').find('option').each(function(){
                    stringVal.push($(this).val());
                });
                $('#select-chatusers').val(stringVal).trigger('change');
            });
            $('#removeAll').click(function(e) {
                e.preventDefault();
                var stringVal = [];
                $('#select-chatusers').val(stringVal).trigger('change');
            });
        });
    </script>

@endsection
