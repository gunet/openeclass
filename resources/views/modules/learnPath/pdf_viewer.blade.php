<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="{{ $charset }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        html, body { margin: 0; height: 100%; }
        body { display: flex; flex-direction: column; font-family: sans-serif; font-size: 14px; background: #e9ecef; }
        #pdf-toolbar {
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
            padding: 6px 12px; background: #fff; border-bottom: 1px solid #dee2e6;
        }
        #pdf-toolbar .pdf-title { font-weight: 600; flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #pdf-toolbar button, #pdf-toolbar a {
            font: inherit; padding: 3px 9px; border: 1px solid #ced4da; border-radius: 4px;
            background: #f8f9fa; color: #212529; cursor: pointer; text-decoration: none; line-height: 1.4;
        }
        #pdf-toolbar button:hover, #pdf-toolbar a:hover { background: #e2e6ea; }
        #pdf-page-input { width: 3.5em; text-align: right; font: inherit; padding: 2px 4px; }
        #pdf-viewer { flex: 1 1 auto; overflow: auto; position: relative; }
        #pdf-pages { display: flex; flex-direction: column; align-items: center; gap: 16px; padding: 16px; }
        .pdf-page { position: relative; background: #fff; box-shadow: 0 2px 8px rgb(0 0 0 / 20%); flex: none; }
        .pdf-page canvas { display: block; }
        #pdf-status { padding: 24px; text-align: center; }
        /* pdf.js 2.x text layer: transparent, selectable text over the canvas (enables Ctrl+F) */
        .textLayer { position: absolute; inset: 0; overflow: hidden; line-height: 1; opacity: 0.25; }
        .textLayer > span { color: transparent; position: absolute; white-space: pre; cursor: text; transform-origin: 0% 0%; }
        .textLayer ::selection { background: rgb(0 0 255); }
    </style>
</head>
<body>
    <div id="pdf-toolbar" role="toolbar">
        <span class="pdf-title">{{ $title }}</span>
        <span>
            {{ trans('langPage') }}
            <input id="pdf-page-input" type="number" min="1" value="1" aria-label="{{ trans('langPage') }}">
            / <span id="pdf-page-count">-</span>
        </span>
        <button type="button" id="pdf-zoom-out" title="{{ trans('langLPPdfZoomOut') }}" aria-label="{{ trans('langLPPdfZoomOut') }}">&minus;</button>
        <button type="button" id="pdf-zoom-in" title="{{ trans('langLPPdfZoomIn') }}" aria-label="{{ trans('langLPPdfZoomIn') }}">+</button>
        <button type="button" id="pdf-fit-width" title="{{ trans('langLPPdfFitWidth') }}">&harr;</button>
        <a id="pdf-download" href="{{ $fileUrl }}" target="_blank" rel="noopener" download>{{ trans('langDownload') }}</a>
    </div>
    <div id="pdf-viewer">
        <div id="pdf-status" role="status">{{ trans('langLoading') }}</div>
        <div id="pdf-pages"></div>
    </div>

    <script src="{{ $urlAppend }}js/build_pdf/pdf.min.js"></script>
    <script>
    (function() {
        const FILE_URL = {!! json_encode($fileUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!};
        const MIN_SCALE = 0.25, MAX_SCALE = 4, ZOOM_STEP = 1.2, MAX_FIT_SCALE = 2;
        const viewer = document.getElementById('pdf-viewer');
        const pagesEl = document.getElementById('pdf-pages');
        const statusEl = document.getElementById('pdf-status');
        const pageInput = document.getElementById('pdf-page-input');

        let pdf = null;
        let scale = 1;
        let baseSize = null;     // unscaled size of page 1, used for not-yet-loaded pages
        const pages = [];        // { el, num, size (unscaled, once known), task, renderedScale }
        let observer = null;

        // Fall back to the browser's native viewer if pdf.js can't handle the file
        function fallback(err) {
            console.warn('[pdf viewer] falling back to native viewer:', err);
            window.location.replace(FILE_URL);
        }

        if (typeof pdfjsLib === 'undefined') { fallback('pdf.js not loaded'); return; }
        pdfjsLib.GlobalWorkerOptions.workerSrc = '{{ $urlAppend }}js/build_pdf/pdf.worker.min.js';

        function sizeOf(p) { return p.size || baseSize; }

        function layoutPage(p) {
            let s = sizeOf(p);
            p.el.style.width = Math.floor(s.width * scale) + 'px';
            p.el.style.height = Math.floor(s.height * scale) + 'px';
        }

        function releasePage(p) {
            p.gen++; // invalidates any in-flight render of this page
            if (p.task) { try { p.task.cancel(); } catch (e) { /* ignore */ } p.task = null; }
            p.el.replaceChildren();
            p.renderedScale = null;
        }

        async function renderPage(p) {
            if (p.renderedScale === scale || p.busy) return;
            p.busy = true;
            let gen = p.gen;
            let renderScale = scale;
            let stale = function() { return gen !== p.gen || renderScale !== scale; };
            try {
                let page = await pdf.getPage(p.num);
                if (stale()) return;
                let unscaled = page.getViewport({ scale: 1 });
                if (!p.size || p.size.width !== unscaled.width || p.size.height !== unscaled.height) {
                    p.size = { width: unscaled.width, height: unscaled.height };
                    layoutPage(p);
                }

                let viewport = page.getViewport({ scale: renderScale });
                let dpr = window.devicePixelRatio || 1;
                let canvas = document.createElement('canvas');
                canvas.width = Math.floor(viewport.width * dpr);
                canvas.height = Math.floor(viewport.height * dpr);
                canvas.style.width = Math.floor(viewport.width) + 'px';
                canvas.style.height = Math.floor(viewport.height) + 'px';

                p.task = page.render({
                    canvasContext: canvas.getContext('2d'),
                    viewport: viewport,
                    transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : null
                });
                await p.task.promise;
                p.task = null;
                if (stale()) return;

                let textLayer = document.createElement('div');
                textLayer.className = 'textLayer';
                p.el.replaceChildren(canvas, textLayer);
                p.renderedScale = renderScale;

                let textContent = await page.getTextContent();
                if (stale()) return;
                pdfjsLib.renderTextLayer({
                    textContent: textContent,
                    container: textLayer,
                    viewport: viewport,
                    textDivs: []
                });
            } catch (err) {
                p.task = null;
                if (!(err && err.name === 'RenderingCancelledException')) {
                    console.warn('[pdf viewer] page ' + p.num + ' failed:', err);
                }
            } finally {
                p.busy = false;
                // a render invalidated mid-flight while the page is still near the viewport: retry
                if (p.visible && p.renderedScale !== scale && gen !== p.gen) renderPage(p);
            }
        }

        function observeAll() {
            if (observer) observer.disconnect();
            // render pages within ~2 screens of the viewport, free the rest
            observer = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    let p = pages[entry.target.dataset.index];
                    p.visible = entry.isIntersecting;
                    if (entry.isIntersecting) {
                        renderPage(p);
                    } else {
                        releasePage(p);
                    }
                });
            }, { root: viewer, rootMargin: '200% 0px' });
            pages.forEach(function(p) { observer.observe(p.el); });
        }

        function currentPageNum() {
            let mid = viewer.scrollTop + viewer.clientHeight / 2;
            for (let i = 0; i < pages.length; i++) {
                let el = pages[i].el;
                if (el.offsetTop + el.offsetHeight >= mid) return i + 1;
            }
            return pages.length;
        }

        function setScale(newScale) {
            newScale = Math.min(MAX_SCALE, Math.max(MIN_SCALE, newScale));
            if (!pdf || Math.abs(newScale - scale) < 0.001) return;
            let ratio = viewer.scrollTop / Math.max(1, viewer.scrollHeight);
            scale = newScale;
            pages.forEach(function(p) { releasePage(p); layoutPage(p); });
            viewer.scrollTop = ratio * viewer.scrollHeight;
            observeAll();
        }

        function fitWidthScale() {
            let available = viewer.clientWidth - 32; // #pdf-pages padding
            return Math.min(MAX_FIT_SCALE, Math.max(MIN_SCALE, available / baseSize.width));
        }

        function goToPage(n) {
            n = Math.min(pages.length, Math.max(1, parseInt(n, 10) || 1));
            pages[n - 1].el.scrollIntoView({ block: 'start' });
        }

        document.getElementById('pdf-zoom-in').addEventListener('click', function() { setScale(scale * ZOOM_STEP); });
        document.getElementById('pdf-zoom-out').addEventListener('click', function() { setScale(scale / ZOOM_STEP); });
        document.getElementById('pdf-fit-width').addEventListener('click', function() { setScale(fitWidthScale()); });
        pageInput.addEventListener('change', function() { goToPage(pageInput.value); });

        let scrollPending = false;
        viewer.addEventListener('scroll', function() {
            if (scrollPending) return;
            scrollPending = true;
            requestAnimationFrame(function() {
                scrollPending = false;
                if (document.activeElement !== pageInput) pageInput.value = currentPageNum();
            });
        }, { passive: true });

        pdfjsLib.getDocument({ url: FILE_URL, withCredentials: true }).promise.then(async function(doc) {
            pdf = doc;
            let first = await pdf.getPage(1);
            let vp = first.getViewport({ scale: 1 });
            baseSize = { width: vp.width, height: vp.height };
            scale = fitWidthScale();

            document.getElementById('pdf-page-count').textContent = pdf.numPages;
            pageInput.max = pdf.numPages;
            statusEl.remove();

            for (let i = 1; i <= pdf.numPages; i++) {
                let el = document.createElement('div');
                el.className = 'pdf-page';
                el.dataset.index = i - 1;
                el.setAttribute('aria-label', {!! json_encode(trans('langPage'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!} + ' ' + i);
                let p = { el: el, num: i, size: i === 1 ? baseSize : null, task: null, renderedScale: null, gen: 0, busy: false, visible: false };
                pages.push(p);
                layoutPage(p);
                pagesEl.appendChild(el);
            }
            observeAll();
        }).catch(fallback);
    })();
    </script>
</body>
</html>
