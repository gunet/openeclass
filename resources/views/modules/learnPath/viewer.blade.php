@extends('layouts.learnpath_player')

@push('head_styles')
    <style>
        body.lp-fullscreen {
            margin: 0;
            padding: 0;
            overflow: hidden;
        }
        .lp-player {
            display: flex;
            flex-direction: column;
            height: 100vh;
        }
        .lp-body {
            display: grid;
            grid-template-columns: 1fr;
            flex: 1;
            min-height: 0;
        }
        .lp-body.sidebar-open {
            grid-template-columns: 1fr 280px;
        }
        .lp-sidebar {
            overflow: auto;
            border-left: 1px solid #e0e0e0;
            display: none;
            order: 1;
        }
        .lp-body.sidebar-open .lp-sidebar {
            display: block;
        }
        .lp-content {
            min-width: 0;
            min-height: 0;
            order: 0;
            position: relative;
        }
        .lp-content iframe {
            display: block;
            width: 100%;
            height: 100%;
            border: 0;
        }
        @media (max-width: 900px) {
            .lp-body.sidebar-open {
                grid-template-columns: 1fr;
            }
            .lp-body.sidebar-open .lp-sidebar {
                position: absolute;
                right: 0;
                z-index: 10;
                width: 80%;
                max-width: 320px;
                height: calc(100% - 50px);
                background: #fff;
                box-shadow: -2px 0 12px rgba(0,0,0,0.15);
            }
        }
        #lp-stale-warning {
            display: none;
            background: #fff3cd;
            color: #856404;
            padding: 4px 12px;
            font-size: 13px;
            text-align: center;
            border-bottom: 1px solid #ffc107;
        }
        #lp-stale-warning.is-visible {
            display: block;
        }
        #lp-presence-prompt {
            display: none;
            position: absolute;
            top: 16px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 20;
            max-width: calc(100% - 32px);
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffc107;
            border-radius: 6px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.2);
            font-size: 14px;
        }
        #lp-presence-prompt.is-visible {
            display: flex;
        }
        #lp-presence-prompt button {
            flex: none;
            padding: 4px 14px;
            border: 1px solid #856404;
            border-radius: 4px;
            background: #fff;
            color: #856404;
            font-weight: 600;
            cursor: pointer;
        }
    </style>
@endpush

@section('content')
<div id="lp-player" class="lp-player">
    <header id="lp-header">
        {!! $headerFragment !!}
    </header>
    <div id="lp-stale-warning">{{ trans('langLearningPathProgressOutdated') }}</div>

    <div id="lp-body" class="lp-body">
        <main id="lp-content" class="lp-content">
            <iframe id="lp-iframe" name="scoFrame" src="{{ $moduleStartAssetPage }}" frameborder="0" allowfullscreen></iframe>
            <div id="lp-presence-prompt" role="alertdialog" aria-live="assertive" aria-labelledby="lp-presence-text">
                <span id="lp-presence-text">{{ trans('langLPStillThere') }}</span>
                <button type="button" id="lp-presence-continue">{{ trim(trans('langContinue')) }}</button>
            </div>
        </main>

        <aside id="lp-sidebar" class="lp-sidebar">
            {!! $sidebarFragment !!}
        </aside>
    </div>
</div>
@endsection

