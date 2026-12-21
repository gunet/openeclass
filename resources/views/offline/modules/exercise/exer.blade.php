@extends('layouts.default')

@push('head_scripts')
    {!! $quizHead !!}
    {{-- The engine's own alert adds the learning path player's "exercise done" text, which speaks of a next module.
         Offline there is none, so the result hook shows the score line only. --}}
    <script>
        window.eclassQuizOnResult = function (result) {
            var lang = window.eclassQuiz.lang || {};
            window.alert((lang.score || '') + ' :\n' + result.points + '/' + result.total);
        };
    </script>
@endpush

@section('content')

    <main id="main" class="col-12 main-section">
        <div class='container module-container py-lg-0'>
            <div class="course-wrapper d-lg-flex align-items-lg-strech w-100">

                @include('layouts.partials.left_menu')

                <div class="col_maincontent_active col_maincontent_active_module_content">

                    <div class="row">

                        @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                        <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="collapseTools">
                            <div class="offcanvas-header">
                                <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas"
                                        aria-label="{{ trans('langClose') }}"></button>
                            </div>
                            <div class="offcanvas-body">
                                @include('layouts.partials.sidebar',['is_editor' => $is_editor])
                            </div>
                        </div>

                        @include('layouts.partials.legend_view')

                        <div class="col-12">
                            <h1 class="h2 mb-4">{{ $quizTitle }}</h1>
                            {!! $quizBody !!}
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </main>

@endsection
