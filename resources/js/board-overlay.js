(function (window, document) {
    'use strict';

    var overlay = null;
    var exported = false;
    var saved = false;
    var galleryUrl = '';
    var boardUrl = '';
    var currentFragmentUrl = '';
    var fragments = {};
    var closePending = false;
    var autoOpenAttempts = 0;

    function fragmentRequest(url) {
        if (!url) {
            return Promise.reject(new Error('Missing board overlay URL.'));
        }

        if (!fragments[url]) {
            fragments[url] = fetch(url, {
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('Unable to load the board.');
                }

                return response.text();
            }).catch(function (error) {
                delete fragments[url];
                throw error;
            });
        }

        return fragments[url];
    }

    function prefetch(url) {
        fragmentRequest(url).catch(function () {
            // A failed prefetch is retried when the user opens the board.
        });
    }

    function ensureOverlay() {
        if (overlay) {
            return overlay;
        }

        overlay = document.createElement('div');
        overlay.className = 'gp-board-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', 'Planche à dessin');
        overlay.innerHTML = '<div class="gp-board-overlay__content"></div>';
        document.body.appendChild(overlay);

        return overlay;
    }

    function showLoading(root) {
        root.querySelector('.gp-board-overlay__content').innerHTML =
            '<div class="gp-board-overlay__loading">'
            + '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
            + '<span>Chargement de la planche…</span>'
            + '</div>';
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
            return;
        }

        try {
            var result = request.call(element, {navigationUI: 'hide'});

            if (result && typeof result.catch === 'function') {
                result.catch(function () {
                    // The browser refused fullscreen; the overlay still works.
                });
            }
        } catch (error) {
            // Fullscreen is not available in this context.
        }
    }

    function exitBrowserFullscreen() {
        if (!document.fullscreenElement
            && !document.webkitFullscreenElement
            && !document.mozFullScreenElement
            && !document.msFullscreenElement) {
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
        } catch (error) {
            // Ignore exit failures.
        }
    }

    function boardState() {
        return {
            gpBoardOverlay: true,
            boardUrl: boardUrl,
            fragmentUrl: currentFragmentUrl,
            galleryUrl: galleryUrl
        };
    }

    function overlayHostUrl() {
        var base = galleryUrl || window.location.href;

        try {
            var url = new URL(base, window.location.origin);
            url.searchParams.set('gpBoardOpen', '1');
            return url.pathname + url.search + url.hash;
        } catch (error) {
            return base;
        }
    }

    function cleanHostUrl() {
        var base = galleryUrl || window.location.href;

        try {
            var url = new URL(base, window.location.origin);
            url.searchParams.delete('gpBoardOpen');
            return url.pathname + url.search + url.hash;
        } catch (error) {
            return base;
        }
    }

    function openOverlay(pushHistory) {
        if (overlay) {
            return;
        }

        if (!window.GalleryPlusBoard || currentFragmentUrl === '') {
            if (autoOpenAttempts < 40) {
                autoOpenAttempts += 1;
                window.setTimeout(maybeAutoOpen, 100);
                return;
            }

            window.location.href = boardUrl;
            return;
        }

        exported = false;
        saved = false;
        var root = ensureOverlay();
        showLoading(root);
        document.body.classList.add('gp-board-overlay-open');

        if (pushHistory) {
            requestBrowserFullscreen();
        }

        var state = boardState();
        var stateUrl = overlayHostUrl();

        if (pushHistory && window.history && window.history.pushState) {
            window.history.pushState(state, '', stateUrl);
        } else if (window.history && window.history.replaceState) {
            window.history.replaceState(state, '', stateUrl);
        }

        fragmentRequest(currentFragmentUrl)
            .then(function (html) {
                if (!overlay) {
                    return;
                }

                var content = overlay.querySelector('.gp-board-overlay__content');
                content.innerHTML = html;

                var board = content.querySelector('[data-gp-board]');
                if (!board) {
                    throw new Error('Invalid board response.');
                }

                board.addEventListener('gp:board:exported', function () {
                    exported = true;
                });

                board.addEventListener('gp:board:saved', function () {
                    saved = true;

                    if (currentFragmentUrl !== '') {
                        delete fragments[currentFragmentUrl];
                    }
                });

                window.GalleryPlusBoard.init();

                overlay.querySelectorAll('[data-gp-board-overlay-dismiss]').forEach(function (button) {
                    button.addEventListener('click', requestClose);
                });

                var close = overlay.querySelector('[data-gp-board-overlay-dismiss]');
                if (close) {
                    close.focus();
                }
            })
            .catch(function () {
                closeOverlay(true, false);
                window.location.href = boardUrl;
            });
    }

    function open(link) {
        boardUrl = link.href;
        galleryUrl = link.getAttribute('data-gp-board-gallery-url') || '';
        currentFragmentUrl = link.getAttribute('data-gp-board-overlay-url') || '';
        openOverlay(true);
    }

    function openFromState(state) {
        boardUrl = state.boardUrl || window.location.href;
        galleryUrl = state.galleryUrl || '';
        currentFragmentUrl = state.fragmentUrl || '';
        openOverlay(false);
    }

    function isDirty() {
        var board = overlay ? overlay.querySelector('[data-gp-board]') : null;

        return !!(board && board.dataset.gpBoardDirty === '1');
    }

    function confirmDiscard(onConfirm) {
        if (closePending) {
            return;
        }

        closePending = true;

        var done = function (confirmed) {
            closePending = false;

            if (confirmed) {
                onConfirm();
            }
        };

        var modal = null;

        try {
            modal = window.humhub && window.humhub.require
                ? window.humhub.require('ui.modal')
                : null;
        } catch (error) {
            modal = null;
        }

        if (modal && typeof modal.confirm === 'function') {
            modal.confirm({
                header: 'Fermer la planche',
                body: 'Les modifications non enregistrées seront perdues. Fermer ?',
                confirmText: 'Fermer',
                cancelText: 'Annuler'
            }).then(done);

            return;
        }

        done(false);
    }

    function requestClose() {
        if (!overlay) {
            return;
        }

        if (!isDirty()) {
            closeOverlay();
            return;
        }

        confirmDiscard(closeOverlay);
    }

    function closeOverlay(skipHistory, reloadAfterExport) {
        if (!overlay) {
            return;
        }

        var hostBoard = Array.prototype.some.call(
            document.querySelectorAll('[data-gp-board]'),
            function (board) {
                return !overlay.contains(board);
            },
        );
        var wasSaved = saved;

        if (window.GalleryPlusBoard) {
            window.GalleryPlusBoard.destroy(overlay);
        }

        overlay.remove();
        overlay = null;
        saved = false;
        document.body.classList.remove('gp-board-overlay-open');
        exitBrowserFullscreen();

        if (exported && reloadAfterExport !== false && galleryUrl !== '') {
            window.location.replace(galleryUrl);
            return;
        }

        if (wasSaved && hostBoard) {
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', cleanHostUrl());
            }

            window.location.reload();
            return;
        }

        if (!skipHistory && window.history && window.history.replaceState) {
            window.history.replaceState(null, '', cleanHostUrl());
        }
    }

    function onFullscreenChange() {
        if (!overlay) {
            return;
        }

        if (document.fullscreenElement
            || document.webkitFullscreenElement
            || document.mozFullScreenElement
            || document.msFullscreenElement) {
            return;
        }

        requestClose();
    }

    function onPopState() {
        var state = window.history ? window.history.state : null;
        if (!overlay) {
            if (state && state.gpBoardOverlay) {
                openFromState(state);
            }

            return;
        }

        if (state && state.gpBoardOverlay) {
            return;
        }

        if (isDirty()) {
            if (window.history && window.history.pushState) {
                window.history.pushState(boardState(), '', boardUrl);
            }

            confirmDiscard(closeOverlay);
            return;
        }

        closeOverlay(true);
    }

    function maybeAutoOpen() {
        if (overlay) {
            return;
        }

        var params = null;

        try {
            params = new URL(window.location.href).searchParams;
        } catch (error) {
            return;
        }

        if (!params || params.get('gpBoardOpen') !== '1') {
            return;
        }

        var link = document.querySelector('[data-gp-board-overlay-url]');

        if (!link) {
            return;
        }

        boardUrl = link.href;
        galleryUrl = link.getAttribute('data-gp-board-gallery-url') || '';
        currentFragmentUrl = link.getAttribute('data-gp-board-overlay-url') || '';

        if (currentFragmentUrl === '') {
            return;
        }

        openOverlay(false);
    }

    function bind() {
        document.querySelectorAll('[data-gp-board-overlay-url]').forEach(function (link) {
            if (link.dataset.gpBoardOverlayBound === '1') {
                return;
            }

            link.dataset.gpBoardOverlayBound = '1';

            link.addEventListener('click', function (event) {
                if (event.defaultPrevented
                    || event.button !== 0
                    || event.metaKey
                    || event.ctrlKey
                    || event.shiftKey
                    || event.altKey) {
                    return;
                }

                event.preventDefault();
                open(link);
            });

            var prefetchOnce = function () {
                prefetch(link.getAttribute('data-gp-board-overlay-url'));
                link.removeEventListener('mouseenter', prefetchOnce);
                link.removeEventListener('focus', prefetchOnce);
            };

            link.addEventListener('mouseenter', prefetchOnce);
            link.addEventListener('focus', prefetchOnce);
        });

        maybeAutoOpen();
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && overlay) {
            requestClose();
        }
    });

    window.addEventListener('popstate', onPopState);
    window.addEventListener('load', maybeAutoOpen);
    document.addEventListener('fullscreenchange', onFullscreenChange);
    document.addEventListener('webkitfullscreenchange', onFullscreenChange);
    document.addEventListener('mozfullscreenchange', onFullscreenChange);
    document.addEventListener('MSFullscreenChange', onFullscreenChange);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }

    if (window.jQuery) {
        window.jQuery(document).on('pjax:success', bind);
    }
}(window, document));
