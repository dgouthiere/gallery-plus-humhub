(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    var root = null;
    var active = false;
    var hadBrowserFullscreen = false;
    var browserFullscreenOwned = false;
    var globalBound = false;

    function urlHasFullscreen() {
        try {
            return new URL(window.location.href).searchParams.get('gpFullscreen') === '1';
        } catch (exception) {
            return false;
        }
    }

    function fullscreenUrl(isActive) {
        try {
            var url = new URL(window.location.href);

            if (isActive) {
                url.searchParams.set('gpFullscreen', '1');
            } else {
                url.searchParams.delete('gpFullscreen');
            }

            return url.pathname + url.search + url.hash;
        } catch (exception) {
            return window.location.href;
        }
    }

    function fullscreenElement() {
        return document.fullscreenElement
            || document.webkitFullscreenElement
            || document.mozFullScreenElement
            || document.msFullscreenElement
            || null;
    }

    function requestBrowserFullscreen() {
        var element = document.documentElement;

        if (!element) {
            return;
        }

        var request = element.requestFullscreen
            || element.webkitRequestFullscreen
            || element.webkitRequestFullScreen
            || element.mozRequestFullScreen
            || element.msRequestFullscreen;

        if (!request) {
            browserFullscreenOwned = false;
            return;
        }

        browserFullscreenOwned = true;

        try {
            var result = request.call(element, { navigationUI: 'hide' });

            if (result && typeof result.catch === 'function') {
                result.catch(function () {
                    browserFullscreenOwned = false;
                    // The browser refused fullscreen; the fixed panel still works.
                });
            }
        } catch (exception) {
            browserFullscreenOwned = false;
            // Fullscreen is not available in this context.
        }
    }

    function exitBrowserFullscreen() {
        if (!fullscreenElement()) {
            return;
        }

        var exit = document.exitFullscreen
            || document.webkitExitFullscreen
            || document.webkitCancelFullScreen
            || document.mozCancelFullScreen
            || document.msExitFullscreen;

        if (!exit) {
            return;
        }

        try {
            var result = exit.call(document);

            if (result && typeof result.catch === 'function') {
                result.catch(function () {
                    // Ignore exit failures.
                });
            }
        } catch (exception) {
            // Ignore exit failures.
        }
    }

    function syncFormInputs(isActive) {
        document.querySelectorAll(
            'form[data-gp-filter-form], form[data-gp-gallery-fullscreen-form]'
        ).forEach(function (form) {
            var input = form.querySelector('input[name="gpFullscreen"]');

            if (isActive) {
                if (!input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'gpFullscreen';
                    form.appendChild(input);
                }

                input.value = '1';
            } else if (input && input.parentNode) {
                input.parentNode.removeChild(input);
            }
        });
    }

    function syncLinks(isActive) {
        document.querySelectorAll('[data-gp-gallery-fullscreen-link]').forEach(function (link) {
            var href = link.getAttribute('href');

            if (!href) {
                return;
            }

            try {
                var url = new URL(href, window.location.origin);

                if (isActive) {
                    url.searchParams.set('gpFullscreen', '1');
                } else {
                    url.searchParams.delete('gpFullscreen');
                }

                link.setAttribute('href', url.pathname + url.search + url.hash);
            } catch (exception) {
                // Ignore malformed links.
            }
        });
    }

    function syncUi() {
        if (root) {
            var fullscreenClass = root.dataset.gpGalleryFullscreenMode === 'manage'
                ? 'gallery-plus-manage--fullscreen'
                : 'gallery-plus-view--fullscreen';

            root.classList.toggle(fullscreenClass, active);
            root.dataset.gpGalleryFullscreenActive = active ? '1' : '0';
        }

        document.body.classList.toggle('gp-gallery-fullscreen-open', active);

        document.querySelectorAll('[data-gp-gallery-fullscreen-enter]').forEach(function (element) {
            element.hidden = active;
        });

        document.querySelectorAll('[data-gp-gallery-fullscreen-exit]').forEach(function (element) {
            element.hidden = !active;
        });

        document.querySelectorAll('[data-gp-gallery-fullscreen-back]').forEach(function (element) {
            element.hidden = active;
        });

        syncFormInputs(active);
        syncLinks(active);
    }

    function setActive(isActive, options) {
        options = options || {};

        if (active === isActive) {
            syncUi();
            return;
        }

        if (options.history !== false) {
            if (isActive) {
                if (window.history && window.history.pushState) {
                    window.history.pushState({ gpGalleryFullscreen: true }, '', fullscreenUrl(true));
                } else {
                    window.location.href = fullscreenUrl(true);
                    return;
                }
            } else if (window.history
                && window.history.state
                && window.history.state.gpGalleryFullscreen
                && window.history.back) {
                window.history.back();
            } else if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', fullscreenUrl(false));
            } else {
                window.location.href = fullscreenUrl(false);
                return;
            }
        }

        active = isActive;
        syncUi();

        if (isActive) {
            if (options.browserFullscreen !== false) {
                requestBrowserFullscreen();
            }
        } else {
            browserFullscreenOwned = false;
            hadBrowserFullscreen = false;
            exitBrowserFullscreen();
        }
    }

    function onPopState() {
        var next = urlHasFullscreen();

        if (next === active) {
            return;
        }

        setActive(next, {
            history: false,
            browserFullscreen: false
        });
    }

    function onKeyDown(event) {
        if (event.key !== 'Escape' || !active || event.defaultPrevented) {
            return;
        }

        if (document.body.classList.contains('modal-open')
            || document.body.classList.contains('gp-viewer-open')
            || document.body.classList.contains('gp-board-overlay-open')
            || document.querySelector('.modal.show, .modal.in, .gp-board-overlay')) {
            return;
        }

        event.preventDefault();
        setActive(false, { history: true });
    }

    function onFullscreenChange() {
        if (fullscreenElement()) {
            if (browserFullscreenOwned) {
                hadBrowserFullscreen = true;
            }

            return;
        }

        var owned = hadBrowserFullscreen;
        hadBrowserFullscreen = false;
        browserFullscreenOwned = false;

        if (owned && active) {
            setActive(false, {
                history: true,
                browserFullscreen: false
            });
        }
    }

    function bindGlobalEvents() {
        if (globalBound) {
            return;
        }

        globalBound = true;

        window.addEventListener('popstate', onPopState);
        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('fullscreenchange', onFullscreenChange);
        document.addEventListener('webkitfullscreenchange', onFullscreenChange);
        document.addEventListener('mozfullscreenchange', onFullscreenChange);
        document.addEventListener('MSFullscreenChange', onFullscreenChange);
    }

    function bindToggle(selector, isActive) {
        document.querySelectorAll(selector).forEach(function (element) {
            if (element.dataset.gpGalleryFullscreenBound === '1') {
                return;
            }

            element.dataset.gpGalleryFullscreenBound = '1';

            element.addEventListener('click', function (event) {
                if (event.defaultPrevented
                    || event.button !== 0
                    || event.metaKey
                    || event.ctrlKey
                    || event.shiftKey
                    || event.altKey) {
                    return;
                }

                event.preventDefault();
                setActive(isActive, {
                    history: true,
                    browserFullscreen: isActive
                });
            });
        });
    }

    function init() {
        var nextRoot = document.querySelector('[data-gp-gallery-fullscreen-root]');

        if (!nextRoot) {
            root = null;
            active = false;
            return;
        }

        if (nextRoot.dataset.gpGalleryFullscreenInitialized === '1') {
            return;
        }

        nextRoot.dataset.gpGalleryFullscreenInitialized = '1';
        root = nextRoot;
        active = root.dataset.gpGalleryFullscreenActive === '1' || urlHasFullscreen();

        bindGlobalEvents();
        bindToggle('[data-gp-gallery-fullscreen-enter]', true);
        bindToggle('[data-gp-gallery-fullscreen-exit]', false);
        syncUi();
    }

    GalleryPlus.GalleryFullscreen = {
        init: init,
        setActive: setActive
    };

    function boot() {
        init();

        if (window.jQuery) {
            window.jQuery(document).on('pjax:success', init);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}(window, document));
