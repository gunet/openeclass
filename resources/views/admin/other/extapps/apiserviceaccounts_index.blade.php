@extends('layouts.default')

@push('head_scripts')
<script>
$(document).ready(function() {
    // Regenerate and delete both POST, after a confirmation.
    $('.service-account-confirm').on('click', function(e) {
        e.preventDefault();
        const url = $(this).data('url');
        const isDelete = $(this).data('kind') === 'delete';

        bootbox.confirm({
            closeButton: false,
            title: isDelete
                ? "<div class='icon-modal-default'><i class='fa-regular fa-trash-can fa-xl Accent-200-cl'></i></div><div class='modal-title-default text-center mb-0'>{{ js_escape(trans('langConfirmDelete')) }}</div>"
                : "<div class='icon-modal-default'><i class='fa-solid fa-rotate fa-xl Accent-200-cl'></i></div><div class='modal-title-default text-center mb-0'>{{ js_escape(trans('langApiServiceAccountRegenerate')) }}</div>",
            message: "<p class='text-center'>" + (isDelete
                ? "{{ js_escape(trans('langApiServiceAccountDeleteConfirm')) }}"
                : "{{ js_escape(trans('langApiServiceAccountRegenerateConfirm')) }}") + "</p>",
            buttons: {
                cancel: {
                    label: "{{ js_escape(trans('langCancel')) }}",
                    className: "cancelAdminBtn position-center"
                },
                confirm: {
                    label: isDelete ? "{{ js_escape(trans('langDelete')) }}" : "{{ js_escape(trans('langApiServiceAccountRegenerate')) }}",
                    className: (isDelete ? "deleteAdminBtn" : "submitAdminBtn") + " position-center"
                }
            },
            callback: function(result) {
                if (result) {
                    const form = $('<form>', { method: 'POST', action: url });
                    // The session's token; generate_csrf_token() would mint a new,
                    // never-valid one.
                    form.append({!! json_encode(generate_csrf_token_form_field()) !!});
                    $('body').append(form);
                    form.submit();
                }
            }
        });
    });

    $('#copy-service-account-token').on('click', function() {
        const field = document.getElementById('service-account-token');
        field.select();
        navigator.clipboard.writeText(field.value).then(function() {
            $('#copy-service-account-token').find('span').text("{{ js_escape(trans('langApiServiceAccountCopied')) }}");
        });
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

                    <div class="col-12">
                        <div class="alert alert-info">
                            <i class="fa-solid fa-circle-info fa-lg"></i>
                            <span>{!! $longDescription !!}</span>
                        </div>
                    </div>

                    @if (!$toolEnabled)
                        <div class="col-12">
                            <div class="alert alert-warning">
                                <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                                <span>{{ trans('langApiServiceAccountToolDisabled') }}
                                    <a href="extapp.php">{{ trans('langExtAppConfig') }}</a>.</span>
                            </div>
                        </div>
                    @endif

                    @if ($issuedToken)
                        <div class="col-12 mb-4">
                            <div class="card panelCard card-default px-lg-4 py-lg-3">
                                <div class="card-header border-0 d-flex justify-content-between align-items-center">
                                    <h3>{{ sprintf(trans('langApiServiceAccountTokenTitle'), $issuedToken['name']) }}</h3>
                                </div>
                                <div class="card-body">
                                    <div class="alert alert-warning">
                                        <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                                        <span>{{ trans('langApiServiceAccountTokenOnce') }}</span>
                                    </div>
                                    <label for="service-account-token" class="control-label-notes">{{ trans('langApiServiceAccountToken') }}</label>
                                    <textarea id="service-account-token" class="form-control font-monospace" rows="4" readonly>{{ $issuedToken['token'] }}</textarea>
                                    <div class="d-flex justify-content-end mt-3">
                                        <button type="button" id="copy-service-account-token" class="btn submitAdminBtn">
                                            <i class="fa-regular fa-copy"></i>&nbsp;<span>{{ trans('langCopy') }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if (count($accounts) > 0)
                        <div class="table-responsive">
                            <table class="table-default">
                                <thead>
                                    <tr class="list-header">
                                        <th>{{ trans('langApiServiceAccountName') }}</th>
                                        <th>{{ trans('langApiServiceAccountScopes') }}</th>
                                        <th>{{ trans('langApiServiceAccountCourses') }}</th>
                                        <th>{{ trans('langApiServiceAccountStatus') }}</th>
                                        <th>{{ trans('langExpirationDate') }}</th>
                                        <th>{{ trans('langApiServiceAccountLastUsed') }}</th>
                                        <th class="text-end" aria-label="{{ trans('langSettingSelect') }}">
                                            {!! icon('fa-gears') !!}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($accounts as $account)
                                        <tr>
                                            <td>
                                                <strong>{{ $account->name }}</strong>
                                                @if ($account->description !== '')
                                                    <div class="small-text">{{ $account->description }}</div>
                                                @endif
                                                @if ($account->managed_by !== null)
                                                    <div class="small-text">{{ trans('langApiServiceAccountManaged') }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                @foreach (preg_split('/\s+/', $account->scopes, -1, PREG_SPLIT_NO_EMPTY) as $scope)
                                                    <span class="badge Primary-200-bg text-dark font-monospace mb-1">{{ $scope }}</span>
                                                @endforeach
                                            </td>
                                            <td>{{ $account->all_courses ? trans('langToAllCourses') : ($account->course_count ? trans('langApiServiceAccountCoursesCount', [$account->course_count]) : trans('langApiServiceAccountNoCourses')) }}</td>
                                            <td>
                                                @if (!$account->enabled)
                                                    <span class="Accent-200-cl">{{ trans('langApiServiceAccountInactive') }}</span>
                                                @elseif ($account->has_expired)
                                                    <span class="Accent-200-cl">{{ trans('langApiServiceAccountExpired') }}</span>
                                                @else
                                                    <span class="Success-200-cl">{{ trans('langApiServiceAccountActive') }}</span>
                                                @endif
                                            </td>
                                            <td>{{ $account->expires_at ? format_locale_date(strtotime($account->expires_at), 'short') : trans('langNever') }}</td>
                                            <td>{{ $account->last_used_at ? format_locale_date(strtotime($account->last_used_at), 'short') : trans('langNever') }}</td>
                                            <td class="option-btn-cell text-end">
                                                {!! action_button([
                                                    [
                                                        'title' => trans('langEditChange'),
                                                        'url' => $_SERVER['SCRIPT_NAME'] . '?action=edit&id=' . $account->id,
                                                        'icon' => 'fa-edit',
                                                    ],
                                                    [
                                                        'title' => trans('langApiServiceAccountRegenerate'),
                                                        'url' => '#',
                                                        'icon' => 'fa-rotate',
                                                        'class' => 'service-account-confirm',
                                                        'link-attrs' => "data-kind='regenerate' data-url='" . $_SERVER['SCRIPT_NAME'] . '?action=regenerate&id=' . $account->id . "'",
                                                    ],
                                                    [
                                                        'title' => trans('langDelete'),
                                                        'url' => '#',
                                                        'icon' => 'fa-xmark',
                                                        'class' => 'service-account-confirm delete',
                                                        'show' => $account->managed_by === null,
                                                        'link-attrs' => "data-kind='delete' data-url='" . $_SERVER['SCRIPT_NAME'] . '?action=delete&id=' . $account->id . "'",
                                                    ],
                                                ]) !!}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="col-12">
                            <div class="alert alert-warning">
                                <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                                <span>{{ trans('langApiServiceAccountNone') }}</span>
                            </div>
                        </div>
                    @endif

        </div>
</div>
</div>
@endsection
