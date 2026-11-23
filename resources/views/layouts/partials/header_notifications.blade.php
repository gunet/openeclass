
@if(get_config('enable_header_notifications') && get_config('user_notifications'))
<div class="dropdown header-notifications d-none">
    <button type="button" class="btn bg-transparent border-0 p-0 position-relative d-flex justify-content-center align-items-center header-notifications-btn"
            data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ trans('langNotificationsExist') }}">
        <i class="fa-regular fa-bell fa-lg link-color"></i>
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill Accent-200-bg vsmall-text header-notifications-badge"></span>
    </button>
    <div class="dropdown-menu dropdown-menu-end contextual-menu m-0 mt-3 p-3 header-notifications-menu" style="min-width: 280px; max-width: 360px; max-height: 400px; overflow-y: auto;">
        <h3 class="form-label mb-2">{{ trans('langNotesNotifications') }}</h3>
        <ul class="list-group list-group-flush header-notifications-list"></ul>
    </div>
</div>
@endif
