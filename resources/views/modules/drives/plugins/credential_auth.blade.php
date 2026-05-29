<!DOCTYPE html>
<html lang="{{ $language ?? 'en' }}">
<head>
    <title>{{ trans('langUserLogin') }}</title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../../../template/modern/css/bootstrap.min.css?v=3.1">
</head>
<body style="background-color: #efefef; padding-top:30px;">
<div class="container">
    <div class="col-xs-12">

        <h4 class="text-center"> - {{ trans('lang_login_form') }} - </h4><br>

        @if ($username !== '')
            <div class="alert alert-warning">
                <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                <span>{{ trans('langCloudDriveUnableLogin') }}</span>
            </div>
        @endif

        <form action="credential_auth.php?{{ $driveParam }}" method="POST">

            <div class="form-group">
                <input type="url" class="form-control text-center" id="url" name="url" value="{{ $url }}">
            </div>

            <div class="form-group">
                <input type="text" class="form-control text-center" id="username" name="username"
                       value="{{ $username }}"
                       @if ($username === '') placeholder="{{ trans('langUsername') }}" @endif>
            </div>

            <div class="form-group">
                <input type="password" class="form-control text-center" id="password" name="password"
                       placeholder="{{ trans('langPassword') }}">
            </div>

            <div class="form-group">
                <input type="submit" class="btn submitAdminBtn btn-block" value="{{ trans('langSubmit') }}">
            </div>

        </form>
    </div>
</div>
</body>
</html>
