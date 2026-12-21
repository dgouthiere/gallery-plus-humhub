(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function removeSubmitOverlays() {
        document.querySelectorAll('.gallery-plus-submit-overlay').forEach(function (overlay) {
            if (overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
        });
    }

    function lockSubmitForm(form, disableButtons) {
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

                if (button.dataset.galleryOriginalDisabled === undefined) {
                    button.dataset.galleryOriginalDisabled = button.disabled ? '1' : '0';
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
    }

    function unlockSubmitForm(form) {
        delete form.dataset.galleryLocked;
        form.removeAttribute('aria-busy');

        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
            if (button.dataset.galleryOriginalLabel !== undefined) {
                button.disabled = button.dataset.galleryOriginalDisabled === '1';

                if (button.tagName === 'BUTTON') {
                    button.innerHTML = button.dataset.galleryOriginalLabel;
                } else {
                    button.value = button.dataset.galleryOriginalLabel;
                }

                delete button.dataset.galleryOriginalLabel;
                delete button.dataset.galleryOriginalDisabled;
            }
        });

        removeSubmitOverlays();
    }

    GalleryPlus.SubmitLock = {
        lock: function (form, disableButtons) {
            if (form) {
                lockSubmitForm(form, disableButtons !== false);
            }
        },
        unlock: function (form) {
            if (form) {
                unlockSubmitForm(form);
            }
        }
    };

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

                button.disabled = button.dataset.galleryOriginalDisabled === '1';

                if (button.tagName === 'BUTTON') {
                    button.innerHTML = button.dataset.galleryOriginalLabel;
                } else {
                    button.value = button.dataset.galleryOriginalLabel;
                }

                delete button.dataset.galleryOriginalLabel;
                delete button.dataset.galleryOriginalDisabled;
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

        if (components.ImageSelection) {
            components.ImageSelection.initAll(document);
        }

        if (components.ImageDropZone) {
            components.ImageDropZone.initAll(document);
        }

        initFileDropGuard();
        initSubmitOnce();

        (GalleryPlus.initializers || []).forEach(function (initializer) {
            initializer();
        });

        GalleryPlus.booted = true;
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


    function initSubmitOnce() {
        document.querySelectorAll('form[data-gallery-submit-once]').forEach(function (form) {
            if (form.dataset.gallerySubmitInitialized === '1') {
                return;
            }
            form.dataset.gallerySubmitInitialized = '1';

            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                button.addEventListener('click', function (event) {
                    if (form.dataset.gallerySubmitting === '1' || form.dataset.galleryLocked === '1') {
                        event.preventDefault();
                        return;
                    }

                    if (button.hasAttribute('data-gp-confirm') || button.disabled) {
                        return;
                    }

                    if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                        return;
                    }

                    // Show the loading state immediately on the first click
                    // without disabling the submit button before its default
                    // action (which would cancel the form submission).
                    lockSubmitForm(form, false);

                    window.setTimeout(function () {
                        if (event.defaultPrevented && form.dataset.gallerySubmitting !== '1') {
                            delete form.dataset.gallerySubmitting;
                            unlockSubmitForm(form);
                            return;
                        }

                        if (form.dataset.galleryLocked === '1') {
                            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (submitButton) {
                                submitButton.disabled = true;
                            });
                        }
                    }, 0);
                });
            });

            var getYiiActiveFormData = function () {
                if (!window.jQuery) {
                    return null;
                }

                try {
                    return window.jQuery(form).data('yiiActiveForm') || null;
                } catch (exception) {
                    return null;
                }
            };

            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                if (form.dataset.gallerySubmitting === '1') {
                    var yiiData = getYiiActiveFormData();

                    if (yiiData && yiiData.validated) {
                        lockSubmitForm(form, true);
                        return;
                    }

                    event.preventDefault();
                    return;
                }

                form.dataset.gallerySubmitting = '1';
                lockSubmitForm(form, true);

                // If another handler prevents this submission, do not leave
                // the loading overlay blocking the page. Yii ActiveForm also
                // prevents the first event before validating asynchronously:
                // keep the lock in that case until afterValidate/beforeSubmit.
                window.setTimeout(function () {
                    if (!event.defaultPrevented) {
                        return;
                    }

                    var activeFormData = getYiiActiveFormData();

                    if (activeFormData && activeFormData.submitting) {
                        return;
                    }

                    delete form.dataset.gallerySubmitting;
                    unlockSubmitForm(form);
                }, 0);
            });

            if (window.jQuery) {
                window.jQuery(form).on('afterValidate', function (event, messages, errorAttributes) {
                    if (errorAttributes && errorAttributes.length) {
                        delete form.dataset.gallerySubmitting;
                        unlockSubmitForm(form);
                        return;
                    }

                    if (form.dataset.gallerySubmitting === '1') {
                        lockSubmitForm(form, true);
                    }
                });

                window.jQuery(form).on('beforeSubmit', function () {
                    if (form.dataset.gallerySubmitting === '1') {
                        lockSubmitForm(form, true);
                    }
                });
            }
        });
    }


    GalleryPlus.initializers = GalleryPlus.initializers || [];
    GalleryPlus.registerInitializer = function (initializer) {
        if (typeof initializer !== 'function') {
            return;
        }

        GalleryPlus.initializers.push(initializer);

        if (GalleryPlus.booted === true) {
            initializer();
        }
    };

    if (document.readyState === 'complete') {
        initGalleryPlus();
    } else {
        document.addEventListener('DOMContentLoaded', initGalleryPlus);
    }

    if (window.jQuery) {
        window.jQuery(document).on('pjax:success', function () {
            initGalleryPlus();
        });
    }
}(window, document));