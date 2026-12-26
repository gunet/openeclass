@extends('layouts.default')

@push('head_scripts')
<script>
$(function() {
    $('#expires_at').datetimepicker({
        format: 'dd-mm-yyyy hh:ii',
        pickerPosition: 'bottom-right',
        language: '{{ js_escape($language) }}',
        minuteStep: 10,
        autoclose: true
    });

    slimSelectFun(
        '#courses',
        '{{ js_escape(trans('langSearch')) }}',
        '{{ js_escape(trans('langWelcomeSelect')) }}',
        '{{ js_escape(trans('langSelectAll')) }}',
        '{{ js_escape(trans('langListChoices')) }}'
    );
    // "All courses" (0) and specific courses exclude each other: drop 0 once a
    // course is chosen, and bring it back when none is left.
    $('#courses').change(function() {
        let vals = $(this).val() || [];
        if (vals.length > 1 && vals.indexOf('0') > -1) {
            vals.splice(vals.indexOf('0'), 1);
            $(this).val(vals).trigger('change');
        } else if (vals.length === 0) {
            $(this).val(['0']).trigger('change');
        }
    });
});
</script>
@endpush

@section('content')

<div class="col-12 main-section">
<div class='{{ $container }} main-container'>
        <div class="row m-auto">

                    @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                    @include('layouts.partials.legend_view')

                    {!! $action_bar !!}

                    @include('layouts.partials.show_alert')

                    <div class="d-lg-flex gap-4 mt-4">
                        <div class="flex-grow-1">
                            <div class="form-wrapper form-edit border-0 px-0">
                                <form class="form-horizontal" role="form" action="{{ $formAction }}" method="post">
                                    <fieldset>
                                        <legend class="mb-0" aria-label="{{ trans('langForm') }}"></legend>

                                        <div class="form-group">
                                            <label for="name" class="col-sm-12 control-label-notes">
                                                {{ trans('langApiServiceAccountName') }}
                                                <span class="asterisk Accent-200-cl">(*)</span>
                                            </label>
                                            <div class="col-sm-12">
                                                <input class="form-control" type="text" name="name" id="name" maxlength="255"
                                                       value="{{ $values['name'] }}" required>
                                            </div>
                                        </div>

                                        <div class="form-group mt-4">
                                            <label for="description" class="col-sm-12 control-label-notes">{{ trans('langDescription') }}</label>
                                            <div class="col-sm-12">
                                                <textarea class="form-control" name="description" id="description" rows="3">{{ $values['description'] }}</textarea>
                                            </div>
                                        </div>

                                        @if ($account && $account->managed_by !== null)
                                        <div class="form-group mt-4">
                                            <div class="col-sm-12">
                                                <div class="alert alert-info">
                                                    <i class="fa-solid fa-circle-info fa-lg"></i>
                                                    <span>{{ trans('langApiServiceAccountManaged') }}</span>
                                                </div>
                                            </div>
                                        </div>
                                        @else
                                        <div class="form-group mt-4">
                                            <div class="col-sm-12 control-label-notes">
                                                {{ trans('langApiServiceAccountScopes') }}
                                                <span class="asterisk Accent-200-cl">(*)</span>
                                            </div>
                                            <div class="col-sm-12 help-block">{{ trans('langApiServiceAccountScopesHelp') }}</div>
                                            @if ($account)
                                                <div class="col-sm-12">
                                                    <div class="alert alert-warning mt-2">
                                                        <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                                                        <span>{{ trans('langApiServiceAccountScopeChangeWarning') }}</span>
                                                    </div>
                                                </div>
                                            @endif
                                            <div class="row mt-2">
                                                @foreach ($scopeGroups as $prefix => $group)
                                                    <div class="col-12 mb-3">
                                                        <div class="fw-bold mb-2">{{ $group['label'] }}</div>
                                                        @foreach ($group['scopes'] as $scope => $label)
                                                            <div class="checkbox mb-1">
                                                                <label class="label-container" aria-label="{{ $label }}">
                                                                    <input type="checkbox" name="scopes[]" value="{{ $scope }}"
                                                                           @if (in_array($scope, $values['scopes'], true)) checked @endif>
                                                                    <span class="checkmark"></span>
                                                                    {{ $label }} <code class="small-text text-nowrap">{{ $scope }}</code>
                                                                </label>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>

                                        <div class="form-group mt-4">
                                            <label for="courses" class="col-sm-12 control-label-notes">{{ trans('langApiServiceAccountCourses') }}</label>
                                            <div class="col-sm-12">
                                                <select id="courses" class="form-control" name="courses[]" multiple>
                                                    <option value="0" @if ($values['all_courses'] && !$values['courses']) selected @endif>{{ trans('langToAllCourses') }}</option>
                                                    @foreach ($courseOptions as $course)
                                                        <option value="{{ $course->id }}" @if (in_array((int) $course->id, $values['courses'], true)) selected @endif>{{ $course->title }} ({{ $course->code }})</option>
                                                    @endforeach
                                                </select>
                                                <div class="help-block">{{ trans('langApiServiceAccountCoursesHelp') }}</div>
                                            </div>
                                        </div>

                                        @endif

                                        <div class="form-group mt-4">
                                            <label for="allowed_ips" class="col-sm-12 control-label-notes">{{ trans('langApiServiceAccountAllowedIps') }}</label>
                                            <div class="col-sm-12">
                                                <input class="form-control" type="text" name="allowed_ips" id="allowed_ips"
                                                       value="{{ $values['allowed_ips'] }}" placeholder="203.0.113.10 198.51.100.0/24">
                                                <div class="help-block">{{ trans('langApiServiceAccountAllowedIpsHelp') }}</div>
                                            </div>
                                        </div>

                                        <div class="form-group mt-4">
                                            <label for="expires_at" class="col-sm-12 control-label-notes">{{ trans('langExpirationDate') }}</label>
                                            <div class="col-sm-12">
                                                <div class="input-group">
                                                    <span class="add-on input-group-text h-40px bg-input-default input-border-color border-end-0">
                                                        <i class="fa-regular fa-calendar"></i>
                                                    </span>
                                                    <input class="form-control mt-0 border-start-0" type="text" name="expires_at" id="expires_at"
                                                           value="{{ $values['expires_at'] }}" autocomplete="off">
                                                </div>
                                                <div class="help-block">{{ trans('langApiServiceAccountExpiresHelp') }}</div>
                                            </div>
                                        </div>

                                        @if ($account)
                                            <div class="form-group mt-4">
                                                <div class="col-sm-12">
                                                    <div class="checkbox">
                                                        <label class="label-container" aria-label="{{ trans('langApiServiceAccountActive') }}">
                                                            <input type="checkbox" name="enabled" value="1" @if ($values['enabled']) checked @endif>
                                                            <span class="checkmark"></span>
                                                            {{ trans('langApiServiceAccountActive') }}
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        <div class="form-group mt-5">
                                            <div class="col-12 d-flex justify-content-end align-items-center gap-2 flex-wrap">
                                                <input class="btn submitAdminBtn" type="submit" value="{{ $account ? trans('langSave') : trans('langCreate') }}">
                                                <a href="{{ $_SERVER['SCRIPT_NAME'] }}" class="btn cancelAdminBtn">{{ trans('langCancel') }}</a>
                                            </div>
                                        </div>
                                    </fieldset>
                                    {!! generate_csrf_token_form_field() !!}
                                </form>
                            </div>
                        </div>
                        <div class='col-lg-6 col-12 d-none d-md-none d-lg-block text-end'>
                            <img class='form-image-modules' src='{!! get_form_image() !!}' alt="{{ trans('langImgFormsDes') }}">
                        </div>
                    </div>

        </div>
</div>
</div>
@endsection