@push('body_scripts')
<script type="text/javascript">
    window.eclassLP = window.eclassLP || {};

    /**
     * timeTracker — measures active viewing time for non-SCORM modules and sends it
     * to viewer.php?action=trackTime, which adds it to lp_user_module_progress.total_time.
     * SCORM SCOs report their own time.
     *
     * A second counts only while the tab is visible AND (the user was active
     * within IDLE_TIMEOUT, or media is playing). Content whose events we can't
     * observe (cross-origin pages, PDF plugin, embedded players) gets a longer
     * window, OPAQUE_IDLE_TIMEOUT, counted from when focus entered it.
     *
     * When the idle window expires, time isn't discarded: while the tab stays
     * visible and the browser window focused it is silently *held* (up to HOLD_CAP).
     * Any detected interaction credits the held time, with no UI. Only after
     * PROMPT_AFTER without activity does a "Still there?" prompt appear. Leaving
     * the module or the page without interacting discards the held time, so an
     * absent user is credited at most the idle window.
     */
    window.eclassLP.timeTracker = (function() {
        const FLUSH_INTERVAL_MS = 60000;
        const IDLE_TIMEOUT_MS = 5 * 60000;
        const OPAQUE_IDLE_TIMEOUT_MS = 15 * 60000;
        const MAX_TICK_S = 5; // ignore large gaps between ticks (sleep, throttling)
        const PROMPT_AFTER_MS = 20 * 60000; // idle time before the "Still there?" prompt
        const HOLD_CAP_S = 60 * 60; // max held time creditable on confirmation
        const ACTIVITY_EVENTS = ['mousemove', 'mousedown', 'keydown', 'wheel', 'touchstart', 'scroll'];
        const url = {!! json_encode($trackTimeUrl) !!};
        const token = {!! json_encode($csrfToken) !!};

        let umpId = 0;
        let pending = 0;   // active seconds not yet sent
        let session = 0;   // active seconds in this module visit
        let lastActivity = Date.now();
        let lastTick = Date.now();
        let held = 0;      // idle-but-present seconds awaiting confirmation
        let prompting = false;
        const promptEl = document.getElementById('lp-presence-prompt');

        function showPrompt() {
            if (prompting) return;
            prompting = true;
            if (promptEl) promptEl.classList.add('is-visible');
        }

        function hidePrompt() {
            prompting = false;
            if (promptEl) promptEl.classList.remove('is-visible');
        }

        // user confirmed presence: credit the held time
        function confirmPresence() {
            pending += held;
            session += held;
            held = 0;
            hidePrompt();
            flush(false);
        }

        function markActive() {
            lastActivity = Date.now();
            if (held > 0 || prompting) confirmPresence();
        }

        function iframeEl() { return document.getElementById('lp-iframe'); }

        function frameDoc() {
            try { return iframeEl().contentDocument; } catch (e) { return null; }
        }

        // Focus is inside content that doesn't expose its events to us
        function focusInOpaqueContent() {
            if (document.activeElement !== iframeEl()) return false;
            let doc = frameDoc();
            if (!doc) return true; // cross-origin
            let inner = doc.activeElement;
            return !!inner && ['IFRAME', 'EMBED', 'OBJECT'].includes(inner.tagName);
        }

        function mediaPlaying() {
            let docs = [frameDoc()];
            try {
                if (docs[0]) {
                    docs[0].querySelectorAll('iframe').forEach(function(f) {
                        try { docs.push(f.contentDocument); } catch (e) { /* cross-origin */ }
                    });
                }
            } catch (e) { /* ignore */ }
            return docs.some(function(doc) {
                if (!doc) return false;
                try {
                    return Array.from(doc.querySelectorAll('video, audio'))
                        .some(function(m) { return !m.paused && !m.ended; });
                } catch (e) { return false; }
            });
        }

        function bindFrameActivity() {
            let doc = frameDoc();
            if (!doc) return;
            ACTIVITY_EVENTS.forEach(function(ev) {
                doc.addEventListener(ev, markActive, { passive: true, capture: true });
            });
        }

        function tick() {
            let now = Date.now();
            let dt = Math.min((now - lastTick) / 1000, MAX_TICK_S);
            lastTick = now;
            if (!umpId || document.visibilityState !== 'visible') return;
            let idleLimit = focusInOpaqueContent() ? OPAQUE_IDLE_TIMEOUT_MS : IDLE_TIMEOUT_MS;
            if ((now - lastActivity) < idleLimit || mediaPlaying()) {
                pending += dt;
                session += dt;
                return;
            }
            // idle: silently hold the time while the window stays focused (user may be reading);
            // ask only after a longer quiet period
            if (document.hasFocus()) {
                held = Math.min(HOLD_CAP_S, held + dt);
            }
            if ((now - lastActivity) >= Math.max(PROMPT_AFTER_MS, idleLimit)) {
                showPrompt();
            }
        }

        function flush(useBeacon) {
            let delta = Math.floor(pending);
            if (!umpId || delta <= 0) return;
            pending -= delta;
            let params = new URLSearchParams({
                ump_id: umpId, delta: delta, session: Math.floor(session), token: token
            });
            if (useBeacon && navigator.sendBeacon && navigator.sendBeacon(url, params)) return;
            let sentFor = umpId;
            fetch(url, { method: 'POST', body: params, credentials: 'same-origin', keepalive: true })
                .catch(function() {
                    // network failure: keep the time for the next flush if still on the same module
                    if (umpId === sentFor) pending += delta;
                });
        }

        function stop() {
            flush(false);
            umpId = 0;
            pending = 0;
            session = 0;
            held = 0; // unconfirmed time is discarded
            hidePrompt();
        }

        function start(id) {
            stop();
            umpId = parseInt(id, 10) || 0;
            markActive();
            lastTick = Date.now();
        }

        // activity in the player chrome
        ACTIVITY_EVENTS.forEach(function(ev) {
            window.addEventListener(ev, markActive, { passive: true, capture: true });
        });
        // focus moving into the iframe (incl. cross-origin): parent window blurs
        window.addEventListener('blur', function() {
            setTimeout(function() {
                if (document.activeElement === iframeEl()) markActive();
            }, 0);
        });
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'hidden') {
                flush(true);
            } else {
                lastTick = Date.now();
                // returning to the tab doesn't confirm held time / an open prompt
                // (only explicit interaction does)
                if (!prompting && held === 0) markActive();
            }
        });
        window.addEventListener('pagehide', function() { flush(true); });

        let continueBtn = document.getElementById('lp-presence-continue');
        if (continueBtn) {
            continueBtn.addEventListener('click', function() { markActive(); });
        }

        let frame = iframeEl();
        if (frame) {
            frame.addEventListener('load', bindFrameActivity);
            bindFrameActivity();
        }

        setInterval(tick, 1000);
        setInterval(function() { flush(false); }, FLUSH_INTERVAL_MS);

        return { start: start, stop: stop, flush: flush };
    })();

    @if ($initialTrackTime)
    window.eclassLP.timeTracker.start({{ (int) $initialUmpId }});
    @endif
