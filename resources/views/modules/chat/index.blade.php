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

                    @if (count($q) > 0)
                        <div class='table-responsive'>
                            <table class='table-default'>
                                <thead>
                                    <tr class='list-header'>
                                        <th style='width: 60%'>{{ trans('langChat') }}</th>
                                        <th style='width: 20%'>{{ trans('langNewBBBSessionStatus') }}</th>
                                        <th style='width: 20%'>{{ trans('langStartDate') }}</th>
                                        @if ($is_editor)
                                            <th aria-label='{{ trans('langSettingSelect') }}'>{!! icon('fa-gears') !!}</th>
                                        @endif
                                    </tr>
                                </thead>
                                @foreach ($q as $conf)
                                    @if ($conf->status == 'active')
                                        <tr>
                                    @else
                                        <tr class='not_visible'>
                                    @endif
                                        <td>
                                            @if (is_valid_chat_user($uid, $conf->conf_id, $conf->status)) {{-- chat access control --}}
                                                <a href='./chat.php?conference_id={{ $conf->conf_id }}&course={{ $course_code }}'>{{ $conf->conf_title }}</a>
                                            @else
                                                {{ $conf->conf_title }}
                                                @endif
                                            <div>
                                                {{ $conf->conf_description }}
                                            </div>
                                            @if ($colmooc_enabled && $conf->chat_activity && $conf->agent_created && $conf->chat_activity_id && $conf->agent_id)
                                                {!! colmooc_details($conf->conf_id, $conf->chat_activity_id) !!}
                                            @endif
                                        </td>
                                        <td>
                                            @if ($conf->status == 'active')
                                                <span class='text-success'>
                                                    <span class='fa fa-eye'></span>{{ trans('langVisible') }}
                                                </span>
                                            @else
                                                <span class='text-danger'>
                                                    <span class='fa fa-eye-slash'></span> {{ trans('langInvisible') }}
                                                </span>
                                            @endif
                                        </td>
                                        <td>
                                            {{ format_locale_date(strtotime($conf->start), 'short') }}
                                        </td>
                                        @if($is_editor)
                                            <td class='option-btn-cell text-end'>
                                                {!!
                                                action_button(
                                                    array(
                                                        array('title' => trans('langEdit'),
                                                                'url' => "$_SERVER[SCRIPT_NAME]?edit_conference=$conf->conf_id&amp;course=$course_code",
                                                                'icon' => 'fa-edit'),
                                                        array('title' => ($conf->status=='active') ? trans('langViewHide') : trans('langViewShow'),
                                                                'url' => "?course=$course_code&amp;id=$conf->conf_id" . (($conf->status == 'active') ? "&amp;visible=0" : "&amp;visible=1") . "&amp;" . generate_csrf_token_link_parameter(),
                                                                'icon' => ($conf->status == 'active') ? 'fa-eye-slash' : 'fa-eye'),
                                                        array('title' => trans('langDelete'),
                                                                'url' => "$_SERVER[SCRIPT_NAME]?course=$course_code",
                                                                'form-fields' => "<input type='hidden' name='delete_conference' value='$conf->conf_id'>" . generate_csrf_token_form_field(),
                                                                'icon' => 'fa-xmark',
                                                                'class' => 'delete',
                                                                'confirm' => trans('langConfirmDelete'))
                                                    )
                                                )
                                                !!}
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    @else
                        <div class='col-sm-12'>
                            <div class='alert alert-warning'>
                                <i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>{{ trans('langNoChatAvailable') }}</span>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection