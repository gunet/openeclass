@extends('layouts.default')

@section('content')
    <main id="main" class="col-12 main-section">
        <div class='{{ $container }} main-container'>
            <div class="row m-auto">
                @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                @include('layouts.partials.legend_view')

                <div class='mt-4'></div>

                @include('layouts.partials.show_alert')

                <div class='col-12'>
                    <div class='alert alert-info'><i class='fa-solid fa-circle-info fa-lg'></i>
                        <span>
                            <label>{{ trans('langMethods') }}</label>
                            <ul>
                                @foreach ($auth_ids as $auth_id => $auth_name)
                                    @if ($auth_id != 14)
                                        <?php $auth_count = count_auth_users($auth_id); ?>
                                        @if ($auth_count > 0 or in_array($auth_id, $auth_active_ids))
                                            <li>
                                                {{ get_auth_info($auth_id) }}
                                                ({{ trans('langNbUsers') }}:
                                                @if ($auth_count == 0)
                                                    0
                                                @else
                                                    <a href='listusers.php?fname=&amp;lname=&amp;am=&amp;user_type=0&amp;auth_type={{ $auth_id }}&amp;reg_flag=1&amp;user_registered_at=&verified_mail=3&amp;email=&amp;uname=&amp;department=0'>{{ $auth_count }}</a>
                                                @endif
                                                @if ($auth_id != 1 and $auth_count > 0)
                                                    - <a href='auth_change.php?auth={{ $auth_id }}'>{{ trans('langAuthChangeUser') }}</a>
                                                @endif
                                                )
                                                @if (!in_array($auth_id, $auth_active_ids))
                                                    <br>
                                                    <span class='label label-warning'>{{ trans('langAuthWarnInactive') }}</span>
                                                @endif
                                            </li>
                                        @endif
                                    @endif
                                @endforeach
                            </ul>
                            @if (isset($auth_ids[14]))
                                @if ($lti_auth_count > 0 or in_array(14, $auth_active_ids))
                                    <div class='mt-3 ps-3'>
                                        {{ get_auth_info(14) }}
                                        ( {{ trans('langNbUsers') }}:
                                        @if ($auth_count == 0)
                                            0
                                        @else
                                            {{ $auth_count }}
                                        @endif
                                        )
                                    </div>
                                @endif
                            @endif
                        </span>
                    </div>
                </div>

                <div class='col-12'>
                    <div class='table-responsive'>
                        <table class='table-default'>
                            <thead class='list-header'>
                                <th>{{ trans('langAllAuthTypes') }}</th>
                                <th>{{ trans('langSecondfaPolicy') }}</th>
                                <th aria-label="{{ trans('langSettingSelect') }}">{!! icon('fa-gears', trans('langActions')) !!}</th>
                            </thead>
                            <tbody>
                            @foreach ($authMethods as $authMethod)
                                <tr>
                                    <td{!! $authMethod->auth_default? '' : ' class=InvisibleAuth' !!}>
                                        {{ strtoupper($authMethod->auth_name) }}
                                        @if ($authMethod->auth_default > 1)&nbsp;&nbsp;
                                            <small>
                                                <span class='label label-default'>{{ trans('langPrimaryAuthType') }}</span>
                                            </small>
                                        @endif
                                    </td>
                                    <td>
                                        @php $sfa_policy = intval($authMethod->auth_2fa ?? 0); @endphp
                                        @if ($sfa_policy === 2)
                                            <span class='badge bg-danger'>{{ trans('langSecondfaMandatory') }}</span>
                                        @elseif ($sfa_policy === 1)
                                            <span class='badge bg-info text-dark'>{{ trans('langSecondfaOptional') }}</span>
                                        @else
                                            <span class='badge bg-secondary'>{{ trans('langSecondfaDisallow') }}</span>
                                        @endif
                                    </td>
                                    <td class='option-btn-cell text-end'>
                                        {!! action_button(
                                        [
                                            [
                                                'title' => trans('langAuthSettings'),
                                                'url' => "auth_process.php?auth=" . $authMethod->auth_id,
                                                'icon' => 'fa-gear'
                                            ],
                                            [
                                                'title' => trans('langPrimaryAuthType'),
                                                'url' => "$_SERVER[PHP_SELF]?auth=" . $authMethod->auth_id . "&amp;p=1&amp;" . generate_csrf_token_link_parameter() ,
                                                'icon' => 'fa-flag',
                                                'show' => $authMethod->auth_default and !($authMethod->auth_default > 1)
                                            ],
                                            [
                                                'title' => trans('langSecondaryAuthType'),
                                                'url' => "$_SERVER[PHP_SELF]?auth=" . $authMethod->auth_id . "&amp;p=0&amp;" . generate_csrf_token_link_parameter() ,
                                                'icon' => 'fa-regular fa-circle',
                                                'show' => $authMethod->auth_default > 1
                                            ],
                                            [
                                                'title' => trans('langConnTest'),
                                                'url' => "auth_test.php?auth=$authMethod->auth_id",
                                                'icon' => 'fa-plug',
                                                'show' => $authMethod->auth_id != 1 || $authMethod->auth_settings
                                            ],
                                            [
                                                'title' => $authMethod->auth_default ? trans('langDeactivate') : trans('langActivate'),
                                                'url' => "$_SERVER[PHP_SELF]?auth=" . $authMethod->auth_id . "&amp;" . generate_csrf_token_link_parameter() . "&amp;q=" . !$authMethod->auth_default,
                                                'icon' => $authMethod->auth_default ? 'fa-toggle-off' : 'fa-toggle-on',
                                                'show' => $authMethod->auth_id == 1 || $authMethod->auth_settings
                                            ],
                                            [   'title' => "Ενεργοποίηση μετάβασης",
                                                'url' => "$_SERVER[SCRIPT_NAME]?transition=true",
                                                'icon' => 'fa-bell',
                                                'show' => $auth_name == 'cas' && !get_config('sso_transition')
                                            ],
                                            [
                                                'title' => "Απενεργοποίηση μετάβασης",
                                                'url' => "$_SERVER[SCRIPT_NAME]?transition=false",
                                                'icon' => 'fa-bell-slash',
                                                'show' => $auth_name == 'cas' && !is_null(get_config('sso_transition')) && get_config('sso_transition')
                                            ],
                                            [
                                                'title' => "Αιτήματα εξαιρέσεων μετάβασης",
                                                'url' => "../auth/transition/admin_auth_transition.php",
                                                'icon' => 'fa-exclamation',
                                                'show' => $auth_name == 'cas' && !is_null(get_config('sso_transition')) && get_config('sso_transition')
                                            ]
                                        ])
                                    !!}
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="row m-auto">
                        <div class='col-12 m-1 text-end'>
                            {{ trans('langAddNewAuthMethod') }}: {!! action_button($add_options) !!}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
@endsection
