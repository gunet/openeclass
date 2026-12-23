@extends('layouts.default')

@push('head_styles')
    <style>
        .ai-provider-card,
        .form-wrapper.form-edit.ai-provider-form {
            border-radius: 16px;
        }
        .form-wrapper.form-edit.ai-provider-form {
            border: 1px solid #dee2e6;
        }
        .ai-provider-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            background-color: #3b82f6;
        }
        .ai-provider-icon.ai-provider-openai { background-color: #0d8a6a; }
        .ai-provider-icon.ai-provider-anthropic { background-color: #c15f3c; }
        .ai-provider-icon.ai-provider-gemini { background-color: #3367d6; }
        .ai-provider-icon i {
            color: #fff;
            font-size: .9rem;
        }
        .ai-provider-icon-lg {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            background-color: #ede9fe;
        }
        .ai-provider-icon-lg i {
            color: #7c3aed;
            font-size: 1.9rem;
        }
        button[type="submit"].deleteAdminBtn.ai-provider-remove-btn {
            width: 30px;
            min-width: 30px;
            height: 30px;
            padding: 0;
        }
        .ai-tiles {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
            gap: 12px;
        }
        .ai-tiles > div {
            position: relative;
        }
        .ai-tile {
            display: flex;
            align-items: center;
            gap: 10px;
            height: 100%;
            min-height: 56px;
            padding: 10px 14px;
            border: 1px solid rgba(128, 128, 128, .45);
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: border-color .2s, background-color .2s;
        }
        .ai-tile:hover {
            border-color: #0073E6;
        }
        input:checked + .ai-tile {
            border-color: #0073E6;
            box-shadow: inset 0 0 0 1px #0073E6;
            background-color: rgba(0, 115, 230, .08);
        }
        input:focus-visible + .ai-tile {
            outline: 2px solid #0073E6;
            outline-offset: 2px;
        }
        .ai-provider-form input[type="submit"]:disabled {
            opacity: .5;
            cursor: not-allowed;
        }
    </style>
@endpush

@push('head_scripts')
    <script type='text/javascript'>
        $(document).ready(function() {
            @if ($current)
                // Nothing to save until another model is selected
                var savedModel = $('#model').val();
                var saveButton = $('.ai-provider-form input[name=submit]').prop('disabled', true);
                $('#model').on('change', function() {
                    saveButton.prop('disabled', $(this).val() === savedModel);
                });

                $('#ai-provider-remove').on('submit', function(e) {
                    var form = this;
                    e.preventDefault();
                    $(form).find('[data-bs-toggle="tooltip"]').tooltip('hide');
                    bootbox.confirm({
                        closeButton: false,
                        title: "<div class='icon-modal-default'><i class='fa-regular fa-trash-can fa-xl Accent-200-cl'></i></div><h2 class='modal-title-default text-center mb-0'>" + {!! json_encode(trans('langAIRemoveKey'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!} + "</h2>",
                        message: "<p class='text-center'>" + {!! json_encode(trans('langAIRemoveKeyConfirm'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!} + "</p>",
                        buttons: {
                            cancel: {
                                label: {!! json_encode(trans('langCancel'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                                className: 'cancelAdminBtn position-center'
                            },
                            confirm: {
                                label: {!! json_encode(trans('langAIRemoveProvider'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                                className: 'deleteAdminBtn position-center'
                            }
                        },
                        callback: function(result) {
                            if (result) {
                                // Native submit: does not trigger this handler again
                                form.submit();
                            }
                        }
                    });
                });
            @else
                // Show only the models of the selected provider
                var aiModels = {!! json_encode($models, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
                $('.ai-provider-form input[name=provider]').on('change', function() {
                    var select = $('#model').empty();
                    $.each(aiModels[$(this).val()] || {}, function(value, label) {
                        select.append($('<option>').val(value).text(label));
                    });
                }).filter(':checked').trigger('change');
            @endif
        });
    </script>
@endpush

@section('content')
    <main id="main" class="col-12 main-section">
        <div class='{{ $container }} main-container'>
            <div class="row m-auto">

                @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                @include('layouts.partials.legend_view')

                {!! $action_bar !!}

                @include('layouts.partials.show_alert')

                <div class='col-lg-6 col-12 d-flex flex-column gap-4'>
                    @if ($current)
                        {{-- Saved provider, key and AI services --}}
                        <div class='card panelCard epf-panel-card ai-provider-card p-4'>
                            <div class='d-flex align-items-center gap-3'>
                                <span class='ai-provider-icon ai-provider-icon-lg' aria-hidden='true'><i class='fa-solid fa-robot'></i></span>
                                <div>
                                    <h2 class='text-heading-h3 mb-0'>{{ $providerTypes[$provider_type] ?? $provider_type }}</h2>
                                    <div class='text-muted'>{{ $models[$provider_type][$model_name] ?? $model_name }}</div>
                                </div>
                            </div>

                            <div class='ai-provider-key d-flex justify-content-start align-items-center gap-2 flex-wrap mt-4'>
                                <i class='fa-solid fa-key fa-2x text-warning' aria-hidden='true'></i>
                                <div>
                                    <div class='text-muted TextBold'>{{ trans('langAIKeyStored') }}</div>
                                    <div class='font-monospace'>{{ $maskedKey }}</div>
                                </div>
                                <form id='ai-provider-remove' method='post' action='{{ $pageUrl }}'>
                                    <input type='hidden' name='delete' value='1'>
                                    {!! generate_csrf_token_form_field() !!}
                                    <button type='submit' class='btn deleteAdminBtn ai-provider-remove-btn' data-bs-toggle='tooltip' data-bs-placement='bottom' title="{{ trans('langAIRemoveKey') }}" aria-label="{{ trans('langAIRemoveKey') }}">
                                        <i class='fa-regular fa-trash-can' aria-hidden='true'></i>
                                    </button>
                                </form>
                            </div>
                            <p class='text-muted mt-2 mb-0'>{{ trans('langAIRemoveKeyInfo') }}</p>

                            @if ($user_ai_services)
                                <h3 class='text-heading-h4 mt-4 mb-2'>{{ trans('langAIServices') }}</h3>
                                <ul class='list-unstyled d-flex flex-column gap-2 mb-0'>
                                    @foreach ($user_ai_services as $user_ai_service)
                                        <li><i class='fa-solid fa-circle-check fa-xl text-success me-2' aria-hidden='true'></i>{{ $user_ai_service }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif

                    @if (!$current or isset($models[$provider_type]))
                        <div class='form-wrapper form-edit ai-provider-form p-4'>
                            <form class='form-horizontal' method='post' action='{{ $pageUrl }}'>
                                @if ($current)
                                    {{-- Change the model only: an empty api_key keeps the saved one --}}
                                    <input type='hidden' name='provider' value='{{ $provider_type }}'>
                                @else
                                    <p>{{ trans('langAIMyProviderInfo') }}</p>
                                    <fieldset class='mt-4'>
                                        <legend class='control-label-notes'>{{ trans('langSelectAIProvider') }}</legend>
                                        <div class='ai-tiles'>
                                            @foreach ($providerTypes as $type => $label)
                                                <div>
                                                    <input type='radio' class='visually-hidden' id='provider-{{ $type }}' name='provider' value='{{ $type }}' @if ($type === array_key_first($providerTypes)) checked @endif>
                                                    <label class='ai-tile' for='provider-{{ $type }}'>
                                                        <span class='ai-provider-icon ai-provider-{{ $type }}' aria-hidden='true'><i class='fa-solid fa-robot'></i></span>
                                                        <span>{{ $label }}</span>
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </fieldset>

                                    <div class='form-group mt-4'>
                                        <label for='api_key' class='control-label-notes'>{{ trans('langApiKey') }}</label>
                                        <input type='password' class='form-control' id='api_key' name='api_key' autocomplete='off' placeholder="{{ trans('langApiKeyPlaceholder') }}" required>
                                    </div>
                                @endif

                                <div class='form-group @if (!$current) mt-4 @endif'>
                                    <label for='model' class='control-label-notes'>{{ trans('langLanguageModel') }}</label>
                                    <select id='model' name='model' class='form-select' @if ($current) aria-describedby='model-help' @endif>
                                        @foreach ($models[$current ? $provider_type : array_key_first($providerTypes)] as $value => $label)
                                            <option value='{{ $value }}' @if ($current and $value === $model_name) selected @endif>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @if ($current)
                                        <div id='model-help' class='help-block mt-2'>{{ trans('langAIChangeModelInfo') }}</div>
                                    @endif
                                </div>

                                <div class='d-flex justify-content-end align-items-center gap-2 mt-4'>
                                    <input type='submit' class='btn submitAdminBtn' name='submit' value='{{ trans('langSave') }}'>
                                    <a href='display_profile.php' class='btn cancelAdminBtn'>{{ trans('langCancel') }}</a>
                                </div>
                                {!! generate_csrf_token_form_field() !!}
                            </form>
                        </div>
                    @endif
                </div>

                <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                    <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
                </div>

            </div>
        </div>
    </main>
@endsection
