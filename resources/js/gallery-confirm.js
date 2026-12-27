(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function askConfirm(message, options) {
        options = options || {};

        return new Promise(function (resolve) {
            var dialog = document.createElement('dialog');
            dialog.className = 'gp-confirm-dialog';
            dialog.setAttribute('aria-labelledby', 'gp-confirm-dialog-title');

            var content = document.createElement('div');
            content.className = 'gp-confirm-dialog__content';

            var title = document.createElement('h2');
            title.className = 'gp-confirm-dialog__title';
            title.id = 'gp-confirm-dialog-title';
            title.textContent = options.title || 'Confirmation';
            content.appendChild(title);

            var text = document.createElement('p');
            text.className = 'gp-confirm-dialog__message';
            text.textContent = String(message || 'Confirmer cette action ?');
            content.appendChild(text);

            var actions = document.createElement('div');
            actions.className = 'gp-confirm-dialog__actions';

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
            ok.textContent = options.confirmText || 'Confirmer';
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

    GalleryPlus.confirm = askConfirm;
    GalleryPlus.alert = function (message, options) {
        var alertOptions = Object.assign({}, options || {}, {
            singleButton: true,
            title: (options && options.title) || 'Information',
            confirmText: (options && options.confirmText) || 'OK'
        });

        return askConfirm(message, alertOptions);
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

                askConfirm(form.getAttribute('data-gp-confirm-form') || 'Confirmer cette action ?', {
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
