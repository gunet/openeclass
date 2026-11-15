@extends($is_in_tinymce ? 'layouts.embed' : 'layouts.default')

@section('content')

<div class='{{ $container }} module-container py-lg-0'>
        <div class="course-wrapper d-lg-flex align-items-lg-strech w-100">
            <aside class='aside-sidebar'>@include('layouts.partials.left_menu')</aside>
            <main id="main" class="col-12 main-maincontent col_maincontent_active">
                <div class="row">
                    @if(!$is_in_tinymce)

                        @include('layouts.common.breadcrumbs', ['breadcrumbs' => $breadcrumbs])

                        <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="collapseTools">
                            <div class="offcanvas-header">
                                <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="{{ trans('langClose') }}"></button>
                            </div>
                            <div class="offcanvas-body">
                                @include('layouts.partials.sidebar',['is_editor' => $is_editor])
                            </div>
                        </div>
                        @include('layouts.partials.legend_view')
                    @endif

                    {!! isset($action_bar) ?  $action_bar : '' !!}

                    @include('layouts.partials.show_alert')

                    <div class='col-sm-12'>
                        <div class='table-responsive mb-4'>
                            <table class='table-default nocategory-links' role='presentation'>
                            @if (count($general_category->links) > 0)
                                <thead><tr class='list-header'>
                                    <th class='text-start'><h2 class='text-heading-h3 mb-0 form-label'>{{ trans('langNoCategory') }}</h2></th>
                                    @if ($display_tools)
                                    <th>{!! icon('fa-cogs') !!}</th>
                                    @endif
                                <tr></thead>
                                @include('modules.link.common.linkList', ['category' => $general_category])
                            @else
                                <thead><tr class='list-header'>
                                    <th class='text-start'><h2 class='text-heading-h3 mb-0 form-label'>{{ trans('langNoCategory') }}</h2></th>
                                </tr></thead>
                                <tr>
                                    <td class='text-start not_visible nocategory-link'> - {{ trans('langNoLinkInCategory') }} - </td>
                                </tr>
                            @endif
                            </table>
                        </div>
                    </div>

                    @if ($social_bookmarks_enabled == 1)
                        <div class='col-sm-12'>
                            <div class='table-responsive mb-4'>
                                <table class='table-default nocategory-links'>
                                @if (count($social_category->links) > 0)<thead>
                                    <tr class='list-header'>
                                        <th class='text-start'>
                                            {{ trans('langSocialCategory')."   " }}
                                            @if (!$socialview)
                                                <a href='index.php?course={{ $course_code }}&amp;urlview={{ $urlview }}&amp;socialview'>{!! icon('fa-folder', trans('langViewShow')) !!}</a>
                                            @else
                                                <a href='index.php?course={{ $course_code }}&amp;urlview={{ $urlview }}'>{!! icon('fa-folder-open', trans('langViewHide')) !!}</a>
                                            @endif
                                        </th>
                                        @if (isset($_SESSION['uid']) && !$is_in_tinymce)
                                            <th aria-label="{{ trans('langSettingSelect') }}">{!! icon('fa-gears') !!}</th>
                                        @endif
                                    </tr></thead>
                                    @if ($socialview)
                                        @include('modules.link.common.linkList', ['category' => $social_category])
                                    @endif
                                @else
                                    <thead><tr class='list-header'>
                                        <th class='text-start'>
                                            {{ trans('langSocialCategory') }}
                                        </th>
                                    </tr></thead>
                                    <tr>
                                        <td class='not_visible nocategory-link'> - {{ trans('langNoLinkInCategory') }} - </td>
                                    </tr>
                                @endif
                                </table>
                            </div>
                        </div>

                    @endif

                    <div class='col-sm-12'>
                        <div class='table-responsive mb-4'>
                            <table class='table-default category-links' role='presentation'>
                            <thead><tr class='list-header'>
                                    <th><h2 class='text-heading-h3 mb-0 form-label'>{{ trans('langCategorisedLinks').'   ' }}
                                    @if ($categories)
                                        @php
                                            $anyOpen = false;
                                            if (isset($_GET['urlview'])) {
                                                foreach ($categories as $k => $c) {
                                                    if ((isset($urlview[$k]) && $urlview[$k] === '1') || $_GET['urlview'] === '1' || $_GET['urlview'] === 'all') {
                                                        $anyOpen = true;
                                                        break;
                                                    }
                                                }
                                            }
                                        @endphp
                                        <a id='toggle-all-categories' role='button' href='#' aria-label="{{ $anyOpen ? trans('langViewHide') : trans('langViewShow') }}">
                                            {!! icon($anyOpen ? 'fa-folder-open' : 'fa-folder', $anyOpen ? trans('langViewHide') : trans('langViewShow')) !!}
                                        </a>
                                    @endif</h2>
                                    </th>
                                    @if ($categories && $display_tools)
                                        <th style='width:109px;'>{!! icon('fa-cogs') !!}</th>
                                    @endif
                                </tr></thead>
                            @if ($categories)
                                @foreach ($categories as $key => $category)
                                    @php
                                        $isOpen = false;
                                        if (isset($open_category_id) && $open_category_id == $category->id) {
                                            $isOpen = true;
                                        } elseif (isset($_GET['urlview'])) {
                                            if ((isset($urlview[$key]) && $urlview[$key] === '1') || $_GET['urlview'] === '1' || $_GET['urlview'] === 'all') {
                                                $isOpen = true;
                                            }
                                        }
                                    @endphp
                                    <tr class='link-subcategory-title'>
                                        <th class='text-start category-link' style='padding-left:12px;'>
                                            <a id='category_{{ $key }}'
                                               role='button'
                                               data-bs-toggle='collapse'
                                               href='#category_links_{{ $category->id }}'
                                               aria-expanded='{{ $isOpen ? 'true' : 'false' }}'
                                               aria-controls='category_links_{{ $category->id }}'
                                               class='open-category d-inline-flex align-items-center gap-2 text-decoration-none'>
                                                <span class='category-icon'>
                                                    {!! icon($isOpen ? 'fa-folder-open' : 'fa-folder', $isOpen ? trans('langViewHide') : trans('langViewShow')) !!}
                                                </span>
                                                <span class='category-name'>{{ $category->name }}</span>
                                            </a>
                                            @if (!empty($category->description))
                                                <br>
                                                <span class='link-description'>{!! standard_text_escape($category->description) !!}</span>
                                            @endif
                                        </th>
                                        @if ($display_tools)
                                            <td class='option-btn-cell text-end'>
                                                {!! action_button(array(
                                                        array('title' => trans('langEditChange'),
                                                            'icon' => 'fa-edit',
                                                            'url' => "index.php?course=$course_code&amp;id=" . getIndirectReference($category->id) . "&amp;action=editcategory"),
                                                        array('title' => trans('langUp'),
                                                            'level' => 'primary',
                                                            'icon' => 'fa-arrow-up',
                                                            'disabled' => $key == 0,
                                                            'url' => "index.php?course=$course_code&amp;cup=" . getIndirectReference($category->id)),
                                                        array('title' => trans('langDown'),
                                                            'level' => 'primary',
                                                            'icon' => 'fa-arrow-down',
                                                            'disabled' => $key == count($categories)- 1,
                                                            'url' => "index.php?course=$course_code&amp;cdown=" . getIndirectReference($category->id)),
                                                        array('title' => trans('langDelete'),
                                                                'icon' => 'fa-xmark',
                                                                'url' => "index.php?course=$course_code&amp;id=" . getIndirectReference($category->id) . "&amp;action=deletecategory",
                                                                'class' => 'delete',
                                                                'confirm' => trans('langCatDel'))
                                                        ))  !!}
                                            </td>
                                        @endif
                                    </tr>

                                    <tr class='category-collapse-row border-0'>
                                        <td colspan='{{ $display_tools ? 2 : 1 }}' class='p-0 border-0'>
                                            <div id='category_links_{{ $category->id }}' class='collapse {{ $isOpen ? 'show' : '' }} category-links-collapse'>
                                                <table class='table-default mb-0 w-100'>
                                                    @if ($display_tools)
                                                        <colgroup>
                                                            <col style='width: auto;'>
                                                            <col style='width: 109px;'>
                                                        </colgroup>
                                                    @endif
                                                    @include('modules.link.common.linkList', ['category' => $category, 'cat_key' => $key])

                                                    @if (count($category->links) == 0)
                                                        <tr>
                                                            <td class='text-start not_visible nocategory-link ps-4'> - {{ trans('langNoLinkInCategory') }} - </td>
                                                            @if ($display_tools)
                                                                <td></td>
                                                            @endif
                                                        </tr>
                                                    @endif
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td class='text-start not_visible nocategory-link'> - {{ trans('langNoLinkCategories') }} - </td>
                                </tr>
                            @endif
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>


