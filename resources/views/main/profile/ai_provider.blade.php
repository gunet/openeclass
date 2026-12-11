@extends('layouts.default')

@push('head_scripts')
    <script type='text/javascript'>
        var aiModels = {!! json_encode($models, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};

        $(document).ready(function() {
            $('#provider').on('change', function() {
                var models = aiModels[$(this).val()] || {};
                var select = $('#model').empty();
                $.each(models, function(value, label) {
                    select.append($('<option>').val(value).text(label));
                });
            });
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

                {{-- AI info --}}
                @if ($current)
                    <div class="card panelCard rounded-3 epf-panel-card px-4 py-3">
                        <h2 class="text-heading-h3 mb-3">{{ trans('langAIOperations') }}</h2>
                        <div class="d-flex flex-column gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="epf-cat-icon flex-shrink-0" style="background:#3b82f6;">
                                    <i class="fa-solid fa-robot"></i>
                                </div>
                                <span class="text-muted" style="font-size:0.9rem;">
                                   <p>
                                       <strong>{{ trans('langAIMyProvider') }}: </strong>{{ $provider_type }}&nbsp;&nbsp;
                                       <strong>{{ trans('langLanguageModel') }}: </strong>{{ $model_name }}
                                   </p>
                                   <p><strong>{{ trans('langAIServices') }}: </strong></p>
                                   @foreach ($user_ai_services as $user_ai_service)
                                        <div>{{ $user_ai_service }}</div>
                                    @endforeach
                                </span>
                            </div>
                        </div>
                    </div>
                @endif

                <div class='col-12'>
                    <div class='alert alert-info'>
                        <i class='fa-solid fa-circle-info fa-lg'></i>
                        <span>{{ trans('langAIMyProviderInfo') }}</span>
                    </div>
                </div>

                <div class='col-lg-6 col-12'>
                <div class='form-wrapper form-edit border-0 px-0'>
                    <form class='form-horizontal' role='form' method='post' action='{{ $pageUrl }}'>
                        <fieldset>
                            <legend class='mb-0' aria-label="{{ trans('langForm') }}"></legend>
                            <div class='form-group'>
                                <label for='provider' class='col-sm-12 control-label-notes'>{{ trans('langSelectAIProvider') }}</label>
                                <div class='col-sm-12'>
                                    <select id='provider' name='provider' class='form-select'>
                                        @foreach ($providerTypes as $type => $label)
                                            <option value='{{ $type }}' @if ($current and $current->provider_type == $type) selected @endif>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class='form-group mt-4'>
                                <label for='api_key' class='col-sm-12 control-label-notes'>API Key</label>
                                <div class='col-sm-12'>
                                    <input type='password' class='form-control' id='api_key' name='api_key' autocomplete='off' placeholder='API Key'>
                                    @if ($current)
                                        <div class='help-block'>{{ sprintf(trans('langAIKeySaved'), $maskedKey) }}</div>
                                    @endif
                                </div>
                            </div>

                            <div class='form-group mt-4'>
                                <label for='model' class='col-sm-12 control-label-notes'>{{ trans('langLanguageModel') }}</label>
                                <div class='col-sm-12'>
                                    <select id='model' name='model' class='form-select'>
                                        @foreach ($models[$current->provider_type ?? array_key_first($providerTypes)] as $value => $label)
                                            <option value='{{ $value }}' @if ($current and $current->model_name == $value) selected @endif>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class='form-group mt-5'>
                                <div class='col-12 d-flex justify-content-end align-items-center gap-2'>
                                    <input type='submit' class='btn submitAdminBtn' name='submit' value='{{ trans('langSubmit') }}'>
                                    @if ($current)
                                        <input type='submit' class='btn deleteAdminBtn' name='delete' value='{{ trans('langAIRemoveProvider') }}'>
                                    @endif
                                    <a href='display_profile.php' class='btn cancelAdminBtn'>{{ trans('langCancel') }}</a>
                                </div>
                            </div>
                        </fieldset>
                        {!! generate_csrf_token_form_field() !!}
                    </form>
                </div></div>

                <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                    <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
                </div>

            </div>
        </div>
    </main>
@endsection
