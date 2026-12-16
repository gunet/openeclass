@extends('layouts.default')

@section('content')
    <main id="main" class="col-12 main-section">
        <div class='{{ $container }} main-container'>
            <div class="row m-auto">

                <div class="col_maincontent_active">
                    @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])
                    @include('layouts.partials.legend_view')
                    <div id='operations_container'>
                        {!! $action_bar !!}
                    </div>
                    @include('layouts.partials.show_alert')
                </div>

                @if ($noteNumber > 0)
                    <div class='table-responsive'>
                        <table id='tableNotes' class='table-default'>
                            <thead>
                                <tr class='list-header'>
                                    <th>{{ trans('langCategoryNotes') }}</th>
                                    <th class='text-end' aria-label='{{ trans('langSettingSelect') }}'>{!! icon('fa-gears') !!}</th>
                                </tr>
                            </thead>
                            <tbody id="noteSort">
                                @foreach ($notelist as $note)
                                    <tr data-id='{{ getIndirectReference($note->id) }}'>
                                        <td>
                                            <strong>
                                                @if (empty($note->title))
                                                    {{ trans('langNoteNoTitle') }}
                                                @else
                                                   <a href="{{ $_SERVER['SCRIPT_NAME'] }}?nid={{ getIndirectReference($note->id) }}">{{ $note->title }}</a>
                                                @endif
                                            </strong>
                                            <br><small>{{ format_locale_date(strtotime($note->date_time), '', false) }} </small>
                                             @if (!is_null($note->reference_obj_type))
                                                <br><small>{{ trans('langReferencedObject') }}: {!! References::item_link($note->reference_obj_type, $note->reference_obj_id, $note->reference_obj_course) !!}</small>
                                             @endif
                                            <div class='note-content' data-id='{{ getIndirectReference($note->id) }}'>
                                                {!! standard_text_escape($note->content) !!}
                                            </div>
                                            {{-- eportfolio modal --}}
                                            @if (get_config('eportfolio_enable') && $note->user_id == $uid)
                                                @include('main.notes.eportfolio_modal')
                                            @endif
                                        </td>

                                        <td class='option-btn-cell text-end'>
                                            <div class='d-flex justify-content-end align-items-center gap-2'>
                                                <div class='reorder-btn'>
                                                    <span class='fa fa-arrows' style='cursor: pointer;' data-bs-toggle='tooltip' data-bs-placement='bottom' title='{{ trans('langReorder') }}'></span>
                                                </div>
                                                <div>
                                                    {!!
                                                        action_button(array(
                                                            array('title' => trans('langEditChange'),
                                                                  'url' => "$_SERVER[SCRIPT_NAME]?modify=" . getIndirectReference($note->id),
                                                                  'icon' => 'fa-edit'),
                                                            array('title' => trans('langDelete'),
                                                                  'url' => "$_SERVER[SCRIPT_NAME]?delete=" . getIndirectReference($note->id),
                                                                  'confirm' => trans('langSureToDelNote'),
                                                                  'class' => 'delete',
                                                                  'icon' => 'fa-xmark'),
                                                            array(
                                                                  'title' => trans('langAddResePortfolio'),
                                                                  'url' => "$urlServer"."main/eportfolio/resources.php?action=add&amp;type=note&amp;rid=".$note->id,
                                                                  'icon' => 'fa-star',
                                                                  'show' => (get_config('eportfolio_enable') && $note->user_id==$uid)),
                                                        ))
                                                    !!}
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class='col-sm-12'>
                        <div class='alert alert-warning'>
                            <i class='fa-solid fa-triangle-exclamation fa-lg'></i><span>{{ trans('langNoNote') }}</span>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </main>

    <script>
        $(document).ready(function() {
            $('.note-content').each(function() {
                $(this).trunk8({
                    lines: '4',
                    fill: '&hellip;<div class="announcements-more"><a href="{{ $_SERVER['SCRIPT_NAME'] }}?nid=' + $(this).data('id') + '">{{ trans('langMore') }}</a></div>'
                });
            })

            var el = document.getElementById('noteSort');
            if (el) {
                Sortable.create(el, {
                    handle: '.fa-arrows',
                    animation: 150,
                    onUpdate: function (evt) {
                        var itemEl = $(evt.item);
                        var idReorder = itemEl.attr('data-id');
                        var prevIdReorder = itemEl.prev().attr('data-id');

                        $.ajax({
                            type: 'post',
                            dataType: 'text',
                            data: {
                                toReorder: idReorder,
                                prevReorder: prevIdReorder,
                            }
                        });
                    }
                });
            }
        });
    </script>

@endsection