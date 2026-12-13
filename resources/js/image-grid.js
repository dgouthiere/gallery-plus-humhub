(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    var DRAG_THRESHOLD = 6;

    function itemsOf(grid) {
        return Array.prototype.slice.call(grid.querySelectorAll('[data-gp-item]'));
    }

    function itemId(item) {
        return item.getAttribute('data-gp-item-id') || '';
    }

    function isDraggableItem(item) {
        return item.getAttribute('data-gp-draggable') !== 'false';
    }

    function isExcludedTarget(target) {
        return !!target.closest(
            '.gp-grid__toggle, .dropdown-menu, [data-gp-action], [data-gp-no-drag]'
        );
    }

    function syncEmptyState(grid) {
        grid.classList.toggle('is-empty', itemsOf(grid).length === 0);
    }

    function persistOrder(grid) {
        var items = itemsOf(grid);
        var ids = items.map(itemId).filter(function (id) {
            return id !== '';
        });

        grid.dispatchEvent(new CustomEvent('gp:grid:order', {
            bubbles: true,
            detail: {
                grid: grid,
                ids: ids,
                items: items
            }
        }));

        var url = grid.getAttribute('data-gp-reorder-url');
        if (!url) {
            return;
        }

        var param = grid.getAttribute('data-gp-reorder-param') || 'order';
        var params = new URLSearchParams();
        params.set('_csrf', grid.getAttribute('data-gp-csrf') || '');

        ids.forEach(function (id) {
            params.append(param + '[]', id);
        });

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: params.toString()
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Unable to save order');
                }
                return response.json();
            })
            .then(function (data) {
                if (!data || !data.success) {
                    throw new Error('Unable to save order');
                }
            })
            .catch(function (error) {
                console.error(error);
                window.location.reload();
            });
    }

    function closeDropdown(target) {
        var dropdown = target.closest('.dropdown');

        if (!dropdown) {
            return;
        }

        var toggle = dropdown.querySelector('[data-bs-toggle="dropdown"]');

        if (!toggle || !window.bootstrap || !window.bootstrap.Dropdown) {
            return;
        }

        var instance = window.bootstrap.Dropdown.getInstance(toggle);

        if (instance) {
            instance.hide();
        }
    }

    var pendingConfirm = null;
    var confirmModal = null;

    function runConfirmedAction(target) {
        var form = target.closest('form');

        if (form) {
            // Submit natively so a submit button carrying data-gp-confirm does
            // not re-open the confirmation dialog through requestSubmit().
            form.submit();

            return;
        }

        if (target.tagName === 'A' && target.href) {
            window.location.href = target.href;
        }
    }

    function getConfirmModal() {
        if (confirmModal && document.body.contains(confirmModal.el)) {
            return confirmModal;
        }

        var el = document.createElement('div');
        el.id = 'gallery-plus-confirm-modal';
        el.className = 'modal';
        el.tabIndex = -1;
        el.setAttribute('aria-hidden', 'true');
        el.setAttribute('aria-labelledby', 'gallery-plus-confirm-modal-title');
        el.innerHTML = '<div class="modal-dialog modal-dialog-centered">'
            + '<div class="modal-content">'
            + '<div class="modal-header">'
            + '<h5 class="modal-title" id="gallery-plus-confirm-modal-title"></h5>'
            + '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>'
            + '</div>'
            + '<div class="modal-body"></div>'
            + '<div class="modal-footer">'
            + '<button type="button" class="btn btn-light" data-gp-confirm-cancel></button>'
            + '<button type="button" class="btn btn-danger" data-gp-confirm-ok></button>'
            + '</div>'
            + '</div>'
            + '</div>';
        document.body.appendChild(el);

        confirmModal = {
            el: el,
            instance: window.bootstrap && window.bootstrap.Modal
                ? window.bootstrap.Modal.getOrCreateInstance(el)
                : null
        };

        return confirmModal;
    }

    function renderConfirmBody(body, options) {
        body.textContent = '';

        var message = document.createElement('p');
        message.className = 'mb-0';
        message.textContent = options.body || '';
        body.appendChild(message);

        if (!options.imageName && !options.thumbUrl) {
            return;
        }

        var row = document.createElement('div');
        row.className = 'gp-confirm-image';

        if (options.imageName) {
            var name = document.createElement('span');
            name.className = 'gp-confirm-image__name';
            name.textContent = options.imageName;
            row.appendChild(name);
        }

        if (options.thumbUrl) {
            var thumb = document.createElement('img');
            thumb.className = 'gp-confirm-image__thumb';
            thumb.src = options.thumbUrl;
            thumb.alt = '';
            row.appendChild(thumb);
        }

        body.appendChild(row);
    }

    function openConfirm(target, options) {
        var modal = getConfirmModal();

        if (!modal.instance) {
            if (window.confirm(options.body)) {
                runConfirmedAction(target);
            }

            pendingConfirm = null;
            return;
        }

        var el = modal.el;
        var okButton = el.querySelector('[data-gp-confirm-ok]');
        var cancelButton = el.querySelector('[data-gp-confirm-cancel]');
        var settled = false;

        // HumHub's global modal handler adds "fade" on hide. Remove it before
        // showing, otherwise Bootstrap ignores hide() during the show
        // transition and the confirmation stays open.
        el.classList.remove('fade');
        var shown = false;
        var hideWhenShown = false;

        el.querySelector('.modal-title').textContent = options.header || '';
        renderConfirmBody(el.querySelector('.modal-body'), options);
        okButton.textContent = options.confirmText || '';
        okButton.className = 'btn ' + (options.danger ? 'btn-danger' : 'btn-primary');
        cancelButton.textContent = options.cancelText || 'Annuler';

        function onConfirm() {
            settle(true);
        }

        function onCancel() {
            settle(false);
        }

        function onShown() {
            shown = true;

            if (hideWhenShown) {
                hideWhenShown = false;
                el.removeEventListener('shown.bs.modal', onShown);
                modal.instance.hide();
            }
        }

        function onHidden() {
            el.removeEventListener('hidden.bs.modal', onHidden);
            el.removeEventListener('shown.bs.modal', onShown);
            settle(false);
            pendingConfirm = null;
        }

        function settle(confirmed) {
            if (settled) {
                return;
            }

            settled = true;
            okButton.removeEventListener('click', onConfirm);
            cancelButton.removeEventListener('click', onCancel);

            if (confirmed) {
                runConfirmedAction(target);
            }

            // Bootstrap ignores hide() while the show transition is still
            // running. In that case wait for the shown event before hiding.
            if (shown) {
                el.removeEventListener('shown.bs.modal', onShown);
                modal.instance.hide();
            } else {
                hideWhenShown = true;
            }
        }

        okButton.addEventListener('click', onConfirm);
        cancelButton.addEventListener('click', onCancel);
        el.addEventListener('hidden.bs.modal', onHidden);
        el.addEventListener('shown.bs.modal', onShown);

        modal.instance.show();
    }

    function confirmAction(target) {
        if (pendingConfirm) {
            return;
        }

        pendingConfirm = target;

        var message = target.getAttribute('data-gp-confirm');
        var form = target.closest('form');
        var title = form ? form.getAttribute('data-gp-confirm-title') : null;
        var confirmText = (target.textContent || '').replace(/\s+/g, ' ').trim();
        var cancelText = form ? form.getAttribute('data-gp-confirm-cancel') : null;
        var imageName = form ? form.getAttribute('data-gp-confirm-image') : null;
        var thumbUrl = form ? form.getAttribute('data-gp-confirm-thumb') : null;

        // Close the action menu before opening the modal, otherwise it stays
        // visible behind the backdrop.
        closeDropdown(target);

        try {
            openConfirm(target, {
                header: title || 'Confirmation',
                body: message,
                confirmText: confirmText || 'Confirmer',
                cancelText: cancelText || 'Annuler',
                imageName: imageName,
                thumbUrl: thumbUrl,
                danger: target.classList.contains('text-danger')
            });
        } catch (error) {
            pendingConfirm = null;

            if (window.confirm(message)) {
                runConfirmedAction(target);
            }
        }
    }

    function initActions(grid) {
        grid.addEventListener('click', function (event) {
            var confirmTarget = event.target.closest('[data-gp-confirm]');

            if (confirmTarget) {
                event.preventDefault();
                event.stopPropagation();
                confirmAction(confirmTarget);
                return;
            }

            var actionTarget = event.target.closest('[data-gp-action]');
            if (!actionTarget) {
                return;
            }

            var item = actionTarget.closest('[data-gp-item]');

            grid.dispatchEvent(new CustomEvent('gp:grid:action', {
                bubbles: true,
                detail: {
                    grid: grid,
                    action: actionTarget.getAttribute('data-gp-action'),
                    item: item,
                    itemId: item ? itemId(item) : '',
                    target: actionTarget
                }
            }));
        });
    }

    function initDrag(grid) {
        var dragged = null;
        var clone = null;
        var startX = 0;
        var startY = 0;
        var offsetX = 0;
        var offsetY = 0;
        var pointerId = null;
        var moved = false;

        function cleanup(save) {
            if (clone && clone.parentNode) {
                clone.parentNode.removeChild(clone);
            }

            if (dragged) {
                dragged.classList.remove('is-dragging');
            }

            document.body.classList.remove('gp-grid-is-dragging');

            clone = null;
            dragged = null;
            pointerId = null;
            moved = false;

            if (save) {
                persistOrder(grid);
            }
        }

        grid.addEventListener('pointerdown', function (event) {
            if (event.pointerType && event.pointerType !== 'mouse') {
                return;
            }

            if (event.button !== 0) {
                return;
            }

            var item = event.target.closest('[data-gp-item]');

            if (!item || !isDraggableItem(item) || isExcludedTarget(event.target)) {
                return;
            }

            dragged = item;
            startX = event.clientX;
            startY = event.clientY;

            var rect = item.getBoundingClientRect();
            offsetX = event.clientX - rect.left;
            offsetY = event.clientY - rect.top;
            pointerId = event.pointerId;
            moved = false;
        });

        document.addEventListener('pointermove', function (event) {
            if (!dragged || event.pointerId !== pointerId) {
                return;
            }

            if (!moved) {
                if (Math.abs(event.clientX - startX) < DRAG_THRESHOLD
                    && Math.abs(event.clientY - startY) < DRAG_THRESHOLD) {
                    return;
                }

                moved = true;

                var rect = dragged.getBoundingClientRect();

                clone = dragged.cloneNode(true);
                clone.classList.add('gp-grid__item--drag-clone');
                clone.style.position = 'fixed';
                clone.style.left = rect.left + 'px';
                clone.style.top = rect.top + 'px';
                clone.style.width = rect.width + 'px';
                clone.style.height = rect.height + 'px';
                clone.style.margin = '0';
                clone.style.pointerEvents = 'none';
                clone.style.zIndex = '2000';
                clone.style.opacity = '0.92';
                clone.style.transform = 'rotate(1.5deg) scale(1.02)';
                clone.style.boxShadow = '0 14px 34px rgba(0, 0, 0, 0.28)';
                document.body.appendChild(clone);

                dragged.classList.add('is-dragging');
                document.body.classList.add('gp-grid-is-dragging');
            }

            event.preventDefault();

            if (clone) {
                clone.style.left = (event.clientX - offsetX) + 'px';
                clone.style.top = (event.clientY - offsetY) + 'px';
            }

            var target = document.elementFromPoint(event.clientX, event.clientY);
            target = target ? target.closest('[data-gp-item]') : null;

            if (target && target !== dragged && target.parentNode && isDraggableItem(target)) {
                var targetRect = target.getBoundingClientRect();
                var before = event.clientX < (targetRect.left + (targetRect.width / 2));

                target.parentNode.insertBefore(dragged, before ? target : target.nextSibling);
            }
        }, { passive: false });

        document.addEventListener('pointerup', function (event) {
            if (!dragged || event.pointerId !== pointerId) {
                return;
            }

            var wasMoved = moved;

            if (wasMoved) {
                event.preventDefault();

                var preventClick = function (clickEvent) {
                    clickEvent.preventDefault();
                    clickEvent.stopPropagation();
                };

                document.addEventListener('click', preventClick, true);
                window.setTimeout(function () {
                    document.removeEventListener('click', preventClick, true);
                }, 0);
            }

            cleanup(wasMoved);
        });

        document.addEventListener('pointercancel', function (event) {
            if (!dragged || event.pointerId !== pointerId) {
                return;
            }

            cleanup(false);
        });
    }

    function initGrid(grid) {
        if (!grid || grid.getAttribute('data-gp-initialized') === '1') {
            return;
        }

        grid.setAttribute('data-gp-initialized', '1');

        initActions(grid);
        syncEmptyState(grid);

        if (grid.getAttribute('data-gp-viewer') === '1' && GalleryPlus.ImageViewer) {
            GalleryPlus.ImageViewer.init(grid);
        }

        if (grid.getAttribute('data-gp-draggable') === '1') {
            initDrag(grid);
        }
    }

    function initAll(root) {
        var scope = root || document;

        if (scope.matches && scope.matches('[data-gp-grid]')) {
            initGrid(scope);
        }

        scope.querySelectorAll('[data-gp-grid]').forEach(initGrid);
    }

    GalleryPlus.ImageGrid = {
        init: initGrid,
        initAll: initAll,
        items: itemsOf,
        itemId: itemId,
        persistOrder: persistOrder,
        syncEmptyState: syncEmptyState
    };
}(window, document));
