(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};
    var DEFAULT_THRESHOLD = 6;

    function closest(element, selector) {
        return element && element.closest ? element.closest(selector) : null;
    }

    function applyStyles(element, styles) {
        if (!styles) {
            return;
        }

        Object.keys(styles).forEach(function (property) {
            element.style[property] = styles[property];
        });
    }

    function init(options) {
        if (!options) {
            return null;
        }

        var container = options.container;

        if (typeof container === 'string') {
            container = document.querySelector(container);
        }

        if (!container || !options.itemSelector) {
            return null;
        }

        if (container.getAttribute('data-gp-sortable-init') === '1') {
            return null;
        }

        container.setAttribute('data-gp-sortable-init', '1');

        var itemSelector = options.itemSelector;
        var handleSelector = options.handleSelector || null;
        var ignoreSelector = options.ignoreSelector || '';
        var itemFilter = typeof options.itemFilter === 'function' ? options.itemFilter : null;
        var axis = options.axis === 'x' ? 'x' : 'y';
        var visual = options.visual === 'lines' ? 'lines' : 'clone';
        var liveReorder = options.liveReorder !== undefined
            ? !!options.liveReorder
            : visual === 'clone';
        var threshold = typeof options.threshold === 'number' ? options.threshold : DEFAULT_THRESHOLD;
        var draggingClass = options.draggingClass || 'is-dragging';
        var beforeClass = options.beforeClass || 'is-drop-before';
        var afterClass = options.afterClass || 'is-drop-after';
        var bodyClass = options.bodyClass || '';
        var cloneClass = options.cloneClass || '';
        var cloneStyle = options.cloneStyle || null;
        var disableCloneControls = options.disableCloneControls !== false;
        var autoScroll = options.autoScroll !== false;
        var scrollThreshold = typeof options.scrollThreshold === 'number'
            ? options.scrollThreshold
            : Math.min(120, Math.max(48, window.innerHeight * 0.2));
        var maxScrollSpeed = options.maxScrollSpeed || 18;
        var onReorder = typeof options.onReorder === 'function' ? options.onReorder : null;
        var onDragStart = typeof options.onDragStart === 'function' ? options.onDragStart : null;
        var onDragEnd = typeof options.onDragEnd === 'function' ? options.onDragEnd : null;

        var dragged = null;
        var dragHandle = null;
        var clone = null;
        var pointerId = null;
        var startX = 0;
        var startY = 0;
        var offsetX = 0;
        var offsetY = 0;
        var lastX = 0;
        var lastY = 0;
        var moved = false;
        var initialOrder = [];
        var dropTarget = null;
        var dropBefore = true;
        var autoScrollSpeed = 0;
        var autoScrollFrame = null;

        function isDraggable(item) {
            if (!item || item.getAttribute('data-gp-sortable-disabled') === '1') {
                return false;
            }

            return !itemFilter || !!itemFilter(item);
        }

        function items() {
            return Array.prototype.slice.call(container.querySelectorAll(itemSelector))
                .filter(isDraggable);
        }

        function orderChanged() {
            var current = items();

            if (current.length !== initialOrder.length) {
                return true;
            }

            for (var i = 0; i < current.length; i++) {
                if (current[i] !== initialOrder[i]) {
                    return true;
                }
            }

            return false;
        }

        function clearIndicators() {
            items().forEach(function (item) {
                item.classList.remove(beforeClass, afterClass);
            });
            dropTarget = null;
        }

        function stopAutoScroll() {
            autoScrollSpeed = 0;

            if (autoScrollFrame !== null) {
                window.cancelAnimationFrame(autoScrollFrame);
                autoScrollFrame = null;
            }
        }

        function updateTarget(clientX, clientY) {
            if (!dragged || !moved) {
                return;
            }

            lastX = clientX;
            lastY = clientY;

            var target = document.elementFromPoint(clientX, clientY);
            target = target ? closest(target, itemSelector) : null;

            if (!target || target === dragged || target.parentNode !== dragged.parentNode
                || !container.contains(target) || !isDraggable(target)) {
                if (!liveReorder) {
                    clearIndicators();
                }
                return;
            }

            var rect = target.getBoundingClientRect();
            var before = axis === 'x'
                ? clientX < rect.left + (rect.width / 2)
                : clientY < rect.top + (rect.height / 2);

            if (liveReorder) {
                target.parentNode.insertBefore(dragged, before ? target : target.nextSibling);
                return;
            }

            if (dropTarget === target && dropBefore === before) {
                return;
            }

            clearIndicators();
            dropTarget = target;
            dropBefore = before;
            target.classList.add(before ? beforeClass : afterClass);
        }

        function autoScrollStep() {
            autoScrollFrame = null;

            if (!dragged || autoScrollSpeed === 0) {
                return;
            }

            window.scrollBy(0, autoScrollSpeed);

            if (moved) {
                updateTarget(lastX, lastY);
            }

            if (autoScrollSpeed !== 0) {
                autoScrollFrame = window.requestAnimationFrame(autoScrollStep);
            }
        }

        function updateAutoScroll(clientY) {
            if (!autoScroll || !dragged || typeof clientY !== 'number') {
                autoScrollSpeed = 0;
                return;
            }

            var speed = 0;

            if (clientY < scrollThreshold) {
                speed = -Math.ceil(((scrollThreshold - clientY) / scrollThreshold) * maxScrollSpeed);
            } else if (clientY > window.innerHeight - scrollThreshold) {
                speed = Math.ceil(((clientY - (window.innerHeight - scrollThreshold)) / scrollThreshold) * maxScrollSpeed);
            }

            autoScrollSpeed = speed;

            if (autoScrollSpeed !== 0 && autoScrollFrame === null) {
                autoScrollFrame = window.requestAnimationFrame(autoScrollStep);
            }
        }

        function createClone() {
            if (visual !== 'clone') {
                return;
            }

            var rect = dragged.getBoundingClientRect();
            clone = dragged.cloneNode(true);

            if (cloneClass !== '') {
                clone.classList.add(cloneClass);
            }

            clone.setAttribute('aria-hidden', 'true');
            clone.style.position = 'fixed';
            clone.style.left = rect.left + 'px';
            clone.style.top = rect.top + 'px';
            clone.style.width = rect.width + 'px';
            clone.style.height = rect.height + 'px';
            clone.style.margin = '0';
            clone.style.pointerEvents = 'none';
            clone.style.zIndex = '2000';
            applyStyles(clone, cloneStyle);

            if (disableCloneControls) {
                Array.prototype.forEach.call(clone.querySelectorAll('input, button, select, textarea'), function (control) {
                    control.disabled = true;
                    control.tabIndex = -1;
                });
            }

            document.body.appendChild(clone);
        }

        function cleanup() {
            if (clone && clone.parentNode) {
                clone.parentNode.removeChild(clone);
            }

            if (dragHandle && dragHandle.releasePointerCapture && pointerId !== null) {
                try {
                    dragHandle.releasePointerCapture(pointerId);
                } catch (e) {}
            }

            if (dragged) {
                dragged.classList.remove(draggingClass);
            }

            items().forEach(function (item) {
                item.classList.remove(beforeClass, afterClass);
            });

            if (bodyClass !== '') {
                document.body.classList.remove(bodyClass);
            }

            stopAutoScroll();
            clone = null;
            dragged = null;
            dragHandle = null;
            pointerId = null;
            moved = false;
            dropTarget = null;
            lastX = 0;
            lastY = 0;
        }

        function suppressClick() {
            var preventClick = function (event) {
                event.preventDefault();
                event.stopPropagation();
            };

            document.addEventListener('click', preventClick, true);
            window.setTimeout(function () {
                document.removeEventListener('click', preventClick, true);
            }, 0);
        }

        container.addEventListener('pointerdown', function (event) {
            if (dragged) {
                return;
            }

            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            if (ignoreSelector !== '' && closest(event.target, ignoreSelector)) {
                return;
            }

            var item;
            var handle = null;

            if (handleSelector !== null) {
                handle = closest(event.target, handleSelector);
                if (!handle || !container.contains(handle)) {
                    return;
                }
                item = closest(handle, itemSelector);
            } else {
                item = closest(event.target, itemSelector);
            }

            if (!item || !container.contains(item) || !isDraggable(item)) {
                return;
            }

            dragged = item;
            dragHandle = handle;
            pointerId = event.pointerId;
            startX = event.clientX;
            startY = event.clientY;
            lastX = event.clientX;
            lastY = event.clientY;
            moved = false;
            dropTarget = null;
            initialOrder = items();

            var rect = item.getBoundingClientRect();
            offsetX = event.clientX - rect.left;
            offsetY = event.clientY - rect.top;

            if (handle && handle.setPointerCapture && event.pointerId !== undefined) {
                try {
                    handle.setPointerCapture(event.pointerId);
                } catch (e) {}
            }
        });

        document.addEventListener('pointermove', function (event) {
            if (!dragged || event.pointerId !== pointerId) {
                return;
            }

            if (!moved) {
                if (Math.abs(event.clientX - startX) < threshold
                    && Math.abs(event.clientY - startY) < threshold) {
                    return;
                }

                moved = true;
                dragged.classList.add(draggingClass);
                if (bodyClass !== '') {
                    document.body.classList.add(bodyClass);
                }
                createClone();

                if (onDragStart) {
                    onDragStart({ container: container, item: dragged });
                }
            }

            event.preventDefault();

            if (clone) {
                clone.style.left = (event.clientX - offsetX) + 'px';
                clone.style.top = (event.clientY - offsetY) + 'px';
            }

            updateAutoScroll(event.clientY);
            updateTarget(event.clientX, event.clientY);
        }, { passive: false });

        function finishDrag(event) {
            if (!dragged || (event && event.pointerId !== pointerId)) {
                return;
            }

            var wasMoved = moved;
            var draggedItem = dragged;
            var target = dropTarget;
            var before = dropBefore;
            var changed = false;
            var isCancel = !!event && event.type === 'pointercancel';

            if (wasMoved && isCancel && liveReorder && draggedItem) {
                var parent = draggedItem.parentNode;
                initialOrder.forEach(function (item) {
                    if (item && item.parentNode === parent) {
                        parent.appendChild(item);
                    }
                });
            } else if (wasMoved) {
                if (!liveReorder && target && target !== dragged
                    && target.parentNode === dragged.parentNode) {
                    target.parentNode.insertBefore(dragged, before ? target : target.nextSibling);
                }

                changed = orderChanged();

                if (event && event.type === 'pointerup') {
                    event.preventDefault();
                }
                suppressClick();
            }

            cleanup();

            if (changed && onReorder) {
                onReorder({
                    container: container,
                    item: draggedItem,
                    items: items()
                });
            }

            if (wasMoved && onDragEnd) {
                onDragEnd({ changed: changed });
            }
        }

        document.addEventListener('pointerup', finishDrag);
        document.addEventListener('pointercancel', finishDrag);

        container.addEventListener('dragstart', function (event) {
            var target = handleSelector !== null
                ? closest(event.target, handleSelector)
                : closest(event.target, itemSelector);

            if (target) {
                event.preventDefault();
            }
        });

        return {
            refresh: function () {
                clearIndicators();
            },
            destroy: function () {
                cleanup();
                container.removeAttribute('data-gp-sortable-init');
            }
        };
    }

    GalleryPlus.Sortable = {
        init: init
    };
}(window, document));
