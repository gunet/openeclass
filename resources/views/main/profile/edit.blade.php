@extends('layouts.default')

@push('head_scripts')
    <script type='text/javascript'>
        var urlAppend = '{{ js_escape($urlAppend) }}',
            lang = {
                addPicture: '{{ js_escape(trans('langAddPicture')) }}',
                confirmDelete: '{{ js_escape(trans('langConfirmDelete')) }}'
            };
        $(profile_init);
    </script>
@endpush

@push('head_styles')
    <style>
        #profileAccordion .accordion-button.accordion-button-static { cursor: default; }
        #profileAccordion .accordion-button.accordion-button-static::after { display: none !important; content: none !important; }
        #profileAccordion .accordion-body > .form-group:first-child { margin-top: 0 !important; }
    </style>
@endpush

@section('content')

<main id="main" class="col-12 main-section">
    <div class='{{ $container }} main-container'>
        <div class="row m-auto">

            @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

            @include('layouts.partials.legend_view')

            {!! $action_bar !!}

            @include('layouts.partials.show_alert')

            <div class='col-lg-6 col-12'>
                <div class='form-wrapper form-edit border-0 px-0' style="padding: 0px !important; border: 0px !important; background-color: transparent !important;">
                    <form class='form-horizontal' role='form' method='post' enctype='multipart/form-data' action='{{ $sec }}' onsubmit='return validateNodePickerForm();'>
                            <fieldset>
                            <legend class='mb-0' aria-label="{{ trans('langForm') }}"></legend>

                            <div class="accordion exercise-accordion" id="profileAccordion">

                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button accordion-button-static"
                                            type="button"
                                            tabindex="-1">
                                        <span class="accordion-icon">
                                            <i class="fa-solid fa-file-lines"></i>
                                        </span>
                                        <span class="accordion-title">
                                            <span class="accordion-title-text">
                                                {{ trans('langBasicItems') }}
                                            </span>
                                            <small class="accordion-subtitle">
                                                {{ trans('langProfileBasicInfo') }}
                                            </small>
                                        </span>
                                    </button>
                                </h2>
                                <div id="profileBasic" class="accordion-collapse">
                                    <div class="accordion-body">
                            <div class='form-group'>
                                <label for='givenname_form' class='col-sm-12 control-label-notes'>{{ trans('langName') }} <span class='asterisk Accent-200-cl'>(*)</span></label>
                                <div class='col-sm-12'>
                                @if ($allow_name_change)
                                    <input type='text' class='form-control' name='givenname_form' id='givenname_form' value='{{ $givenname_form }}' required>
                                @else
                                    <p class='form-control-static'>{{ $givenname_form }}</p>
                                    <input type='hidden' name='givenname_form' value='{{ $givenname_form }}' id='givenname_form' required>
                                @endif
                                </div>
                            </div>

                            <div class='form-group mt-4'>
                                <label for='surname_form' class='col-sm-12 control-label-notes'>{{ trans('langSurname') }} <span class='asterisk Accent-200-cl'>(*)</span></label>
                                <div class='col-sm-12'>
                                @if ($allow_name_change)
                                    <input type='text' class='form-control' name='surname_form' id='surname_form' value='{{ $surname_form }}' required>
                                @else
                                    <p class='form-control-static'>{{ $surname_form }}</p>
                                    <input type='hidden' name='surname_form' value='{{ $surname_form }}' id='surname_form' required>
                                @endif
                                </div>
                            </div>

                            <div class='form-group mt-4'>
                                <label for='username_form' class='col-sm-12 control-label-notes'>{{ trans('langUsername') }} <span class='asterisk Accent-200-cl'>(*)</span></label>
                                <div class='col-sm-12'>
                                @if ($allow_username_change)
                                    <input class='form-control' class='form-control' type='text' name='username_form' id='username_form' value='{{ $username_form }}' required>
                                @else
                                    <p class='form-control-static'>{{ $username_form }} <strong>[{{ $auth_text }}]</strong></p>
                                @endif
                                </div>
                            </div>

                            @if (!get_config('restrict_owndep'))
                                <div class='form-group mt-4'>
                                    <label for='dialog-set-value' class='col-sm-12 control-label-notes mb-2'>{{ trans('langFaculty') }} <span class='asterisk Accent-200-cl'>(*)</span></label>
                                    <div class='col-sm-12 form-control-static'>
                                            {!! $html !!}
                                    </div>
                                </div>
                            @endif

                            <div class='form-group mt-4'>
                                <label for='selected_lang' class='col-sm-12 control-label-notes mb-2'>{{ trans('langLanguage') }} <span class='asterisk Accent-200-cl'>(*)</span></label>
                                {!! lang_select_options('userLanguage', "class='form-control' id='selected_lang'") !!}
                            </div>

                                    </div>
                                </div>
                            </div>

                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#profileContact"
                                            aria-expanded="false"
                                            aria-controls="profileContact">
                                        <span class="accordion-icon">
                                            <i class="fa-regular fa-envelope"></i>
                                        </span>
                                        <span class="accordion-title">
                                            <span class="accordion-title-text">
                                                {{ trans('langProfileContact') }}
                                            </span>
                                            <small class="accordion-subtitle">
                                                {{ trans('langProfileContactInfo') }}
                                            </small>
                                        </span>
                                    </button>
                                </h2>
                                <div id="profileContact" class="accordion-collapse collapse">
                                    <div class="accordion-body">
                            @if (!get_config('dont_display_profile_email'))
                            <div class='form-group mt-4'>
                                <label for='email_form' class='col-sm-12 control-label-notes'>{{ trans('langEmail') }}</label>
                                <div class='row'>
                                    <div class='col-sm-12'>
                                        @if ($allow_email_change)
                                            <input class='form-control' type='text' name='email_form' id='email_form' value='{{ $email_form }}'>
                                        @else
                                            <p class='form-control-static'>{{ $email_form }}</p>
                                            <input type='hidden' name='am_form' value='{{ $email_form }}' id='email_form'>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @endif

                            @if (!get_config('dont_display_profile_am'))
                            <div class='form-group mt-4'>
                                <label for='am_form' class='col-sm-12 control-label-notes'>{{ trans('langAm') }}</label>
                                <div class='row'>
                                    <div class='col-sm-12'>
                                        @if ($allow_am_change)
                                            <input type='text' class='form-control' name='am_form' id='am_form' value='{{ $am_form }}'>
                                        @else
                                            <p class='form-control-static'>{{ $am_form }}</p>
                                            <input type='hidden' name='am_form' value='{{ $am_form }}' id='am_form'>
                                        @endif
                                        <span class='help-block'>{{ trans('langVisibleInfo') }}</span>
                                    </div>
                                </div>
                            </div>
                            @endif

                            @if (!get_config('dont_display_profile_phone'))
                            <div class='form-group mt-4'>
                                <label for='phone_form' class='col-sm-12 control-label-notes'>{{ trans('langPhone') }}</label>
                                <div class='row'>
                                    <div class='col-sm-12'>
                                        <input type='text' class='form-control' name='phone_form' id='phone_form' value='{{$phone_form }}'>
                                    </div>
                                </div>
                            </div>
                            @endif

                            <div class='form-group mt-4'>
                                <div class='col-sm-12 control-label-notes mb-2'>{{ trans('langEmailFromCourses') }}</div>
                                <div class='col-sm-12'>
                                    <div class='radio d-flex justify-content-start align-items-center'>
                                        <input id='sub_yes' type='radio' name='subscribe' value='yes' {{ $selectedyes }}> 
                                        <label class='mb-1' for='sub_yes'>{{ trans('langYes') }}</label>
                                    </div>
                                    <div class='radio d-flex justify-content-start align-items-center mt-1'>
                                        <input id='sub_no' type='radio' name='subscribe' value='no' {{ $selectedno }}> 
                                        <label class='mb-0' for='sub_no'>{{ trans('langNo') }}</label>
                                    </div>
                                </div>
                            </div>

                            @if (get_config('email_verification_required'))
                                <div class='form-group {{ $messageClass }} mt-4'>
                                    <div class='col-sm-12 control-label-notes mb-2'>{{ trans('langVerifiedMail') }}<span class='ps-3'>{!! $message !!}</span></div>
                                </div>
                            @endif

                                    </div>
                                </div>
                            </div>

                            @if (!get_config('dont_display_profile_image') || !get_config('dont_display_profile_about_me'))
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#profileImageAbout"
                                            aria-expanded="false"
                                            aria-controls="profileImageAbout">
                                        <span class="accordion-icon">
                                            <i class="fa-regular fa-image"></i>
                                        </span>
                                        <span class="accordion-title">
                                            <span class="accordion-title-text">
                                                {{ trans('langProfileImageAbout') }}
                                            </span>
                                            <small class="accordion-subtitle">
                                                {{ trans('langProfileImageAboutInfo') }}
                                            </small>
                                        </span>
                                    </button>
                                </h2>
                                <div id="profileImageAbout" class="accordion-collapse collapse">
                                    <div class="accordion-body">
                            @if (!get_config('dont_display_profile_image'))
                            <div class='form-group mt-4'>
                                <label for='user_image_selected' class='col-sm-12 control-label-notes mb-2'>{{ $message_pic }}</label>
                                <div class='col-sm-12'>
                                    <span>
                                        {!! $picture !!} {!! $delete !!}
                                    </span>
                                    {!! fileSizeHidenInput() !!}
                                    <input type='file' name='userimage' size='30' id='user_image_selected'>
                                </div>
                            </div>
                            @endif

                            @if (!get_config('dont_display_profile_about_me'))
                            <div class='form-group mt-4'>
                                <label for='desc_form' class='col-sm-12 control-label-notes mb-2'>{{ trans('langProfileAboutMe') }}</label>
                                {!! $info_text_area !!}
                            </div>
                            @endif

                                    </div>
                                </div>
                            </div>
                            @endif

                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#profileVisibility"
                                            aria-expanded="false"
                                            aria-controls="profileVisibility">
                                        <span class="accordion-icon">
                                            <i class="fa-solid fa-eye"></i>
                                        </span>
                                        <span class="accordion-title">
                                            <span class="accordion-title-text">
                                                {{ trans('langProfileVisibility') }}
                                            </span>
                                            <small class="accordion-subtitle">
                                                {{ trans('langProfileVisibilityInfo') }}
                                            </small>
                                        </span>
                                    </button>
                                </h2>
                                <div id="profileVisibility" class="accordion-collapse collapse">
                                    <div class="accordion-body">
                            <div class='form-group mt-4'>
                                <div class='col-sm-12 control-label-notes mb-2'>
                                    {{ trans('langViewShow') }}
                                </div>
                                <div class='help-block mb-2'>(*) {{ trans('langShowSettingsInfo') }}</div>
                                <div class='col-sm-12'>
                                    <div class='checkbox'>
                                        <label class='label-container' aria-label="{{ trans('langViewShow') }}{{ trans('langEmail') }}" for="email_public_id">
                                            <input id="email_public_id" type='checkbox' name='email_public' value='1' {!! $email_public_selected  !!}>
                                            <span class='checkmark'></span>
                                            {{ trans('langEmail') }}
                                        </label>
                                    </div>
                                    <div class='checkbox'>
                                        <label class='label-container' aria-label="{{ trans('langViewShow') }}{{ trans('langPhone') }}" for="phone_public_id">
                                            <input id='phone_public_id' type='checkbox' name='phone_public' value='1' {!! $phone_public_selected !!}>
                                            <span class='checkmark'></span>
                                            {{ trans('langPhone') }}
                                        </label>
                                    </div>
                                    <div class='checkbox'>
                                        <label class='label-container' aria-label="{{ trans('langViewShow') }}{{ trans('langProfileImage') }}" for='pic_public_id'>
                                            <input id='pic_public_id' type='checkbox' name='pic_public' value='1' {!! $pic_public_selected !!}>
                                            <span class='checkmark'></span>
                                            {{ trans('langProfileImage') }}
                                        </label>
                                    </div>
                                </div>
                            </div>

                                    </div>
                                </div>
                            </div>

                            @php $profile_fields_form = render_profile_fields_form(array('origin' => 'edit_profile')); @endphp
                            @if (trim($profile_fields_form) !== '')
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#profileExtraFields"
                                            aria-expanded="false"
                                            aria-controls="profileExtraFields">
                                        <span class="accordion-icon">
                                            <i class="fa-solid fa-list"></i>
                                        </span>
                                        <span class="accordion-title">
                                            <span class="accordion-title-text">
                                                {{ trans('langProfileExtraFields') }}
                                            </span>
                                            <small class="accordion-subtitle">
                                                {{ trans('langProfileExtraFieldsInfo') }}
                                            </small>
                                        </span>
                                    </button>
                                </h2>
                                <div id="profileExtraFields" class="accordion-collapse collapse">
                                    <div class="accordion-body">
                            {!! $profile_fields_form !!}
                                    </div>
                                </div>
                            </div>
                            @endif

                            @if (count($allProviders) > 0 || $SecFactorProfile)
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#profileSecurity"
                                            aria-expanded="false"
                                            aria-controls="profileSecurity">
                                        <span class="accordion-icon">
                                            <i class="fa-solid fa-shield-halved"></i>
                                        </span>
                                        <span class="accordion-title">
                                            <span class="accordion-title-text">
                                                {{ trans('langProfileSecurity') }}
                                            </span>
                                            <small class="accordion-subtitle">
                                                {{ trans('langProfileSecurityInfo') }}
                                            </small>
                                        </span>
                                    </button>
                                </h2>
                                <div id="profileSecurity" class="accordion-collapse collapse">
                                    <div class="accordion-body">
                            @if (count($allProviders) > 0)
                                <div class='form-group mt-4'>
                                    <div class='col-sm-12 control-label-notes mb-2'>
                                        {{ trans('langProviderConnectWith') }}
                                    </div>
                                    <div class='col-sm-12'>
                                        <div class='row'>
                                        @foreach ($allProviders as $provider)
                                            <div class='col-2 text-center'>
                                                <img src='{{ $themeimg }}/{{ strtolower($provider) }}.png' alt="{{ trans('langLoginVia') }}"><br>{{ $provider }}<br>
                                        @if ($userProviders[strtolower($provider)])
                                            <img src='{{ $themeimg }}/tick.png' alt='{{ trans('langProviderConnectWith') }} {{ $provider }}'>
                                            <a href='{{ $sec }}?action=delete&provider={{ $provider }}'>{{ trans('langProviderDeleteConnection') }}</a>
                                        @else
                                            <a href='{{ $sec }}?action=connect&provider={{ $provider }}'>{{ trans('langProviderConnect') }}</a>
                                        @endif
                                            </div>
                                        @endforeach
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-4"></div>
                            @endif

                                {!! $SecFactorProfile !!}
                                    </div>
                                </div>
                            </div>
                            @endif

                            </div>

                            <div class="mt-3"></div>
                                {!! $SecFactorChallenge !!}
                            <div class='col-12 mt-5 d-flex justify-content-end align-items-center gap-2'>
                                <input class='btn submitAdminBtn' type='submit' name='submit' value='{{ trans('langSubmit') }}'>
                                <a href='display_profile.php' class='btn cancelAdminBtn'>{{ trans('langCancel') }}</a>
                            </div>

                        {!! generate_csrf_token_form_field() !!}
                        </fieldset>
                    </form>
                </div>
            </div>
            <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
            </div>
        </div>
    </div>
</main>
@endsection
