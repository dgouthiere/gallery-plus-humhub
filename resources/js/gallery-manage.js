humhub.module('gallery_plus.manage', function (module, require, $) {
    'use strict';

    var client = require('client');
    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function updateImageRotationPreview(container) {
        var input = container.querySelector('[data-gp-rotation-input]');
        var image = container.querySelector('[data-gp-rotation-preview]');
        var box = container.querySelector('[data-gp-rotation-preview-box]');

        if (!input || !image) {
            return;
        }

        var angle = ((parseInt(input.value || '0', 10) || 0) % 360 + 360) % 360;
        var scale = 1;

        if (angle % 180 === 90 && box && image.clientWidth > 0 && image.clientHeight > 0) {
            var availableWidth = Math.max(0, box.clientWidth - 20);
            var availableHeight = Math.max(0, box.clientHeight - 20);
            scale = Math.min(
                availableWidth / image.clientHeight,
                availableHeight / image.clientWidth,
                1
            );
        }

        image.style.transform = 'rotate(' + angle + 'deg) scale(' + scale + ')';
    }

    var ImageRotation = {
        updatePreview: updateImageRotationPreview
    };

    GalleryPlus.ImageRotation = ImageRotation;
    module.export({
        ImageRotation: ImageRotation
    });

    function notifyImageFormChanged(element) {
        if (!element || !element.closest) {
            return;
        }

        var form = element.closest('form[data-gp-image-tags-form]');

        if (form) {
            form.dispatchEvent(new CustomEvent('gp:image-form-changed', {
                bubbles: true,
                detail: { immediate: true }
            }));
        }
    }

    function initImageFormControls() {
        if (document.body.dataset.gpImageFormControlsBound === '1') {
            return;
        }

        document.body.dataset.gpImageFormControlsBound = '1';

        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-gp-rotation]');

            if (!button) {
                return;
            }

            var container = button.closest('[data-gp-image-rotation]');

            if (!container) {
                return;
            }

            var input = container.querySelector('[data-gp-rotation-input]');
            var delta = parseInt(button.getAttribute('data-gp-rotation') || '0', 10);

            if (!input || !delta) {
                return;
            }

            event.preventDefault();

            var current = parseInt(input.value || '0', 10) || 0;
            input.value = String(((current + delta) % 360 + 360) % 360);
            updateImageRotationPreview(container);
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        document.addEventListener('load', function (event) {
            var image = event.target;

            if (!image || !image.matches || !image.matches('[data-gp-rotation-preview]')) {
                return;
            }

            var container = image.closest('[data-gp-image-rotation]');

            if (container) {
                updateImageRotationPreview(container);
            }
        }, true);
    }

    function initBulkTagSelection() {
        if (document.body.dataset.gpBulkTagsBound === '1') {
            return;
        }

        document.body.dataset.gpBulkTagsBound = '1';

        function selectedItems(root) {
            if (!root || !root._gpSelectionApi || typeof root._gpSelectionApi.getSelectedItems !== 'function') {
                return [];
            }

            return root._gpSelectionApi.getSelectedItems();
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

        function updateModalCount() {
            var modalCount = document.querySelector('[data-gp-bulk-modal-count]');

            if (!modalCount) {
                return;
            }

            var root = document.querySelector('.gp-manage-photos');
            var toolbar = root ? root.querySelector('[data-gp-selection-controls]') : null;

            if (!root || !toolbar) {
                return;
            }

            var text = countMessage(toolbar, selectedItems(root).length);

            if (modalCount.textContent !== text) {
                modalCount.textContent = text;
            }
        }

        document.addEventListener('gp:selection:change', function (event) {
            var target = event.target;

            if (target && target.closest && target.closest('.gp-manage-photos')) {
                updateModalCount();
            }
        });

        document.addEventListener('shown.bs.modal', function () {
            if (document.querySelector('[data-gp-bulk-tags-form]')) {
                updateModalCount();
            }
        });

        // HumHub loads the modal content after the modal is shown, so watch
        // for the form insertion to fill in the selected image count.
        if (window.MutationObserver) {
            var modalObserver = new MutationObserver(updateModalCount);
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
            var items = selectedItems(root);
            var error = form.querySelector('[data-gp-bulk-tags-error]');
            var buttons = form.querySelectorAll('button[type="submit"]');
            var genericError = form.getAttribute('data-gp-msg-generic-error')
                || 'Impossible d’assigner les tags.';

            if (error) {
                error.textContent = '';
            }

            if (!items.length) {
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

            var tagIds = [];
            var keywords = [];

            form.querySelectorAll('input[name="tagIds[]"]:checked').forEach(function (box) {
                var value = parseInt(box.value, 10);

                if (value > 0 && tagIds.indexOf(value) === -1) {
                    tagIds.push(value);
                }
            });

            form.querySelectorAll('input[name="keywords[]"]').forEach(function (input) {
                var value = String(input.value || '').trim();

                if (value !== '' && keywords.indexOf(value) === -1) {
                    keywords.push(value);
                }
            });

            if (!tagIds.length && !keywords.length) {
                if (error) {
                    error.textContent = form.getAttribute('data-gp-msg-no-tags')
                        || 'Sélectionnez au moins un tag ou un mot-clé.';
                }

                return;
            }

            buttons.forEach(function (button) {
                button.disabled = true;
            });

            var body = new FormData(form);
            var autoSave = GalleryPlus.AutoSave;

            items.forEach(function (item) {
                var id = item.getAttribute('data-gp-item-id') || '';

                if (id !== '') {
                    body.append('imageIds[]', id);
                }
            });

            if (autoSave) {
                autoSave.begin();
            }

            client.post(form.action, {
                data: body,
                processData: false,
                contentType: false,
                dataType: 'json'
            })
                .then(function (response) {
                    return response && response.response !== undefined ? response.response : response;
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

                    var manageRoot = document.querySelector('.gp-manage-photos');
                    var status = manageRoot
                        ? manageRoot.querySelector('[data-gp-selection-status]')
                        : null;

                    if (status) {
                        status.textContent = data.message || '';
                        status.hidden = !status.textContent;

                        if (status._gpStatusTimer) {
                            window.clearTimeout(status._gpStatusTimer);
                        }

                        status._gpStatusTimer = window.setTimeout(function () {
                            status.hidden = true;
                            status.textContent = '';
                            status._gpStatusTimer = null;
                        }, 5000);
                    }

                    if (autoSave && data.tiles && typeof autoSave.applyTiles === 'function') {
                        autoSave.applyTiles(data.tiles);
                    }

                    if (autoSave) {
                        autoSave.end(true);
                    }

                    buttons.forEach(function (button) {
                        button.disabled = false;
                    });
                })
                .catch(function (exception) {
                    var message = (exception && (exception.message
                        || (exception.response && exception.response.message))) || genericError;

                    if (error) {
                        error.textContent = message;
                    }

                    if (autoSave) {
                        autoSave.end(false, message);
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
            var form = chip ? chip.closest('form[data-gp-image-tags-form]') : null;

            if (chip) {
                chip.remove();
            }

            if (form) {
                notifyImageFormChanged(form);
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
            notifyImageFormChanged(input);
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

            var trimmedTerm = (term || '').replace(/\s+/g, ' ').trim();
            var normalizedTerm = trimmedTerm.toLowerCase();
            var visible = [];
            var exactExists = false;

            results.forEach(function (result) {
                var resultName = String(result.name || '');

                if (resultName.trim().toLowerCase() === normalizedTerm) {
                    exactExists = true;
                }

                if (!hasKeyword(resultName)) {
                    visible.push(result);
                }
            });

            // Always allow creating the typed keyword unless an exact tag
            // already exists, even when substring matches are suggested.
            if (normalizedTerm !== '' && !exactExists && !hasKeyword(trimmedTerm)) {
                var create = document.createElement('button');
                create.type = 'button';
                create.className = 'gp-tag-suggestion gp-tag-suggestion--create';
                create.setAttribute('data-gp-tag-create', '');
                create.setAttribute('data-gp-tag-name', trimmedTerm);
                create.textContent = 'Créer « ' + trimmedTerm + ' »';
                suggestions.appendChild(create);
            }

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

            suggestions.hidden = suggestions.children.length === 0;
        }

        function fetchSuggestions() {
            var term = input.value.trim();
            var currentRequest = ++requestId;

            if (controller && typeof controller.abort === 'function') {
                controller.abort();
            }

            controller = null;

            var url = input.getAttribute('data-gp-tag-suggestions-url');

            if (!url) {
                return;
            }

            controller = client.get(url, {
                data: { q: term },
                dataType: 'json'
            });

            controller.then(function (response) {
                var data = response && response.response !== undefined ? response.response : response;
                // Ignore out-of-date responses: the field was edited or a
                // newer request was started while this one was in flight.
                if (currentRequest !== requestId || input.value.trim() !== term) {
                    return;
                }

                renderSuggestions((data && data.results) || [], term);
            }, function (error) {
                if (error && typeof error.isAbort === 'function' && error.isAbort()) {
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
            if (controller && typeof controller.abort === 'function') {
                controller.abort();
            }
            controller = null;
            hideSuggestions();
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
                    if (controller && typeof controller.abort === 'function') {
                        controller.abort();
                    }
                    controller = null;
                    addKeyword(input.value);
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
                    notifyImageFormChanged(input);
                }
            }
        });

        input.addEventListener('blur', function () {
            if (controller && typeof controller.abort === 'function') {
                controller.abort();
            }

            if (input.value.trim() !== '') {
                addKeyword(input.value);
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

    GalleryPlus.registerInitializer(function () {
        initImageFormControls();
        initBulkTagSelection();
        initKeywordInputs();
    });
});
