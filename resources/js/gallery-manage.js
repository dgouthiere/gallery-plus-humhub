(function (window, document) {
    'use strict';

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

    function initManageGalleryDraft() {
        var root = document.querySelector('.gp-manage-photos');

        if (!root || root.dataset.gpManageDraftInitialized === '1') {
            return;
        }

        var form = root.querySelector('form[data-gp-manage-photos-form]');
        var draftInput = form ? form.querySelector('[data-gp-manage-draft]') : null;

        if (!form || !draftInput) {
            return;
        }

        var indicator = root.querySelector('[data-gp-manage-unsaved]');
        var saveButton = form.querySelector('button[type="submit"], input[type="submit"]');
        var grid = root.querySelector('[data-gp-grid]');
        var zone = root.querySelector('[data-gp-dropzone]');

        // Ensure the dropzone has populated its initial order/cover fields
        // before snapshotting them, even if the bundle order changes.
        if (zone && window.GalleryPlus && window.GalleryPlus.ImageDropZone
            && typeof window.GalleryPlus.ImageDropZone.initAll === 'function') {
            window.GalleryPlus.ImageDropZone.initAll(root);
        }

        root.dataset.gpManageDraftInitialized = '1';

        var orderInput = zone ? zone.querySelector('[data-gp-order-input]') : null;
        var coverInput = zone ? zone.querySelector('[data-gp-cover-input]') : null;
        var existingRemoveName = zone
            ? (zone.getAttribute('data-gp-existing-remove-name') || '')
            : '';
        var initialOrder = orderInput ? orderInput.value : '';
        var initialCover = coverInput ? coverInput.value : '';
        var draft = { imageEdits: {}, bulkTags: {} };
        var dirty = false;
        var submitting = false;
        var leaving = false;

        function hasDraftEntries() {
            return Object.keys(draft.imageEdits).length > 0 || Object.keys(draft.bulkTags).length > 0;
        }

        function writeDraft() {
            draftInput.value = hasDraftEntries() ? JSON.stringify(draft) : '';
        }

        function hasPendingDropzoneChanges() {
            if (!zone) {
                return false;
            }

            if (orderInput && orderInput.value !== initialOrder) {
                return true;
            }

            if (coverInput && coverInput.value !== initialCover) {
                return true;
            }

            if (existingRemoveName !== '') {
                var inputs = zone.querySelectorAll('input[type="hidden"]');

                for (var i = 0; i < inputs.length; i++) {
                    if (inputs[i].name === existingRemoveName) {
                        return true;
                    }
                }
            }

            return !!zone.querySelector('[data-gp-preview]');
        }

        function computeDirty() {
            return hasDraftEntries() || hasPendingDropzoneChanges();
        }

        function updateIndicator() {
            if (indicator) {
                indicator.hidden = !dirty;
            }

            if (saveButton) {
                saveButton.disabled = !dirty;
            }

            root.classList.toggle('has-pending-changes', dirty);
        }

        function refreshDirty() {
            var next = computeDirty();

            if (next === dirty) {
                return;
            }

            dirty = next;
            updateIndicator();
        }

        function markDirty() {
            writeDraft();
            refreshDirty();
        }

        function getTile(id) {
            if (!grid || id === undefined || id === null) {
                return null;
            }

            var tiles = grid.querySelectorAll('[data-gp-item]');

            for (var i = 0; i < tiles.length; i++) {
                if (tiles[i].getAttribute('data-gp-item-id') === String(id)) {
                    return tiles[i];
                }
            }

            return null;
        }

        function getTileBase(tile) {
            if (!tile._gpDraftBase) {
                var img = tile.querySelector('.gp-grid__image');

                tile._gpDraftBase = {
                    src: img ? img.getAttribute('src') : '',
                    ratio: tile.style.getPropertyValue('--gp-ratio'),
                    viewerUrl: tile.getAttribute('data-gp-viewer-url'),
                    viewerFull: tile.getAttribute('data-gp-viewer-full-url'),
                    viewerThumb: tile.getAttribute('data-gp-viewer-thumb'),
                    viewerRatio: tile.getAttribute('data-gp-viewer-ratio'),
                    alt: tile.getAttribute('data-gp-viewer-alt')
                };
            }

            return tile._gpDraftBase;
        }

        function restoreTileImage(tile) {
            var base = getTileBase(tile);

            if (!base) {
                return;
            }

            var img = tile.querySelector('.gp-grid__image');

            if (img && base.src) {
                img.setAttribute('src', base.src);
            }

            if (base.ratio) {
                tile.style.setProperty('--gp-ratio', base.ratio);
            }

            if (base.viewerUrl !== null) {
                tile.setAttribute('data-gp-viewer-url', base.viewerUrl);
            }

            if (base.viewerFull !== null) {
                tile.setAttribute('data-gp-viewer-full-url', base.viewerFull);
            }

            if (base.viewerThumb !== null) {
                tile.setAttribute('data-gp-viewer-thumb', base.viewerThumb);
            }

            if (base.viewerRatio !== null) {
                tile.setAttribute('data-gp-viewer-ratio', base.viewerRatio);
            }
        }

        function applyTileRotationPreview(tile, angle, previewImage) {
            if (!tile) {
                return;
            }

            angle = ((parseInt(angle || '0', 10) || 0) % 360 + 360) % 360;

            if (!angle) {
                restoreTileImage(tile);
                return;
            }

            if (!previewImage || !previewImage.naturalWidth || !previewImage.naturalHeight) {
                return;
            }

            var base = getTileBase(tile);

            try {
                var scale = Math.min(1, 1400 / Math.max(previewImage.naturalWidth, previewImage.naturalHeight));
                var width = Math.max(1, Math.round(previewImage.naturalWidth * scale));
                var height = Math.max(1, Math.round(previewImage.naturalHeight * scale));
                var odd = angle % 180 === 90;
                var canvas = document.createElement('canvas');
                canvas.width = odd ? height : width;
                canvas.height = odd ? width : height;

                var context = canvas.getContext('2d');

                if (!context) {
                    return;
                }

                context.translate(canvas.width / 2, canvas.height / 2);
                context.rotate(angle * Math.PI / 180);
                context.drawImage(previewImage, -width / 2, -height / 2, width, height);

                var dataUrl = canvas.toDataURL('image/jpeg', 0.85);
                var img = tile.querySelector('.gp-grid__image');

                if (img) {
                    img.setAttribute('src', dataUrl);
                }

                tile.setAttribute('data-gp-viewer-url', dataUrl);
                tile.setAttribute('data-gp-viewer-full-url', dataUrl);
                tile.setAttribute('data-gp-viewer-thumb', dataUrl);

                var baseRatio = parseFloat(String(base.ratio || '1').replace(',', '.')) || 1;
                var ratio = odd ? 1 / baseRatio : baseRatio;

                tile.style.setProperty('--gp-ratio', String(ratio));
                tile.setAttribute('data-gp-viewer-ratio', String(ratio));
            } catch (exception) {
                // Keep the original thumbnail if a local preview cannot be drawn.
            }
        }

        function markTileChanged(id, edit, previewImage) {
            var tile = getTile(id);

            if (!tile) {
                return;
            }

            tile.classList.add('is-draft-changed');

            if (!edit) {
                return;
            }

            var base = getTileBase(tile);
            var displayTitle = (edit.title || '').trim() || base.alt || '';
            var context = tile.querySelector('.gp-grid__image-context');

            if (context && edit.title !== undefined) {
                context.textContent = displayTitle;
            }

            var img = tile.querySelector('.gp-grid__image');

            if (img && displayTitle) {
                img.setAttribute('alt', displayTitle);
            }

            if (displayTitle) {
                tile.setAttribute('data-gp-viewer-alt', displayTitle);
            }

            applyTileRotationPreview(tile, edit.rotation, previewImage);
        }

        function hideModal(formEl) {
            var modal = formEl.closest('.modal');

            if (modal && window.bootstrap && window.bootstrap.Modal) {
                var instance = window.bootstrap.Modal.getInstance(modal)
                    || window.bootstrap.Modal.getOrCreateInstance(modal);

                instance.hide();
            }
        }

        function collectTagsFromForm(formEl) {
            var tagIds = [];
            var keywords = [];

            formEl.querySelectorAll('input[name="tagIds[]"]:checked').forEach(function (box) {
                var value = parseInt(box.value, 10);

                if (value > 0 && tagIds.indexOf(value) === -1) {
                    tagIds.push(value);
                }
            });

            formEl.querySelectorAll('input[name="keywords[]"]').forEach(function (input) {
                var value = String(input.value || '').trim();

                if (value !== '' && keywords.indexOf(value) === -1) {
                    keywords.push(value);
                }
            });

            return { tagIds: tagIds, keywords: keywords };
        }

        function collectImageEdit(formEl) {
            var edit = {
                title: '',
                description: '',
                isBlackWhite: false,
                tagsSet: true,
                tagIds: [],
                keywords: [],
                rotation: 0
            };
            var title = formEl.querySelector('[name="GalleryImage[title]"]');
            var description = formEl.querySelector('[name="GalleryImage[description]"]');
            var author = formEl.querySelector('select[name="authorId"]');
            var blackWhite = formEl.querySelector('input[name="isBlackWhite"]');
            var rotation = formEl.querySelector('[data-gp-rotation-input]');
            var tags = collectTagsFromForm(formEl);

            if (title) {
                edit.title = title.value;
            }

            if (description) {
                edit.description = description.value;
            }

            if (author) {
                edit.authorId = parseInt(author.value, 10) || 0;
            }

            edit.isBlackWhite = !!(blackWhite && blackWhite.checked);
            edit.tagIds = tags.tagIds;
            edit.keywords = tags.keywords;
            edit.rotation = rotation
                ? ((parseInt(rotation.value || '0', 10) || 0) % 360 + 360) % 360
                : 0;

            return edit;
        }

        function setKeywordChips(formEl, keywords) {
            var chips = formEl.querySelector('[data-gp-tag-chips]');

            if (!chips) {
                return;
            }

            chips.innerHTML = '';

            keywords.forEach(function (name) {
                if (!name) {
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
            });
        }

        function prepareImageEditForm(formEl) {
            if (!formEl || formEl.dataset.gpDraftPrepared === '1') {
                return;
            }

            formEl.dataset.gpDraftPrepared = '1';

            var imageId = formEl.getAttribute('data-gp-image-id') || '';
            var edit = draft.imageEdits[imageId];
            var bulk = draft.bulkTags[imageId];

            if (!edit && !bulk) {
                return;
            }

            var currentTags = collectTagsFromForm(formEl);
            var tagIds = edit && edit.tagsSet ? (edit.tagIds || []).slice() : currentTags.tagIds;
            var keywords = edit && edit.tagsSet ? (edit.keywords || []).slice() : currentTags.keywords;

            if (edit) {
                var title = formEl.querySelector('[name="GalleryImage[title]"]');
                var description = formEl.querySelector('[name="GalleryImage[description]"]');
                var author = formEl.querySelector('select[name="authorId"]');
                var blackWhite = formEl.querySelector('input[name="isBlackWhite"]');
                var rotation = formEl.querySelector('[data-gp-rotation-input]');
                var rotationContainer = formEl.querySelector('[data-gp-image-rotation]');

                if (title) {
                    title.value = edit.title || '';
                }

                if (description) {
                    description.value = edit.description || '';
                }

                if (author && edit.authorId !== undefined) {
                    author.value = String(edit.authorId);
                }

                if (blackWhite) {
                    blackWhite.checked = !!edit.isBlackWhite;
                }

                if (rotation) {
                    rotation.value = String(edit.rotation || 0);

                    if (rotationContainer) {
                        updateImageRotationPreview(rotationContainer);
                    }
                }
            }

            if (bulk) {
                (bulk.tagIds || []).forEach(function (tagId) {
                    tagId = parseInt(tagId, 10);

                    if (tagId > 0 && tagIds.indexOf(tagId) === -1) {
                        tagIds.push(tagId);
                    }
                });

                (bulk.keywords || []).forEach(function (keyword) {
                    keyword = String(keyword || '').trim();

                    if (keyword !== '' && keywords.indexOf(keyword) === -1) {
                        keywords.push(keyword);
                    }
                });
            }

            formEl.querySelectorAll('input[name="tagIds[]"]').forEach(function (box) {
                box.checked = tagIds.indexOf(parseInt(box.value, 10)) !== -1;
            });
            setKeywordChips(formEl, keywords);
        }

        var api = {
            markDirty: markDirty,
            stageImageEditForm: function (formEl) {
                var imageId = formEl.getAttribute('data-gp-image-id') || '';

                if (!imageId) {
                    return;
                }

                var edit = collectImageEdit(formEl);
                var preview = formEl.querySelector('[data-gp-rotation-preview]');

                draft.imageEdits[imageId] = edit;
                delete draft.bulkTags[imageId];
                writeDraft();
                markDirty();
                markTileChanged(imageId, edit, preview);
                hideModal(formEl);
            },
            stageBulkTags: function (ids, tagIds, keywords) {
                ids.forEach(function (id) {
                    if (id === undefined || id === null || String(id) === '') {
                        return;
                    }

                    id = String(id);

                    var entry = draft.bulkTags[id] || { tagIds: [], keywords: [] };

                    tagIds.forEach(function (tagId) {
                        var value = parseInt(tagId, 10);

                        if (value > 0 && entry.tagIds.indexOf(value) === -1) {
                            entry.tagIds.push(value);
                        }
                    });

                    keywords.forEach(function (keyword) {
                        var value = String(keyword || '').trim();

                        if (value !== '' && entry.keywords.indexOf(value) === -1) {
                            entry.keywords.push(value);
                        }
                    });

                    if (entry.tagIds.length || entry.keywords.length) {
                        draft.bulkTags[id] = entry;
                    }

                    markTileChanged(id, null, null);
                });

                writeDraft();
                markDirty();
            }
        };

        root._gpManageDraft = api;

        if (zone) {
            zone.addEventListener('gp:dropzone:changed', refreshDirty);

            zone.addEventListener('gp:grid:action', function (event) {
                var action = event.detail ? event.detail.action : '';

                if (action === 'remove' || action === 'cover') {
                    refreshDirty();
                }
            });

            zone.addEventListener('gp:dropzone:remove-files', function (event) {
                if (event.detail && event.detail.files && event.detail.files.length) {
                    refreshDirty();
                }
            });

            var fileInput = zone.querySelector('[data-gp-dropzone-input]');

            if (fileInput) {
                fileInput.addEventListener('change', function () {
                    refreshDirty();
                    window.setTimeout(refreshDirty, 0);
                });
            }
        }

        if (grid) {
            grid.addEventListener('gp:grid:order', refreshDirty);
        }

        document.addEventListener('shown.bs.modal', function () {
            document.querySelectorAll('form[data-gp-image-edit-draft]').forEach(prepareImageEditForm);
        });

        if (window.MutationObserver) {
            var modalObserver = new MutationObserver(function () {
                document.querySelectorAll(
                    'form[data-gp-image-edit-draft]:not([data-gp-draft-prepared="1"])'
                ).forEach(prepareImageEditForm);
            });

            modalObserver.observe(document.body, { childList: true, subtree: true });
        }

        function isSubmitInProgress() {
            return form.dataset.galleryLocked === '1'
                || form.dataset.gallerySubmitting === '1'
                || form.dataset.gpDuplicateChecking === '1';
        }

        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented || isSubmitInProgress()) {
                return;
            }

            if (window.GalleryPlus && window.GalleryPlus.SubmitLock) {
                window.GalleryPlus.SubmitLock.lock(form, false);
            }
        }, true);

        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }

            writeDraft();
            submitting = true;
            dirty = false;
            updateIndicator();
        });

        window.addEventListener('beforeunload', function (event) {
            if (!dirty || submitting || leaving || isSubmitInProgress()) {
                return;
            }

            event.preventDefault();
            event.returnValue = '';
            return '';
        });

        function showLeaveConfirm(url) {
            if (document.querySelector('.modal.show')) {
                return;
            }

            var message = root.getAttribute('data-gp-leave-message')
                || 'Vous avez des modifications non enregistrées. Voulez-vous vraiment quitter sans les enregistrer ?';
            var header = root.getAttribute('data-gp-leave-title')
                || 'Modifications non enregistrées';
            var confirmText = root.getAttribute('data-gp-leave-confirm')
                || 'Abandonner les modifications';
            var cancelText = root.getAttribute('data-gp-leave-cancel')
                || 'Continuer l’édition';

            function leave() {
                leaving = true;
                submitting = true;
                dirty = false;
                updateIndicator();
                window.location.href = url;
            }

            var modal = null;

            try {
                modal = window.humhub && window.humhub.require
                    ? window.humhub.require('ui.modal')
                    : null;
            } catch (exception) {
                modal = null;
            }

            if (modal && typeof modal.confirm === 'function') {
                var escaped = String(message)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');

                modal.confirm({
                    header: header,
                    body: '<p class="mb-0">' + escaped + '</p>',
                    confirmText: confirmText,
                    cancelText: cancelText
                }).then(function (confirmed) {
                    if (confirmed) {
                        leave();
                    }
                }, function () {
                    // The user dismissed the dialog; stay on the page.
                });
            } else if (window.confirm(message)) {
                leave();
            }
        }

        document.addEventListener('click', function (event) {
            if (!dirty || submitting || leaving) {
                return;
            }

            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            var anchor = event.target && event.target.closest
                ? event.target.closest('a[href]')
                : null;

            if (!anchor) {
                return;
            }

            if (anchor.target && anchor.target !== '_self') {
                return;
            }

            if (anchor.hasAttribute('download')
                || anchor.hasAttribute('data-action-click')
                || anchor.hasAttribute('data-bs-toggle')
                || anchor.hasAttribute('data-gp-gallery-fullscreen-enter')
                || anchor.hasAttribute('data-gp-gallery-fullscreen-exit')
                || anchor.closest('.modal')) {
                return;
            }

            var href = anchor.getAttribute('href') || '';

            if (href === '' || href.charAt(0) === '#' || /^javascript:/i.test(href)) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            showLeaveConfirm(anchor.href);
        }, true);

        updateIndicator();
    }

    function initImageTagForms() {
        if (document.body.dataset.gpImageTagsBound === '1') {
            return;
        }

        document.body.dataset.gpImageTagsBound = '1';

        document.addEventListener('click', function (event) {
            var button = event.target && event.target.closest
                ? event.target.closest('[data-gp-rotation]')
                : null;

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

            if (form.hasAttribute('data-gp-image-edit-draft')) {
                var manageRoot = document.querySelector('.gp-manage-photos');
                var manageDraft = manageRoot && manageRoot._gpManageDraft;

                if (manageDraft && typeof manageDraft.stageImageEditForm === 'function') {
                    manageDraft.stageImageEditForm(form);
                    return;
                }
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

            if (form.hasAttribute('data-gp-bulk-tags-draft')) {
                var manageRoot = document.querySelector('.gp-manage-photos');
                var manageDraft = manageRoot && manageRoot._gpManageDraft;

                if (manageDraft && typeof manageDraft.stageBulkTags === 'function') {
                    var draftTagIds = [];
                    var draftKeywords = [];

                    form.querySelectorAll('input[name="tagIds[]"]:checked').forEach(function (box) {
                        var value = parseInt(box.value, 10);

                        if (value > 0 && draftTagIds.indexOf(value) === -1) {
                            draftTagIds.push(value);
                        }
                    });

                    form.querySelectorAll('input[name="keywords[]"]').forEach(function (input) {
                        var value = String(input.value || '').trim();

                        if (value !== '' && draftKeywords.indexOf(value) === -1) {
                            draftKeywords.push(value);
                        }
                    });

                    if (!draftTagIds.length && !draftKeywords.length) {
                        if (error) {
                            error.textContent = form.getAttribute('data-gp-msg-no-tags')
                                || 'Sélectionnez au moins un tag ou un mot-clé.';
                        }

                        return;
                    }

                    var draftIds = items.map(function (item) {
                        return item.getAttribute('data-gp-item-id') || '';
                    }).filter(function (id) {
                        return id !== '';
                    });

                    manageDraft.stageBulkTags(draftIds, draftTagIds, draftKeywords);

                    var draftModal = form.closest('.modal');

                    if (draftModal && window.bootstrap && window.bootstrap.Modal) {
                        var draftInstance = window.bootstrap.Modal.getInstance(draftModal)
                            || window.bootstrap.Modal.getOrCreateInstance(draftModal);
                        draftInstance.hide();
                    }

                    return;
                }
            }

            buttons.forEach(function (button) {
                button.disabled = true;
            });

            var body = new FormData(form);

            items.forEach(function (item) {
                var id = item.getAttribute('data-gp-item-id') || '';

                if (id !== '') {
                    body.append('imageIds[]', id);
                }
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

                    buttons.forEach(function (button) {
                        button.disabled = false;
                    });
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

    GalleryPlus.registerInitializer(function () {
        initManageGalleryDraft();
        initImageTagForms();
        initBulkTagSelection();
        initKeywordInputs();
    });
}(window, document));