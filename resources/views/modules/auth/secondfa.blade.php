@extends('layouts.default')

@section('content')

<main id="main" class="col-12 main-section">
    <div class='{{ $container }} main-container'>
        <div class="row m-auto">

            @include('layouts.partials.show_alert')

            <div class='col-lg-6 col-12 mx-auto'>
                <div class='form-wrapper form-edit border-0 px-0'>
                    <h1 class='mb-4'>{{ trans('langSecondfaLoginTitle') }}</h1>

                    @if ($has_secret)
                        <p>{{ trans('langSecondfaLoginPrompt') }}</p>
                    @elseif (empty($enrollment_error))
                        <p>{{ trans('langSecondfaEnrollPrompt') }}</p>
                        <div class='text-center my-3'>
                            {!! $qr_svg !!}
                        </div>
                        <div class='mb-3'>
                            <label class='form-label' for='sfasecret'>{{ trans('langSFAInsert') }}</label>
                            <input id='sfasecret' class='form-control' type='text' readonly value='{{ $manual_key }}'>
                        </div>
                    @endif

                    @if (empty($enrollment_error))
                        <form method='post' action='{{ $_SERVER['SCRIPT_NAME'] }}'>
                            <input type='hidden' name='next' value='{{ $next }}'>
                            <div class='form-group'>
                                <label class='form-label' for='sfaanswer'>{{ trans('langSFATypeWYS') }}</label>
                                <input id='sfaanswer' class='form-control' type='text' name='sfaanswer'
                                       inputmode='numeric' autocomplete='one-time-code' autofocus required
                                       placeholder='0 0 0 0 0 0'>
                            </div>
                            <div class='form-group mt-4'>
                                <input class='btn submitAdminBtn' type='submit' name='submit' value='{{ trans('langSubmit') }}'>
                            </div>
                            {!! generate_csrf_token_form_field() !!}
                        </form>
                    @endif

                    <form method='post' action='{{ $urlAppend }}modules/auth/logout.php' class='mt-3'>
                        <button class='btn cancelAdminBtn' type='submit'>{{ trans('langLogout') }}</button>
                        {!! generate_csrf_token_form_field() !!}
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
@endsection
