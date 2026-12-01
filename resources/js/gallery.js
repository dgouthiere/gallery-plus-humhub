(function (window, document) {
    'use strict';

    function initGalleryPlus() {
        var components = window.GalleryPlus || {};

        if (components.ImageGrid) {
            components.ImageGrid.initAll(document);
        }

        if (components.ImageDropZone) {
            components.ImageDropZone.initAll(document);
        }

        initFileDropGuard();
        initSubmitOnce();
        initFilterToggle();

        var list = document.querySelector('#gallery-plus-list');
        if (!list || list.dataset.galleryPlusInitialized === '1') {
            return;
        }
        list.dataset.galleryPlusInitialized = '1';

        initInfiniteScroll(list);
    }

    function initFileDropGuard() {
        if (window.galleryPlusFileDropGuard === true) {
            return;
        }
        window.galleryPlusFileDropGuard = true;

        ['dragover', 'drop'].forEach(function (eventName) {
            window.addEventListener(eventName, function (event) {
                if (!event.dataTransfer) {
                    return;
                }

                var types = Array.from(event.dataTransfer.types || []);
                if (types.indexOf('Files') !== -1) {
                    event.preventDefault();
                }
            }, false);
        });
    }

    function initFilterToggle() {
        var toggle = document.querySelector('[data-gp-filter-toggle]');
        var body = document.querySelector('[data-gp-filter-body]');

        if (!toggle || !body || toggle.dataset.galleryFilterInitialized === '1') {
            return;
        }

        toggle.dataset.galleryFilterInitialized = '1';

        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            var collapsed = body.classList.toggle('d-none');
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
    }

    function initSubmitOnce() {
        document.querySelectorAll('form[data-gallery-submit-once]').forEach(function (form) {
            if (form.dataset.gallerySubmitInitialized === '1') {
                return;
            }
            form.dataset.gallerySubmitInitialized = '1';

            var lockForm = function (disableButtons) {
                if (form.dataset.galleryLocked !== '1') {
                    form.dataset.galleryLocked = '1';
                    form.setAttribute('aria-busy', 'true');

                    var submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
                    var loadingLabel = submitButton && submitButton.dataset.loadingLabel
                        ? submitButton.dataset.loadingLabel
                        : 'Traitement...';

                    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                        var label = button.dataset.loadingLabel || '…';

                        if (button.dataset.galleryOriginalLabel === undefined) {
                            button.dataset.galleryOriginalLabel = button.tagName === 'BUTTON'
                                ? button.innerHTML
                                : button.value;
                        }

                        if (button.tagName === 'BUTTON') {
                            button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' + label;
                        } else {
                            button.value = label;
                        }
                    });

                    if (!document.querySelector('.gallery-plus-submit-overlay')) {
                        var overlay = document.createElement('div');
                        overlay.className = 'gallery-plus-submit-overlay';
                        overlay.innerHTML = '<div class="gallery-plus-submit-overlay__box">'
                            + '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
                            + '<span></span>'
                            + '</div>';
                        overlay.querySelector('span:last-child').textContent = loadingLabel;
                        document.body.appendChild(overlay);
                    }
                }

                if (disableButtons) {
                    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                        button.disabled = true;
                    });
                }
            };

            var unlockForm = function () {
                if (form.dataset.galleryLocked !== '1') {
                    return;
                }

                delete form.dataset.galleryLocked;
                form.removeAttribute('aria-busy');

                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                    button.disabled = false;

                    if (button.dataset.galleryOriginalLabel !== undefined) {
                        if (button.tagName === 'BUTTON') {
                            button.innerHTML = button.dataset.galleryOriginalLabel;
                        } else {
                            button.value = button.dataset.galleryOriginalLabel;
                        }

                        delete button.dataset.galleryOriginalLabel;
                    }
                });

                var overlay = document.querySelector('.gallery-plus-submit-overlay');
                if (overlay && overlay.parentNode) {
                    overlay.parentNode.removeChild(overlay);
                }
            };

            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                button.addEventListener('click', function (event) {
                    if (form.dataset.gallerySubmitting === '1' || form.dataset.galleryLocked === '1') {
                        event.preventDefault();
                        return;
                    }

                    if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                        return;
                    }

                    lockForm(false);
                });
            });

            form.addEventListener('submit', function (event) {
                if (form.dataset.gallerySubmitting === '1') {
                    event.preventDefault();
                    return;
                }

                form.dataset.gallerySubmitting = '1';
                lockForm(true);
            });

            if (window.jQuery) {
                window.jQuery(form).on('afterValidate', function (event, messages, errorAttributes) {
                    if (errorAttributes && errorAttributes.length) {
                        delete form.dataset.gallerySubmitting;
                        unlockForm();
                    }
                });
            }
        });
    }

    function initInfiniteScroll(list) {
        if (list.dataset.owner === '1') {
            return;
        }

        var sentinel = list.querySelector('[data-gallery-sentinel]');
        var loadMoreButton = list.querySelector('[data-gallery-load-more]');
        var loading = false;

        if (!sentinel) {
            return;
        }

        function hasMore() {
            return list.dataset.hasMore === '1';
        }

        function loadMore() {
            if (loading || !hasMore()) {
                return;
            }

            loading = true;
            if (loadMoreButton) {
                loadMoreButton.disabled = true;
            }

            var offset = parseInt(list.dataset.nextOffset || '0', 10);
            var url = new URL(list.dataset.listUrl, window.location.origin);
            var params = new URLSearchParams(window.location.search);
            params.set('offset', offset);
            url.search = params.toString();

            fetch(url.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Unable to load galleries');
                    }
                    return response.json();
                })
                .then(function (data) {
                    var rows = list.querySelector('[data-gp-grid-rows]');

                    if (data.html) {
                        if (rows) {
                            rows.insertAdjacentHTML('beforeend', data.html);
                        } else {
                            sentinel.insertAdjacentHTML('beforebegin', data.html);
                        }
                    }

                    var grid = rows ? rows.closest('[data-gp-grid]') : null;
                    if (grid && window.GalleryPlus && window.GalleryPlus.ImageGrid) {
                        window.GalleryPlus.ImageGrid.syncEmptyState(grid);
                    }

                    list.dataset.nextOffset = String(data.nextOffset || offset);
                    list.dataset.hasMore = data.hasMore ? '1' : '0';

                    if (!data.hasMore) {
                        sentinel.remove();
                    }
                })
                .catch(function (error) {
                    console.error(error);
                    if (loadMoreButton) {
                        loadMoreButton.disabled = false;
                    }
                })
                .finally(function () {
                    loading = false;
                    if (loadMoreButton && hasMore()) {
                        loadMoreButton.disabled = false;
                    }
                });
        }

        if (loadMoreButton) {
            loadMoreButton.addEventListener('click', loadMore);
        }

        if (window.IntersectionObserver) {
            var observer = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting) {
                    loadMore();
                }
            }, { rootMargin: '400px 0px' });

            observer.observe(sentinel);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGalleryPlus);
    } else {
        initGalleryPlus();
    }

    if (window.jQuery) {
        window.jQuery(document).on('pjax:success', function () {
            initGalleryPlus();
        });
    }
}(window, document));
