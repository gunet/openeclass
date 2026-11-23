<!DOCTYPE html>
<html lang="{{ $language ?? 'en' }}">
<head>
    <title>{{ trans('langUserLogin') }}</title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="{{ $template_base }}/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ $template_base }}/css/font-awesome-6.4.0/css/all.css">
    <link rel="stylesheet" href="{{ $template_base }}/css/fonts_all/typography.css">
    <link rel="stylesheet" href="{{ $template_base }}/css/default.css">
    @if ($themeOverrideUrl)
        <link rel="stylesheet" type="text/css" href="{{ $themeOverrideUrl }}">
    @endif
</head>
<body style="padding-top:30px;">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-12 col-sm-10 col-md-8">

            <h4 class="text-center"> - {{ trans('lang_login_form') }} - </h4>

            @if ($username !== '')
                <div class="alert alert-warning">
                    <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                    <span>{{ trans('langCloudDriveUnableLogin') }}</span>
                </div>
            @endif

            <div class="form-wrapper form-edit rounded">

                <form class="form-horizontal" role="form" method="POST"
                      action="credential_auth.php?{{ $driveParam }}">
                    <fieldset>
                        <legend class="mb-0" aria-label="{{ trans('langForm') }}"></legend>

                        <div class="form-group">
                            <label for="url" class="col-sm-12 control-label-notes">{{ trans('langURL') }}</label>
                            <div class="col-sm-12">
                                <input type="url" class="form-control" id="url" name="url" value="{{ $url }}">
                            </div>
                        </div>

                        <div class="form-group mt-4">
                            <label for="username" class="col-sm-12 control-label-notes">{{ trans('langUsername') }}</label>
                            <div class="col-sm-12">
                                <input type="text" class="form-control" id="username" name="username"
                                       value="{{ $username }}"
                                       @if ($username === '') placeholder="{{ trans('langUsername') }}" @endif>
                            </div>
                        </div>

                        <div class="form-group mt-4">
                            <label for="password" class="col-sm-12 control-label-notes">{{ trans('langPassword') }}</label>
                            <div class="col-sm-12">
                                <input type="password" class="form-control" id="password" name="password"
                                       placeholder="{{ trans('langPassword') }}">
                            </div>
                        </div>

                        <div class="form-group mt-5">
                            <div class="col-12 d-flex justify-content-end align-items-center">
                                <button type="submit" class="btn submitAdminBtn">{{ trans('langSubmit') }}</button>
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>