</script>
<script type="text/javascript">
    window.eclassLP.closeUrl = document.querySelector('#lp-header [data-close-url]')?.getAttribute('data-close-url') || '';

    function bindHeaderEvents() {
        let toggle = document.getElementById('lp-sidebar-toggle');
        if (toggle) {
            toggle.addEventListener('click', function() {
                let body = document.getElementById('lp-body');
                if (body) {
                    body.classList.toggle('sidebar-open');
                }
            });
        }

        let exitBtn = document.getElementById('lp-exit');
        if (exitBtn) {
            exitBtn.addEventListener('click', function(e) {
                e.preventDefault();
                let dest = exitBtn.getAttribute('href') || window.eclassLP.closeUrl;
                if (dest && window.eclassLP.confirmLeave()) {
                    window.location.href = dest;
                }
            });
        }
    }

    /**
     * _refreshFragment — fetch an HTML fragment into a container.
     * On failure: retry once after 2 s, then show #lp-stale-warning.
     * On success: auto-clear #lp-stale-warning if visible.
     */
    function _refreshFragment(url, containerId, afterInsert) {
        let staleEl = document.getElementById('lp-stale-warning');

        function doFetch(isRetry) {
            fetch(url)
                .then(function(resp) {
                    if (!resp.ok) throw new Error('HTTP ' + resp.status);
                    return resp.text();
                })
                .then(function(html) {
                    document.getElementById(containerId).innerHTML = html;
                    if (typeof afterInsert === 'function') afterInsert();
                    // Clear stale indicator on success
                    if (staleEl) staleEl.classList.remove('is-visible');
                })
                .catch(function(err) {
                    console.warn('[eclassLP] Fragment refresh failed (' + containerId + '):', err);
                    if (!isRetry) {
                        setTimeout(function() { doFetch(true); }, 2000);
                    } else {
                        // Both attempts failed — show stale warning
                        console.warn('[eclassLP] Fragment refresh retry also failed (' + containerId + '). Showing stale indicator.');
                        if (staleEl) staleEl.classList.add('is-visible');
                    }
                });
        }

        doFetch(false);
    }

    function refreshHeader() {
        _refreshFragment(
            '{{ $urlAppend }}modules/learnPath/viewer.php?course={{ $course_code }}&fragment=header{!! $unitParamPlain !!}',
            'lp-header',
            function() {
                window.eclassLP.closeUrl = document.querySelector('#lp-header [data-close-url]')?.getAttribute('data-close-url') || '';
                bindHeaderEvents();
            }
        );
    }

    function refreshToc() {
        _refreshFragment(
            '{{ $urlAppend }}modules/learnPath/viewer.php?course={{ $course_code }}&fragment=toc{!! $unitParamPlain !!}',
            'lp-sidebar'
        );
    }

    window.eclassLP.onCommit = function() {
        refreshHeader();
        refreshToc();
    };

    /**
     * Leave guard of a running exercise attempt. The exercise wrapper's attempt page
     * (modules/learnPath/exercise.php, inside the iframe) sets it to {message, release}.
     * Its other pages set it back to null. Every way the player leaves or replaces the
     * current module asks through confirmLeave() first. release() cancels the attempt
     * and removes the page's own leave prompt, so it must run while the attempt page
     * is still loaded (before the iframe is blanked or the player unloads).
     * Closing the tab or typing an address is left to the browser's native prompt.
     */
    window.eclassLP.exerciseGuard = null;

    window.eclassLP.confirmLeave = function() {
        let guard = window.eclassLP.exerciseGuard;
        if (!guard) return true;
        if (!window.confirm(guard.message)) return false;
        try {
            guard.release();
        } catch (e) {
            console.warn('[eclassLP] Exercise leave guard release failed:', e);
        }
        window.eclassLP.exerciseGuard = null;
        return true;
    };

    bindHeaderEvents();

    // ====================================================
    // AJAX-based module navigation
    // ====================================================

    let _navInProgress = false; // double-click guard

    /**
     * Extract module_id from a viewer URL
     */
    function _extractModuleId(href) {
        if (!href) return null;
        let match = href.match(/[?&]module_id=(\d+)/);
        return match ? match[1] : null;
    }

    /**
     * Build the prepareModule endpoint URL for a given module_id
     */
    function _buildPrepareUrl(moduleId) {
        return '{{ $urlAppend }}modules/learnPath/viewer.php?course={{ $course_code }}{!! $unitParamPlain !!}&action=prepareModule&module_id=' + moduleId;
    }

    /**
     * navigateToModule — AJAX navigation to a new module.
     * Fires SCORM commit and prepareModule fetch in parallel (they are
     * data-independent: commit writes CURRENT module's progress row,
     * prepareModule reads TARGET module's data), then updates the UI.
     * Falls back to full page reload on any failure.
     */
    function navigateToModule(moduleId, fullHref, pushHistory) {
        if (_navInProgress) return;

        // Running exercise attempt: ask once, nothing has been changed yet
        if (!window.eclassLP.confirmLeave()) {
            if (pushHistory === false) {
                // back/forward already moved the URL: put back an entry for the module on screen.
                // (pushState, not history.go(): going back would also traverse the iframe's own
                // entries and trigger the exercise page's leave prompt)
                history.pushState(_currentHistoryState, '', _currentHistoryHref);
            }
            return;
        }

        _navInProgress = true;

        // Safety timeout: reset nav lock if neither .then() nor .catch() fires
        let navSafetyTimer = setTimeout(function() {
            if (_navInProgress) {
                _navInProgress = false;
                console.warn('[eclassLP] Navigation safety timeout — resetting lock');
            }
        }, 15000);

        // Stop media and abort in-flight video range requests to free connections
        try {
            let iframeDoc = document.getElementById('lp-iframe').contentDocument;
            if (iframeDoc) {
                iframeDoc.querySelectorAll('video, audio').forEach(function(el) {
                    el.pause();
                    el.removeAttribute('src');
                    el.load();
                });
            }
        } catch(e) { /* cross-origin iframe — ignore */ }

        // Flush time tracked on the module we're leaving (no-op for SCORM)
        window.eclassLP.timeTracker.stop();

        // Blank iframe to release all network connections from old module
        document.getElementById('lp-iframe').src = 'about:blank';

        // Fire SCORM commit (best-effort, don't block navigation on it)
        if (window.eclassLP && window.eclassLP.isScorm && typeof doCommitAwaitable === 'function') {
            doCommitAwaitable();
        }

        // AbortController timeout: abort fetch after 10s to prevent indefinite hang
        let controller = new AbortController();
        let fetchTimer = setTimeout(function() { controller.abort(); }, 10000);

        fetch(_buildPrepareUrl(moduleId), { signal: controller.signal })
            .then(function(resp) {
                clearTimeout(fetchTimer);
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                return resp.json();
            }).then(function(data) {
            clearTimeout(navSafetyTimer);
            if (!data.ok) throw new Error(data.error || 'prepareModule failed');

            // Update iframe
            let iframe = document.getElementById('lp-iframe');
            iframe.src = data.moduleStartAssetPage;

            // Update SCORM API state
            if (data.isScorm && data.scormData && typeof resetScormApi === 'function') {
                resetScormApi({
                    sco: data.scormData.sco,
                    ump_id: data.scormData.ump_id,
                    commitUrl: data.commitUrl
                });
            } else if (typeof deactivateScormApi === 'function') {
                deactivateScormApi();
            }

            // Start time tracking for non-SCORM content
            if (data.trackTime && data.umpId) {
                window.eclassLP.timeTracker.start(data.umpId);
            }

            // Refresh TOC and header
            refreshHeader();
            refreshToc();

            // Update browser history
            if (pushHistory !== false && fullHref) {
                history.pushState({ moduleId: moduleId }, '', fullHref);
            }
            _currentHistoryState = history.state;
            _currentHistoryHref = window.location.href;

            _navInProgress = false;
        }).catch(function(err) {
            clearTimeout(navSafetyTimer);
            clearTimeout(fetchTimer);
            console.warn('[eclassLP] AJAX navigation failed, falling back to full page reload:', err);
            _navInProgress = false;
            // Graceful fallback: full page reload
            if (fullHref) {
                window.location.href = fullHref;
            }
        });
    }

    // Intercept TOC and prev/next links: AJAX navigation
    document.addEventListener('click', function(e) {
        let link = e.target.closest('a.lp-nav-link');
        if (!link) return;
        e.preventDefault();

        let href = link.getAttribute('href');
        let moduleId = _extractModuleId(href);
        if (!moduleId) return;

        navigateToModule(moduleId, href, true);
    });

    // Browser back/forward via popstate
    // Store initial state
    (function() {
        let initialModuleId = '{{ $initialModuleId }}';
        if (!history.state) {
            history.replaceState({ moduleId: initialModuleId }, '', window.location.href);
        }
    })();
    // history entry of the module on screen (restored when leaving an exercise attempt is declined)
    let _currentHistoryState = history.state;
    let _currentHistoryHref = window.location.href;

    window.addEventListener('popstate', function(e) {
        if (e.state && e.state.moduleId) {
            navigateToModule(e.state.moduleId, window.location.href, false);
        }
    });
</script>

{!! $scormApiScript !!}

<script type="text/javascript">
    // If the initial module is not SCORM, deactivate the API immediately.
    // The API objects persist so they can be re-activated by resetScormApi() during AJAX navigation.
    @if (!$isScorm)
    if (typeof deactivateScormApi === 'function') {
        deactivateScormApi();
    }
    @endif
</script>

<script type="text/javascript">
    // beforeunload — fire-and-forget commit via sendBeacon
    // Registered unconditionally: with AJAX navigation, isScorm can change dynamically.
    window.addEventListener('beforeunload', function() {
        if (typeof do_commit_beacon === 'function') {
            do_commit_beacon();
        }
    });

    // User-presence recorder — ping every 5 minutes
    (function() {
        let presenceUrl = '{{ $presenceUrl }}';
        setInterval(function() {
            let xhr = new XMLHttpRequest();
            xhr.open('GET', presenceUrl, true);
            xhr.send();
        }, 300000); // 5 minutes
    })();
</script>
@endpush
