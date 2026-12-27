(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function fileNameFromUrl(url, mimeType) {
        try {
            var parsed = new URL(url, window.location.href);
            var baseName = decodeURIComponent(parsed.pathname.split('/').pop() || '');

            if (baseName !== '') {
                if (baseName.indexOf('.') === -1) {
                    var extension = (mimeType || 'image/jpeg').split('/')[1] || 'jpg';
                    baseName += '.' + extension.replace(/[^a-z0-9]/gi, '');
                }
                return baseName;
            }
        } catch (exception) {
            // Ignore invalid URL and use a fallback name.
        }

        var fallback = (mimeType || 'image/jpeg').split('/')[1] || 'jpg';
        return 'image.' + fallback.replace(/[^a-z0-9]/gi, '');
    }

    function zoneMessage(zone, name, fallback) {
        var key = name.replace(/([A-Z])/g, '-$1').toLowerCase();

        return zone.getAttribute('data-gp-msg-' + key) || fallback;
    }

    function formatSize(bytes) {
        var value = bytes / 1000000;
        var locale = document.documentElement.lang || 'fr';

        try {
            return value.toLocaleString(locale, { maximumFractionDigits: 1 }) + ' Mo';
        } catch (exception) {
            return value.toFixed(1).replace('.', ',') + ' Mo';
        }
    }

    function maxTotalSizeFor(zone) {
        var limit = parseInt(zone.getAttribute('data-gp-max-total-size') || '0', 10);

        return limit > 0 ? limit : 0;
    }

    function totalSizeMessage(zone, totalBytes) {
        var label = zone.getAttribute('data-gp-max-total-size-label') || '';

        return zoneMessage(
            zone,
            'totalSize',
            'La taille totale sélectionnée ({size}) dépasse la limite d’un envoi ({max} Mo). Retirez des photos ou envoyez-les en plusieurs fois.'
        )
            .replace('{size}', formatSize(totalBytes))
            .replace('{max}', label);
    }

    function toHex(buffer) {
        var bytes = new Uint8Array(buffer);
        var result = '';

        for (var i = 0; i < bytes.length; i++) {
            var part = bytes[i].toString(16);
            result += part.length === 1 ? '0' + part : part;
        }

        return result;
    }

    function sha1File(file) {
        if (!window.crypto
            || !window.crypto.subtle
            || typeof window.crypto.subtle.digest !== 'function'
            || typeof file.arrayBuffer !== 'function') {
            return Promise.reject(new Error('Web Crypto unavailable'));
        }

        return file.arrayBuffer()
            .then(function (buffer) {
                return window.crypto.subtle.digest('SHA-1', buffer);
            })
            .then(toHex);
    }

    function existingHashesFor(zone) {
        var result = {};

        try {
            var hashes = JSON.parse(zone.getAttribute('data-gp-existing-hashes') || '[]');

            (hashes || []).forEach(function (hash) {
                result[String(hash).toLowerCase()] = true;
            });
        } catch (exception) {
            // Ignore malformed hash data and fall back to server-side detection.
        }

        return result;
    }

    function duplicateFileNames(files, existingHashes) {
        var seen = {};
        var seenNames = {};
        var duplicates = [];
        var index = 0;

        function next() {
            if (index >= files.length) {
                return Promise.resolve(duplicates);
            }

            var file = files[index++];

            return sha1File(file).then(function (hash) {
                if ((existingHashes[hash] || seen[hash]) && !seenNames[file.name]) {
                    seenNames[file.name] = true;
                    duplicates.push({ name: file.name, file: file });
                }

                seen[hash] = true;
                return next();
            });
        }

        return next();
    }

    function duplicateThumbnailFor(zone, file) {
        var previews = zone.querySelectorAll('[data-gp-preview]');

        for (var i = 0; i < previews.length; i++) {
            var preview = previews[i];

            if (preview._gpFile !== file) {
                continue;
            }

            var image = preview.querySelector('.gp-grid__image');

            if (!image
                || !image.complete
                || image.naturalWidth <= 0
                || image.naturalHeight <= 0) {
                return '';
            }

            try {
                var maxSide = 80;
                var ratio = image.naturalWidth / image.naturalHeight;
                var width = ratio >= 1 ? maxSide : Math.max(1, Math.round(maxSide * ratio));
                var height = ratio >= 1 ? Math.max(1, Math.round(maxSide / ratio)) : maxSide;
                var canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;

                var context = canvas.getContext('2d');
                context.fillStyle = '#fff';
                context.fillRect(0, 0, width, height);
                context.drawImage(
                    image,
                    0,
                    0,
                    image.naturalWidth,
                    image.naturalHeight,
                    0,
                    0,
                    width,
                    height,
                );

                return canvas.toDataURL('image/jpeg', 0.8);
            } catch (exception) {
                return '';
            }
        }

        return '';
    }

    function duplicateModalBody(zone, duplicates) {
        var wrapper = document.createElement('div');
        var intro = document.createElement('p');
        intro.textContent = zoneMessage(
            zone,
            'duplicateBody',
            'Ces photos existent déjà dans cette galerie. Voulez-vous vraiment les ajouter ?'
        );
        wrapper.appendChild(intro);

        var list = document.createElement('ul');
        list.className = 'gp-duplicate-list';

        duplicates.forEach(function (duplicate) {
            var item = document.createElement('li');
            item.className = 'gp-duplicate-item';

            var thumbUrl = duplicateThumbnailFor(zone, duplicate.file);

            if (thumbUrl !== '') {
                var thumb = document.createElement('img');
                thumb.className = 'gp-duplicate-thumb';
                thumb.alt = '';
                thumb.src = thumbUrl;
                item.appendChild(thumb);
            }

            var name = document.createElement('span');
            name.className = 'gp-duplicate-name';
            name.textContent = duplicate.name;

            item.appendChild(name);
            list.appendChild(item);
        });

        wrapper.appendChild(list);

        return wrapper.innerHTML;
    }

    function confirmDuplicateBatch(zone, duplicates) {
        return new Promise(function (resolve) {
            var modal = null;

            try {
                modal = window.humhub && window.humhub.require
                    ? window.humhub.require('ui.modal')
                    : null;
            } catch (exception) {
                modal = null;
            }

            if (!modal || typeof modal.confirm !== 'function') {
                var duplicateMessage = zoneMessage(
                    zone,
                    'duplicateBody',
                    'Ces photos existent déjà dans cette galerie. Voulez-vous vraiment les ajouter ?'
                );
                var duplicateTitle = zoneMessage(zone, 'duplicateTitle', 'Photos déjà présentes');
                var duplicateConfirm = zoneMessage(zone, 'duplicateConfirm', 'Ajouter quand même');
                var duplicateCancel = zoneMessage(zone, 'duplicateCancel', 'Retirer les doublons');

                if (window.GalleryPlus && typeof window.GalleryPlus.confirm === 'function') {
                    window.GalleryPlus.confirm(duplicateMessage, {
                        title: duplicateTitle,
                        confirmText: duplicateConfirm,
                        cancelText: duplicateCancel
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

            modal.confirm({
                header: zoneMessage(zone, 'duplicateTitle', 'Photos déjà présentes'),
                body: duplicateModalBody(zone, duplicates),
                confirmText: zoneMessage(zone, 'duplicateConfirm', 'Ajouter quand même'),
                cancelText: zoneMessage(zone, 'duplicateCancel', 'Retirer les doublons')
            }).then(function (confirmed) {
                resolve(!!confirmed);
            }, function () {
                resolve(false);
            });
        });
    }

    function submitForm(form) {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    function initDuplicateConfirmation() {
        if (!document.body) {
            document.addEventListener('DOMContentLoaded', initDuplicateConfirmation);
            return;
        }

        if (document.body.dataset.gpDuplicateConfirmationBound === '1') {
            return;
        }

        document.body.dataset.gpDuplicateConfirmationBound = '1';

        document.addEventListener('submit', function (event) {
            var form = event.target && event.target.closest ? event.target.closest('form') : null;

            if (!form || form.dataset.gpDuplicateConfirmed === '1') {
                return;
            }

            if (form.dataset.gpDuplicateChecking === '1') {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }

            var zone = form.querySelector('[data-gp-dropzone]');
            var input = zone ? zone.querySelector('[data-gp-dropzone-input]') : null;
            var files = input && input.files ? Array.prototype.slice.call(input.files) : [];

            if (!zone || !files.length) {
                return;
            }

            var totalLimit = maxTotalSizeFor(zone);
            var totalBytes = files.reduce(function (sum, file) {
                return sum + (file && file.size ? file.size : 0);
            }, 0);

            if (totalLimit > 0 && totalBytes > totalLimit) {
                var sizeErrorBox = zone.querySelector('[data-gp-dropzone-error]');

                if (sizeErrorBox) {
                    sizeErrorBox.textContent = totalSizeMessage(zone, totalBytes);
                }

                event.preventDefault();
                event.stopImmediatePropagation();

                if (window.GalleryPlus && window.GalleryPlus.SubmitLock) {
                    window.GalleryPlus.SubmitLock.unlock(form);
                }

                return;
            }

            if (!window.crypto
                || !window.crypto.subtle
                || typeof window.crypto.subtle.digest !== 'function') {
                return;
            }

            var modal = null;

            try {
                modal = window.humhub && window.humhub.require
                    ? window.humhub.require('ui.modal')
                    : null;
            } catch (exception) {
                modal = null;
            }

            if (!modal || typeof modal.confirm !== 'function') {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            form.dataset.gpDuplicateChecking = '1';

            var submitLock = window.GalleryPlus && window.GalleryPlus.SubmitLock
                ? window.GalleryPlus.SubmitLock
                : null;
            var buttons = Array.prototype.slice.call(
                form.querySelectorAll('button[type="submit"], input[type="submit"]')
            );
            var lockButtons = function () {
                if (submitLock) {
                    submitLock.lock(form, true);
                } else {
                    buttons.forEach(function (button) {
                        button.disabled = true;
                    });
                }
            };
            var unlockButtons = function () {
                if (submitLock) {
                    submitLock.unlock(form);
                } else {
                    buttons.forEach(function (button) {
                        button.disabled = false;
                    });
                }
            };

            lockButtons();

            duplicateFileNames(files, existingHashesFor(zone))
                .then(function (duplicates) {
                    delete form.dataset.gpDuplicateChecking;

                    if (!duplicates.length) {
                        form.dataset.gpDuplicateConfirmed = '1';
                        submitForm(form);
                        return;
                    }

                    unlockButtons();

                    var duplicateBody = duplicateModalBody(zone, duplicates);

                    return modal.confirm({
                        header: zoneMessage(zone, 'duplicateTitle', 'Photos déjà présentes'),
                        body: duplicateBody,
                        confirmText: zoneMessage(zone, 'duplicateConfirm', 'Ajouter quand même'),
                        cancelText: zoneMessage(zone, 'duplicateCancel', 'Retirer les doublons')
                    }).then(function (confirmed) {
                        if (!confirmed) {
                            var duplicateInput = form.querySelector('input[name="confirmDuplicates"]');

                            if (duplicateInput) {
                                duplicateInput.parentNode.removeChild(duplicateInput);
                            }

                            zone.dispatchEvent(new CustomEvent('gp:dropzone:remove-files', {
                                detail: {
                                    files: duplicates.map(function (duplicate) {
                                        return duplicate.file;
                                    })
                                }
                            }));

                            return;
                        }

                        var hidden = form.querySelector('input[name="confirmDuplicates"]');

                        if (!hidden) {
                            hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = 'confirmDuplicates';
                            form.appendChild(hidden);
                        }

                        hidden.value = '1';
                        form.dataset.gpDuplicateConfirmed = '1';
                        lockButtons();
                        submitForm(form);
                    }, function () {
                        // Dialog dismissed without a choice: stay on the page.
                    });
                })
                .catch(function () {
                    delete form.dataset.gpDuplicateChecking;
                    form.dataset.gpDuplicateConfirmed = '1';
                    submitForm(form);
                });
        }, true);
    }

    function init(zone) {
        if (!zone || zone.getAttribute('data-gp-initialized') === '1') {
            return;
        }
        zone.setAttribute('data-gp-initialized', '1');

        var form = zone.closest('form');

        if (form) {
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                button.setAttribute('data-gp-skip-submit-lock', '1');
            });
        }

        var input = zone.querySelector('[data-gp-dropzone-input]');
        var area = zone.querySelector('[data-gp-dropzone-zone]');
        var placeholder = zone.querySelector('[data-gp-dropzone-placeholder]');
        var grid = zone.querySelector('[data-gp-dropzone-grid]');
        var rows = grid ? grid.querySelector('[data-gp-grid-rows]') : null;
        var template = zone.querySelector('[data-gp-dropzone-template]');
        var errorBox = zone.querySelector('[data-gp-dropzone-error]');
        var countBox = zone.querySelector('[data-gp-dropzone-count]');
        var existingRemoveSelector = zone.getAttribute('data-gp-existing-remove') || '';
        var existingRemoveName = zone.getAttribute('data-gp-existing-remove-name') || '';
        var max = parseInt(zone.getAttribute('data-gp-max') || '1', 10);
        var accept = zone.getAttribute('data-gp-accept') || 'image/*';
        var maxSize = parseInt(zone.getAttribute('data-gp-max-size') || '0', 10);
        var maxSizeLabel = zone.getAttribute('data-gp-max-size-label') || '';
        var maxTotalSize = maxTotalSizeFor(zone);
        var maxHint = zone.getAttribute('data-gp-max-hint') || '';
        var viewer = zone.getAttribute('data-gp-viewer') === '1';
        var draggable = zone.getAttribute('data-gp-draggable') === '1';
        var orderInput = zone.querySelector('[data-gp-order-input]');
        var coverInput = zone.querySelector('[data-gp-cover-input]');
        var coverItem = rows ? rows.querySelector('[data-gp-cover="1"]') : null;
        var addLabel = zone.getAttribute('data-gp-add-label') || 'Ajouter';
        var addTile = null;
        var previewSeq = 0;
        var autoRoot = zone.closest('.gp-manage-photos[data-gp-autosave]');
        var autoUploadUrl = autoRoot ? (autoRoot.getAttribute('data-gp-upload-url') || '') : '';
        var autoRemove = !!(autoRoot && autoRoot.getAttribute('data-gp-remove-url'));
        var knownHashes = existingHashesFor(zone);
        var uploadChain = Promise.resolve();

        if (!input || !area || !grid || !rows || !template || !template.content) {
            return;
        }

        if (GalleryPlus.ImageGrid) {
            GalleryPlus.ImageGrid.init(grid);
        }

        function message(name, fallback) {
            return zoneMessage(zone, name, fallback);
        }

        function setError(text) {
            if (errorBox) {
                errorBox.textContent = text || '';
            }
        }

        function clearError() {
            setError('');
        }

        function autoBegin() {
            zone.dispatchEvent(new CustomEvent('gp:autosave:begin', { bubbles: true }));
        }

        function autoEnd(success, text) {
            zone.dispatchEvent(new CustomEvent('gp:autosave:end', {
                bubbles: true,
                detail: {
                    success: success !== false,
                    message: text || ''
                }
            }));
        }

        function setKnownHashes(hashes) {
            knownHashes = {};

            (hashes || []).forEach(function (hash) {
                if (hash) {
                    knownHashes[String(hash).toLowerCase()] = true;
                }
            });

            zone.setAttribute('data-gp-existing-hashes', JSON.stringify(Object.keys(knownHashes)));
        }

        function rememberHashes(files) {
            return Promise.all(files.map(function (file) {
                return sha1File(file).then(function (hash) {
                    if (hash) {
                        knownHashes[String(hash).toLowerCase()] = true;
                    }
                }).catch(function () {
                    // Hashing is optional; the server still checks duplicates.
                });
            })).then(function () {
                zone.setAttribute('data-gp-existing-hashes', JSON.stringify(Object.keys(knownHashes)));
            });
        }

        function markUploading(item) {
            if (!item) {
                return;
            }

            item.classList.add('is-uploading');
            item.setAttribute('aria-busy', 'true');
        }

        function processUploadBatch(batch) {
            var active = batch.filter(function (entry) {
                return entry.item
                    && entry.item.parentNode
                    && entry.item.classList.contains('is-uploading');
            });

            if (!active.length || !autoUploadUrl) {
                return Promise.resolve();
            }

            var files = active.map(function (entry) {
                return entry.file;
            });

            return duplicateFileNames(files, knownHashes)
                .then(function (duplicates) {
                    if (!duplicates.length) {
                        return { batch: active, confirm: false };
                    }

                    return confirmDuplicateBatch(zone, duplicates).then(function (confirmed) {
                        if (confirmed) {
                            return { batch: active, confirm: true };
                        }

                        var duplicateFiles = duplicates.map(function (duplicate) {
                            return duplicate.file;
                        });

                        active.forEach(function (entry) {
                            if (duplicateFiles.indexOf(entry.file) !== -1) {
                                removePreview(entry.item);
                            }
                        });

                        syncInput();
                        render();

                        return {
                            batch: active.filter(function (entry) {
                                return duplicateFiles.indexOf(entry.file) === -1;
                            }),
                            confirm: false
                        };
                    });
                })
                .then(function (decision) {
                    if (!decision || !decision.batch.length) {
                        return;
                    }

                    var body = new FormData();
                    var csrfName = autoRoot.getAttribute('data-gp-csrf-name') || '_csrf';
                    var csrf = autoRoot.getAttribute('data-gp-csrf') || '';

                    if (csrf !== '') {
                        body.append(csrfName, csrf);
                    }

                    if (decision.confirm) {
                        body.append('confirmDuplicates', '1');
                    }

                    decision.batch.forEach(function (entry) {
                        body.append('Gallery[imageUploads][]', entry.file, entry.file.name);
                        body.append('uploadTokens[]', entry.item.getAttribute('data-gp-item-id') || '');
                    });

                    autoBegin();

                    return fetch(autoUploadUrl, {
                        method: 'POST',
                        body: body,
                        credentials: 'same-origin',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        }
                    })
                        .then(function (response) {
                            return response.text().then(function (text) {
                                var data = null;

                                try {
                                    data = JSON.parse(text);
                                } catch (exception) {
                                    data = null;
                                }

                                if (!response.ok || !data || !data.success) {
                                    throw new Error((data && data.message)
                                        || message('upload', 'Impossible d’ajouter ces photos.'));
                                }

                                return data;
                            });
                        })
                        .then(function (data) {
                            var duplicates = Array.isArray(data.duplicates) ? data.duplicates : [];
                            var addedIds = [];

                            decision.batch.forEach(function (entry) {
                                var token = entry.item.getAttribute('data-gp-item-id') || '';
                                var match = null;

                                (data.items || []).forEach(function (item) {
                                    if (String(item.token) === String(token)) {
                                        match = item;
                                    }
                                });

                                if (match && match.html) {
                                    var wrapper = document.createElement('div');
                                    wrapper.innerHTML = match.html.trim();
                                    var newTile = wrapper.firstElementChild;

                                    if (newTile && entry.item.parentNode) {
                                        entry.item.parentNode.replaceChild(newTile, entry.item);
                                        addedIds.push(String(match.id || newTile.getAttribute('data-gp-item-id') || ''));
                                        return;
                                    }
                                }

                                removePreview(entry.item);
                            });

                            syncInput();

                            if (Array.isArray(data.hashes)) {
                                setKnownHashes(data.hashes);
                            }

                            setCoverById(data.coverId);
                            render();

                            if (duplicates.length) {
                                setError('Photos déjà présentes ignorées : ' + duplicates.join(', '));
                            }

                            var finish = Array.isArray(data.hashes)
                                ? Promise.resolve()
                                : rememberHashes(decision.batch.map(function (entry) {
                                    return entry.file;
                                }));

                            return finish.then(function () {
                                autoEnd(true);
                                zone.dispatchEvent(new CustomEvent('gp:dropzone:uploaded', {
                                    bubbles: true,
                                    detail: {
                                        ids: addedIds,
                                        imageCount: data.imageCount
                                    }
                                }));
                            });
                        })
                        .catch(function (error) {
                            decision.batch.forEach(function (entry) {
                                if (entry.item && entry.item.parentNode) {
                                    removePreview(entry.item);
                                }
                            });

                            syncInput();
                            render();

                            var text = (error && error.message)
                                || message('upload', 'Impossible d’ajouter ces photos.');
                            setError(text);
                            autoEnd(false, text);
                        });
                })
                .catch(function () {
                    // Duplicate detection failure must not block other batches.
                    active.forEach(function (entry) {
                        if (entry.item && entry.item.parentNode) {
                            removePreview(entry.item);
                        }
                    });
                    syncInput();
                    render();
                });
        }

        function enqueueUploadBatch(batch) {
            uploadChain = uploadChain.then(function () {
                return processUploadBatch(batch);
            });
        }

        function renderRejected(rejected, extraMessages) {
            if (!errorBox) {
                return;
            }

            var hasIssues = rejected.length > 0 || (extraMessages && extraMessages.length > 0);

            errorBox.innerHTML = '';

            if (!hasIssues) {
                return;
            }

            if (rejected.length) {
                var header = document.createElement('div');
                header.className = 'gp-dropzone__error-title';
                header.textContent = rejected.length === 1
                    ? message('rejectedOne', '1 fichier n’a pas été ajouté :')
                    : message('rejectedMany', '{count} fichiers n’ont pas été ajoutés :')
                        .replace('{count}', rejected.length);
                errorBox.appendChild(header);
            }

            rejected.forEach(function (item) {
                var line = document.createElement('div');

                if (item.type === 'size') {
                    line.textContent = message('sizeItem', '{name} — {size} (maximum : {max})')
                        .replace('{name}', item.name)
                        .replace('{size}', formatSize(item.size))
                        .replace('{max}', maxSizeLabel);
                } else {
                    line.textContent = message('invalidItem', '{name} — fichier non pris en charge.')
                        .replace('{name}', item.name);
                }

                errorBox.appendChild(line);
            });

            (extraMessages || []).forEach(function (text) {
                var line = document.createElement('div');
                line.textContent = text;
                errorBox.appendChild(line);
            });
        }

        function existingItems() {
            return Array.prototype.slice.call(rows.querySelectorAll('[data-gp-existing]')).filter(function (item) {
                return !item.classList.contains('d-none');
            });
        }

        function previewItems() {
            return Array.prototype.slice.call(rows.querySelectorAll('[data-gp-preview]'));
        }

        function total() {
            return existingItems().length + previewItems().length;
        }

        function previewsSize() {
            return previewItems().reduce(function (sum, item) {
                return sum + (item._gpFile && item._gpFile.size ? item._gpFile.size : 0);
            }, 0);
        }

        function findRemoveInput() {
            if (!existingRemoveSelector) {
                return null;
            }

            var form = zone.closest('form');
            return (form || document).querySelector(existingRemoveSelector);
        }

        function setExistingRemoved(removed) {
            var field = findRemoveInput();

            if (!field) {
                return;
            }

            if (field.type === 'checkbox') {
                field.checked = removed;
            } else {
                field.value = removed ? '1' : '0';
            }
        }

        function addExistingRemoveInput(item) {
            var id = item.getAttribute('data-gp-item-id') || '';

            if (id === '') {
                return;
            }

            var exists = Array.prototype.some.call(
                zone.querySelectorAll('input[type="hidden"]'),
                function (input) {
                    return input.name === existingRemoveName && input.value === id;
                }
            );

            if (exists) {
                return;
            }

            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = existingRemoveName;
            input.value = id;
            zone.appendChild(input);
        }

        function setExistingHidden(hidden) {
            Array.prototype.forEach.call(rows.querySelectorAll('[data-gp-existing]'), function (item) {
                item.classList.toggle('d-none', hidden);
            });
        }

        function syncOrderInput() {
            if (!orderInput) {
                return;
            }

            var newIndex = 0;
            var tokens = [];

            Array.prototype.forEach.call(
                rows.querySelectorAll('[data-gp-existing], [data-gp-preview]'),
                function (item) {
                    if (item.hasAttribute('data-gp-existing')) {
                        var id = item.getAttribute('data-gp-item-id') || '';

                        if (id !== '') {
                            tokens.push('existing:' + id);
                        }
                    } else {
                        tokens.push('new:' + newIndex);
                        newIndex += 1;
                    }
                }
            );

            orderInput.value = tokens.join(',');
        }

        function syncCoverInput() {
            if (!coverInput) {
                return;
            }

            if (!coverItem || !rows.contains(coverItem)) {
                coverInput.value = '';
                zone.dispatchEvent(new CustomEvent('gp:dropzone:changed'));
                return;
            }

            if (coverItem.hasAttribute('data-gp-existing')) {
                var id = coverItem.getAttribute('data-gp-item-id') || '';
                coverInput.value = id !== '' ? 'existing:' + id : '';
                zone.dispatchEvent(new CustomEvent('gp:dropzone:changed'));
                return;
            }

            var index = previewItems().indexOf(coverItem);
            coverInput.value = index >= 0 ? 'new:' + index : '';
            zone.dispatchEvent(new CustomEvent('gp:dropzone:changed'));
        }

        function setCoverItem(item) {
            Array.prototype.forEach.call(rows.querySelectorAll('[data-gp-cover]'), function (element) {
                element.removeAttribute('data-gp-cover');
            });

            coverItem = item || null;

            if (coverItem) {
                coverItem.setAttribute('data-gp-cover', '1');
            }

            syncCoverInput();
        }

        function setCoverById(id) {
            id = parseInt(id, 10) || 0;
            var target = null;

            if (id > 0) {
                var tiles = rows.querySelectorAll('[data-gp-existing][data-gp-item-id]');

                for (var i = 0; i < tiles.length; i++) {
                    if ((parseInt(tiles[i].getAttribute('data-gp-item-id'), 10) || 0) === id) {
                        target = tiles[i];
                        break;
                    }
                }
            }

            setCoverItem(target);
        }

        function ensureDefaultCover() {
            if (!coverInput) {
                return;
            }

            if (coverItem && rows.contains(coverItem)) {
                return;
            }

            var existing = existingItems();
            if (existing.length) {
                setCoverItem(existing[0]);
                return;
            }

            var previews = previewItems();
            setCoverItem(previews.length ? previews[0] : null);
        }

        function syncInput() {
            try {
                var transfer = new DataTransfer();

                previewItems().forEach(function (item) {
                    if (item._gpFile) {
                        transfer.items.add(item._gpFile);
                    }
                });

                input.files = transfer.files;
            } catch (exception) {
                console.error(exception);
                setError(message('prepare', 'Impossible de préparer cette image pour l’envoi.'));
            }

            syncOrderInput();
            syncCoverInput();
            zone.dispatchEvent(new CustomEvent('gp:dropzone:changed'));
        }

        function updateAddTile() {
            if (max === 1) {
                return;
            }

            if (max <= 0 || total() < max) {
                if (!addTile) {
                    addTile = document.createElement('button');
                    addTile.type = 'button';
                    addTile.className = 'gp-dropzone__add';
                    addTile.setAttribute('data-gp-dropzone-add', '1');
                    addTile.innerHTML = '<i class="fa fa-plus" aria-hidden="true"></i>'
                        + '<span class="gp-dropzone__add-label"></span>';
                    addTile.querySelector('.gp-dropzone__add-label').textContent = addLabel;

                    if (maxHint !== '') {
                        var hint = document.createElement('span');
                        hint.className = 'gp-dropzone__add-hint';
                        hint.textContent = maxHint;
                        addTile.appendChild(hint);
                    }

                    addTile.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        openPicker();
                    });
                }

                rows.appendChild(addTile);
            } else if (addTile && addTile.parentNode) {
                addTile.parentNode.removeChild(addTile);
            }
        }

        function render() {
            var count = total();
            var hasItems = count > 0;

            area.classList.toggle('has-items', hasItems);
            zone.classList.toggle('is-full', max > 0 && count >= max);

            if (placeholder) {
                placeholder.hidden = hasItems;
            }

            if (countBox) {
                countBox.textContent = max > 0
                    ? count + ' / ' + max
                    : count + ' / \u221e';
            }

            updateAddTile();
        }

        function openPicker() {
            clearError();
            input.click();
        }

        function isAccepted(file) {
            if (!file) {
                return false;
            }

            if (accept === '' || accept === '*/*') {
                return true;
            }

            var type = (file.type || '').toLowerCase();
            var name = (file.name || '').toLowerCase();

            return accept.split(',').some(function (part) {
                part = part.trim().toLowerCase();

                if (part === '') {
                    return false;
                }

                if (part.indexOf('image/') === 0) {
                    return type.indexOf('image/') === 0;
                }

                if (part.charAt(0) === '.') {
                    return name.slice(-part.length) === part;
                }

                return type === part;
            });
        }

        function createPreview(file) {
            var fragment = template.content.cloneNode(true);
            var item = fragment.querySelector('[data-gp-item]');

            if (!item) {
                return null;
            }

            previewSeq += 1;
            item.setAttribute('data-gp-preview', '1');
            item.setAttribute('data-gp-item-id', 'preview-' + previewSeq);
            item.removeAttribute('data-gp-existing');
            item._gpFile = file;

            if (draggable) {
                item.setAttribute('data-gp-draggable', 'true');
                item.classList.add('gp-grid__item--draggable');
            }

            var title = item.querySelector('[data-gp-title]');
            if (title) {
                title.textContent = file.name;
            }

            var image = item.querySelector('.gp-grid__image');

            if (image) {
                image.onload = function () {
                    if (image.naturalWidth > 0 && image.naturalHeight > 0) {
                        var ratio = (image.naturalWidth / image.naturalHeight).toFixed(4);

                        item.style.setProperty('--gp-ratio', ratio);
                        item.setAttribute('data-gp-viewer-ratio', ratio);
                    }
                };

                // Data URLs work with the default HumHub Content Security Policy.
                var reader = new FileReader();
                reader.onload = function (event) {
                    var dataUrl = event.target.result;

                    image.src = dataUrl;

                    if (viewer) {
                        // Let a click on the preview open the image viewer instead
                        // of the file picker.
                        item.setAttribute('data-gp-viewer-open', '1');
                        item.setAttribute('data-gp-viewer-url', dataUrl);
                        item.setAttribute('data-gp-viewer-full-url', dataUrl);
                        item.setAttribute('data-gp-viewer-thumb', dataUrl);
                        item.setAttribute('data-gp-viewer-ratio', '1');
                        item.setAttribute('data-gp-viewer-alt', file.name);
                        item.setAttribute('title', message('viewer', 'Voir la photo'));
                        item.classList.add('gp-grid__item--viewable');
                    }
                };
                reader.readAsDataURL(file);
            }

            rows.appendChild(fragment);

            if (coverInput && !coverItem && existingItems().length === 0 && previewItems().length === 1) {
                setCoverItem(item);
            }

            return item;
        }

        function removePreview(item) {
            if (item.parentNode) {
                item.parentNode.removeChild(item);
            }

            if (coverItem === item) {
                coverItem = null;
                ensureDefaultCover();
            }

            if (GalleryPlus.ImageGrid) {
                GalleryPlus.ImageGrid.syncEmptyState(grid);
            }

            if (max === 1 && previewItems().length === 0) {
                setExistingHidden(false);
                setExistingRemoved(false);
            }
        }

        function clearPreviews() {
            previewItems().forEach(removePreview);
        }

        function removeExisting(item) {
            if (!autoRoot) {
                if (existingRemoveName) {
                    addExistingRemoveInput(item);
                } else {
                    setExistingRemoved(true);
                }
            }

            if (item.parentNode) {
                item.parentNode.removeChild(item);
            }

            if (coverItem === item) {
                coverItem = null;
                ensureDefaultCover();
            }

            if (GalleryPlus.ImageGrid) {
                GalleryPlus.ImageGrid.syncEmptyState(grid);
            }
        }

        function addFiles(list) {
            var incoming = Array.prototype.slice.call(list || []);

            if (!incoming.length) {
                return;
            }

            clearError();

            var accepted = [];
            var rejected = [];
            var extraMessages = [];
            var uploadBatch = [];

            incoming.forEach(function (file) {
                if (maxSize > 0 && file.size > maxSize) {
                    rejected.push({ type: 'size', name: file.name, size: file.size });
                    return;
                }

                if (isAccepted(file)) {
                    accepted.push(file);
                } else {
                    rejected.push({ type: 'invalid', name: file.name });
                }
            });

            if (!accepted.length) {
                renderRejected(rejected, extraMessages);
                syncInput();
                render();
                return;
            }

            if (max === 1) {
                if (maxTotalSize > 0 && accepted[0].size > maxTotalSize) {
                    extraMessages.push(totalSizeMessage(zone, accepted[0].size));
                    renderRejected(rejected, extraMessages);
                    syncInput();
                    render();
                    return;
                }

                clearPreviews();
                setExistingHidden(true);
                setExistingRemoved(false);
                var singlePreview = createPreview(accepted[0]);

                if (singlePreview && autoUploadUrl) {
                    markUploading(singlePreview);
                    uploadBatch.push({ file: accepted[0], item: singlePreview });
                }
            } else {
                var room = max > 0 ? max - total() : Infinity;

                if (max > 0 && room <= 0) {
                    extraMessages.push(
                        message('max', 'Vous pouvez ajouter au maximum {max} image(s).').replace('{max}', max)
                    );
                    renderRejected(rejected, extraMessages);
                    syncInput();
                    render();
                    return;
                }

                var candidates = max > 0 ? accepted.slice(0, room) : accepted;
                var currentSize = previewsSize();
                var requestedSize = currentSize + candidates.reduce(function (sum, file) {
                    return sum + (file && file.size ? file.size : 0);
                }, 0);
                var usedSize = currentSize;
                var fitting = [];
                var rejectedForTotal = false;

                candidates.forEach(function (file) {
                    if (maxTotalSize > 0 && usedSize + file.size > maxTotalSize) {
                        rejectedForTotal = true;
                        return;
                    }

                    fitting.push(file);
                    usedSize += file.size;
                });

                fitting.forEach(function (file) {
                    var previewItem = createPreview(file);

                    if (previewItem && autoUploadUrl) {
                        markUploading(previewItem);
                        uploadBatch.push({ file: file, item: previewItem });
                    }
                });

                if (rejectedForTotal) {
                    extraMessages.push(totalSizeMessage(zone, requestedSize));
                }

                if (max > 0 && accepted.length > room) {
                    extraMessages.push(
                        message('max', 'Vous pouvez ajouter au maximum {max} image(s).').replace('{max}', max)
                    );
                }
            }

            renderRejected(rejected, extraMessages);
            syncInput();
            render();

            if (uploadBatch.length && autoUploadUrl) {
                enqueueUploadBatch(uploadBatch);
            }
        }

        function importFromUrl(rawUrl) {
            var url = (rawUrl || '').trim();

            if (url === '') {
                return;
            }

            clearError();

            if (url.indexOf('file:') === 0) {
                setError(message('local', 'Cette image est un fichier local. Enregistrez-la puis glissez le fichier dans la zone.'));
                return;
            }

            if (!/^(https?:|data:|blob:)/i.test(url)) {
                setError(message('scheme', 'Le lien glissé ne pointe pas vers une image importable.'));
                return;
            }

            fetch(url, { mode: 'cors', credentials: 'omit' })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }

                    var contentType = response.headers.get('content-type') || '';
                    if (contentType.indexOf('image/') !== 0) {
                        throw new Error('Not an image');
                    }

                    return response.blob();
                })
                .then(function (blob) {
                    var file = new File(
                        [blob],
                        fileNameFromUrl(url, blob.type),
                        { type: blob.type || 'image/jpeg' }
                    );
                    addFiles([file]);
                })
                .catch(function (error) {
                    console.error(error);
                    setError(message('import', 'Impossible d’importer cette image depuis son adresse. Enregistrez-la sur votre disque puis glissez le fichier.'));
                });
        }

        input.addEventListener('change', function () {
            addFiles(input.files);
        });

        area.addEventListener('click', function (event) {
            if (event.target.closest('.dropdown, [data-gp-action], [data-gp-dropzone-add]')) {
                return;
            }

            if (viewer && event.target.closest('[data-gp-item]')) {
                return;
            }

            if (max > 1 && total() >= max) {
                return;
            }

            event.preventDefault();
            openPicker();
        });

        area.addEventListener('keydown', function (event) {
            if (event.target.closest('.dropdown') || (viewer && event.target.closest('[data-gp-item]'))) {
                return;
            }

            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openPicker();
            }
        });

        ['dragenter', 'dragover'].forEach(function (eventName) {
            area.addEventListener(eventName, function (event) {
                event.preventDefault();
                event.stopPropagation();
                area.classList.add('is-dragover');
            });
        });

        area.addEventListener('dragleave', function (event) {
            if (event.relatedTarget && area.contains(event.relatedTarget)) {
                return;
            }

            area.classList.remove('is-dragover');
        });

        area.addEventListener('dragend', function () {
            area.classList.remove('is-dragover');
        });

        area.addEventListener('drop', function (event) {
            event.preventDefault();
            event.stopPropagation();
            area.classList.remove('is-dragover');

            var dataTransfer = event.dataTransfer;

            if (!dataTransfer) {
                return;
            }

            if (dataTransfer.files && dataTransfer.files.length) {
                addFiles(dataTransfer.files);
                return;
            }

            var url = dataTransfer.getData('text/uri-list')
                || dataTransfer.getData('text/plain')
                || '';

            if (!url) {
                var html = dataTransfer.getData('text/html');

                if (html) {
                    try {
                        var doc = new DOMParser().parseFromString(html, 'text/html');
                        var image = doc.querySelector('img');

                        if (image) {
                            url = image.getAttribute('src') || '';
                        }
                    } catch (exception) {
                        console.error(exception);
                    }
                }
            }

            if (url) {
                var lines = url.split(/\r?\n/).filter(function (line) {
                    return line !== '' && line.charAt(0) !== '#';
                });

                importFromUrl(lines[0] || url);
                return;
            }

            setError(message('none', 'Aucune image détectée dans le glisser-déposer.'));
        });

        zone.addEventListener('gp:grid:action', function (event) {
            if (!event.detail) {
                return;
            }

            if (event.detail.action === 'cover') {
                if (event.detail.item
                    && !event.detail.item.classList.contains('is-uploading')
                    && !event.detail.item.classList.contains('is-removing')) {
                    setCoverItem(event.detail.item);
                }

                return;
            }

            if (event.detail.action !== 'remove') {
                return;
            }

            var item = event.detail.item;

            if (!item
                || item.classList.contains('is-uploading')
                || item.classList.contains('is-removing')) {
                return;
            }

            if (autoRemove && item.hasAttribute('data-gp-existing')) {
                zone.dispatchEvent(new CustomEvent('gp:dropzone:remove-request', {
                    bubbles: true,
                    cancelable: true,
                    detail: { item: item }
                }));
                return;
            }

            if (item.hasAttribute('data-gp-existing')) {
                removeExisting(item);
            } else if (item.hasAttribute('data-gp-preview')) {
                removePreview(item);
            }

            syncInput();
            render();
        });

        grid.addEventListener('gp:grid:order', function () {
            syncInput();
        });

        zone.addEventListener('gp:dropzone:remove-files', function (event) {
            var files = event.detail && event.detail.files ? event.detail.files : [];

            if (!files.length) {
                return;
            }

            var removed = false;

            previewItems().forEach(function (item) {
                if (files.indexOf(item._gpFile) !== -1) {
                    removePreview(item);
                    removed = true;
                }
            });

            if (removed) {
                syncInput();
                render();
                syncOrderInput();
                syncCoverInput();
                ensureDefaultCover();
            }
        });

        zone._gpDropzoneApi = {
            setCoverById: setCoverById,
            setHashes: setKnownHashes,
            removeExistingItem: function (item) {
                if (!item || !item.hasAttribute('data-gp-existing')) {
                    return;
                }

                removeExisting(item);
                syncInput();
                render();
                syncCoverInput();
                syncOrderInput();
            }
        };

        ensureDefaultCover();
        syncCoverInput();
        syncOrderInput();
        render();
    }

    function initAll(root) {
        var scope = root || document;

        if (scope.matches && scope.matches('[data-gp-dropzone]')) {
            init(scope);
        }

        scope.querySelectorAll('[data-gp-dropzone]').forEach(init);
        initDuplicateConfirmation();
    }

    GalleryPlus.ImageDropZone = {
        init: init,
        initAll: initAll
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            GalleryPlus.ImageDropZone.initAll(document);
        });
    } else {
        GalleryPlus.ImageDropZone.initAll(document);
    }
}(window, document));
