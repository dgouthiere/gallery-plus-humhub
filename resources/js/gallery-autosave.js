humhub.module('gallery_plus.autosave', function (module, require, $) {
    'use strict';

    var client = require('client');
    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    var pendingCount = 0;
    var lastError = '';
    var savedTimer = null;

    function rootLabels() {
        var root = document.querySelector('.gallery-plus-manage[data-gp-autosave-root]');

        return {
            saving: (root && root.getAttribute('data-gp-msg-saving')) || 'Enregistrement…',
            saved: (root && root.getAttribute('data-gp-msg-saved')) || 'Enregistré',
            error: (root && root.getAttribute('data-gp-msg-error')) || 'Échec de l’enregistrement'
        };
    }

    function renderIndicators(state, text) {
        document.querySelectorAll('[data-gp-autosave-indicator]').forEach(function (indicator) {
            indicator.hidden = state === 'idle';
            indicator.setAttribute('data-gp-autosave-state', state || 'idle');
            indicator.textContent = state === 'idle' ? '' : (text || '');
        });
    }

    function getStatusModule() {
        try {
            if (window.humhub && typeof window.humhub.require === 'function') {
                var status = window.humhub.require('ui.status');
                if (status && typeof status.success === 'function' && typeof status.error === 'function') {
                    return status;
                }
            }
        } catch (exception) {
            return null;
        }

        return null;
    }

    function notifyStatus(kind, message) {
        var status = getStatusModule();

        if (!status) {
            return;
        }

        try {
            if (kind === 'error') {
                status.error(message || rootLabels().error);
            } else {
                status.success(message || rootLabels().saved);
            }
        } catch (exception) {
            // The inline autosave indicator remains the primary feedback.
        }
    }

    function begin() {
        if (pendingCount === 0) {
            lastError = '';
        }

        pendingCount += 1;
        window.clearTimeout(savedTimer);
        renderIndicators('saving', rootLabels().saving);
    }

    function end(success, message) {
        pendingCount = Math.max(0, pendingCount - 1);

        if (!success) {
            lastError = message || rootLabels().error;
            renderIndicators('error', lastError);
            notifyStatus('error', lastError);
            return;
        }

        if (pendingCount !== 0) {
            return;
        }

        if (lastError !== '') {
            renderIndicators('error', lastError);
            return;
        }

        renderIndicators('saved', rootLabels().saved);
        notifyStatus('success', rootLabels().saved);
        window.clearTimeout(savedTimer);
        savedTimer = window.setTimeout(function () {
            if (pendingCount === 0 && lastError === '') {
                renderIndicators('idle', '');
            }
        }, 2200);
    }

    function defaultError() {
        return rootLabels().error;
    }

    function fetchJson(url, body, options) {
        var cfg = {
            data: body,
            dataType: 'json'
        };

        if (typeof FormData !== 'undefined' && body instanceof FormData) {
            cfg.processData = false;
            cfg.contentType = false;
        }

        return client.post(url, cfg).then(function (response) {
            var data = response && response.response !== undefined ? response.response : response;

            if (!data || typeof data !== 'object') {
                var httpError = new Error(defaultError());
                httpError.data = data || null;
                throw httpError;
            }

            if (data.success === false) {
                var logicalError = new Error(data.message || defaultError());
                logicalError.data = data;
                throw logicalError;
            }

            return data;
        }, function (error) {
            var data = error && error.response !== undefined ? error.response : null;
            var message = (data && data.message) || (error && error.message) || defaultError();
            var requestError = new Error(message);
            requestError.data = data;
            throw requestError;
        });
    }

    function setFormError(form, message) {
        var error = form.querySelector('[data-gp-autosave-error]');

        if (!error) {
            return;
        }

        error.textContent = message || '';
        error.hidden = !message;
    }

    function setDropzoneError(root, message) {
        var error = root.querySelector('[data-gp-dropzone-error]');

        if (error) {
            error.textContent = message || '';
        }
    }

    function safeId(value) {
        return String(value === null || value === undefined ? '' : value).replace(/[^a-zA-Z0-9_-]/g, '');
    }

    function formatRatio(value) {
        var ratio = parseFloat(value);

        return isFinite(ratio) && ratio > 0 ? String(ratio) : '1';
    }

    function applyTilePayload(tile, data) {
        if (!tile || !data) {
            return;
        }

        var image = tile.querySelector('.gp-grid__image');

        if (image) {
            if (data.thumbUrl) {
                image.setAttribute('src', data.thumbUrl);
            }

            if (data.displayName !== undefined) {
                image.setAttribute('alt', data.displayName);
            }
        }

        var context = tile.querySelector('.gp-grid__image-context');

        if (context && data.displayName !== undefined) {
            context.textContent = data.displayName;
            context.setAttribute('title', data.displayName);
        }

        var meta = tile.querySelector('.gp-grid__meta');

        if (meta && data.metaHtml !== undefined) {
            meta.innerHTML = data.metaHtml;
        }

        if (data.ratio !== undefined) {
            var ratio = formatRatio(data.ratio);
            tile.style.setProperty('--gp-ratio', ratio);
            tile.setAttribute('data-gp-viewer-ratio', ratio);
        }

        if (data.viewerUrl) {
            tile.setAttribute('data-gp-viewer-url', data.viewerUrl);
            tile.setAttribute('data-gp-viewer-thumb', data.thumbUrl || data.viewerUrl);
        }

        if (data.viewerFullUrl) {
            tile.setAttribute('data-gp-viewer-full-url', data.viewerFullUrl);
        }

        if (data.displayName !== undefined) {
            tile.setAttribute('data-gp-viewer-alt', data.displayName);
        }
    }

    function updateTileById(id, data) {
        if (id === undefined || id === null) {
            return;
        }

        var tile = document.querySelector(
            '[data-gp-item][data-gp-item-id="' + safeId(id) + '"]'
        );

        if (tile) {
            applyTilePayload(tile, data);
        }
    }

    function applyTiles(tiles) {
        if (!tiles || typeof tiles !== 'object') {
            return;
        }

        Object.keys(tiles).forEach(function (id) {
            updateTileById(id, tiles[id]);
        });
    }

    function replaceHeading(html) {
        if (!html) {
            return;
        }

        var current = document.querySelector('.gallery-plus-manage .gp-gallery-heading');

        if (!current) {
            return;
        }

        var wrapper = document.createElement('div');
        wrapper.innerHTML = String(html).trim();
        var replacement = wrapper.querySelector('.gp-gallery-heading');

        if (replacement) {
            current.parentNode.replaceChild(replacement, current);
        }
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function initMetadataForm(form) {
        if (!form || form.dataset.gpAutosaveInitialized === '1') {
            return;
        }

        form.dataset.gpAutosaveInitialized = '1';

        var timer = null;
        var inFlight = false;
        var pending = false;

        function valuesKey() {
            var parts = [];

            form.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach(function (field) {
                var name = field.getAttribute('name') || field.id || '';
                var value = '';

                if (field.type === 'checkbox' || field.type === 'radio') {
                    value = field.checked ? '1' : '0';
                } else {
                    value = field.value;
                }

                parts.push(name + '=' + value);
            });

            return parts.join('\u0001');
        }

        var lastSavedKey = valuesKey();

        function schedule(delay, markPending) {
            if (markPending && inFlight) {
                pending = true;
            }

            window.clearTimeout(timer);
            timer = window.setTimeout(flush, delay);
        }

        function flush() {
            window.clearTimeout(timer);
            timer = null;

            var key = valuesKey();

            if (key === lastSavedKey) {
                var error = form.querySelector('[data-gp-autosave-error]');

                if (error && !error.hidden) {
                    setFormError(form, '');
                    begin();
                    end(true);
                }

                return;
            }

            if (inFlight) {
                pending = true;
                return;
            }

            inFlight = true;
            pending = false;
            var sentKey = key;
            var body = new FormData(form);
            begin();

            fetchJson(form.action, body, { keepalive: true }).then(function (data) {
                lastSavedKey = sentKey;

                if (data && data.headingHtml) {
                    replaceHeading(data.headingHtml);
                }

                setFormError(form, '');
                end(true);
            }, function (error) {
                var message = (error && error.message) || defaultError();
                setFormError(form, message);
                end(false, message);
            }).then(function () {
                inFlight = false;

                if (pending) {
                    pending = false;

                    if (valuesKey() !== lastSavedKey) {
                        schedule(0, false);
                    }
                }
            });
        }

        form.addEventListener('input', function (event) {
            if (event.target.matches('select, input[type="checkbox"], input[type="radio"]')) {
                return;
            }

            schedule(700, true);
        });

        form.addEventListener('change', function (event) {
            if (event.target.matches('select, input[type="checkbox"], input[type="radio"]')) {
                schedule(0, true);
            }
        });

        form.addEventListener('focusout', function (event) {
            if (event.target.matches('input[type="text"], input:not([type]), textarea')
                && valuesKey() !== lastSavedKey) {
                schedule(0, true);
            }
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            flush();
        });
    }

    function initPublicationForm(form) {
        if (!form || form.dataset.gpAutosaveInitialized === '1') {
            return;
        }

        form.dataset.gpAutosaveInitialized = '1';

        var timer = null;
        var inFlight = false;
        var pending = false;
        var statusInputs = Array.prototype.slice.call(form.querySelectorAll('input[name="status"]'));
        var scopeInputs = Array.prototype.slice.call(form.querySelectorAll('input[name="publication_visibility"]'));
        var streamInput = form.querySelector('input[name="publish_to_stream"]');

        function checkedValue(inputs) {
            var checked = inputs.find(function (input) {
                return input.checked;
            });

            return checked ? checked.value : 'draft';
        }

        function readState() {
            return {
                status: checkedValue(statusInputs),
                publication_visibility: parseInt(checkedValue(scopeInputs), 10) || 1,
                publish_to_stream: streamInput && streamInput.checked ? 1 : 0
            };
        }

        function stateKey(state) {
            return state.status + '|' + state.publication_visibility + '|' + state.publish_to_stream;
        }

        function normalizeServerState(state) {
            if (!state) {
                return readState();
            }

            return {
                status: state.status === 'published' ? 'published' : 'draft',
                publication_visibility: parseInt(state.publication_visibility, 10) || 1,
                publish_to_stream: state.publish_to_stream ? 1 : 0
            };
        }

        function applyState(state) {
            if (!state) {
                return;
            }

            statusInputs.forEach(function (input) {
                input.checked = input.value === state.status;
            });
            scopeInputs.forEach(function (input) {
                input.checked = (parseInt(input.value, 10) || 0) === state.publication_visibility;
            });

            if (streamInput) {
                streamInput.checked = !!state.publish_to_stream;
            }

            var publishedRadio = form.querySelector('input[name="status"][value="published"]');

            if (publishedRadio && state.canPublish !== undefined) {
                publishedRadio.disabled = !state.canPublish;
            }

            if (state.visibilityLabel !== undefined) {
                updateStatusBadge(state.visibility, state.visibilityLabel);
            }
        }

        function updateStatusBadge(visibility, label) {
            var badges = document.querySelector('.gp-manage__badges');

            if (!badges) {
                return;
            }

            var variant = visibility === 0 ? 'draft' : (visibility === 2 ? 'public' : 'members');
            var badge = badges.querySelector('.gp-manage__status');

            if (variant === 'members') {
                if (badge) {
                    badge.parentNode.removeChild(badge);
                }

                return;
            }

            if (!badge) {
                badge = document.createElement('span');
                var indicator = badges.querySelector('[data-gp-autosave-indicator]');

                if (indicator) {
                    badges.insertBefore(badge, indicator);
                } else {
                    badges.appendChild(badge);
                }
            }

            badge.className = 'gp-manage__status gp-manage__status--' + variant;
            badge.textContent = label || '';
        }

        var lastSavedState = readState();
        var lastSavedKey = stateKey(lastSavedState);

        function schedule(delay, markPending) {
            if (markPending && inFlight) {
                pending = true;
            }

            window.clearTimeout(timer);
            timer = window.setTimeout(flush, delay);
        }

        function flush() {
            window.clearTimeout(timer);
            timer = null;

            var key = stateKey(readState());

            if (key === lastSavedKey) {
                var error = form.querySelector('[data-gp-autosave-error]');

                if (error && !error.hidden) {
                    setFormError(form, '');
                    begin();
                    end(true);
                }

                return;
            }

            if (inFlight) {
                pending = true;
                return;
            }

            inFlight = true;
            pending = false;
            var sentKey = key;
            var body = new FormData(form);
            begin();

            fetchJson(form.action, body, { keepalive: true }).then(function (data) {
                lastSavedKey = sentKey;
                lastSavedState = normalizeServerState(data && data.state);

                if (!pending && data && data.state) {
                    applyState(data.state);
                }

                setFormError(form, '');
                end(true);
            }, function (error) {
                var message = (error && error.message) || defaultError();
                pending = false;
                window.clearTimeout(timer);

                if (error && error.data && error.data.state) {
                    lastSavedState = normalizeServerState(error.data.state);
                    applyState(error.data.state);
                } else {
                    applyState(lastSavedState);
                }

                lastSavedKey = stateKey(lastSavedState);
                setFormError(form, message);
                end(false, message);
            }).then(function () {
                inFlight = false;

                if (pending) {
                    pending = false;

                    if (stateKey(readState()) !== lastSavedKey) {
                        schedule(0, false);
                    }
                }
            });
        }

        statusInputs.concat(scopeInputs).forEach(function (input) {
            input.addEventListener('change', function () {
                schedule(0, true);
            });
        });

        if (streamInput) {
            streamInput.addEventListener('change', function () {
                schedule(0, true);
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            flush();
        });
    }

    function formKey(form) {
        var parts = [];

        form.querySelectorAll('input, select, textarea').forEach(function (field) {
            var name = field.getAttribute('name') || '';

            if (!name
                || name.toLowerCase().indexOf('csrf') !== -1
                || field.matches('[data-gp-tag-input], [data-gp-rotation-input]')) {
                return;
            }

            if (field.type === 'checkbox' || field.type === 'radio') {
                if (field.checked) {
                    parts.push(name + '=' + field.value);
                }

                return;
            }

            parts.push(name + '=' + field.value);
        });

        return parts.join('\u0001');
    }

    function setRotationBusy(form, busy) {
        form.querySelectorAll('[data-gp-rotation]').forEach(function (button) {
            button.disabled = !!busy;
        });
    }

    function preloadImage(url) {
        return new Promise(function (resolve) {
            if (!url) {
                resolve();
                return;
            }

            var loader = new Image();
            loader.onload = function () {
                resolve();
            };
            loader.onerror = function () {
                resolve();
            };
            loader.src = url;
        });
    }

    function applyRotatedPreview(formEl, freshUrl) {
        var rotationInput = formEl.querySelector('[data-gp-rotation-input]');
        var preview = formEl.querySelector('[data-gp-rotation-preview]');
        var container = formEl.querySelector('[data-gp-image-rotation]');

        if (preview) {
            preview.style.transition = 'none';
        }

        if (preview && freshUrl) {
            preview.src = freshUrl;
        }

        if (rotationInput) {
            rotationInput.value = '0';
        }

        if (container && GalleryPlus.ImageRotation) {
            GalleryPlus.ImageRotation.updatePreview(container);
        } else if (preview) {
            preview.style.transform = 'rotate(0deg) scale(1)';
        }

        if (preview) {
            // Commit the new orientation without animating the reset.
            void preview.offsetWidth;
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(function () {
                    preview.style.transition = '';
                });
            });
        }
    }

    function updateModalThumbnail(formEl, tile) {
        if (!tile || !tile.thumbUrl) {
            return;
        }

        var modal = formEl.closest('.modal');
        var thumb = modal ? modal.querySelector('.gp-image-edit-thumb') : null;

        if (thumb) {
            thumb.src = tile.thumbUrl;
        }
    }

    function initImageForm(form) {
        if (!form || form.dataset.gpAutosaveInitialized === '1') {
            return;
        }

        form.dataset.gpAutosaveInitialized = '1';

        var timer = null;
        var inFlight = false;
        var pending = false;
        var rotationBusy = false;
        var rotationPending = false;
        var lastSavedKey = formKey(form);
        var imageId = form.getAttribute('data-gp-image-id') || '';

        function schedule(delay, markPending) {
            if (markPending && (inFlight || rotationBusy)) {
                pending = true;
            }

            window.clearTimeout(timer);
            timer = window.setTimeout(flush, delay);
        }

        function resetRotation(formEl) {
            var rotationInput = formEl.querySelector('[data-gp-rotation-input]');

            if (rotationInput) {
                rotationInput.value = '0';
            }

            var container = formEl.querySelector('[data-gp-image-rotation]');

            if (container && GalleryPlus.ImageRotation) {
                GalleryPlus.ImageRotation.updatePreview(container);
            } else {
                var preview = formEl.querySelector('[data-gp-rotation-preview]');

                if (preview) {
                    preview.style.transform = '';
                }
            }
        }

        function requestRotation() {
            if (rotationBusy) {
                return;
            }

            if (inFlight) {
                rotationPending = true;
                return;
            }

            var rotationInput = form.querySelector('[data-gp-rotation-input]');
            var angle = rotationInput ? (parseInt(rotationInput.value || '0', 10) || 0) : 0;

            if ([90, 180, 270].indexOf(angle) === -1) {
                if (angle !== 0) {
                    resetRotation(form);
                }

                return;
            }

            rotationBusy = true;
            rotationPending = false;
            setRotationBusy(form, true);

            var sentKey = formKey(form);
            var body = new FormData(form);

            begin();

            fetchJson(form.action, body, { keepalive: true }).then(function (data) {
                var tile = data && data.tile ? data.tile : null;

                if (tile) {
                    updateTileById(tile.id || imageId, tile);
                    updateModalThumbnail(form, tile);
                }

                var previewUrl = tile && tile.fullUrl ? tile.fullUrl : '';

                return preloadImage(previewUrl).then(function () {
                    if (previewUrl) {
                        applyRotatedPreview(form, previewUrl);
                    } else {
                        resetRotation(form);
                    }

                    if (formKey(form) === sentKey) {
                        lastSavedKey = sentKey;
                    }

                    var error = form.querySelector('[data-gp-image-tags-error]');

                    if (error) {
                        error.textContent = '';
                    }

                    end(true);
                });
            }).catch(function (error) {
                resetRotation(form);

                var message = (error && error.message) || defaultError();
                var errorBox = form.querySelector('[data-gp-image-tags-error]');

                if (errorBox) {
                    errorBox.textContent = message;
                }

                end(false, message);
            }).then(function () {
                rotationBusy = false;
                setRotationBusy(form, false);

                if (pending) {
                    pending = false;
                }

                if (formKey(form) !== lastSavedKey) {
                    schedule(0, false);
                }
            });
        }

        function flush() {
            window.clearTimeout(timer);
            timer = null;

            var key = formKey(form);

            if (key === lastSavedKey) {
                var existingError = form.querySelector('[data-gp-image-tags-error]');

                if (existingError && existingError.textContent !== '') {
                    existingError.textContent = '';
                    begin();
                    end(true);
                }

                return;
            }

            if (inFlight || rotationBusy) {
                pending = true;
                return;
            }

            var sentKey = key;
            var body = new FormData(form);

            inFlight = true;
            pending = false;

            begin();

            fetchJson(form.action, body, { keepalive: true }).then(function (data) {
                if (data && data.tile) {
                    updateTileById(data.tile.id || imageId, data.tile);
                    updateModalThumbnail(form, data.tile);
                }

                lastSavedKey = pending ? sentKey : formKey(form);

                var error = form.querySelector('[data-gp-image-tags-error]');

                if (error) {
                    error.textContent = '';
                }

                end(true);
            }, function (error) {
                var message = (error && error.message) || defaultError();
                var errorBox = form.querySelector('[data-gp-image-tags-error]');

                if (errorBox) {
                    errorBox.textContent = message;
                }

                end(false, message);
            }).then(function () {
                inFlight = false;

                if (rotationPending) {
                    rotationPending = false;
                    requestRotation();
                    return;
                }

                if (pending) {
                    pending = false;

                    if (formKey(form) !== lastSavedKey) {
                        schedule(0, false);
                    }
                }
            });
        }

        form.addEventListener('input', function (event) {
            if (event.target.matches('[data-gp-tag-input]')) {
                return;
            }

            if (event.target.matches('[name="GalleryImage[title]"], [name="GalleryImage[description]"]')) {
                schedule(650, true);
            }
        });

        form.addEventListener('change', function (event) {
            if (event.target.matches('[name="GalleryImage[title]"], [name="GalleryImage[description]"]')) {
                return;
            }

            if (event.target.matches('[data-gp-tag-input]')) {
                return;
            }

            if (event.target.matches('[data-gp-rotation-input]')) {
                requestRotation();
                return;
            }

            if (event.target.matches('[data-gp-vitrine-tag]') && !event.target.checked) {
                var vitrineCheckbox = event.target;
                var published = vitrineCheckbox.getAttribute('data-gp-vitrine-published') === '1';
                var warning = vitrineCheckbox.getAttribute('data-gp-vitrine-warning')
                    || 'Cette photo est publiée sur le site. Retirer le tag Photo Vitrine va la retirer immédiatement du site.';

                if (published) {
                    vitrineCheckbox.checked = true;
                    var confirmDialog = GalleryPlus && typeof GalleryPlus.confirm === 'function'
                        ? GalleryPlus.confirm(warning, {
                            title: 'Retirer le tag Photo Vitrine ?',
                            confirmText: 'Retirer',
                            cancelText: 'Annuler'
                        })
                        : Promise.resolve(false);

                    confirmDialog.then(function (confirmed) {
                        if (!confirmed) {
                            return;
                        }

                        vitrineCheckbox.checked = false;
                        if (inFlight || rotationBusy) {
                            pending = true;
                            return;
                        }

                        flush();
                    });
                    return;
                }
            }

            if (event.target.matches('select, input[type="checkbox"], input[type="radio"]')) {
                if (inFlight || rotationBusy) {
                    pending = true;
                    return;
                }

                flush();
            }
        });

        form.addEventListener('focusout', function (event) {
            if (event.target.matches('[name="GalleryImage[title]"], [name="GalleryImage[description]"]')
                && formKey(form) !== lastSavedKey) {
                schedule(0, true);
            }
        });

        form.addEventListener('gp:image-form-changed', function () {
            schedule(0, true);
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            flush();
        });

        var modal = form.closest('.modal');

        if (modal) {
            modal.addEventListener('hide.bs.modal', function () {
                window.clearTimeout(timer);

                if (formKey(form) !== lastSavedKey) {
                    flush();
                }
            });
        }
    }

    function confirmRemovePhoto(root, name, thumb) {
        return new Promise(function (resolve) {
            var modal = null;

            try {
                modal = window.humhub && window.humhub.require
                    ? window.humhub.require('ui.modal')
                    : null;
            } catch (exception) {
                modal = null;
            }

            var message = root.getAttribute('data-gp-msg-remove-body')
                || 'Retirer cette photo de la galerie ? Cette action est définitive.';

            if (!modal || typeof modal.confirm !== 'function') {
                if (GalleryPlus && typeof GalleryPlus.confirm === 'function') {
                    GalleryPlus.confirm(message, {
                        title: root.getAttribute('data-gp-msg-remove-title') || 'Retirer la photo',
                        confirmText: root.getAttribute('data-gp-msg-remove-confirm') || 'Retirer',
                        cancelText: root.getAttribute('data-gp-msg-remove-cancel') || 'Annuler'
                    }).then(function (confirmed) {
                        resolve(!!confirmed);
                    }, function () {
                        resolve(false);
                    });
                } else {
                    resolve(false);
                }
                return;
            }

            var body = '<p class="mb-0">' + escapeHtml(message) + '</p>';

            if (name || thumb) {
                body += '<div class="gp-confirm-image">';

                if (name) {
                    body += '<span class="gp-confirm-image__name">' + escapeHtml(name) + '</span>';
                }

                if (thumb) {
                    body += '<img class="gp-confirm-image__thumb" src="' + escapeHtml(thumb) + '" alt="">';
                }

                body += '</div>';
            }

            modal.confirm({
                header: root.getAttribute('data-gp-msg-remove-title') || 'Retirer la photo',
                body: body,
                confirmText: root.getAttribute('data-gp-msg-remove-confirm') || 'Retirer',
                cancelText: root.getAttribute('data-gp-msg-remove-cancel') || 'Annuler'
            }).then(function (confirmed) {
                resolve(!!confirmed);
            }, function () {
                resolve(false);
            });
        });
    }

    function initPhotoManage(root) {
        if (!root || root.dataset.gpAutosaveInitialized === '1') {
            return;
        }

        root.dataset.gpAutosaveInitialized = '1';

        var zone = root.querySelector('[data-gp-dropzone]');
        var orderUrl = root.getAttribute('data-gp-order-url') || '';
        var coverUrl = root.getAttribute('data-gp-cover-url') || '';
        var removeUrl = root.getAttribute('data-gp-remove-url') || '';
        var csrfName = root.getAttribute('data-gp-csrf-name') || '_csrf';
        var csrf = root.getAttribute('data-gp-csrf') || '';
        var coverId = parseInt(root.getAttribute('data-gp-cover-id'), 10) || 0;
        var orderTimer = null;
        var orderInFlight = false;
        var orderPending = false;
        var coverInFlight = false;
        var pendingCoverId = null;

        function dropzoneApi() {
            return zone && zone._gpDropzoneApi ? zone._gpDropzoneApi : null;
        }

        function currentOrder() {
            return Array.prototype.slice.call(
                root.querySelectorAll('[data-gp-item][data-gp-existing]')
            ).map(function (tile) {
                return tile.getAttribute('data-gp-item-id') || '';
            }).filter(function (id) {
                return id !== '';
            });
        }

        var lastOrder = currentOrder();

        function appendCsrf(data) {
            if (csrf !== '') {
                data.append(csrfName, csrf);
            }
        }

        function orderChanged() {
            return currentOrder().join(',') !== lastOrder.join(',');
        }

        function applyOrder(ids) {
            var rows = root.querySelector('[data-gp-grid-rows]');

            if (!rows) {
                return;
            }

            ids.forEach(function (id) {
                var tile = rows.querySelector('[data-gp-item-id="' + safeId(id) + '"]');

                if (tile) {
                    rows.appendChild(tile);
                }
            });

            var addTile = rows.querySelector('[data-gp-dropzone-add]');

            if (addTile) {
                rows.appendChild(addTile);
            }
        }

        function saveOrder() {
            window.clearTimeout(orderTimer);
            orderTimer = null;

            if (!orderUrl) {
                return;
            }

            var current = currentOrder();

            if (!current.length || current.join(',') === lastOrder.join(',')) {
                return;
            }

            if (orderInFlight) {
                orderPending = true;
                return;
            }

            orderInFlight = true;
            orderPending = false;
            var sent = current.slice();
            var data = new FormData();
            appendCsrf(data);
            sent.forEach(function (id) {
                data.append('order[]', id);
            });

            begin();

            fetchJson(orderUrl, data, { keepalive: true }).then(function () {
                lastOrder = sent;
                end(true);
            }, function (error) {
                var message = (error && error.message) || defaultError();
                applyOrder(lastOrder);
                setDropzoneError(root, message);
                end(false, message);
            }).then(function () {
                orderInFlight = false;

                if (orderPending) {
                    orderPending = false;

                    if (orderChanged()) {
                        saveOrder();
                    }
                }
            });
        }

        function scheduleOrder(delay) {
            window.clearTimeout(orderTimer);
            orderTimer = window.setTimeout(saveOrder, delay);
        }

        function setCover(serverCoverId) {
            coverId = parseInt(serverCoverId, 10) || 0;
            root.setAttribute('data-gp-cover-id', String(coverId));

            var api = dropzoneApi();

            if (api) {
                api.setCoverById(coverId);
            }
        }

        function processCover() {
            if (!coverUrl || coverInFlight) {
                return;
            }

            var targetId = pendingCoverId;
            pendingCoverId = null;

            if (!targetId || targetId === coverId) {
                return;
            }

            coverInFlight = true;
            var data = new FormData();
            appendCsrf(data);
            data.append('imageId', String(targetId));
            begin();

            fetchJson(coverUrl, data, { keepalive: true }).then(function (result) {
                setCover(result && result.coverId ? result.coverId : targetId);
                end(true);
            }, function (error) {
                var message = (error && error.message) || defaultError();
                var api = dropzoneApi();

                if (api) {
                    api.setCoverById(coverId);
                }

                setDropzoneError(root, message);
                end(false, message);
            }).then(function () {
                coverInFlight = false;

                if (pendingCoverId && pendingCoverId !== coverId) {
                    processCover();
                }
            });
        }

        function requestCover(targetId) {
            if (!targetId) {
                return;
            }

            pendingCoverId = targetId;

            if (!coverInFlight) {
                processCover();
            }
        }

        function performRemove(item) {
            if (!removeUrl || !item || item.classList.contains('is-removing')) {
                return;
            }

            var imageId = item.getAttribute('data-gp-item-id') || '';

            if (!imageId) {
                return;
            }

            item.classList.add('is-removing');

            var data = new FormData();
            appendCsrf(data);
            data.append('imageIds[]', imageId);
            begin();

            fetchJson(removeUrl, data, { keepalive: true }).then(function (result) {
                var api = dropzoneApi();

                if (api) {
                    api.removeExistingItem(item);

                    if (Array.isArray(result && result.hashes)) {
                        api.setHashes(result.hashes);
                    }

                    setCover(result && result.coverId !== undefined ? result.coverId : coverId);
                } else if (item.parentNode) {
                    item.parentNode.removeChild(item);
                }

                lastOrder = lastOrder.filter(function (id) {
                    return id !== imageId;
                });

                if (root._gpSelectionApi && typeof root._gpSelectionApi.clearSelection === 'function') {
                    root._gpSelectionApi.clearSelection();
                }

                end(true);
            }, function (error) {
                item.classList.remove('is-removing');
                var message = (error && error.message) || defaultError();
                setDropzoneError(root, message);
                end(false, message);
            });
        }

        var form = root.querySelector('form[data-gp-manage-photos-form]');

        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }, true);
        }

        root.addEventListener('gp:grid:order', function () {
            scheduleOrder(80);
        });

        root.addEventListener('gp:grid:action', function (event) {
            if (!event.detail || event.detail.action !== 'cover') {
                return;
            }

            var item = event.detail.item;

            if (!item
                || item.classList.contains('is-uploading')
                || item.classList.contains('is-removing')) {
                return;
            }

            requestCover(parseInt(item.getAttribute('data-gp-item-id'), 10) || 0);
        });

        root.addEventListener('gp:dropzone:uploaded', function () {
            scheduleOrder(0);
        });

        root.addEventListener('gp:dropzone:remove-request', function (event) {
            event.preventDefault();

            var item = event.detail && event.detail.item;

            if (!item
                || !item.hasAttribute('data-gp-existing')
                || item.classList.contains('is-removing')) {
                return;
            }

            var nameNode = item.querySelector('.gp-grid__image-context');
            var imageNode = item.querySelector('.gp-grid__image');
            var name = nameNode ? (nameNode.textContent || '').trim() : '';
            var thumb = imageNode ? (imageNode.getAttribute('src') || '') : '';

            confirmRemovePhoto(root, name, thumb).then(function (confirmed) {
                if (confirmed) {
                    performRemove(item);
                }
            });
        });
    }

    function initAll() {
        document.querySelectorAll('form[data-gp-autosave-form="metadata"]').forEach(initMetadataForm);
        document.querySelectorAll('form[data-gp-autosave-form="publication"]').forEach(initPublicationForm);
        document.querySelectorAll('.gp-manage-photos[data-gp-autosave="photos"]').forEach(initPhotoManage);
        document.querySelectorAll('form[data-gp-image-tags-form]').forEach(initImageForm);
    }

    function bindGlobalEvents() {
        if (document.body.dataset.gpAutosaveEventsBound === '1') {
            return;
        }

        document.body.dataset.gpAutosaveEventsBound = '1';

        document.addEventListener('gp:autosave:begin', function () {
            begin();
        });

        document.addEventListener('gp:autosave:end', function (event) {
            var detail = event.detail || {};
            end(detail.success !== false, detail.message || '');
        });

        document.addEventListener('shown.bs.modal', function () {
            initAll();
        });

        if (window.MutationObserver) {
            var observer = new MutationObserver(function () {
                if (document.querySelector('form[data-gp-image-tags-form]:not([data-gp-autosave-initialized="1"])')) {
                    initAll();
                }
            });

            observer.observe(document.body, { childList: true, subtree: true });
        }
    }

    var AutoSave = {
        begin: begin,
        end: end,
        applyTiles: applyTiles,
        updateTileById: updateTileById
    };

    GalleryPlus.AutoSave = AutoSave;
    module.export({
        AutoSave: AutoSave,
        begin: begin,
        end: end,
        applyTiles: applyTiles,
        updateTileById: updateTileById
    });

    GalleryPlus.registerInitializer(function () {
        bindGlobalEvents();
        initAll();
    });
});
