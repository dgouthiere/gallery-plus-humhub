(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    var state = {
        open: false,
        grid: null,
        items: [],
        index: 0,
        scale: 1,
        x: 0,
        y: 0,
        drag: null,
        lastFocused: null,
        loadToken: 0,
        preloaded: {},
        preloading: {},
        preloaders: {},
        labels: {},
        icons: { full: '', fullLoading: '' },
        fullLoading: false
    };

    var el = null;

    function clamp(value, min, max) {
        return Math.min(max, Math.max(min, value));
    }

    function gridIcon(grid, key) {
        return grid ? (grid.getAttribute('data-gp-viewer-icon-' + key) || '') : '';
    }

    function setFullIcon(kind) {
        if (!el || !el.fullIcon) {
            return;
        }

        el.fullIcon.innerHTML = kind === 'loading'
            ? (state.icons.fullLoading || '')
            : (state.icons.full || '');
    }

    function applyViewerIcons(grid) {
        if (!el) {
            return;
        }

        el.close.innerHTML = gridIcon(grid, 'close');
        el.prev.innerHTML = gridIcon(grid, 'prev');
        el.next.innerHTML = gridIcon(grid, 'next');
        el.exif.innerHTML = gridIcon(grid, 'exif');
        setFullIcon('full');
    }

    function build() {
        if (el) {
            return el;
        }

        var viewer = document.createElement('div');
        viewer.className = 'gp-viewer d-none';
        viewer.setAttribute('role', 'dialog');
        viewer.setAttribute('aria-modal', 'true');

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'gp-viewer__close';

        var prev = document.createElement('button');
        prev.type = 'button';
        prev.className = 'gp-viewer__nav gp-viewer__nav--prev';

        var next = document.createElement('button');
        next.type = 'button';
        next.className = 'gp-viewer__nav gp-viewer__nav--next';

        var stage = document.createElement('div');
        stage.className = 'gp-viewer__stage';

        var image = document.createElement('img');
        image.className = 'gp-viewer__image';
        image.alt = '';
        image.draggable = false;
        image.addEventListener('load', function () {
            if (state.open) {
                fitImage();
                applyTransform();
            }
        });

        var thumbs = document.createElement('div');
        thumbs.className = 'gp-viewer__thumbs';

        var corner = document.createElement('div');
        corner.className = 'gp-viewer__corner';
        corner.hidden = true;

        var full = document.createElement('button');
        full.type = 'button';
        full.className = 'gp-viewer__full';
        full.hidden = true;

        var fullIcon = document.createElement('span');
        fullIcon.className = 'gp-viewer__full-icon';
        fullIcon.setAttribute('aria-hidden', 'true');

        var fullLabel = document.createElement('span');
        fullLabel.className = 'gp-viewer__full-label';
        fullLabel.textContent = 'Original';

        full.appendChild(fullIcon);
        full.appendChild(fullLabel);

        var exif = document.createElement('a');
        exif.className = 'gp-viewer__exif';
        exif.href = '#';
        exif.setAttribute('data-action-click', 'ui.modal.load');

        corner.appendChild(exif);
        corner.addEventListener('pointerdown', function (event) {
            event.stopPropagation();
        });

        stage.appendChild(image);
        stage.appendChild(corner);
        viewer.appendChild(close);
        viewer.appendChild(full);
        viewer.appendChild(prev);
        viewer.appendChild(stage);
        viewer.appendChild(thumbs);
        viewer.appendChild(next);
        document.body.appendChild(viewer);

        el = {
            viewer: viewer,
            stage: stage,
            image: image,
            thumbs: thumbs,
            corner: corner,
            exif: exif,
            full: full,
            fullIcon: fullIcon,
            fullLabel: fullLabel,
            close: close,
            prev: prev,
            next: next
        };

        full.addEventListener('click', function (event) {
            event.stopPropagation();
            loadFullImage();
        });

        close.addEventListener('click', closeViewer);
        prev.addEventListener('click', function (event) {
            event.stopPropagation();
            navigate(-1);
        });
        next.addEventListener('click', function (event) {
            event.stopPropagation();
            navigate(1);
        });

        stage.addEventListener('wheel', onWheel, { passive: false });
        stage.addEventListener('pointerdown', onPointerDown);

        return el;
    }

    function init(grid) {
        if (!grid || grid.getAttribute('data-gp-viewer-initialized') === '1') {
            return;
        }
        grid.setAttribute('data-gp-viewer-initialized', '1');

        grid.addEventListener('click', function (event) {
            if (event.target.closest('.dropdown, [data-gp-action], [data-gp-no-viewer]')) {
                return;
            }

            var item = event.target.closest('[data-gp-viewer-open]');
            if (!item || !grid.contains(item)) {
                return;
            }

            event.preventDefault();

            var selection = grid._gpSelectionApi;

            if (selection && typeof selection.viewerItemsFor === 'function') {
                var viewerItems = selection.viewerItemsFor(item);

                if (viewerItems === false) {
                    return;
                }

                if (viewerItems && viewerItems.length) {
                    open(grid, item, viewerItems);
                    return;
                }
            }

            open(grid, item);
        });

        var initialId = grid.getAttribute('data-gp-viewer-initial-id');
        if (initialId) {
            var openInitial = function () {
                var selector = '[data-gp-viewer-open][data-gp-item-id="'
                    + initialId.replace(/"/g, '') + '"]';
                var item = grid.querySelector(selector);

                if (item) {
                    open(grid, item);
                }
            };

            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(openInitial);
            } else {
                window.setTimeout(openInitial, 0);
            }
        }
    }

    function collectItems(grid, allowedElements) {
        var items = [];
        var elements = allowedElements
            ? Array.prototype.slice.call(allowedElements)
            : Array.prototype.slice.call(grid.querySelectorAll('[data-gp-viewer-open]'));

        elements.forEach(function (item) {
            items.push({
                url: item.getAttribute('data-gp-viewer-url') || '',
                full: item.getAttribute('data-gp-viewer-full-url') || item.getAttribute('data-gp-viewer-url') || '',
                thumb: item.getAttribute('data-gp-viewer-thumb') || item.getAttribute('data-gp-viewer-url') || '',
                ratio: parseFloat(item.getAttribute('data-gp-viewer-ratio')) || 1,
                alt: item.getAttribute('data-gp-viewer-alt') || '',
                exifUrl: item.getAttribute('data-gp-viewer-exif-url') || '',
                element: item
            });
        });

        return items;
    }

    function open(grid, item, allowedElements) {
        var items = collectItems(grid, allowedElements);
        var index = -1;

        for (var i = 0; i < items.length; i++) {
            if (items[i].element === item) {
                index = i;
                break;
            }
        }

        if (index < 0) {
            return;
        }

        build();

        if (state.grid !== grid) {
            state.preloaded = {};
            state.preloading = {};
            state.preloaders = {};
        }

        state.grid = grid;
        state.items = items;
        state.index = index;
        state.open = true;
        state.lastFocused = document.activeElement;
        state.labels = {
            prev: grid.getAttribute('data-gp-viewer-prev-label') || 'Voir la photo précédente',
            next: grid.getAttribute('data-gp-viewer-next-label') || 'Voir la photo suivante',
            close: grid.getAttribute('data-gp-viewer-close-label') || 'Fermer le visualisateur',
            dialog: grid.getAttribute('data-gp-viewer-dialog-label') || 'Visualiseur d’images',
            exif: grid.getAttribute('data-gp-viewer-exif-label') || 'Données EXIF',
            exifTitle: grid.getAttribute('data-gp-viewer-exif-title') || 'Afficher les données EXIF',
            fullLabel: grid.getAttribute('data-gp-viewer-full-label') || 'Original',
            fullTitle: grid.getAttribute('data-gp-viewer-full-title') || 'Afficher l’image en qualité originale',
            fullLoading: grid.getAttribute('data-gp-viewer-full-loading') || 'Chargement de l’image originale…'
        };

        state.icons = {
            full: gridIcon(grid, 'full'),
            fullLoading: gridIcon(grid, 'full-loading')
        };
        applyViewerIcons(grid);

        el.viewer.setAttribute('aria-label', state.labels.dialog);
        el.close.title = state.labels.close;
        el.close.setAttribute('aria-label', state.labels.close);
        el.prev.title = state.labels.prev;
        el.prev.setAttribute('aria-label', state.labels.prev);
        el.next.title = state.labels.next;
        el.next.setAttribute('aria-label', state.labels.next);
        el.full.title = state.labels.fullTitle;
        el.full.setAttribute('aria-label', state.labels.fullTitle);

        el.viewer.classList.remove('d-none');
        document.body.classList.add('gp-viewer-open');

        buildThumbs();
        show(index);
        el.close.focus({ preventScroll: true });
    }

    function buildThumbs() {
        if (!el) {
            return;
        }

        el.thumbs.innerHTML = '';

        state.items.forEach(function (item, index) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'gp-viewer__thumb';
            button.title = item.alt || '';
            button.setAttribute('aria-label', item.alt || '');
            button.style.setProperty('--gp-thumb-ratio', String(item.ratio || 1));

            var thumbnail = document.createElement('img');
            thumbnail.src = item.thumb || item.url;
            thumbnail.alt = '';
            thumbnail.draggable = false;

            button.appendChild(thumbnail);
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                show(index);
            });

            el.thumbs.appendChild(button);
        });
    }

    function closeViewer() {
        if (!state.open || !el) {
            return;
        }

        state.open = false;
        state.grid = null;
        state.items = [];
        state.index = 0;
        state.drag = null;
        state.loadToken++;

        el.viewer.classList.add('d-none');
        el.viewer.classList.remove('is-pannable', 'is-grabbing');
        el.image.removeAttribute('src');
        el.image.alt = '';
        el.thumbs.innerHTML = '';
        el.corner.hidden = true;
        resetFullButton();
        setExifActionUrl('');
        document.body.classList.remove('gp-viewer-open');

        if (state.lastFocused && typeof state.lastFocused.focus === 'function') {
            state.lastFocused.focus({ preventScroll: true });
        }
        state.lastFocused = null;
    }

    function setExifActionUrl(exifUrl) {
        if (!el || !el.exif) {
            return;
        }

        var url = exifUrl ? String(exifUrl) : '';

        if (url === '') {
            el.exif.removeAttribute('href');
            el.exif.removeAttribute('data-action-url');
        } else {
            el.exif.href = url;
            el.exif.setAttribute('data-action-url', url);
        }

        // HumHub action bindings read the URL through jQuery.data(), which
        // caches the value of the persistent viewer button between images.
        if (window.jQuery) {
            var $exif = window.jQuery(el.exif);

            if (url === '') {
                $exif.removeData('action-url');
            } else {
                $exif.data('action-url', url);
            }
        }
    }

    function updateExifAction(item) {
        if (!el || !el.corner || !el.exif) {
            return;
        }

        var exifUrl = item && item.exifUrl ? String(item.exifUrl) : '';
        el.corner.hidden = exifUrl === '';
        setExifActionUrl(exifUrl);

        if (exifUrl === '') {
            el.exif.removeAttribute('aria-label');
            el.exif.removeAttribute('title');
            return;
        }

        var title = state.labels.exifTitle || state.labels.exif || '';
        el.exif.setAttribute('aria-label', title);
        el.exif.title = title;
    }

    function positionCorner() {
        if (!el || !el.corner || el.corner.hidden) {
            return;
        }

        var item = state.items[state.index];
        if (!item || !item.exifUrl) {
            return;
        }

        var stageRect = el.stage.getBoundingClientRect();
        var imageRect = el.image.getBoundingClientRect();

        if (stageRect.width <= 0 || stageRect.height <= 0
            || imageRect.width <= 0 || imageRect.height <= 0) {
            return;
        }

        var zoneSize = el.corner.offsetWidth || 64;
        var right = Math.min(imageRect.right, stageRect.right);
        var top = Math.max(imageRect.top, stageRect.top);
        var left = right - zoneSize;

        if (left < stageRect.left) {
            left = stageRect.left;
        }

        if (top + zoneSize > stageRect.bottom) {
            top = Math.max(stageRect.top, stageRect.bottom - zoneSize);
        }

        el.corner.style.left = (left - stageRect.left) + 'px';
        el.corner.style.top = (top - stageRect.top) + 'px';
    }

    function resetFullButton() {
        state.fullLoading = false;

        if (!el || !el.full) {
            return;
        }

        el.full.hidden = true;
        el.full.disabled = false;
        setFullIcon('full');
        el.fullLabel.textContent = state.labels.fullLabel || 'Original';
    }

    function updateFullButton(item) {
        if (!el || !el.full) {
            return;
        }

        var preview = item ? (item.url || item.thumb || '') : '';
        var full = item ? (item.full || '') : '';
        var canLoad = full !== '' && full !== preview;

        state.fullLoading = false;
        el.full.hidden = !canLoad;
        el.full.disabled = false;
        setFullIcon('full');
        el.fullLabel.textContent = state.labels.fullLabel || 'Original';
        el.full.title = state.labels.fullTitle || '';
        el.full.setAttribute('aria-label', state.labels.fullTitle || state.labels.fullLabel || '');
    }

    function loadFullImage() {
        if (!state.open || !el || state.fullLoading) {
            return;
        }

        var item = state.items[state.index];
        if (!item) {
            return;
        }

        var preview = item.url || item.thumb || '';
        var full = item.full || '';

        if (full === '' || full === preview) {
            return;
        }

        var token = state.loadToken;
        state.fullLoading = true;
        el.full.disabled = true;
        setFullIcon('loading');
        el.fullLabel.textContent = state.labels.fullLoading || '';
        el.full.title = state.labels.fullLoading || '';
        el.full.setAttribute('aria-label', state.labels.fullLoading || '');

        var loader = new Image();

        loader.onload = function () {
            if (token !== state.loadToken || !state.open || state.items[state.index] !== item) {
                return;
            }

            state.fullLoading = false;
            el.image.src = full;
            el.full.hidden = true;
            el.full.disabled = false;
            setFullIcon('full');
            el.fullLabel.textContent = state.labels.fullLabel || 'Original';
        };

        loader.onerror = function () {
            if (token !== state.loadToken || !state.open || state.items[state.index] !== item) {
                return;
            }

            state.fullLoading = false;
            el.full.disabled = false;
            setFullIcon('full');
            el.fullLabel.textContent = state.labels.fullLabel || 'Original';
            el.full.title = state.labels.fullTitle || '';
            el.full.setAttribute('aria-label', state.labels.fullTitle || state.labels.fullLabel || '');
        };

        loader.src = full;
    }

    function show(index) {
        state.index = index;
        resetZoom();

        var item = state.items[index];
        if (!item) {
            return;
        }

        updateExifAction(item);
        updateFullButton(item);

        var token = ++state.loadToken;
        var thumb = item.thumb || item.url || '';
        var preview = item.url || thumb;

        el.image.alt = item.alt || '';
        fitImage();

        var isCurrent = function () {
            return token === state.loadToken && state.open;
        };

        var loadStage = function (src, callback) {
            var settled = false;

            var finish = function (loaded) {
                if (settled) {
                    return;
                }

                settled = true;
                el.image.removeEventListener('load', onLoad);
                el.image.removeEventListener('error', onError);

                if (!isCurrent()) {
                    return;
                }

                callback(loaded);
            };

            var onLoad = function () {
                finish(true);
            };

            var onError = function () {
                finish(false);
            };

            el.image.addEventListener('load', onLoad);
            el.image.addEventListener('error', onError);
            el.image.src = src;

            if (el.image.complete && el.image.naturalWidth > 0) {
                window.setTimeout(function () {
                    finish(true);
                }, 0);
            }
        };

        // Only the thumbnail and capped preview are loaded automatically.
        // The original file is requested explicitly through the full button.
        loadStage(thumb, function () {
            if (preview === thumb) {
                preloadAround(index);
                return;
            }

            loadStage(preview, function () {
                // Preview loaded; keep the full original on demand.
            });

            preloadAround(index);
        });

        el.prev.disabled = index <= 0;
        el.next.disabled = index >= state.items.length - 1;

        var thumbs = el.thumbs.querySelectorAll('.gp-viewer__thumb');
        for (var i = 0; i < thumbs.length; i++) {
            thumbs[i].classList.toggle('is-active', i === index);
        }

        if (thumbs[index] && thumbs[index].scrollIntoView) {
            thumbs[index].scrollIntoView({ block: 'nearest', inline: 'center' });
        }
    }

    function navigate(delta) {
        if (!state.open) {
            return;
        }

        var next = state.index + delta;
        if (next < 0 || next >= state.items.length) {
            return;
        }

        show(next);
    }

    function preload(index) {
        var item = state.items[index];

        if (!item || !item.url || state.preloaded[index] || state.preloading[index]) {
            return Promise.resolve();
        }

        state.preloading[index] = true;

        return new Promise(function (resolve) {
            var loader = new Image();

            loader.onload = function () {
                state.preloaded[index] = true;
                state.preloading[index] = false;
                state.preloaders[index] = loader;
                resolve();
            };

            loader.onerror = function () {
                state.preloading[index] = false;
                resolve();
            };

            loader.src = item.url;
        });
    }

    function preloadAround(index) {
        var firstNeighbors = [];

        [-1, 1].forEach(function (delta) {
            if (state.items[index + delta]) {
                firstNeighbors.push(preload(index + delta));
            }
        });

        Promise.all(firstNeighbors).then(function () {
            if (!state.open) {
                return;
            }

            [-2, 2].forEach(function (delta) {
                preload(index + delta);
            });
        });
    }

    function resetZoom() {
        state.scale = 1;
        state.x = 0;
        state.y = 0;

        if (el) {
            el.image.style.transform = '';
            el.viewer.classList.remove('is-pannable', 'is-grabbing');
        }
    }

    function fitImage() {
        if (!el) {
            return;
        }

        var stageWidth = el.stage.clientWidth;
        var stageHeight = el.stage.clientHeight;
        var availableWidth = Math.max(1, stageWidth - 160);
        var availableHeight = Math.max(1, stageHeight - 80);
        var item = state.items[state.index];
        var ratio = item && item.ratio ? item.ratio : 1;

        if (el.image.naturalWidth > 0 && el.image.naturalHeight > 0) {
            ratio = el.image.naturalWidth / el.image.naturalHeight;
        }

        var width = availableWidth;
        var height = width / ratio;

        if (height > availableHeight) {
            height = availableHeight;
            width = height * ratio;
        }

        el.image.style.width = width + 'px';
        el.image.style.height = height + 'px';
        positionCorner();
    }

    function getPanLimits() {
        if (!el) {
            return { x: 0, y: 0 };
        }

        var stageWidth = el.stage.clientWidth;
        var stageHeight = el.stage.clientHeight;
        var imageWidth = el.image.offsetWidth * state.scale;
        var imageHeight = el.image.offsetHeight * state.scale;

        return {
            x: Math.abs(imageWidth - stageWidth) / 2,
            y: Math.abs(imageHeight - stageHeight) / 2,
            overflow: imageWidth > stageWidth || imageHeight > stageHeight
        };
    }

    function applyTransform() {
        if (!el) {
            return;
        }

        var limits = getPanLimits();
        state.x = clamp(state.x, -limits.x, limits.x);
        state.y = clamp(state.y, -limits.y, limits.y);

        el.image.style.transform = state.scale === 1
            ? ''
            : 'translate(' + state.x + 'px, ' + state.y + 'px) scale(' + state.scale + ')';

        el.viewer.classList.toggle('is-pannable', limits.overflow);
        positionCorner();
    }

    function onWheel(event) {
        if (!state.open || !el) {
            return;
        }

        event.preventDefault();

        var factor = event.deltaY < 0 ? 1.15 : 1 / 1.15;
        var previousScale = state.scale;
        var nextScale = clamp(previousScale * factor, 1, 5);

        if (nextScale === previousScale) {
            return;
        }

        var scaleFactor = nextScale / previousScale;
        var stageRect = el.stage.getBoundingClientRect();
        var centerX = stageRect.left + (stageRect.width / 2);
        var centerY = stageRect.top + (stageRect.height / 2);

        state.x = (event.clientX - centerX) * (1 - scaleFactor) + (state.x * scaleFactor);
        state.y = (event.clientY - centerY) * (1 - scaleFactor) + (state.y * scaleFactor);
        state.scale = nextScale;

        if (nextScale === 1) {
            state.x = 0;
            state.y = 0;
        }

        applyTransform();
    }

    function onPointerDown(event) {
        if (!state.open || !el || event.button !== 0) {
            return;
        }

        var limits = getPanLimits();
        if (state.scale <= 1 || !limits.overflow) {
            return;
        }

        event.preventDefault();

        state.drag = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            originX: state.x,
            originY: state.y,
            limits: limits
        };

        el.viewer.classList.add('is-grabbing');
    }

    document.addEventListener('pointermove', function (event) {
        if (!state.drag || !state.open || !el || event.pointerId !== state.drag.pointerId) {
            return;
        }

        var dx = event.clientX - state.drag.startX;
        var dy = event.clientY - state.drag.startY;

        state.x = clamp(state.drag.originX + dx, -state.drag.limits.x, state.drag.limits.x);
        state.y = clamp(state.drag.originY + dy, -state.drag.limits.y, state.drag.limits.y);

        el.image.style.transform = 'translate(' + state.x + 'px, ' + state.y + 'px) scale(' + state.scale + ')';
        positionCorner();
    });

    document.addEventListener('pointerup', function (event) {
        if (!state.drag || event.pointerId !== state.drag.pointerId) {
            return;
        }

        if (el) {
            el.viewer.classList.remove('is-grabbing');
        }
        state.drag = null;
    });

    document.addEventListener('pointercancel', function (event) {
        if (!state.drag || event.pointerId !== state.drag.pointerId) {
            return;
        }

        if (el) {
            el.viewer.classList.remove('is-grabbing');
        }
        state.drag = null;
    });

    window.addEventListener('resize', function () {
        if (state.open && el) {
            fitImage();
            applyTransform();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!state.open || document.body.classList.contains('modal-open')
            || document.querySelector('.modal.show, .modal.in')) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            closeViewer();
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            navigate(-1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            navigate(1);
        }
    });

    GalleryPlus.ImageViewer = {
        init: init,
        open: open
    };
}(window, document));
