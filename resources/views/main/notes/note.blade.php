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

                <div class='col-12'>
                    <div class='card panelCard card-default px-lg-4 py-lg-3'>
                        <div class='card-header border-0 d-flex justify-content-between align-items-center gap-3 flex-wrap'>
                            <h2 class='text-heading-h3'> {{ $note->title }}</h2>
                            <div>
                                {!! $action_button !!}
                            </div>
                        </div>
                        <div class='card-body'>
                            <div class='col-12'>{!! $note->content !!}</div>
                        </div>
                        <div class='card-footer border-0'>
                            <p class='small-text'>{!! format_locale_date(strtotime($note->date_time)) !!}</p>
                        </div>
                    </div>
                </div>

                @if (get_config('eportfolio_enable') && $note->user_id == $uid)
                    @include('main.notes.eportfolio_modal')
                @endif

            </div>
        </div>
    </main>
@endsection
