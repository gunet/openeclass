@extends('layouts.default')

@push('head_scripts')
<script type='text/javascript'>
$(function() {
    var formUrl = @json($form_url);
    var savedMsg = @json(trans('langCourseExtractionSaved'));
    var errorMsg = @json(trans('langCourseExtractionError'));
    var statusTimer = null;

    function showStatus(isSuccess, text) {
        var $status = $('#extractionSaveStatus');
        $status
            .removeClass('d-none alert-success alert-danger')
            .addClass(isSuccess ? 'alert-success' : 'alert-danger')
            .find('.status-text')
            .text(text);
        if (statusTimer) {
            clearTimeout(statusTimer);
        }
        statusTimer = setTimeout(function() {
            $status.addClass('d-none');
        }, 2500);
    }

    function updateSelectAllState($pane) {
        var total = $pane.find('input.extraction-item-checkbox').length;
        var checked = $pane.find('input.extraction-item-checkbox:checked').length;
        var $visibleCheckboxes = $pane.find('tbody tr:visible input.extraction-item-checkbox');
        var visibleTotal = $visibleCheckboxes.length;
        var visibleChecked = $visibleCheckboxes.filter(':checked').length;
        $pane.find('.select-all-tab').prop('checked', visibleTotal > 0 && visibleTotal === visibleChecked);
        var paneId = $pane.attr('id');
        if (paneId) {
            var $badge = $('#extractionTabs button[data-bs-target="#' + paneId + '"] .tab-count-badge');
            $badge
                .text(checked + '/' + total)
                .removeClass('bg-secondary bg-success bg-warning text-dark')
                .addClass(checked === 0 ? 'bg-secondary' : (checked === total ? 'bg-success' : 'bg-warning text-dark'));
        }
    }

    function sendExtractionUpdate(moduleKey, action, items, $controlsToLock, onError) {
        var csrfToken = $('input[name="token"]').val();
        $controlsToLock.prop('disabled', true);

        $.ajax({
            url: formUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                ajax: 1,
                token: csrfToken,
                module: moduleKey,
                action: action,
                items: items
            }
        }).done(function(res) {
            if (res && res.status === 'ok') {
                showStatus(true, savedMsg);
            } else {
                onError();
                showStatus(false, errorMsg);
            }
        }).fail(function() {
            onError();
            showStatus(false, errorMsg);
        }).always(function() {
            $controlsToLock.prop('disabled', false);
        });
    }

    $('.extraction-search-input').on('input', function() {
        var $input = $(this);
        var $pane = $input.closest('.tab-pane');
        var query = ($input.val() || '').toLowerCase().trim();
        var visibleCount = 0;

        $pane.find('tbody tr').each(function() {
            var $row = $(this);
            var matched = query === '' || $row.text().toLowerCase().indexOf(query) !== -1;
            $row.toggle(matched);
            if (matched) {
                visibleCount++;
            }
        });

        $pane.find('.extraction-no-results').toggleClass('d-none', visibleCount > 0);
        updateSelectAllState($pane);
    });

    $('.select-all-tab').on('change', function() {
        var $selectAll = $(this);
        var target = $selectAll.data('target');
        var moduleKey = $selectAll.data('module');
        var $pane = $(target);
        var isChecked = $selectAll.is(':checked');
        var $checkboxes = $pane.find('tbody tr:visible input.extraction-item-checkbox');

        var previousStates = [];
        var itemsToSend = [];
        $checkboxes.each(function() {
            var $cb = $(this);
            previousStates.push({ el: $cb, checked: $cb.is(':checked') });
            if ($cb.is(':checked') !== isChecked) {
                itemsToSend.push($cb.val());
            }
        });

        if (itemsToSend.length === 0) {
            return;
        }

        $checkboxes.prop('checked', isChecked);
        updateSelectAllState($pane);
        var $lock = $checkboxes.add($selectAll);

        sendExtractionUpdate(
            moduleKey,
            isChecked ? 'add' : 'remove',
            itemsToSend,
            $lock,
            function() {
                previousStates.forEach(function(entry) {
                    entry.el.prop('checked', entry.checked);
                });
                updateSelectAllState($pane);
            }
        );
    });

    $('input.extraction-item-checkbox').on('change', function() {
        var $cb = $(this);
        var $pane = $cb.closest('.tab-pane');
        var isChecked = $cb.is(':checked');
        var moduleKey = $cb.data('module');
        var val = $cb.val();

        updateSelectAllState($pane);

        sendExtractionUpdate(
            moduleKey,
            isChecked ? 'add' : 'remove',
            [val],
            $cb,
            function() {
                $cb.prop('checked', !isChecked);
                updateSelectAllState($pane);
            }
        );
    });
});
</script>
@endpush

