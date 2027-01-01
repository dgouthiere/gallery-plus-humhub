(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getHumhubModal() {
        try {
            if (window.humhub && typeof window.humhub.require === 'function') {
                var modal = window.humhub.require('ui.modal');
                if (modal && typeof modal.confirm === 'function') {
                    return modal;
                }
            }
        } catch (exception) {
            return null;
        }

        return null;
    }

    function configureGlobalCancel(singleButton) {
        var modal = document.getElementById('globalModalConfirm');

        if (!modal) {
            return;
        }

        var cancel = modal.querySelector('[data-modal-cancel]');

        if (!cancel) {
            return;
        }

        cancel.hidden = !!singleButton;

        if (singleButton) {
            var restore = function () {
                cancel.hidden = false;
                modal.removeEventListener('hidden.bs.modal', restore);
            };
            modal.addEventListener('hidden.bs.modal', restore);
        }
    }

    function modalConfirm(modal, message, options) {
        options = options || {};

        return new Promise(function (resolve) {
            configureGlobalCancel(!!options.singleButton);

            var config = {
                header: escapeHtml(options.title || 'Confirmation'),
                body: '<p class="mb-0">' + escapeHtml(String(message || 'Confirmer cette action ?')) + '</p>',
                confirmText: options.confirmText || options.okText || 'Confirmer',
                cancelText: options.cancelText || 'Annuler'
            };

            try {
                modal.confirm(config).then(function (confirmed) {
                    resolve(!!confirmed);
                }, function () {
                    resolve(false);
                });
            } catch (exception) {
                resolve(false);
            }
        });
    }

    function fallbackConfirm(message, options) {
        options = options || {};

        return new Promise(function (resolve) {
            var dialog = document.createElement('dialog');
            dialog.className = 'gp-confirm-fallback';
            dialog.setAttribute('aria-labelledby', 'gp-confirm-fallback-title');
            dialog.style.cssText = 'width:min(460px,calc(100% - 32px));max-width:none;padding:0;border:0;border-radius:8px;'
                + 'background:var(--hh-background-color-main,#fff);color:var(--hh-text-color-main,#212529);'
                + 'box-shadow:var(--bs-box-shadow-lg,0 20px 60px rgba(0,0,0,.3));';

            var content = document.createElement('div');
            content.style.padding = '22px';

            var title = document.createElement('h2');
            title.id = 'gp-confirm-fallback-title';
            title.textContent = options.title || 'Confirmation';
            title.style.cssText = 'margin:0 0 10px;font-size:1.1rem;font-weight:600;'
                + 'color:var(--hh-text-color-highlight,#212529);';
            content.appendChild(title);

            var text = document.createElement('p');
            text.textContent = String(message || 'Confirmer cette action ?');
            text.style.cssText = 'margin:0 0 18px;line-height:1.5;color:var(--hh-text-color-default,#495057);';
            content.appendChild(text);

            var actions = document.createElement('div');
            actions.style.cssText = 'display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;';

            var cancel = null;
            if (!options.singleButton) {
                cancel = document.createElement('button');
                cancel.type = 'button';
                cancel.className = 'btn btn-light';
                cancel.textContent = options.cancelText || 'Annuler';
                actions.appendChild(cancel);
            }

            var ok = document.createElement('button');
            ok.type = 'button';
            ok.className = 'btn btn-primary';
            ok.textContent = options.confirmText || options.okText || 'Confirmer';
            actions.appendChild(ok);

            content.appendChild(actions);
            dialog.appendChild(content);

            var settled = false;
            function finish(result) {
                if (settled) {
                    return;
                }
                settled = true;

                if (dialog.parentNode) {
                    dialog.parentNode.removeChild(dialog);
                }
                resolve(result);
            }

            if (cancel) {
                cancel.addEventListener('click', function () {
                    finish(false);
                });
            }
            ok.addEventListener('click', function () {
                finish(true);
            });
            dialog.addEventListener('cancel', function (event) {
                event.preventDefault();
                finish(options.singleButton ? true : false);
            });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) {
                    finish(options.singleButton ? true : false);
                }
            });

            document.body.appendChild(dialog);

            if (typeof dialog.showModal === 'function') {
                try {
                    dialog.showModal();
                } catch (exception) {
                    dialog.setAttribute('open', 'open');
                }
            } else {
                dialog.setAttribute('open', 'open');
            }

            var focusTarget = cancel || ok;
            try {
                focusTarget.focus({ preventScroll: true });
            } catch (exception) {
                focusTarget.focus();
            }
        });
    }

    GalleryPlus.confirm = function (message, options) {
        options = options || {};
        var modal = getHumhubModal();

        if (modal) {
            return modalConfirm(modal, message, options);
        }

        return fallbackConfirm(message, options);
    };

    GalleryPlus.alert = function (message, options) {
        var alertOptions = Object.assign({}, options || {}, {
            singleButton: true,
            title: (options && options.title) || 'Information',
            confirmText: (options && options.confirmText) || 'OK'
        });

        return GalleryPlus.confirm(message, alertOptions);
    };

    function bindForms(root) {
        if (!root || !root.querySelectorAll) {
            return;
        }

        root.querySelectorAll('form[data-gp-confirm-form]').forEach(function (form) {
            if (form.dataset.gpConfirmBound === '1') {
                return;
            }
            form.dataset.gpConfirmBound = '1';

            form.addEventListener('submit', function (event) {
                if (form.dataset.gpConfirmConfirmed === '1') {
                    delete form.dataset.gpConfirmConfirmed;
                    return;
                }

                event.preventDefault();

                GalleryPlus.confirm(form.getAttribute('data-gp-confirm-form') || 'Confirmer cette action ?', {
                    title: form.getAttribute('data-gp-confirm-title') || 'Confirmer l’action',
                    confirmText: form.getAttribute('data-gp-confirm-confirm') || 'Confirmer',
                    cancelText: form.getAttribute('data-gp-confirm-cancel') || 'Annuler'
                }).then(function (confirmed) {
                    if (!confirmed) {
                        return;
                    }

                    form.dataset.gpConfirmConfirmed = '1';
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        HTMLFormElement.prototype.submit.call(form);
                    }
                });
            });
        });
    }

    function init() {
        bindForms(document);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    if (window.jQuery) {
        window.jQuery(document).on('pjax:success', function () {
            init();
        });
    }
}(window, document));
