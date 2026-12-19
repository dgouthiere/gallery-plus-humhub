(function (window, document) {
    'use strict';

    function removeSubmitOverlays() {
        document.querySelectorAll('.gallery-plus-submit-overlay').forEach(function (overlay) {
            if (overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
        });
    }

    function resetGallerySubmitForms() {
        document.querySelectorAll('form[data-gallery-submit-once]').forEach(function (form) {
            var wasActive = form.dataset.gallerySubmitting === '1'
                || form.dataset.galleryLocked === '1';

            delete form.dataset.gallerySubmitting;
            delete form.dataset.galleryLocked;
            form.removeAttribute('aria-busy');

            if (!wasActive) {
                return;
            }

            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                if (button.dataset.galleryOriginalLabel === undefined) {
                    return;
                }

                button.disabled = false;

                if (button.tagName === 'BUTTON') {
                    button.innerHTML = button.dataset.galleryOriginalLabel;
                } else {
                    button.value = button.dataset.galleryOriginalLabel;
                }

                delete button.dataset.galleryOriginalLabel;
            });
        });

        removeSubmitOverlays();
    }

    function cleanupOrphanedSubmitState() {
        if (!document.querySelector('form[data-gallery-submit-once][data-gallery-submitting="1"]')) {
            resetGallerySubmitForms();
        }
    }

    function bindSubmitCleanupEvents() {
        if (window.galleryPlusSubmitCleanupBound === true) {
            return;
        }

        window.galleryPlusSubmitCleanupBound = true;

        window.addEventListener('pageshow', function () {
            resetGallerySubmitForms();
        });

        if (window.jQuery) {
            window.jQuery(document).on(
                'pjax:error.galleryPlusSubmit pjax:timeout.galleryPlusSubmit',
                function () {
                    resetGallerySubmitForms();
                }
            );
        }
    }

    function initGalleryPlus() {
        cleanupOrphanedSubmitState();
        bindSubmitCleanupEvents();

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
        initFilterAutoSubmit();
        initGalleryViewToggle();
        initGallerySort();
        initCommentCounts();
        initMemberFilters();
        initTypeFilters();
        initImageTagForms();
        initBulkTagSelection();
        initGalleryEditModal();
        initKeywordInputs();
        initFilterTagInputs();
        initPublishStreamField();
        initAllImagesLoadMore();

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

    function initFilterAutoSubmit() {
        document.querySelectorAll('form[data-gp-filter-form]').forEach(function (form) {
            if (form.dataset.gpFilterAutoInitialized === '1') {
                return;
            }

            form.dataset.gpFilterAutoInitialized = '1';

            var submit = function () {
                if (form.dataset.gallerySubmitting === '1') {
                    return;
                }

                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            };

            var pendingSubmit = false;
            var submitTimer = 0;

            var hasOpenFilterDropdown = function () {
                return Array.prototype.some.call(
                    form.querySelectorAll('.dropdown'),
                    function (dropdown) {
                        var menu = dropdown.querySelector('.dropdown-menu');

                        return !!(menu && menu.classList.contains('show'));
                    }
                );
            };

            // Wait for a potential next filter dropdown to open before
            // submitting, so choices made in several dropdowns can be combined
            // in a single request without a reload in between.
            var schedulePendingSubmit = function () {
                if (submitTimer) {
                    window.clearTimeout(submitTimer);
                    submitTimer = 0;
                }

                if (!pendingSubmit) {
                    return;
                }

                submitTimer = window.setTimeout(function () {
                    submitTimer = 0;

                    if (!pendingSubmit || hasOpenFilterDropdown()) {
                        return;
                    }

                    pendingSubmit = false;
                    submit();
                }, 0);
            };

            var handleFilterChange = function (target) {
                if (!target || target.matches('[data-gp-sort-option]')) {
                    return;
                }

                var dropdown = target.closest('.dropdown');

                if (dropdown) {
                    dropdown.dataset.gpFilterDirty = '1';
                    return;
                }

                submit();
            };

            form.addEventListener('change', function (event) {
                handleFilterChange(event.target);
            });

            // HumHub turns selects into Select2 widgets, which trigger a jQuery
            // change event that does not reach native change listeners.
            if (window.jQuery) {
                window.jQuery(form).on('change', function (event) {
                    if (event.target === form) {
                        return;
                    }

                    handleFilterChange(event.target);
                });
            }

            form.querySelectorAll('.dropdown').forEach(function (dropdown) {
                dropdown.addEventListener('show.bs.dropdown', function () {
                    if (submitTimer) {
                        window.clearTimeout(submitTimer);
                        submitTimer = 0;
                    }
                });

                dropdown.addEventListener('hidden.bs.dropdown', function () {
                    if (dropdown.dataset.gpFilterDirty === '1') {
                        delete dropdown.dataset.gpFilterDirty;
                        pendingSubmit = true;
                    }

                    if (pendingSubmit) {
                        schedulePendingSubmit();
                    }
                });
            });

            form.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') {
                    return;
                }

                var target = event.target;

                if (!target || !/^(INPUT|SELECT)$/.test(target.tagName)) {
                    return;
                }

                if (target.type === 'checkbox' || target.type === 'radio') {
                    return;
                }

                event.preventDefault();
                submit();
            });
        });
    }

    function initGalleryViewToggle() {
        var list = document.querySelector('#gallery-plus-list');
        var buttons = document.querySelectorAll('[data-gp-view-toggle]');

        if (!list || !buttons.length) {
            return;
        }

        var storageKey = 'galleryPlusView';

        var applyView = function (view) {
            var isList = view === 'list';

            list.classList.toggle('gallery-plus-list--list', isList);

            buttons.forEach(function (button) {
                var active = button.getAttribute('data-gp-view-toggle') === view;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        };

        var storedView = null;

        try {
            storedView = window.localStorage.getItem(storageKey);
        } catch (error) {
            storedView = null;
        }

        applyView(storedView === 'list' ? 'list' : 'grid');

        buttons.forEach(function (button) {
            if (button.dataset.galleryViewInitialized === '1') {
                return;
            }

            button.dataset.galleryViewInitialized = '1';
            button.addEventListener('click', function () {
                var view = button.getAttribute('data-gp-view-toggle') === 'list' ? 'list' : 'grid';

                applyView(view);

                try {
                    window.localStorage.setItem(storageKey, view);
                } catch (error) {
                    // Ignore unavailable storage.
                }
            });
        });
    }

    function initGallerySort() {
        document.querySelectorAll('[data-gp-sort-option]').forEach(function (input) {
            if (input.dataset.gallerySortInitialized === '1') {
                return;
            }

            input.dataset.gallerySortInitialized = '1';
            input.addEventListener('change', function () {
                if (!input.checked || !input.form) {
                    return;
                }

                if (typeof input.form.requestSubmit === 'function') {
                    input.form.requestSubmit();
                } else {
                    input.form.submit();
                }
            });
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
                delete form.dataset.galleryLocked;
                form.removeAttribute('aria-busy');

                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                    if (button.dataset.galleryOriginalLabel !== undefined) {
                        button.disabled = false;

                        if (button.tagName === 'BUTTON') {
                            button.innerHTML = button.dataset.galleryOriginalLabel;
                        } else {
                            button.value = button.dataset.galleryOriginalLabel;
                        }

                        delete button.dataset.galleryOriginalLabel;
                    }
                });

                removeSubmitOverlays();
            };

            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                button.addEventListener('click', function (event) {
                    if (form.dataset.gallerySubmitting === '1' || form.dataset.galleryLocked === '1') {
                        event.preventDefault();
                        return;
                    }

                    if (button.hasAttribute('data-gp-confirm')
                        || button.hasAttribute('data-gp-skip-submit-lock')) {
                        return;
                    }

                    if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                        return;
                    }
                });
            });

            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                if (form.dataset.gallerySubmitting === '1') {
                    event.preventDefault();
                    return;
                }

                form.dataset.gallerySubmitting = '1';
                lockForm(true);

                // If another handler prevents this submission, do not leave
                // the loading overlay blocking the page.
                window.setTimeout(function () {
                    if (!event.defaultPrevented) {
                        return;
                    }

                    delete form.dataset.gallerySubmitting;
                    unlockForm();
                }, 0);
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

    var activeCommentLink = null;

    function initCommentCounts() {
        var view = document.querySelector('[data-gp-comment-count-url]');

        if (!view) {
            return;
        }

        if (view.dataset.gpCommentCountInitialized !== '1') {
            view.dataset.gpCommentCountInitialized = '1';

            view.addEventListener('click', function (event) {
                var link = event.target.closest('a[data-action-click="ui.modal.load"]');

                if (!link || !view.contains(link)) {
                    return;
                }

                var url = link.getAttribute('data-action-url') || '';

                if (url.indexOf('/comment/comment/show') === -1) {
                    return;
                }

                activeCommentLink = link;
            });
        }

        if (window.galleryPlusCommentCountBound === true) {
            return;
        }

        window.galleryPlusCommentCountBound = true;

        var updateActiveLink = function () {
            if (!activeCommentLink) {
                return;
            }

            var link = activeCommentLink;
            activeCommentLink = null;

            var container = link.closest('[data-gp-comment-count-url]');

            if (!container) {
                return;
            }

            var countUrl = container.getAttribute('data-gp-comment-count-url') || '';
            var contentId = getCommentContentId(link);

            if (!countUrl || !contentId) {
                return;
            }

            var separator = countUrl.indexOf('?') === -1 ? '?' : '&';

            fetch(countUrl + separator + 'contentId=' + encodeURIComponent(contentId), {
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Unable to load comment count');
                    }

                    return response.json();
                })
                .then(function (data) {
                    updateCommentLink(link, data.count);
                })
                .catch(function (error) {
                    console.error(error);
                });
        };

        if (window.jQuery) {
            window.jQuery(document).on('hidden.bs.modal.galleryPlusCommentCount', updateActiveLink);
        } else {
            document.addEventListener('hidden.bs.modal', updateActiveLink);
        }
    }

    function getCommentContentId(link) {
        try {
            var url = new URL(link.getAttribute('data-action-url') || '', window.location.href);
            return url.searchParams.get('contentId') || '';
        } catch (exception) {
            return '';
        }
    }

    function updateCommentLink(link, count) {
        if (!link || count === undefined || count === null) {
            return;
        }

        var text = link.textContent.replace(/\s+/g, ' ').trim();
        var label = text.replace(/\s*\(\d+\)\s*$/, '').trim();

        link.textContent = label + ' (' + parseInt(count, 10) + ')';
    }

    function initMemberFilters() {
        document.querySelectorAll('[data-gp-member-filter]').forEach(function (filter) {
            if (filter.dataset.gpMemberFilterInitialized === '1') {
                return;
            }

            filter.dataset.gpMemberFilterInitialized = '1';

            var label = filter.querySelector('[data-gp-member-filter-label]');
            var emptyLabel = filter.getAttribute('data-gp-member-filter-empty') || '';
            var boxes = Array.prototype.slice.call(
                filter.querySelectorAll('input[type="checkbox"]')
            );

            var update = function () {
                var count = 0;

                boxes.forEach(function (box) {
                    if (box.checked) {
                        count++;
                    }
                });

                if (label) {
                    label.textContent = emptyLabel + (count > 0 ? ' (' + count + ')' : '');
                }
            };

            boxes.forEach(function (box) {
                box.addEventListener('change', update);
            });

            update();
        });
    }

    function initTypeFilters() {
        document.querySelectorAll('[data-gp-type-filter]').forEach(function (filter) {
            if (filter.dataset.gpTypeFilterInitialized === '1') {
                return;
            }

            filter.dataset.gpTypeFilterInitialized = '1';

            var button = filter.querySelector('.dropdown-toggle');
            var buttonLabel = button ? button.querySelector('span:not(.gp-type-icon)') : null;
            var baseLabel = filter.getAttribute('data-gp-type-filter-label') || '';
            var radios = Array.prototype.slice.call(
                filter.querySelectorAll('input[type="radio"]')
            );

            var update = function () {
                var selected = radios.find(function (radio) {
                    return radio.checked;
                });

                if (!selected) {
                    return;
                }

                var option = selected.closest('.gp-member-filter__option');
                var optionLabel = option ? option.querySelector('span') : null;
                var text = optionLabel ? optionLabel.textContent.trim() : selected.value;

                if (buttonLabel) {
                    buttonLabel.textContent = text;
                }

                if (button) {
                    var ariaLabel = baseLabel + (text !== '' ? ' : ' + text : '');
                    button.setAttribute('aria-label', ariaLabel);
                    button.title = ariaLabel;
                }
            };

            radios.forEach(function (radio) {
                radio.addEventListener('change', update);
            });

            update();
        });
    }

    function initImageTagForms() {
        if (document.body.dataset.gpImageTagsBound === '1') {
            return;
        }

        document.body.dataset.gpImageTagsBound = '1';

        document.addEventListener('submit', function (event) {
            var form = event.target.closest('form[data-gp-image-tags-form]');

            if (!form) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            var imageId = form.getAttribute('data-gp-image-id') || '';
            var error = form.querySelector('[data-gp-image-tags-error]');
            var buttons = form.querySelectorAll('button[type="submit"]');

            form.querySelectorAll('[data-gp-tag-input]').forEach(function (input) {
                if (typeof input.gpFlushKeyword === 'function') {
                    input.gpFlushKeyword();
                }
            });

            if (error) {
                error.textContent = '';
            }

            buttons.forEach(function (button) {
                button.disabled = true;
            });

            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data.success) {
                        throw new Error(data.message || 'Impossible d’enregistrer l’image.');
                    }

                    if (data.profileChanged) {
                        window.location.reload();
                        return;
                    }

                    var target = document.querySelector('[data-gp-image-extra="' + imageId + '"]');

                    if (target && data.html) {
                        target.outerHTML = data.html;
                    }

                    var modal = form.closest('.modal');

                    if (modal && window.bootstrap && window.bootstrap.Modal) {
                        var instance = window.bootstrap.Modal.getInstance(modal)
                            || window.bootstrap.Modal.getOrCreateInstance(modal);
                        instance.hide();
                    }
                })
                .catch(function (exception) {
                    if (error) {
                        error.textContent = exception.message || 'Impossible d’enregistrer l’image.';
                    }

                    buttons.forEach(function (button) {
                        button.disabled = false;
                    });
                });
        }, true);
    }

    function initBulkTagSelection() {
        if (document.body.dataset.gpBulkTagsBound === '1') {
            return;
        }

        document.body.dataset.gpBulkTagsBound = '1';

        function findRoot(element) {
            return element && element.closest ? element.closest('.gp-manage-photos') : null;
        }

        function selectedBoxes(root) {
            return root
                ? Array.prototype.slice.call(root.querySelectorAll('[data-gp-select-image]:checked'))
                : [];
        }

        function setBox(box, checked) {
            box.checked = checked;

            var item = box.closest('[data-gp-item]');

            if (item) {
                item.classList.toggle('is-selected', checked);
            }
        }

        function countMessage(toolbar, count) {
            if (!toolbar) {
                return '';
            }

            var template = toolbar.getAttribute(
                count === 1 ? 'data-gp-msg-selected-one' : 'data-gp-msg-selected-many'
            ) || '{count}';

            return template.replace('{count}', String(count));
        }

        function updateSelection(root) {
            var toolbar = root ? root.querySelector('[data-gp-bulk-tags]') : null;

            if (!toolbar) {
                return;
            }

            var count = selectedBoxes(root).length;
            var countEl = toolbar.querySelector('[data-gp-bulk-count]');

            if (countEl) {
                countEl.textContent = countMessage(toolbar, count);
            }

            var assign = toolbar.querySelector('[data-gp-bulk-assign]');
            if (assign) {
                assign.disabled = count === 0;
            }

            var clear = toolbar.querySelector('[data-gp-bulk-clear]');
            if (clear) {
                clear.disabled = count === 0;
            }

            var modalCount = document.querySelector('[data-gp-bulk-modal-count]');
            if (modalCount) {
                var modalText = countMessage(toolbar, count);

                if (modalCount.textContent !== modalText) {
                    modalCount.textContent = modalText;
                }
            }
        }

        function setSelectionMode(root, enabled) {
            root.classList.toggle('is-selecting', enabled);

            if (enabled) {
                root.setAttribute('data-gp-selection-mode', '1');
            } else {
                root.removeAttribute('data-gp-selection-mode');
            }

            var toolbar = root.querySelector('[data-gp-bulk-tags]');

            if (toolbar) {
                var toggle = toolbar.querySelector('[data-gp-bulk-toggle]');
                var bar = toolbar.querySelector('[data-gp-bulk-bar]');

                if (toggle) {
                    toggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
                    toggle.hidden = enabled;
                }

                if (bar) {
                    bar.hidden = !enabled;
                }
            }

            if (!enabled) {
                root.querySelectorAll('[data-gp-select-image]').forEach(function (box) {
                    setBox(box, false);
                });
            }

            updateSelection(root);
        }

        document.addEventListener('click', function (event) {
            var toggle = event.target.closest('[data-gp-bulk-toggle]');

            if (toggle) {
                event.preventDefault();
                var toggleRoot = findRoot(toggle);

                if (toggleRoot) {
                    setSelectionMode(
                        toggleRoot,
                        toggleRoot.getAttribute('data-gp-selection-mode') !== '1'
                    );
                }

                return;
            }

            var clear = event.target.closest('[data-gp-bulk-clear]');

            if (clear) {
                event.preventDefault();
                var clearRoot = findRoot(clear);

                if (clearRoot) {
                    setSelectionMode(clearRoot, false);
                }
            }
        });

        // In selection mode a click on a tile selects it instead of opening the
        // viewer or starting a drag. Checkbox/label, menu and button clicks keep
        // their own behaviour.
        document.addEventListener('click', function (event) {
            var root = findRoot(event.target);

            if (!root || root.getAttribute('data-gp-selection-mode') !== '1') {
                return;
            }

            if (event.target.closest(
                '.dropdown, [data-gp-action], [data-gp-select-wrap], input, button, a, label, [data-gp-no-select]'
            )) {
                return;
            }

            var item = event.target.closest('[data-gp-item]');

            if (!item || !root.contains(item)) {
                return;
            }

            var box = item.querySelector('[data-gp-select-image]');

            if (!box) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            setBox(box, !box.checked);
            updateSelection(root);
        }, true);

        document.addEventListener('change', function (event) {
            var box = event.target.closest('[data-gp-select-image]');

            if (!box) {
                return;
            }

            setBox(box, box.checked);
            updateSelection(findRoot(box));
        });

        document.addEventListener('gp:grid:action', function (event) {
            var root = findRoot(event.target);

            if (root) {
                window.setTimeout(function () {
                    updateSelection(root);
                }, 0);
            }
        });

        document.addEventListener('shown.bs.modal', function () {
            var form = document.querySelector('[data-gp-bulk-tags-form]');
            var root = document.querySelector('.gp-manage-photos');

            if (form && root) {
                updateSelection(root);
            }
        });

        // HumHub loads the modal content after the modal is shown, so watch
        // for the form insertion to fill in the selected image count.
        if (window.MutationObserver) {
            var modalObserver = new MutationObserver(function () {
                var modalCount = document.querySelector('[data-gp-bulk-modal-count]');

                if (!modalCount) {
                    return;
                }

                var root = document.querySelector('.gp-manage-photos');
                var toolbar = root ? root.querySelector('[data-gp-bulk-tags]') : null;

                if (!toolbar) {
                    return;
                }

                var text = countMessage(toolbar, selectedBoxes(root).length);

                if (modalCount.textContent !== text) {
                    modalCount.textContent = text;
                }
            });

            modalObserver.observe(document.body, { childList: true, subtree: true });
        }

        document.addEventListener('submit', function (event) {
            var form = event.target.closest('form[data-gp-bulk-tags-form]');

            if (!form) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            var root = document.querySelector('.gp-manage-photos');
            var boxes = selectedBoxes(root);
            var error = form.querySelector('[data-gp-bulk-tags-error]');
            var buttons = form.querySelectorAll('button[type="submit"]');
            var genericError = form.getAttribute('data-gp-msg-generic-error')
                || 'Impossible d’assigner les tags.';

            if (error) {
                error.textContent = '';
            }

            if (!boxes.length) {
                if (error) {
                    error.textContent = form.getAttribute('data-gp-msg-no-selection')
                        || 'Aucune image sélectionnée.';
                }

                return;
            }

            form.querySelectorAll('[data-gp-tag-input]').forEach(function (input) {
                if (typeof input.gpFlushKeyword === 'function') {
                    input.gpFlushKeyword();
                }
            });

            buttons.forEach(function (button) {
                button.disabled = true;
            });

            var body = new FormData(form);

            boxes.forEach(function (box) {
                body.append('imageIds[]', box.value);
            });

            fetch(form.action, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data || !data.success) {
                        throw new Error((data && data.message) || genericError);
                    }

                    var modal = form.closest('.modal');

                    if (modal && window.bootstrap && window.bootstrap.Modal) {
                        var instance = window.bootstrap.Modal.getInstance(modal)
                            || window.bootstrap.Modal.getOrCreateInstance(modal);
                        instance.hide();
                    }

                    window.location.reload();
                })
                .catch(function (exception) {
                    if (error) {
                        error.textContent = exception.message || genericError;
                    }

                    buttons.forEach(function (button) {
                        button.disabled = false;
                    });
                });
        }, true);
    }

    function initGalleryEditModal() {
        if (document.body.dataset.gpGalleryEditBound === '1') {
            return;
        }

        document.body.dataset.gpGalleryEditBound = '1';

        document.addEventListener('submit', function (event) {
            var form = event.target.closest('form[data-gp-gallery-edit-form]');

            if (!form) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            var error = form.querySelector('[data-gp-gallery-edit-error]');
            var buttons = form.querySelectorAll('button[type="submit"]');

            if (error) {
                error.textContent = '';
            }

            buttons.forEach(function (button) {
                button.disabled = true;
            });

            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data.success) {
                        throw new Error(data.message || 'Impossible d’enregistrer la galerie.');
                    }

                    var modal = form.closest('.modal');

                    if (modal && window.bootstrap && window.bootstrap.Modal) {
                        var instance = window.bootstrap.Modal.getInstance(modal)
                            || window.bootstrap.Modal.getOrCreateInstance(modal);
                        instance.hide();
                    }

                    window.location.reload();
                })
                .catch(function (exception) {
                    if (error) {
                        error.textContent = exception.message || 'Impossible d’enregistrer la galerie.';
                    }

                    buttons.forEach(function (button) {
                        button.disabled = false;
                    });
                });
        }, true);
    }

    function initKeywordInputs() {
        if (document.body.dataset.gpKeywordInputsBound === '1') {
            return;
        }

        document.body.dataset.gpKeywordInputsBound = '1';

        document.addEventListener('focusin', function (event) {
            var input = event.target.closest('[data-gp-tag-input]');

            if (input) {
                initKeywordInput(input);
            }
        });

        document.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-gp-tag-remove]');

            if (!remove) {
                return;
            }

            event.preventDefault();

            var chip = remove.closest('[data-gp-tag-chip]');

            if (chip) {
                chip.remove();
            }
        });
    }

    function initKeywordInput(input) {
        if (!input || input.dataset.gpTagInitialized === '1') {
            return;
        }

        input.dataset.gpTagInitialized = '1';

        var box = input.closest('[data-gp-tag-input-box]');
        var group = input.closest('.gp-image-tags-group');
        var chips = box ? box.querySelector('[data-gp-tag-chips]') : null;
        var suggestions = group ? group.querySelector('[data-gp-tag-suggestions]') : null;
        var timer = null;
        var controller = null;
        var activeIndex = -1;
        var requestId = 0;

        if (!chips || !suggestions) {
            return;
        }

        function hideSuggestions() {
            requestId++;
            suggestions.hidden = true;
            suggestions.innerHTML = '';
            activeIndex = -1;
        }

        function hasKeyword(name) {
            var normalized = name.trim().toLowerCase();
            var found = false;

            chips.querySelectorAll('[data-gp-tag-chip]').forEach(function (chip) {
                var current = (chip.getAttribute('data-gp-tag-name') || '').trim().toLowerCase();

                if (current === normalized) {
                    found = true;
                }
            });

            return found;
        }

        function addKeyword(name) {
            name = (name || '').replace(/\s+/g, ' ').trim();

            if (!name || name.length > 50 || name.indexOf(',') !== -1 || hasKeyword(name)) {
                return;
            }

            var chip = document.createElement('span');
            chip.className = 'gp-tag-chip';
            chip.setAttribute('data-gp-tag-chip', '');
            chip.setAttribute('data-gp-tag-name', name);

            var label = document.createElement('span');
            label.textContent = name;

            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'gp-tag-chip__remove';
            remove.setAttribute('data-gp-tag-remove', '');
            remove.setAttribute('aria-label', 'Retirer ce mot-clé');
            remove.innerHTML = '&times;';

            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'keywords[]';
            hidden.value = name;

            chip.appendChild(label);
            chip.appendChild(remove);
            chip.appendChild(hidden);
            chips.appendChild(chip);

            input.value = '';
            hideSuggestions();
            input.focus();
        }

        function selectItem(item) {
            if (!item) {
                return;
            }

            addKeyword(item.getAttribute('data-gp-tag-name') || input.value);
        }

        function renderSuggestions(results, term) {
            suggestions.innerHTML = '';
            activeIndex = -1;

            var normalizedTerm = (term || '').trim().toLowerCase();
            var visible = [];

            results.forEach(function (result) {
                var resultName = String(result.name || '');

                if (!hasKeyword(resultName)) {
                    visible.push(result);
                }
            });

            visible.forEach(function (result) {
                var item = document.createElement('button');
                item.type = 'button';
                item.className = 'gp-tag-suggestion';
                item.setAttribute('data-gp-tag-suggestion', '');
                item.setAttribute('data-gp-tag-name', result.name);

                var name = document.createElement('span');
                name.className = 'gp-tag-suggestion__name';
                name.textContent = result.name;

                var count = document.createElement('span');
                count.className = 'gp-tag-suggestion__count';
                count.textContent = String(result.count || 0);

                item.appendChild(name);
                item.appendChild(count);
                suggestions.appendChild(item);
            });

            // Only offer creation when no existing tag matches the search,
            // so a partial prefix such as "Lu" does not invite the user to
            // create an incomplete keyword.
            if (normalizedTerm !== '' && results.length === 0) {
                var create = document.createElement('button');
                create.type = 'button';
                create.className = 'gp-tag-suggestion gp-tag-suggestion--create';
                create.setAttribute('data-gp-tag-create', '');
                create.textContent = 'Créer « ' + term.trim() + ' »';
                suggestions.appendChild(create);
            }

            suggestions.hidden = suggestions.children.length === 0;

            if (!suggestions.hidden && normalizedTerm !== '') {
                activeIndex = 0;
                suggestions.children[0].classList.add('is-active');
            }
        }

        function fetchSuggestions() {
            var term = input.value.trim();
            var currentRequest = ++requestId;

            if (controller) {
                controller.abort();
            }

            controller = window.AbortController ? new AbortController() : null;

            var url = input.getAttribute('data-gp-tag-suggestions-url');

            if (!url) {
                return;
            }

            var separator = url.indexOf('?') === -1 ? '?' : '&';
            var options = {
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            };

            if (controller) {
                options.signal = controller.signal;
            }

            fetch(url + separator + 'q=' + encodeURIComponent(term), options)
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    // Ignore out-of-date responses: the field was edited or a
                    // newer request was started while this one was in flight.
                    if (currentRequest !== requestId || input.value.trim() !== term) {
                        return;
                    }

                    renderSuggestions((data && data.results) || [], term);
                })
                .catch(function (error) {
                    if (error && error.name === 'AbortError') {
                        return;
                    }

                    hideSuggestions();
                });
        }

        input.gpFlushKeyword = function () {
            if (input.value.trim() !== '') {
                addKeyword(input.value);
            }
        };

        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(fetchSuggestions, 180);
        });

        input.addEventListener('focus', function () {
            fetchSuggestions();
        });

        input.addEventListener('click', function () {
            if (suggestions.hidden) {
                fetchSuggestions();
            }
        });

        input.addEventListener('keydown', function (event) {
            var items = Array.prototype.slice.call(
                suggestions.querySelectorAll('.gp-tag-suggestion')
            );

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (!items.length) {
                    return;
                }

                event.preventDefault();
                activeIndex += event.key === 'ArrowDown' ? 1 : -1;

                if (activeIndex < 0) {
                    activeIndex = items.length - 1;
                } else if (activeIndex >= items.length) {
                    activeIndex = 0;
                }

                items.forEach(function (item, index) {
                    item.classList.toggle('is-active', index === activeIndex);
                });

                return;
            }

            if (event.key === 'Enter') {
                if (activeIndex >= 0 && items[activeIndex]) {
                    event.preventDefault();
                    selectItem(items[activeIndex]);
                    return;
                }

                if (input.value.trim() !== '') {
                    event.preventDefault();
                    window.clearTimeout(timer);
                    fetchSuggestions();
                }

                return;
            }

            if (event.key === 'Escape') {
                hideSuggestions();
                return;
            }

            if (event.key === 'Backspace' && input.value === '') {
                var last = chips.querySelector('[data-gp-tag-chip]:last-child');

                if (last) {
                    last.remove();
                }
            }
        });

        input.addEventListener('blur', function () {
            if (controller) {
                controller.abort();
            }

            window.setTimeout(function () {
                hideSuggestions();
            }, 150);
        });

        suggestions.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });

        suggestions.addEventListener('click', function (event) {
            var create = event.target.closest('[data-gp-tag-create]');

            if (create) {
                addKeyword(input.value);
                return;
            }

            var item = event.target.closest('[data-gp-tag-suggestion]');

            if (item) {
                selectItem(item);
            }
        });

        // The listener is attached while the focusin event is already being
        // dispatched, so the focus listener above will not receive this event.
        // Load the suggestions right away when the field is already focused.
        if (document.activeElement === input) {
            fetchSuggestions();
        }
    }

    function initFilterTagInputs() {
        document.querySelectorAll('[data-gp-filter-tag]').forEach(function (root) {
            if (root.dataset.gpFilterTagInitialized === '1') {
                return;
            }

            root.dataset.gpFilterTagInitialized = '1';

            var input = root.querySelector('[data-gp-filter-tag-input]');
            var chips = root.querySelector('[data-gp-filter-tag-chips]');
            var suggestions = root.querySelector('[data-gp-filter-tag-suggestions]');
            var url = root.getAttribute('data-gp-filter-tag-suggestions-url');
            var fieldName = root.getAttribute('data-gp-filter-tag-name');

            if (!input || !chips || !suggestions || !url || !fieldName) {
                return;
            }

            var timer = null;
            var controller = null;
            var activeIndex = -1;
            var requestId = 0;

            function hideSuggestions() {
                requestId++;
                suggestions.hidden = true;
                suggestions.innerHTML = '';
                activeIndex = -1;
            }

            function submitFilter() {
                var form = root.closest('form');

                if (!form || form.dataset.gallerySubmitting === '1') {
                    return;
                }

                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }

            function hasTag(id, name) {
                var normalizedName = (name || '').trim().toLowerCase();
                var found = false;

                chips.querySelectorAll('[data-gp-filter-tag-chip]').forEach(function (chip) {
                    if ((chip.getAttribute('data-gp-filter-tag-id') || '') === String(id)
                        || (chip.getAttribute('data-gp-filter-tag-label') || '').trim().toLowerCase()
                            === normalizedName) {
                        found = true;
                    }
                });

                return found;
            }

            function addTag(id, name) {
                id = parseInt(id, 10);
                name = (name || '').trim();

                if (!id || !name || hasTag(id, name)) {
                    return;
                }

                var chip = document.createElement('span');
                chip.className = 'gp-tag-chip';
                chip.setAttribute('data-gp-filter-tag-chip', '');
                chip.setAttribute('data-gp-filter-tag-id', String(id));
                chip.setAttribute('data-gp-filter-tag-label', name);

                var label = document.createElement('span');
                label.textContent = name;

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'gp-tag-chip__remove';
                remove.setAttribute('data-gp-filter-tag-remove', '');
                remove.setAttribute('aria-label', 'Retirer ce mot-clé');
                remove.innerHTML = '&times;';

                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = fieldName;
                hidden.value = String(id);

                chip.appendChild(label);
                chip.appendChild(remove);
                chip.appendChild(hidden);
                chips.appendChild(chip);

                input.value = '';
                hideSuggestions();
                submitFilter();
            }

            function renderSuggestions(results, term) {
                suggestions.innerHTML = '';
                activeIndex = -1;

                results.forEach(function (result) {
                    if (!result || parseInt(result.count, 10) <= 0 || hasTag(result.id, result.name)) {
                        return;
                    }

                    var item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'gp-tag-suggestion';
                    item.setAttribute('data-gp-filter-tag-suggestion', '');
                    item.setAttribute('data-gp-filter-tag-id', String(result.id));
                    item.setAttribute('data-gp-filter-tag-label', String(result.name));

                    var name = document.createElement('span');
                    name.className = 'gp-tag-suggestion__name';
                    name.textContent = result.name;

                    var count = document.createElement('span');
                    count.className = 'gp-tag-suggestion__count';
                    count.textContent = String(result.count || 0);

                    item.appendChild(name);
                    item.appendChild(count);
                    suggestions.appendChild(item);
                });

                suggestions.hidden = suggestions.children.length === 0;

                if (!suggestions.hidden && term !== '') {
                    activeIndex = 0;
                    suggestions.children[0].classList.add('is-active');
                }
            }

            function fetchSuggestions() {
                var term = input.value.trim();
                var currentRequest = ++requestId;

                if (controller) {
                    controller.abort();
                }

                controller = window.AbortController ? new AbortController() : null;

                var separator = url.indexOf('?') === -1 ? '?' : '&';
                var options = {
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                };

                if (controller) {
                    options.signal = controller.signal;
                }

                fetch(url + separator + 'q=' + encodeURIComponent(term), options)
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (data) {
                        if (currentRequest !== requestId || input.value.trim() !== term) {
                            return;
                        }

                        renderSuggestions((data && data.results) || [], term);
                    })
                    .catch(function (error) {
                        if (error && error.name === 'AbortError') {
                            return;
                        }

                        hideSuggestions();
                    });
            }

            function selectItem(item) {
                if (!item) {
                    return;
                }

                addTag(
                    item.getAttribute('data-gp-filter-tag-id'),
                    item.getAttribute('data-gp-filter-tag-label')
                );
            }

            input.addEventListener('input', function () {
                window.clearTimeout(timer);
                timer = window.setTimeout(fetchSuggestions, 180);
            });

            input.addEventListener('focus', function () {
                fetchSuggestions();
            });

            input.addEventListener('click', function () {
                if (suggestions.hidden) {
                    fetchSuggestions();
                }
            });

            input.addEventListener('keydown', function (event) {
                var items = Array.prototype.slice.call(
                    suggestions.querySelectorAll('.gp-tag-suggestion')
                );

                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    if (!items.length) {
                        return;
                    }

                    event.preventDefault();
                    activeIndex += event.key === 'ArrowDown' ? 1 : -1;

                    if (activeIndex < 0) {
                        activeIndex = items.length - 1;
                    } else if (activeIndex >= items.length) {
                        activeIndex = 0;
                    }

                    items.forEach(function (item, index) {
                        item.classList.toggle('is-active', index === activeIndex);
                    });

                    return;
                }

                if (event.key === 'Enter') {
                    event.preventDefault();
                    event.stopPropagation();

                    if (activeIndex >= 0 && items[activeIndex]) {
                        selectItem(items[activeIndex]);
                    }

                    return;
                }

                if (event.key === 'Escape') {
                    hideSuggestions();
                }
            });

            input.addEventListener('blur', function () {
                if (controller) {
                    controller.abort();
                }

                window.setTimeout(function () {
                    hideSuggestions();
                }, 150);
            });

            suggestions.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });

            suggestions.addEventListener('click', function (event) {
                var item = event.target.closest('[data-gp-filter-tag-suggestion]');

                if (item) {
                    selectItem(item);
                }
            });

            chips.addEventListener('click', function (event) {
                var remove = event.target.closest('[data-gp-filter-tag-remove]');

                if (!remove) {
                    return;
                }

                event.preventDefault();

                var chip = remove.closest('[data-gp-filter-tag-chip]');

                if (chip) {
                    chip.remove();
                    hideSuggestions();
                    submitFilter();
                }
            });
        });
    }

    function initPublishStreamField() {
        if (document.body.dataset.gpPublishStreamDelegated !== '1') {
            document.body.dataset.gpPublishStreamDelegated = '1';

            document.addEventListener('change', function (event) {
                var input = event.target.closest('input[name="Gallery[visibility]"]');

                if (!input) {
                    return;
                }

                var form = input.closest('form');
                var checkbox = form
                    ? form.querySelector('input[type="checkbox"][name="Gallery[publish_to_stream]"]')
                    : null;

                if (checkbox) {
                    checkbox.disabled = input.value === '0';
                }
            });
        }

        document.querySelectorAll('[data-gp-publish-stream]').forEach(function (wrapper) {
            if (wrapper.dataset.gpPublishStreamInitialized === '1') {
                return;
            }

            wrapper.dataset.gpPublishStreamInitialized = '1';

            var form = wrapper.closest('form');
            var root = form || document;
            var select = root.querySelector('select[name="Gallery[visibility]"]');
            var visibilityInputs = root.querySelectorAll('input[name="Gallery[visibility]"]');
            var inputs = wrapper.querySelectorAll('input[name="Gallery[publish_to_stream]"]');

            var update = function () {
                var isDraft = false;

                if (visibilityInputs.length > 0) {
                    visibilityInputs.forEach(function (input) {
                        if (input.checked) {
                            isDraft = input.value === '0';
                        }
                    });
                } else if (select) {
                    isDraft = select.value === '0';
                }

                inputs.forEach(function (input) {
                    input.disabled = isDraft;
                });
            };

            visibilityInputs.forEach(function (input) {
                input.addEventListener('change', update);
            });

            if (select) {
                select.addEventListener('change', update);
            }

            update();
        });
    }

    function initAllImagesLoadMore() {
        document.querySelectorAll('[data-gp-all-images]').forEach(function (container) {
            if (container.dataset.gpAllImagesInitialized === '1') {
                return;
            }

            container.dataset.gpAllImagesInitialized = '1';

            var button = container.querySelector('[data-gp-all-images-more]');
            var rows = container.querySelector('[data-gp-grid-rows]');
            var listUrl = container.getAttribute('data-list-url') || '';

            if (!button || !rows || listUrl === '') {
                return;
            }

            var loading = false;
            var hasMore = function () {
                return container.getAttribute('data-has-more') === '1';
            };

            var loadMore = function () {
                if (loading || !hasMore()) {
                    return;
                }

                loading = true;
                button.disabled = true;

                var offset = parseInt(container.getAttribute('data-next-offset') || '0', 10);
                var url = new URL(listUrl, window.location.origin);
                var params = new URLSearchParams(window.location.search);
                params.set('offset', offset);
                params.set(
                    'lastGroupValue',
                    container.getAttribute('data-last-group-value')
                        || container.getAttribute('data-last-author-id')
                        || '0'
                );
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
                            throw new Error('Unable to load images');
                        }
                        return response.json();
                    })
                    .then(function (data) {
                        if (data.html) {
                            rows.insertAdjacentHTML('beforeend', data.html);
                        }

                        container.setAttribute('data-next-offset', String(data.nextOffset || offset));
                        container.setAttribute('data-has-more', data.hasMore ? '1' : '0');
                        container.setAttribute(
                            'data-last-group-value',
                            String(data.lastGroupValue ?? data.lastAuthorId ?? 0)
                        );

                        if (!data.hasMore && button.parentNode) {
                            button.parentNode.removeChild(button);
                        }
                    })
                    .catch(function (error) {
                        console.error(error);
                        button.disabled = false;
                    })
                    .finally(function () {
                        loading = false;

                        if (hasMore() && button.isConnected) {
                            button.disabled = false;
                        }
                    });
            };

            button.addEventListener('click', loadMore);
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
            params.set('lastGroupValue', list.dataset.lastGroupValue || list.dataset.lastAuthorId || '0');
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
                    list.dataset.lastGroupValue = String(data.lastGroupValue ?? data.lastAuthorId ?? 0);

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