@section('content')

    <div class='{{ $container }} module-container py-lg-0'>
        <div class="course-wrapper d-lg-flex align-items-lg-strech w-100">
            <aside class='aside-sidebar'>@include('layouts.partials.left_menu')</aside>
            <main id="main" class="col-12 main-maincontent col_maincontent_active">

                <div class="row">
                    @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                    <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="collapseTools">
                        <div class="offcanvas-header">
                            <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="{{ trans('langClose') }}"></button>
                        </div>
                        <div class="offcanvas-body">
                            @include('layouts.partials.sidebar', ['is_editor' => $is_editor])
                        </div>
                    </div>

                    @include('layouts.partials.legend_view')

                    {!! $action_bar !!}

                    @include('layouts.partials.show_alert')

                    <div class='col-12'>
                        <div class='alert alert-info d-flex justify-content-between align-items-center'>
                            <div>
                                <i class='fa-solid fa-circle-info fa-lg'></i>
                                <span>{{ trans('langCourseExtractionInfo') }}</span>
                            </div>
                            <span id='extractionSaveStatus' class='alert py-1 px-2 mb-0 d-none'>
                                <span class='status-text small fw-bold'></span>
                            </span>
                        </div>
                    </div>

                    <div class='col-12 mt-2'>
                        @if (count($tabs) > 0)
                        <form action='{{ $form_url }}' method='post'>
                            {!! generate_csrf_token_form_field() !!}

                            <div class='row g-3 align-items-start'>
                                <div class='col-12 col-md-3'>
                                    <ul class='nav nav-pills flex-column gap-1' id='extractionTabs' role='tablist' aria-orientation='vertical'>
                                        @foreach ($tabs as $index => $tab)
                                            <li class='nav-item' role='presentation'>
                                                <button
                                                    class='nav-link {{ $index === 0 ? "active" : "" }} w-100 d-flex justify-content-between align-items-center text-start'
                                                    id='tab-{{ $tab["key"] }}-btn'
                                                    data-bs-toggle='pill'
                                                    data-bs-target='#tab-{{ $tab["key"] }}'
                                                    type='button'
                                                    role='tab'
                                                    aria-controls='tab-{{ $tab["key"] }}'
                                                    aria-selected='{{ $index === 0 ? "true" : "false" }}'>
                                                    @php
                                                        $totalItems = count($tab['items']);
                                                        $badgeClass = $tab['checked_count'] === 0
                                                            ? 'bg-secondary'
                                                            : ($tab['checked_count'] === $totalItems ? 'bg-success' : 'bg-warning text-dark');
                                                    @endphp
                                                    <span><i class='{{ $tab["icon"] }} me-2'></i>{{ $tab['label'] }}</span>
                                                    <span class='badge {{ $badgeClass }} ms-2 tab-count-badge'>{{ $tab['checked_count'] }}/{{ $totalItems }}</span>
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>

                                <div class='col-12 col-md-9'>
                                    <div class='tab-content border rounded p-3 bg-white' id='extractionTabContent'>
                                        @foreach ($tabs as $index => $tab)
                                            <div
                                                class='tab-pane fade {{ $index === 0 ? "show active" : "" }}'
                                                id='tab-{{ $tab["key"] }}'
                                                role='tabpanel'
                                                aria-labelledby='tab-{{ $tab["key"] }}-btn'>
                                                <div class='mb-3'>
                                                    <input type='search' class='form-control extraction-search-input' placeholder='{{ trans("langSearch") }}...' aria-label='{{ trans("langSearch") }}'>
                                                </div>
                                                <div class='table-responsive'>
                                                    <table class='table-default w-100' style='table-layout: fixed;'>
                                                        <thead>
                                                            <tr class='list-header'>
                                                                <th style='width: 50px;'>
                                                                    <label class='label-container' aria-label="{{ trans('langSelectAll') }}">
                                                                        <input type='checkbox' class='select-all-tab' data-target='#tab-{{ $tab["key"] }}' data-module='{{ $tab["key"] }}' {{ $tab['all_checked'] ? 'checked' : '' }}>
                                                                        <span class='checkmark'></span>
                                                                    </label>
                                                                </th>
                                                                <th>{{ $tab['col2_label'] }}</th>
                                                                @if (!empty($tab['col3_label']))
                                                                    <th style='width: 125px;'>{{ $tab['col3_label'] }}</th>
                                                                @endif
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach ($tab['items'] as $item)
                                                                <tr class='{{ !$item->visible ? "not_visible" : "" }}'>
                                                                    <td>
                                                                        <label class='label-container' aria-label="{{ trans('langSelect') }}">
                                                                            <input type='checkbox' class='extraction-item-checkbox' name='{{ $tab["input_name"] }}' data-module='{{ $tab["key"] }}' value='{{ $item->value }}' {{ $item->checked ? 'checked' : '' }}>
                                                                            <span class='checkmark'></span>
                                                                        </label>
                                                                    </td>
                                                                    <td class='text-break' style='overflow: hidden;'>
                                                                        @if (!empty($item->icon))
                                                                            <i class='{{ $item->icon }} me-2'></i>
                                                                        @endif
                                                                        <strong>{{ $item->title }}</strong>
                                                                        @if (!empty($item->subtitle))
                                                                            <div class='small text-muted text-break'>
                                                                                {{ $item->subtitle }}
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                    @if (!empty($tab['col3_label']))
                                                                        <td class='text-break'>{{ $item->meta }}</td>
                                                                    @endif
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <div class='alert alert-warning mt-2 mb-0 d-none extraction-no-results'>
                                                    <i class='fa-solid fa-triangle-exclamation fa-lg'></i>
                                                    <span>{{ trans('langNoResults') }}</span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </form>
                        @else
                            <div class='alert alert-warning'>
                                <i class='fa-solid fa-triangle-exclamation fa-lg'></i>
                                <span>{{ trans('langNoResults') }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            </main>
        </div>
    </div>

@endsection