<script>
    function getOpenCategories() {
        try {
            let stored = sessionStorage.getItem('open_link_categories');
            return stored ? JSON.parse(stored) : [];
        } catch(e) {
            return [];
        }
    }

    function saveOpenCategories(ids) {
        try {
            sessionStorage.setItem('open_link_categories', JSON.stringify(ids));
        } catch(e) {}
    }

    $(function() {
        @if (!isset($_GET['up']) && !isset($_GET['down']) && !isset($_GET['cup']) && !isset($_GET['cdown']) && !isset($_GET['urlview']))
            sessionStorage.removeItem('open_link_categories');
        @endif

        // Sync any server-rendered open categories into sessionStorage
        $('.category-links-collapse.show').each(function() {
            let catId = $(this).attr('id').replace('category_links_', '');
            let openCats = getOpenCategories();
            if (!openCats.includes(catId)) {
                openCats.push(catId);
                saveOpenCategories(openCats);
            }
        });

        // Restore any categories from sessionStorage that might be closed
        let savedOpenCats = getOpenCategories();
        savedOpenCats.forEach(function(catId) {
            let el = document.getElementById('category_links_' + catId);
            if (el && !el.classList.contains('show')) {
                let trigger = $('[href="#category_links_' + catId + '"]');
                trigger.attr('aria-expanded', 'true');
                trigger.find('.category-icon .fa, .category-icon i').removeClass('fa-folder').addClass('fa-folder-open');
                trigger.find('.category-icon [data-bs-toggle="tooltip"]').attr('data-bs-original-title', '{{ trans('langViewHide') }}');
                let bsCollapse = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
                bsCollapse.show();
            }
        });

        $('.open-category, .open-link').on('click keydown', function (e) {
            if (e.type === 'click' || (e.type === 'keydown' && e.key === 'Enter')) {
                localStorage.setItem("open-category", $(this).attr('id'));
            }
        });

        // Update folder icons on collapse show/hide and sync sessionStorage
        $('.category-links-collapse').on('show.bs.collapse', function () {
            let collapseId = $(this).attr('id');
            let catId = collapseId.replace('category_links_', '');
            let openCats = getOpenCategories();
            if (!openCats.includes(catId)) {
                openCats.push(catId);
                saveOpenCategories(openCats);
            }

            let trigger = $('[href="#' + collapseId + '"]');
            trigger.attr('aria-expanded', 'true');
            trigger.find('.category-icon .fa, .category-icon i').removeClass('fa-folder').addClass('fa-folder-open');
            trigger.find('.category-icon [data-bs-toggle="tooltip"]').attr('data-bs-original-title', '{{ trans('langViewHide') }}');
        }).on('hide.bs.collapse', function () {
            let collapseId = $(this).attr('id');
            let catId = collapseId.replace('category_links_', '');
            let openCats = getOpenCategories().filter(id => id !== catId);
            saveOpenCategories(openCats);

            let trigger = $('[href="#' + collapseId + '"]');
            trigger.attr('aria-expanded', 'false');
            trigger.find('.category-icon .fa, .category-icon i').removeClass('fa-folder-open').addClass('fa-folder');
            trigger.find('.category-icon [data-bs-toggle="tooltip"]').attr('data-bs-original-title', '{{ trans('langViewShow') }}');
        });

        // Toggle all categories
        $('#toggle-all-categories').on('click', function(e) {
            e.preventDefault();
            let collapses = $('.category-links-collapse');
            let anyClosed = false;
            collapses.each(function() {
                if (!$(this).hasClass('show')) {
                    anyClosed = true;
                }
            });

            let newOpenCats = [];
            collapses.each(function() {
                let bsCollapse = bootstrap.Collapse.getOrCreateInstance(this, { toggle: false });
                let catId = $(this).attr('id').replace('category_links_', '');
                if (anyClosed) {
                    bsCollapse.show();
                    newOpenCats.push(catId);
                } else {
                    bsCollapse.hide();
                }
            });
            saveOpenCategories(newOpenCats);

            let iconSpan = $(this).find('.fa, i');
            if (anyClosed) {
                iconSpan.removeClass('fa-folder').addClass('fa-folder-open');
                $(this).attr('aria-label', '{{ trans('langViewHide') }}');
                $(this).find('[data-bs-toggle="tooltip"]').attr('data-bs-original-title', '{{ trans('langViewHide') }}');
            } else {
                iconSpan.removeClass('fa-folder-open').addClass('fa-folder');
                $(this).attr('aria-label', '{{ trans('langViewShow') }}');
                $(this).find('[data-bs-toggle="tooltip"]').attr('data-bs-original-title', '{{ trans('langViewShow') }}');
            }
        });

        $('.category-links-collapse').on('shown.bs.collapse hidden.bs.collapse', function () {
            let anyOpen = $('.category-links-collapse.show').length > 0;
            let iconSpan = $('#toggle-all-categories').find('.fa, i');
            if (anyOpen) {
                iconSpan.removeClass('fa-folder').addClass('fa-folder-open');
                $('#toggle-all-categories').attr('aria-label', '{{ trans('langViewHide') }}');
                $('#toggle-all-categories').find('[data-bs-toggle="tooltip"]').attr('data-bs-original-title', '{{ trans('langViewHide') }}');
            } else {
                iconSpan.removeClass('fa-folder-open').addClass('fa-folder');
                $('#toggle-all-categories').attr('aria-label', '{{ trans('langViewShow') }}');
                $('#toggle-all-categories').find('[data-bs-toggle="tooltip"]').attr('data-bs-original-title', '{{ trans('langViewShow') }}');
            }
        });
    });
</script>

@endsection
