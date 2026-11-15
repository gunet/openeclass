@extends('layouts.default')

@section('content')

    <main id="main" class="col-12 main-section">
        <div class='{{ $container }} main-container'>
            <div class="row m-auto">

                @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                @include('layouts.partials.legend_view')

                @include('layouts.partials.show_alert')

                @if ($serviceAccountsDisabled)
                    <div class='col-12'>
                        <div class='alert alert-danger'>
                            <i class='fa-solid fa-circle-xmark fa-lg'></i>
                            <span>{{ trans('langChatbotServiceAccountsDisabled') }}
                                <a href='extapp.php'>{{ trans('langExtAppConfig') }}</a>.</span>
                        </div>
                    </div>
                @endif

                @if (isset($_GET['add_provider']) || isset($_GET['edit_provider']))
                    <div class='col-lg-6 col-12'>
                        <div class='form-wrapper form-edit border-0 px-0'>
                            <form class='form-horizontal' action='{{ $_SERVER['SCRIPT_NAME'] }}' method='post'>
                                @if (isset($existingConfig->id))
                                    <input type="hidden" name="provider_id" value="{{ $existingConfig->id }}">
                                @endif

                                <div class='form-group'>
                                    <label for="dropdown" class="form-label">{{ trans('langSelectAIProvider') }}</label>
                                    <select id='dropdownprovider' name='provider' class='form-select'>
                                        @foreach ($dropdownOptions as $option)
                                            <option value='{{ $option['value'] }}' @if (isset($existingConfig->provider_type) && ($existingConfig->provider_type == $option['value'] || ($existingConfig->provider_type == 'custom' && $option['value'] == 'other') || ($existingConfig->provider_type == 'other' && $option['value'] == 'custom'))) selected @endif> {{ ($option['label']) }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class='form-group mt-4'>
                                    <label for="api_key" class="form-label">API Key</label>
                                    <input type="password" id="api_key" name="api_key" class="form-control" placeholder="Enter API key" autocomplete="off">
                                    @if (isset($maskedKey))
                                        <div class='help-block'>{{ sprintf(trans('langAIKeySaved'), $maskedKey) }}</div>
                                    @endif
                                </div>

                                <div id='modelDropdownContainer' class='form-group mt-4 @if (isset($existingConfig->provider_type) && in_array($existingConfig->provider_type, ['custom', 'other'])) d-none @endif'>
                                    <label for="modelDropdown" class="form-label">{{ trans('langLanguageModel') }}</label>
                                    <select id="modelDropdown" name="model" class="form-select">
                                        <option value="{{ $currentModelName }}">{{ $currentModelName }}</option>
                                    </select>
                                </div>

                                <div class='form-group mt-4'>
                                    <button type="button" id="testConnectionBtn" class="btn submitAdminBtn">
                                        <i class="fa fa-plug"></i> {{ trans('langTestConnection') }}
                                    </button>
                                </div>

                                <div id="connectionStatus" class="mt-2"></div>

                                <div id="otherFields" class="mt-4 @if (!isset($existingConfig->provider_type) || !in_array($existingConfig->provider_type, ['custom', 'other'])) d-none @endif">
                                    <div class='form-group'>
                                        <label for="apiType" class="form-label">API Type</label>
                                        <select id="apiType" name="api_type" class="form-control">
                                            <option value="openai_chat">OpenAI Chat Completions Compatible</option>
                                        </select>
                                    </div>

                                    <div class='form-group mt-3'>
                                        <label for="endpointUrl" class="form-label">Endpoint URL</label>
                                        <input type="text" id="endpointUrl" name="endpoint_url" class="form-control" placeholder="Enter custom API URL" value="@if (isset($existingConfig->endpoint_url)){{ $existingConfig->endpoint_url }}@endif">
                                    </div>

                                    <div class='form-group mt-3'>
                                        <label for="modelName" class="form-label">{{ trans('langLanguageModelName') }}</label>
                                        <input type="text" id="modelName" name="model_name" class="form-control" placeholder="{{ trans('langLanguageModelName') }}" value="@if (isset($existingConfig->model_name) && in_array($existingConfig->provider_type, ['custom', 'other'])){{ $existingConfig->model_name }}@endif">
                                    </div>
                                </div>

                                <div class='form-group mt-4'>
                                    <label class='form-label'>{{ trans('langFaculties') }}&nbsp;&nbsp;
                                        <span class='fa fa-info-circle' data-bs-toggle='tooltip' data-bs-placement='right' title='{{ trans('langAIProviderFacultiesInfo') }}'></span></label>
                                    {!! $pickerHtml !!}
                                </div>

                                <div class='form-group mt-4'>
                                    <div class='col-sm-offset-2 col-sm-10'>
                                        <div class='checkbox'>
                                            <label class='label-container' aria-label='{{ trans('langSettingSelect') }}'>
                                                <input type='checkbox' name='ai_enabled' @if (isset($existingConfig->enabled) and $existingConfig->enabled == '1') value='1' checked @else value='0' @endif>
                                                <span class='checkmark'></span>{{ trans('langCEnabled') }}</label>
                                        </div>
                                    </div>
                                </div>

                                <div class='form-group mt-5'>
                                    <div class='col-12 d-flex justify-content-end align-items-center'>

                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'submitAdminBtn',
                                                'text' => trans('langSubmit'),
                                                'name' => 'submit_provider',
                                                'value'=> trans('langSubmit')
                                            )
                                        )) !!}

                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'cancelAdminBtn ms-1',
                                                'href' => "aimoduleconf.php"
                                            )
                                        )) !!}

                                    </div>
                                </div>
                                {!! generate_csrf_token_form_field() !!}
                            </form>
                        </div>
                    </div>

                    <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                        <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
                    </div>
                @elseif (isset($_GET['add_service']) || isset($_GET['edit_service']))
                    <div class='col-lg-9 col-12'>
                        {{-- Standard AI service form --}}
                        <div id='standard-service-form' class='form-wrapper form-edit border-0 px-0'>
                            <form class='form-horizontal' action='{{ $_SERVER['SCRIPT_NAME'] }}' method='post'>
                                @if (isset($_GET['edit_service']))
                                    <input type="hidden" name="ai_service_id" value="{{ $_GET['edit_service'] }}">
                                @endif
                                <div class='form-group'>
                                    <label for="dropdown" class="form-label">{{ trans('langAIService') }}</label>
                                    <select name='module' class='form-select' id="module">
                                        @foreach ($ai_services as $value => $label)
                                            <option value='{{ $value }}' @if ((isset($ai_service) and $ai_service == $value) || (isset($_GET['module']) && $_GET['module'] == $value)) selected @endif> {{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div id='standard-fields'>
                                    <div class='form-group mt-4'>
                                        <label for="modelDropdown" class="form-label">{{ trans('langProvider') }} - {{ trans('langLanguageModel') }}</label>
                                        <select name="provider_model" id="provider_model" class="form-select">
                                            @foreach ($provider_model_data as $id => $name)
                                                <option value='{{ $id }}' @if (isset($ai_provider_id) and $ai_provider_id == $id) selected @endif> {{ $name }}</option>
                                             @endforeach
                                        </select>
                                    </div>

                                    <div class='form-group mt-4' id='courses-list'>
                                        <label for='select-courses' class='col-12 control-label-notes'>{{ trans('langUseOfService') }}&nbsp;&nbsp;
                                        <span class='fa fa-info-circle' data-bs-toggle='tooltip' data-bs-placement='right' title='{{ trans('langUseOfServiceInfo') }}'></span></label>
                                        <div class='col-12'>
                                            <select id='select-courses' class='form-control' name='ai_courses[]' multiple>
                                                {!! $courses_content !!}
                                            </select>
                                        </div>
                                    </div>

                                    <div class='form-group mt-5'>
                                        <div class='col-12 d-flex justify-content-end align-items-center'>
                                            {!! form_buttons(array(
                                                array(
                                                    'class' => 'submitAdminBtn',
                                                    'text' => trans('langSubmit'),
                                                    'name' => 'submit_service',
                                                    'value'=> trans('langSubmit')
                                                )
                                            )) !!}
                                            {!! form_buttons(array(
                                                array(
                                                    'class' => 'cancelAdminBtn ms-1',
                                                    'href' => "aimoduleconf.php"
                                                )
                                            )) !!}
                                        </div>
                                    </div>
                                </div>
                                {!! generate_csrf_token_form_field() !!}
                            </form>
                        </div>

                    </div>

                    <div class='col-lg-3 col-12 d-none d-md-none d-lg-block text-end'>
                        <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
                    </div>

                @elseif (isset($_GET['assistant']))
                    <div class='col-lg-6 col-12'>
                        <div class='form-wrapper form-edit border-0 px-0'>
                            <form class='form-horizontal' action='{{ $_SERVER['SCRIPT_NAME'] }}' method='post'>
                                <input type='hidden' name='chatbot_module' value='{{ $assistant_module }}'>
                                <div class='form-group'>
                                    <label for="chatbot_api_host" class="form-label">{{ trans('langChatbotApiHost') }}</label>
                                    <input type="text" id="chatbot_api_host" name="chatbot_api_host" class="form-control" placeholder="https://..." value="{{ $assistant_api_host }}">
                                </div>
                                <div class='form-group mt-4'>
                                    <label for="chatbot_bot_id" class="form-label">{{ trans('langChatbotBotId') }}</label>
                                    <input type="text" id="chatbot_bot_id" name="chatbot_bot_id" class="form-control" value="{{ $assistant_bot_id }}">
                                </div>
                                <div class='form-group mt-4'>
                                    <label for="chatbot_public_key" class="form-label">{{ trans('langChatbotPublicKey') }}</label>
                                    <input type="text" id="chatbot_public_key" name="chatbot_public_key" class="form-control" placeholder="pk_..." value="{{ $assistant_public_key }}">
                                </div>
                                <div class='help-block mt-3'>{{ trans('langChatbotSettingsHelp') }}</div>
                                <div class='form-group mt-5'>
                                    <div class='col-12 d-flex justify-content-end align-items-center'>
                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'submitAdminBtn',
                                                'text' => trans('langSubmit'),
                                                'name' => 'submit_chatbot',
                                                'value'=> trans('langSubmit')
                                            )
                                        )) !!}
                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'cancelAdminBtn ms-1',
                                                'href' => "aimoduleconf.php"
                                            )
                                        )) !!}
                                    </div>
                                </div>
                                {!! generate_csrf_token_form_field() !!}
                            </form>
                        </div>
                    </div>
                    <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                        <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
                    </div>
                @elseif (isset($_GET['generate_key']))
                    <div class='col-lg-6 col-12'>
                        <div class='form-wrapper form-edit border-0 px-0'>

                            @if (!empty($key_module_name))
                                <h3 class='text-heading-h4 mb-3'>{{ $key_module_name }}</h3>
                            @endif

                            @if (!empty($generated_key))
                                <div class='alert alert-warning'>
                                    <i class='fa fa-key'></i> <strong>{{ trans('langChatbotServiceKeyGenerated') }}</strong>
                                    <div class='mt-3'>
                                        <textarea class='form-control' rows='4' readonly onclick='this.select()'>{{ $generated_key }}</textarea>
                                    </div>
                                    <small class='text-muted mt-2 d-block'>{{ trans('langChatbotServiceKeyHelp') }}</small>
                                </div>
                                <div class='mt-4 d-flex justify-content-end'>
                                    <a href='aimoduleconf.php' class='btn submitAdminBtn'>OK</a>
                                </div>
                            @elseif (!empty($key_exists))
                                <div class='alert alert-info'>
                                    <i class='fa fa-check-circle'></i> {{ trans('langChatbotServiceKeyExists') }}
                                </div>
                                <form method='post' action='{{ $_SERVER['SCRIPT_NAME'] }}'>
                                    <input type='hidden' name='key_module' value='{{ $key_module }}'>
                                    <p>{{ trans('langChatbotRegenerateConfirm') }}</p>
                                    <div class='d-flex justify-content-end align-items-center gap-2'>
                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'submitAdminBtn',
                                                'text' => trans('langChatbotRegenerateKey'),
                                                'name' => 'regenerate_service_key',
                                                'value' => '1'
                                            )
                                        )) !!}
                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'cancelAdminBtn ms-1',
                                                'href' => 'aimoduleconf.php'
                                            )
                                        )) !!}
                                    </div>
                                    {!! generate_csrf_token_form_field() !!}
                                </form>
                            @else
                                <form method='post' action='{{ $_SERVER['SCRIPT_NAME'] }}'>
                                    <input type='hidden' name='key_module' value='{{ $key_module }}'>
                                    <p>{{ trans('langChatbotServiceKeyHelp') }}</p>
                                    <div class='d-flex justify-content-end align-items-center gap-2'>
                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'submitAdminBtn',
                                                'text' => trans('langChatbotServiceKey'),
                                                'name' => 'generate_service_key',
                                                'value' => '1'
                                            )
                                        )) !!}
                                        {!! form_buttons(array(
                                            array(
                                                'class' => 'cancelAdminBtn ms-1',
                                                'href' => 'aimoduleconf.php'
                                            )
                                        )) !!}
                                    </div>
                                    {!! generate_csrf_token_form_field() !!}
                                </form>
                            @endif

                        </div>
                    </div>

                    <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                        <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
                    </div>
                @else
                {{-- list of AI providers --}}
                    <h2 class='text-heading-h3'>
                        {{ trans('langProviders') }}
                        <a href="{{ $_SERVER['SCRIPT_NAME'] }}?add_provider">
                            <span class="fa-solid fa-circle-plus fa-lg" title="{{ trans('langAddProvider') }}" data-bs-original-title="{{ trans('langAddProvider') }}" data-bs-toggle="tooltip" data-bs-placement="top"></span>
                        </a>
                    </h2>
                    <div class='table-responsive'>
                        <table class='table-default'>
                            <thead>
                                <tr class='list-header'>
                                    <th>{{ trans('langProvider') }}</th>
                                    <th>{{ trans('langLanguageModel') }}</th>
                                    <th>{{ trans('langFaculties') }}</th>
                                    <th>{{ trans('langCEnabled') }}</th>
                                    <th class='text-end' aria-label='{{ trans('langSettingSelect') }}'><i class='fa-solid fa-gears'></i></th>
                                </tr>
                            </thead>

                            @foreach ($q as $row)
                                <tr @if (!$row->enabled) class='not_visible' @endif>
                                    <td>{{ $row->name }}</td>
                                    <td>{{ $row->model_name }}</td>
                                    <td>
                                        @if (isset($provider_departments[$row->id]))
                                            {!! implode('<br>', $provider_departments[$row->id]) !!}
                                        @else
                                            {{ trans('langAllFacultes') }}
                                        @endif
                                    </td>
                                    <td>{{ ($row->enabled)? trans('langYes') : trans('langNo') }}</td>
                                    <td class='option-btn-cell text-end'>
                                        {!!
                                            action_button(array(
                                                array('title' => trans('langEditChange'),
                                                      'url' => "$_SERVER[SCRIPT_NAME]?edit_provider=$row->id",
                                                      'icon' => 'fa-edit'),
                                                array('title' => trans('langDelete'),
                                                      'url' => "$_SERVER[SCRIPT_NAME]?delete_provider=$row->id&" . generate_csrf_token_link_parameter() ,
                                                      'icon' => 'fa-times',
                                                      'class' => 'delete',
                                                      'confirm' => trans('langConfirmDelete'))))
                                        !!}
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    </div>




                    {{-- list of AI modules --}}
                    <h2 class='text-heading-h3 mt-4'>
                        {{ trans('langAIServices') }}
                        <a href="{{ $_SERVER['SCRIPT_NAME'] }}?add_service">
                            <span class="fa-solid fa-circle-plus fa-lg" title="{{ trans('langAssignAIToModule') }}" data-bs-original-title="{{ trans('langAssignAIToModule') }}" data-bs-toggle="tooltip" data-bs-placement="top"></span>
                        </a>
                    </h2>
                    <div class='table-responsive'>
                        <table class='table-default'>
                            <thead>
                            <tr class='list-header'>
                                <th>{{ trans('langAIService') }} / {{ trans('langProvider') }}</th>
                                <th>{{ trans('langLanguageModel') }}</th>
                                <th>{{ trans('langGradebookActivityWeightLeft') }}</th>
                                <th class='text-end' aria-label='{{ trans('langSettingSelect') }}'><i class='fa-solid fa-gears'></i></th>
                            </tr>
                            </thead>

                            @foreach ($ai_service_groups as $group)
                                @php $assistant = $group['assistant']; $module_id = $group['module_id']; @endphp
                                <tr>
                                    <td colspan='3'>
                                        <strong>{{ $group['name'] }}</strong>
                                        @if ($assistant)
                                            <span class='small-text ms-2'>
                                                @if ($assistant['host'] === '')
                                                    {{ trans('langChatbotNotSetUp') }}
                                                @else
                                                    {{ $assistant['host'] }} &middot;
                                                    @if ($assistant['key_issued'])
                                                        {{ trans('langChatbotKeyIssued') }} {{ format_locale_date(strtotime($assistant['key_issued']), 'short') }}
                                                    @else
                                                        {{ trans('langChatbotNoKey') }}
                                                    @endif
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                    <td class='option-btn-cell text-end'>
                                        @if ($assistant)
                                            {!!
                                                action_button(array_filter(array(
                                                    array('title' => trans('langChatbotSettings'),
                                                          'url' => "$_SERVER[SCRIPT_NAME]?assistant=$module_id",
                                                          'icon' => 'fa-pencil',
                                                          'level' => 'primary'),
                                                    $assistant['host'] !== '' ? array(
                                                        'title' => trans('langChatbotServiceKey'),
                                                        'url' => "$_SERVER[SCRIPT_NAME]?generate_key=$module_id",
                                                        'icon' => 'fa-key',
                                                        'level' => 'primary') : null,
                                                    array(
                                                        'title' => trans('langChatbotAddProvider'),
                                                        'url' => "$_SERVER[SCRIPT_NAME]?add_service&module=$module_id",
                                                        'icon' => 'fa-plus'),
                                                    ($module_id == AI_MODULE_CHATBOT_COURSE && $assistant['host'] !== '') ? array(
                                                        'title' => trans('langChatbotWebhookTest'),
                                                        'url' => "$_SERVER[SCRIPT_NAME]?test_webhook&" . generate_csrf_token_link_parameter(),
                                                        'icon' => 'fa-plug') : null,
                                                    $assistant['host'] !== '' ? array(
                                                        'title' => trans('langChatbotRemove'),
                                                        'url' => "$_SERVER[SCRIPT_NAME]?delete_assistant=$module_id&" . generate_csrf_token_link_parameter(),
                                                        'icon' => 'fa-times',
                                                        'class' => 'delete',
                                                        'confirm' => trans('langChatbotRemoveConfirm')) : null
                                                )))
                                            !!}
                                        @endif
                                    </td>
                                </tr>
                                @if ($assistant && !$group['rows'])
                                    <tr>
                                        <td colspan='4' class='ps-4 small-text'>{{ trans('langChatbotNoProvider') }}</td>
                                    </tr>
                                @endif
                                @foreach ($group['rows'] as $row)
                                    <tr @if ($row['enabled'] == 0) class="not_visible" @endif>
                                        <td class='ps-4'>{{ $row['name'] }}</td>
                                        <td>{{ $row['model_name'] }}</td>
                                        <td>
                                            @if (in_array((int) $module_id, [AI_MODULE_CREATE_COURSE, AI_MODULE_THEME_CREATOR, AI_MODULE_CHATBOT_HOMEPAGE]))
                                                &nbsp;
                                            @elseif ($row['all_courses'] == 1)
                                                {{ trans('langToAllCourses') }}
                                            @else
                                                {{ $row['course_titles'] }}
                                            @endif
                                        </td>
                                        <td class='option-btn-cell text-end'>
                                            {!!
                                                action_button(array(
                                                    array('title' => trans('langEdit'),
                                                          'url' => "$_SERVER[SCRIPT_NAME]?edit_service=$row[id]",
                                                          'icon' => 'fa-edit'),
                                                    array('title' => trans('langDelete'),
                                                          'url' => "$_SERVER[SCRIPT_NAME]?delete_service=$row[id]&" . generate_csrf_token_link_parameter(),
                                                          'icon' => 'fa-times',
                                                          'class' => 'delete',
                                                          'confirm' => trans('langConfirmDelete'))
                                                ))
                                            !!}
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </table>

                    </div>

                    {{-- users' own API keys --}}
                    <h2 class='text-heading-h3 mt-4'>{{ trans('langAIUserKeys') }}</h2>
                    <div class='col-12'>
                        <div class='form-wrapper form-edit border-0 px-0'>
                            <form class='form-horizontal' action='{{ $_SERVER['SCRIPT_NAME'] }}' method='post'>
                                <div class='form-group'>
                                    <div class='checkbox'>
                                        <label class='label-container' aria-label='{{ trans('langSettingSelect') }}'>
                                            <input type='checkbox' name='ai_user_keys' value='1' @if ($ai_user_keys) checked @endif>
                                            <span class='checkmark'></span>{{ trans('langAIAllowUserKeys') }}</label>
                                    </div>
                                    <div class='help-block'>{{ trans('langAIAllowUserKeysInfo') }}</div>
                                </div>
                                <div class='form-group mt-3'>
                                    {!! form_buttons(array(
                                        array(
                                            'class' => 'submitAdminBtn',
                                            'text' => trans('langSubmit'),
                                            'name' => 'submit_user_keys',
                                            'value'=> trans('langSubmit')
                                        )
                                    )) !!}
                                </div>
                                {!! generate_csrf_token_form_field() !!}
                            </form>
                        </div>
                    </div>
                @endif

            </div>
        </div>
    </main>

    <script type='text/javascript'>
        function doSelectedCourses() {
            let selectedVals = $('#select-courses').val();
            let i = 0;
            let csvSelection = '';

            // comma separate selection and update field
            while (i < selectedVals.length) {
                if (csvSelection.length > 0) {
                    csvSelection = csvSelection.concat(',', selectedVals[i]);
                } else {
                    csvSelection = csvSelection.concat(selectedVals[i]);
                }
                i++;
            }
            $('#enabled-courses').val(csvSelection);

            // remove 'all courses' selection when selected other courses
            if (selectedVals.length > 1) {
                let index = selectedVals.indexOf('0');
                if (index > -1) {
                    selectedVals.splice(index, 1);
                    $('#select-courses').val(selectedVals).trigger('change');
                }
            }
            // restore all courses selections when deselected other courses -- but
            // not for the course assistant, whose courses are what its API key can
            // reach: an empty choice stays empty, and the server refuses it
            if (selectedVals.length <= 0 && $('#module').val() != '{{ AI_MODULE_CHATBOT_COURSE }}') {
                selectedVals.push(0);
                $('#select-courses').val(selectedVals).trigger('change');
            }
        }

        // Function to load models for a given provider
        function loadModels(provider) {
            if (provider) {
                $('#modelDropdown').empty().append('<option value=\"\">Loading...</option>');

                $.ajax({
                    url: 'aigetmodels.php',
                    method: 'POST',
                    data: { provider: provider, api_key: $('#api_key').val().trim() },
                    success: function (response) {
                        //console.log('Server Response:', response);
                        if (response && response.success && typeof response.models === 'object') {
                            $('#modelDropdown').empty().append('<option value=\"\">{{ trans('langSelectLanguageModel') }}</option>');

                            // Keep the saved model selectable even if it is no longer listed, so saving doesn't blank it
                            var savedModel = {!! json_encode($currentModelName ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
                            var savedProvider = {!! json_encode($existingConfig->provider_type ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
                            if (savedModel && provider === savedProvider && !(savedModel in response.models)) {
                                $('#modelDropdown').append($('<option>').val(savedModel).text(savedModel).prop('selected', true));
                            }
                            Object.entries(response.models).forEach(function ([key, label]) {
                                var selected = '';
                                if (key === '{{ $currentModelName }}') {
                                    selected = ' selected';
                                }
                                $('#modelDropdown').append($('<option>').val(key).text(label).prop('selected', selected !== ''));
                            });
                            if (response.live_error) {
                                $('#connectionStatus').html($('<div class=\"alert alert-warning\">').text(response.live_error));
                            } else {
                                $('#connectionStatus').empty();
                            }
                        } else if (response && response.error) {
                            $('#modelDropdown').empty().append('<option value=\"\">' + response.error + '</option>');
                        } else {
                            $('#modelDropdown').empty().append('<option value=\"\">{{ trans('langNoLangModels') }}</option>');
                        }
                    },
                    error: function () {
                        $('#modelDropdown').empty().append('<option value=\"\">Error loading models</option>');
                    }
                });
            } else {
                $('#modelDropdown').empty().append('<option value=\"\">Select a model</option>');
            }
        }

        $(document).ready(function () {

            // Load models for existing provider on page load
            var selectedProvider = $('#dropdownprovider').val();
            if (selectedProvider && selectedProvider !== 'other' && selectedProvider !== 'custom') {
                loadModels(selectedProvider);
            } else if (selectedProvider === 'other' || selectedProvider === 'custom') {
                $('#modelDropdownContainer').addClass('d-none');
                $('#otherFields').removeClass('d-none');
            }

            // Reload the model list for the key that was typed in
            $('#api_key').on('change', function () {
                const provider = $('#dropdownprovider').val();
                if (provider && provider !== 'other' && provider !== 'custom') {
                    loadModels(provider);
                }
            });

            // Handle provider dropdown change
            $('#dropdownprovider').on('change', function () {
                const provider = $(this).val();

                if (provider === 'other' || provider === 'custom') {
                    $('#modelDropdownContainer').addClass('d-none');
                    $('#otherFields').removeClass('d-none');
                } else {
                    $('#modelDropdownContainer').removeClass('d-none');
                    $('#otherFields').addClass('d-none');
                }

                if (provider && provider !== 'other' && provider !== 'custom') {
                    loadModels(provider);
                }
            });

            var assistantModules = @json($assistant_modules ?? []);

            $('#module').change(function () {
                var val = parseInt($(this).val());
                // The course assistant's courses are never preselected: the server
                // renders its form without them, keeping the provider chosen so far
                @if (isset($_GET['add_service']) || isset($_GET['edit_service']))
                    if (val == {{ AI_MODULE_CHATBOT_COURSE }} && !{{ !empty($course_assistant_ready) ? 'true' : 'false' }}) {
                        window.location = '{{ $_SERVER['SCRIPT_NAME'] }}?{{ isset($_GET['edit_service']) ? 'edit_service=' . intval($_GET['edit_service']) : 'add_service' }}&module={{ AI_MODULE_CHATBOT_COURSE }}&provider=' + encodeURIComponent($('#provider_model').val() || '');
                        return;
                    }
                @endif
                // Course creation, the theme creator and the homepage assistant are not used inside a course
                if (val == {{ AI_MODULE_CREATE_COURSE }} || val == {{ AI_MODULE_THEME_CREATOR }} || val == {{ AI_MODULE_CHATBOT_HOMEPAGE }}) {
                    $('#courses-list').hide();
                } else {
                    $('#courses-list').show();
                }
                // An assistant's requests come from no user, so users' own keys (0) cannot serve it
                var assistant = assistantModules.indexOf(val) !== -1;
                var ownKeys = $('#provider_model option[value="0"]');
                ownKeys.prop('disabled', assistant).prop('hidden', assistant);
                if (assistant && $('#provider_model').val() === '0') {
                    $('#provider_model').val($('#provider_model option:not([value="0"])').first().val() || '0');
                }
            }).change();

            // Handle test connection button
            $('#testConnectionBtn').on('click', function() {
                const btn = $(this);
                const originalText = btn.text();
                const apiKey = $('#api_key').val();
                const provider = $('#dropdownprovider').val();
                const model = (provider === 'other' || provider === 'custom') ? $('#modelName').val() : $('#modelDropdown').val();
                const endpointUrl = $('#endpointUrl').val();
                // With no key typed, an existing provider is tested with its saved key
                const providerId = $('input[name=provider_id]').val();

                if (!apiKey && !providerId) {
                    $('#connectionStatus').html('<div class=\"alert alert-warning\">Please enter an API key first</div>');
                    return;
                }

                if (!provider) {
                    $('#connectionStatus').html('<div class=\"alert alert-warning\">Please select a provider first</div>');
                    return;
                }

                // Show loading state
                btn.prop('disabled', true).text('Testing...');
                $('#connectionStatus').html('<div class=\"alert alert-info\">Testing connection...</div>');

                $.ajax({
                    url: 'aitestconnection.php',
                    method: 'POST',
                    data: {
                        provider_type: provider,
                        api_key: apiKey,
                        provider_id: providerId,
                        model_name: model,
                        endpoint_url: endpointUrl
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#connectionStatus').html('<div class=\"alert alert-success\"><i class=\"fa fa-check\"></i> ' + response.message + '</div>');
                        } else {
                            $('#connectionStatus').html('<div class=\"alert alert-danger\"><i class=\"fa fa-times\"></i> ' + response.message + '</div>');
                        }
                    },
                    error: function() {
                        $('#connectionStatus').html('<div class=\"alert alert-danger\"><i class=\"fa fa-times\"></i> Connection test failed</div>');
                    },
                    complete: function() {
                        btn.prop('disabled', false).text(originalText);
                    }
                });
            });

            slimSelectFun (
                    '#select-courses',
                    '{{ js_escape(trans('langSearch')) }}',
                    '{{ js_escape(trans('langWelcomeSelect')) }}',
                    '{{ js_escape(trans('langSelectAll')) }}',
                    '{{ js_escape(trans('langListChoices')) }}'
                );
            $('#selectAll').click(function(e) {
                e.preventDefault();
                let stringVal = [];
                $('#select-courses').find('option').each(function(){
                    if ($(this).val() != 0) {
                        stringVal.push($(this).val());
                    }
                });
                $('#select-courses').val(stringVal).trigger('change');
            });
            $('#removeAll').click(function(e) {
                e.preventDefault();
                let stringVal = [];
                stringVal.push(0);
                $('#select-courses').val(stringVal).trigger('change');
            });
            $('#select-courses').change(function(e) {
                doSelectedCourses();
            });
            doSelectedCourses();

        });

    </script>

@endsection
