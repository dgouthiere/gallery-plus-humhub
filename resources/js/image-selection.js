(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function isInteractiveTarget(target) {
        return !!(target && target.closest && target.closest(
            'button, a, input, label, select, textarea, .dropdown, [data-gp-action], '
            + '[data-gp-no-viewer], [data-gp-no-select], [data-gp-dropzone-add]'
        ));
    }

    function initSelection(controls) {
        var root = controls.closest('[data-gp-selection-root]');

        if (!root || root.dataset.gpSelectionInitialized === '1') {
            return;
        }

        var grid = root.querySelector('[data-gp-grid]');

        if (!grid) {
            return;
        }

        root.dataset.gpSelectionInitialized = '1';

        var countEl = controls.querySelector('[data-gp-selection-count]');
        var selected = [];
        var anchor = null;

        function getItems() {
            return Array.prototype.slice.call(
                grid.querySelectorAll('[data-gp-item][data-gp-viewer-open]')
            ).filter(function (item) {
                return !item.hasAttribute('data-gp-no-select');
            });
        }

        function isSelected(item) {
            return selected.indexOf(item) !== -1;
        }

        function syncItem(item) {
            item.classList.toggle('is-selected', isSelected(item));
        }

        function clearSelectedItems() {
            selected = [];
            getItems().forEach(syncItem);
        }

        function addSelected(item) {
            if (!item || isSelected(item)) {
                return;
            }

            selected.push(item);
            syncItem(item);
        }

        function removeSelected(item) {
            var index = selected.indexOf(item);

            if (index !== -1) {
                selected.splice(index, 1);
            }

            syncItem(item);
        }

        function getSelectedItems() {
            return getItems().filter(isSelected);
        }

        function updateToolbar() {
            var count = getSelectedItems().length;
            var one = controls.getAttribute('data-gp-msg-selected-one') || '1 photo sélectionnée';
            var many = controls.getAttribute('data-gp-msg-selected-many') || '{count} photos sélectionnées';

            if (countEl) {
                countEl.textContent = count === 1
                    ? one
                    : many.replace('{count}', String(count));
                countEl.hidden = count === 0;
            }

            controls.querySelectorAll('[data-gp-selection-action]').forEach(function (button) {
                button.disabled = count === 0;
            });

            if (typeof window.CustomEvent === 'function') {
                root.dispatchEvent(new CustomEvent('gp:selection:change', {
                    bubbles: true,
                    detail: {
                        root: root,
                        count: count,
                        selected: getSelectedItems()
                    }
                }));
            }
        }

        function clearSelection() {
            clearSelectedItems();
            anchor = null;
            updateToolbar();
        }

        function applyModifiedClick(item, event) {
            var items = getItems();
            var anchorIndex = anchor ? items.indexOf(anchor) : -1;
            var itemIndex = items.indexOf(item);

            if (itemIndex === -1) {
                return;
            }

            if (event.shiftKey && anchorIndex !== -1) {
                var from = Math.min(anchorIndex, itemIndex);
                var to = Math.max(anchorIndex, itemIndex);
                var additiveRange = event.ctrlKey || event.metaKey;

                if (!additiveRange) {
                    clearSelectedItems();
                }

                for (var i = from; i <= to; i++) {
                    addSelected(items[i]);
                }

                updateToolbar();
                return;
            }

            if (event.shiftKey && !(event.ctrlKey || event.metaKey) && anchorIndex === -1) {
                clearSelectedItems();
                addSelected(item);
                anchor = item;
                updateToolbar();
                return;
            }

            if (isSelected(item)) {
                removeSelected(item);
            } else {
                addSelected(item);
            }

            anchor = item;
            updateToolbar();
        }

        function viewerItemsFor(item) {
            var selectedItems = getSelectedItems();

            if (selectedItems.length === 0) {
                return null;
            }

            if (!isSelected(item)) {
                return false;
            }

            return selectedItems;
        }

        // Capture phase: modifier clicks define the selection instead of
        // opening the viewer.
        grid.addEventListener('click', function (event) {
            if (!event.ctrlKey && !event.metaKey && !event.shiftKey) {
                return;
            }

            if (isInteractiveTarget(event.target)) {
                return;
            }

            var item = event.target.closest('[data-gp-item][data-gp-viewer-open]');

            if (!item || !grid.contains(item) || getItems().indexOf(item) === -1) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            applyModifiedClick(item, event);
        }, true);

        grid.addEventListener('dragstart', function (event) {
            if (event.target && event.target.closest && event.target.closest('[data-gp-item]')) {
                event.preventDefault();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || selected.length === 0) {
                return;
            }

            if (document.body.classList.contains('gp-viewer-open')
                || document.body.classList.contains('modal-open')
                || document.querySelector('.modal.show, .modal.in')) {
                return;
            }

            var target = event.target;

            if (target && target.closest && target.closest('input, textarea, select')) {
                return;
            }

            event.preventDefault();
            clearSelection();
        }, true);

        var api = {
            getItems: getItems,
            getSelectedItems: getSelectedItems,
            viewerItemsFor: viewerItemsFor,
            clearSelection: clearSelection
        };

        root._gpSelectionApi = api;
        grid._gpSelectionApi = api;

        updateToolbar();
    }

    function initAll(scope) {
        var root = scope || document;

        root.querySelectorAll('[data-gp-selection-controls]').forEach(function (controls) {
            initSelection(controls);
        });
    }

    GalleryPlus.ImageSelection = {
        init: initAll,
        initAll: initAll
    };
}(window, document));
