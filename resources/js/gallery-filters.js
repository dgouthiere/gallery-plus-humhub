(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function getFilterFormState(form) {
        if (!form._gpFilterState) {
            form._gpFilterState = {
                pending: false,
                pendingReset: false,
                submitTimer: 0,
                resetAt: 0
            };
        }

        return form._gpFilterState;
    }

    function hasOpenFilterDropdown(form) {
        return Array.prototype.some.call(
            form.querySelectorAll('.dropdown-menu'),
            function (menu) {
                return menu.classList.contains('show');
            }
        );
    }

    function hasActiveFilterField(form) {
        var active = document.activeElement;

        if (!active || active === document.body || !form.contains(active)) {
            return false;
        }

        if (active.closest('.dropdown-menu')) {
            return false;
        }

        if (active.tagName === 'TEXTAREA' || active.tagName === 'SELECT') {
            return true;
        }

        if (active.tagName === 'INPUT') {
            var type = (active.getAttribute('type') || 'text').toLowerCase();

            return [
                'text', 'search', 'date', 'datetime-local', 'month', 'week',
                'time', 'number', 'email', 'url', 'tel', 'password'
            ].indexOf(type) !== -1;
        }

        return false;
    }

    function markFilterPending(form, isReset) {
        var state = getFilterFormState(form);

        state.pending = true;

        if (isReset) {
            state.pendingReset = true;
            state.resetAt = Date.now();

            if (state.submitTimer) {
                window.clearTimeout(state.submitTimer);
                state.submitTimer = 0;
            }
        } else {
            state.pendingReset = false;
        }

        return state;
    }

    function submitFilterForm(form) {
        if (!form || form.dataset.gallerySubmitting === '1') {
            return;
        }

        var state = form._gpFilterState;

        if (state) {
            state.pending = false;
            state.pendingReset = false;

            if (state.submitTimer) {
                window.clearTimeout(state.submitTimer);
                state.submitTimer = 0;
            }
        }

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    function schedulePendingFilterSubmit(form, force) {
        var state = form && form._gpFilterState;

        if (!state || !state.pending) {
            return;
        }

        if (state.submitTimer) {
            window.clearTimeout(state.submitTimer);
            state.submitTimer = 0;
        }

        state.submitTimer = window.setTimeout(function () {
            state.submitTimer = 0;

            if (!state.pending || form.dataset.gallerySubmitting === '1') {
                return;
            }

            if (!force) {
                if (state.pendingReset) {
                    return;
                }

                if (hasOpenFilterDropdown(form)) {
                    return;
                }

                if (hasActiveFilterField(form)) {
                    return;
                }
            }

            submitFilterForm(form);
        }, 0);
    }

    function resetFilterForm(form) {
        var state = getFilterFormState(form);
        var radioDefaults = {
            'GalleryImageSearch[source]': 'all',
            'GalleryImageSearch[photoType]': 'all',
            'GalleryImageSearch[colorMode]': 'all',
            'GalleryImageSearch[sort]': 'created_desc',
            'GalleryImageSearch[group]': 'none',
            'GallerySearch[colorMode]': 'all',
            'GallerySearch[sort]': 'created_desc',
            'GallerySearch[group]': 'none'
        };

        form.querySelectorAll('input[type="checkbox"]').forEach(function (box) {
            box.checked = false;
        });

        form.querySelectorAll('input[type="radio"]').forEach(function (radio) {
            radio.checked = radioDefaults[radio.name] !== undefined
                && radio.value === radioDefaults[radio.name];
        });

        form.querySelectorAll('input[type="text"], input[type="search"], input[type="date"], input[type="number"], textarea').forEach(function (field) {
            field.value = '';
        });

        form.querySelectorAll('[data-gp-filter-tag-chip]').forEach(function (chip) {
            chip.remove();
        });

        form.querySelectorAll('input[type="hidden"][name="GallerySearch[mine]"]').forEach(function (input) {
            input.remove();
        });

        form.querySelectorAll('[data-gp-filter-tag]').forEach(function (root) {
            var suggestions = root.querySelector('[data-gp-filter-tag-suggestions]');

            if (suggestions) {
                suggestions.hidden = true;
                suggestions.innerHTML = '';
            }

            var input = root.querySelector('[data-gp-filter-tag-input]');

            if (input) {
                input.value = '';
            }
        });

        form.querySelectorAll('[data-gp-sort-filter], [data-gp-type-filter], [data-gp-member-filter]').forEach(function (filter) {
            if (typeof filter._gpUpdateLabel === 'function') {
                filter._gpUpdateLabel();
            }
        });

        form.querySelectorAll('.dropdown').forEach(function (dropdown) {
            delete dropdown.dataset.gpFilterDirty;
        });

        var button = form.querySelector('[data-gp-filter-reset]');
        markFilterPending(form, true);
        state.resetAt = Date.now();

        if (button) {
            button.hidden = true;
            button.classList.add('d-none');
        }
    }

    function bindFilterGlobalListeners() {
        if (document.body.dataset.gpFilterGlobalBound === '1') {
            return;
        }

        document.body.dataset.gpFilterGlobalBound = '1';

        var flushPendingForms = function (predicate) {
            document.querySelectorAll('form[data-gp-filter-form]').forEach(function (form) {
                var state = form._gpFilterState;

                if (!state || !state.pending || !predicate(form)) {
                    return;
                }

                schedulePendingFilterSubmit(form, true);
            });
        };

        // Capture phase: the clicked element may be removed from the DOM by
        // its handler (keyword tag chip, suggestion), after which contains()
        // would falsely report the click as outside the filter form.
        document.addEventListener('click', function (event) {
            flushPendingForms(function (form) {
                return !form.contains(event.target);
            });
        }, true);

        document.addEventListener('focusin', function (event) {
            flushPendingForms(function (form) {
                return !form.contains(event.target);
            });
        });

        // Capture phase: check the panel state before the toggle collapses it.
        document.addEventListener('click', function (event) {
            var toggle = event.target && event.target.closest
                ? event.target.closest('[data-gp-filter-toggle]')
                : null;

            if (!toggle) {
                return;
            }

            var form = toggle.closest('form[data-gp-filter-form]');

            if (!form) {
                return;
            }

            var body = form.querySelector('[data-gp-filter-body]');
            var state = form._gpFilterState;

            if (!body || body.classList.contains('d-none') || !state || !state.pending) {
                return;
            }

            window.setTimeout(function () {
                schedulePendingFilterSubmit(form, true);
            }, 0);
        }, true);
    }

    function initFilterAutoSubmit() {
        document.querySelectorAll('form[data-gp-filter-form]').forEach(function (form) {
            if (form.dataset.gpFilterAutoInitialized === '1') {
                return;
            }

            form.dataset.gpFilterAutoInitialized = '1';

            var state = getFilterFormState(form);

            var handleFilterChange = function (target) {
                if (!target || target === form) {
                    return;
                }

                // Sort and grouping radios submit immediately via initSortFilters().
                if (target.closest && target.closest('[data-gp-sort-filter]')) {
                    return;
                }

                if (target.closest && target.closest('.dropdown-menu')) {
                    var dropdown = target.closest('.dropdown');

                    if (dropdown) {
                        dropdown.dataset.gpFilterDirty = '1';
                    }

                    markFilterPending(form, false);
                    return;
                }

                if (!target.matches || !target.matches('input, select, textarea')) {
                    return;
                }

                markFilterPending(form, false);

                var type = (target.getAttribute('type') || '').toLowerCase();

                if (target.tagName === 'SELECT' || type === 'date') {
                    submitFilterForm(form);
                    return;
                }

                if (target.tagName === 'INPUT' && (type === 'checkbox' || type === 'radio')) {
                    submitFilterForm(form);
                    return;
                }

                schedulePendingFilterSubmit(form);
            };

            form.addEventListener('change', function (event) {
                handleFilterChange(event.target);
            });

            form.addEventListener('input', function (event) {
                var target = event.target;

                if (!target || target.closest('.dropdown-menu')) {
                    return;
                }

                if (!target.matches || !target.matches('input, textarea')) {
                    return;
                }

                var type = (target.getAttribute('type') || 'text').toLowerCase();

                if (type === 'checkbox' || type === 'radio' || type === 'hidden') {
                    return;
                }

                markFilterPending(form, false);
            });

            // HumHub turns selects into Select2 widgets, which trigger a jQuery
            // change event that does not reach native change listeners.
            if (window.jQuery) {
                window.jQuery(form).on('change', function (event) {
                    if (event.originalEvent || event.target === form) {
                        return;
                    }

                    handleFilterChange(event.target);
                });
            }

            form.querySelectorAll('.dropdown').forEach(function (dropdown) {
                dropdown.addEventListener('show.bs.dropdown', function () {
                    if (state.submitTimer) {
                        window.clearTimeout(state.submitTimer);
                        state.submitTimer = 0;
                    }
                });

                dropdown.addEventListener('hidden.bs.dropdown', function () {
                    if (dropdown.dataset.gpFilterDirty === '1') {
                        delete dropdown.dataset.gpFilterDirty;
                        markFilterPending(form, false);
                    }

                    if (state.pending && !state.pendingReset) {
                        schedulePendingFilterSubmit(form);
                    }
                });
            });

            form.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') {
                    return;
                }

                var target = event.target;

                if (!target || (target.closest && target.closest('.dropdown-menu'))) {
                    return;
                }

                if (!/^(INPUT|SELECT)$/.test(target.tagName)) {
                    return;
                }

                var type = (target.getAttribute('type') || '').toLowerCase();

                if (type === 'checkbox' || type === 'radio' || type === 'button' || type === 'submit') {
                    return;
                }

                event.preventDefault();
                markFilterPending(form, false);
                submitFilterForm(form);
            });

            form.addEventListener('focusout', function () {
                window.setTimeout(function () {
                    if (!state.pending || form.dataset.gallerySubmitting === '1') {
                        return;
                    }

                    var active = document.activeElement;

                    if (active && form.contains(active)) {
                        return;
                    }

                    if (state.pendingReset && Date.now() - state.resetAt < 300) {
                        return;
                    }

                    schedulePendingFilterSubmit(form, true);
                }, 0);
            });

            form.addEventListener('click', function (event) {
                var reset = event.target && event.target.closest
                    ? event.target.closest('[data-gp-filter-reset]')
                    : null;

                if (!reset) {
                    return;
                }

                event.preventDefault();
                resetFilterForm(form);
            });
        });

        bindFilterGlobalListeners();
    }

    function initFilterToggle() {
        var toggle = document.querySelector('[data-gp-filter-toggle]');
        var body = document.querySelector('[data-gp-filter-body]');

        if (!toggle || !body || toggle.dataset.galleryFilterInitialized === '1') {
            return;
        }

        toggle.dataset.galleryFilterInitialized = '1';

        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            var collapsed = body.classList.toggle('d-none');
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
    }

    function initGalleryViewToggle() {
        var list = document.querySelector('#gallery-plus-list');
        var buttons = document.querySelectorAll('[data-gp-view-toggle]');

        if (!list || !buttons.length) {
            return;
        }

        var storageKey = 'galleryPlusView';

        var applyView = function (view) {
            var isList = view === 'list';

            list.classList.toggle('gallery-plus-list--list', isList);

            buttons.forEach(function (button) {
                var active = button.getAttribute('data-gp-view-toggle') === view;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        };

        var storedView = null;

        try {
            storedView = window.localStorage.getItem(storageKey);
        } catch (error) {
            storedView = null;
        }

        applyView(storedView === 'list' ? 'list' : 'grid');

        buttons.forEach(function (button) {
            if (button.dataset.galleryViewInitialized === '1') {
                return;
            }

            button.dataset.galleryViewInitialized = '1';
            button.addEventListener('click', function () {
                var view = button.getAttribute('data-gp-view-toggle') === 'list' ? 'list' : 'grid';

                applyView(view);

                try {
                    window.localStorage.setItem(storageKey, view);
                } catch (error) {
                    // Ignore unavailable storage.
                }
            });
        });
    }

    function initSortFilters() {
        document.querySelectorAll('[data-gp-sort-filter]').forEach(function (filter) {
            if (filter.dataset.gpSortFilterInitialized === '1') {
                return;
            }

            filter.dataset.gpSortFilterInitialized = '1';

            var button = filter.querySelector('.dropdown-toggle');
            var buttonLabel = filter.querySelector('.gp-sort-filter__label');
            var baseLabel = filter.getAttribute('data-gp-sort-filter-label') || '';
            var radios = Array.prototype.slice.call(
                filter.querySelectorAll('input[type="radio"]')
            );

            var update = function () {
                var selected = radios.find(function (radio) {
                    return radio.checked;
                });

                if (!selected) {
                    return;
                }

                var option = selected.closest('.gp-member-filter__option');
                var optionLabel = option ? option.querySelector('span') : null;
                var text = optionLabel ? optionLabel.textContent.trim() : selected.value;

                if (buttonLabel) {
                    buttonLabel.textContent = text;
                }

                if (button) {
                    var ariaLabel = baseLabel + (text !== '' ? ' : ' + text : '');
                    button.setAttribute('aria-label', ariaLabel);
                    button.title = ariaLabel;
                }
            };

            radios.forEach(function (radio) {
                radio.addEventListener('change', function () {
                    update();

                    if (radio.checked && radio.form) {
                        markFilterPending(radio.form, false);
                        submitFilterForm(radio.form);
                    }
                });
            });

            filter._gpUpdateLabel = update;
            update();
        });
    }

    var activeCommentLink = null;

    function initCommentCounts() {
        var view = document.querySelector('[data-gp-comment-count-url]');

        if (!view) {
            return;
        }

        if (view.dataset.gpCommentCountInitialized !== '1') {
            view.dataset.gpCommentCountInitialized = '1';

            view.addEventListener('click', function (event) {
                var link = event.target.closest('a[data-action-click="ui.modal.load"]');

                if (!link || !view.contains(link)) {
                    return;
                }

                var url = link.getAttribute('data-action-url') || '';

                if (url.indexOf('/comment/comment/show') === -1) {
                    return;
                }

                activeCommentLink = link;
            });
        }

        if (window.galleryPlusCommentCountBound === true) {
            return;
        }

        window.galleryPlusCommentCountBound = true;

        var updateActiveLink = function () {
            if (!activeCommentLink) {
                return;
            }

            var link = activeCommentLink;
            activeCommentLink = null;

            var container = link.closest('[data-gp-comment-count-url]');

            if (!container) {
                return;
            }

            var countUrl = container.getAttribute('data-gp-comment-count-url') || '';
            var contentId = getCommentContentId(link);

            if (!countUrl || !contentId) {
                return;
            }

            var separator = countUrl.indexOf('?') === -1 ? '?' : '&';

            fetch(countUrl + separator + 'contentId=' + encodeURIComponent(contentId), {
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Unable to load comment count');
                    }

                    return response.json();
                })
                .then(function (data) {
                    updateCommentLink(link, data.count);
                })
                .catch(function (error) {
                    console.error(error);
                });
        };

        if (window.jQuery) {
            window.jQuery(document).on('hidden.bs.modal.galleryPlusCommentCount', updateActiveLink);
        } else {
            document.addEventListener('hidden.bs.modal', updateActiveLink);
        }
    }

    function getCommentContentId(link) {
        try {
            var url = new URL(link.getAttribute('data-action-url') || '', window.location.href);
            return url.searchParams.get('contentId') || '';
        } catch (exception) {
            return '';
        }
    }

    function updateCommentLink(link, count) {
        if (!link || count === undefined || count === null) {
            return;
        }

        var text = link.textContent.replace(/\s+/g, ' ').trim();
        var label = text.replace(/\s*\(\d+\)\s*$/, '').trim();

        link.textContent = label + ' (' + parseInt(count, 10) + ')';
    }

    function initMemberFilters() {
        document.querySelectorAll('[data-gp-member-filter]').forEach(function (filter) {
            if (filter.dataset.gpMemberFilterInitialized === '1') {
                return;
            }

            filter.dataset.gpMemberFilterInitialized = '1';

            var label = filter.querySelector('[data-gp-member-filter-label]');
            var emptyLabel = filter.getAttribute('data-gp-member-filter-empty') || '';
            var boxes = Array.prototype.slice.call(
                filter.querySelectorAll('input[type="checkbox"]')
            );

            var update = function () {
                var count = 0;

                boxes.forEach(function (box) {
                    if (box.checked) {
                        count++;
                    }
                });

                if (label) {
                    label.textContent = emptyLabel + (count > 0 ? ' (' + count + ')' : '');
                }
            };

            boxes.forEach(function (box) {
                box.addEventListener('change', update);
            });

            filter._gpUpdateLabel = update;
            update();
        });
    }

    function initTypeFilters() {
        document.querySelectorAll('[data-gp-type-filter]').forEach(function (filter) {
            if (filter.dataset.gpTypeFilterInitialized === '1') {
                return;
            }

            filter.dataset.gpTypeFilterInitialized = '1';

            var button = filter.querySelector('.dropdown-toggle');
            var buttonLabel = button ? button.querySelector('span:not(.gp-type-icon)') : null;
            var baseLabel = filter.getAttribute('data-gp-type-filter-label') || '';
            var radios = Array.prototype.slice.call(
                filter.querySelectorAll('input[type="radio"]')
            );

            var update = function () {
                var selected = radios.find(function (radio) {
                    return radio.checked;
                });

                if (!selected) {
                    return;
                }

                var option = selected.closest('.gp-member-filter__option');
                var optionLabel = option ? option.querySelector('span') : null;
                var text = optionLabel ? optionLabel.textContent.trim() : selected.value;

                if (buttonLabel) {
                    buttonLabel.textContent = text;
                }

                if (button) {
                    var ariaLabel = baseLabel + (text !== '' ? ' : ' + text : '');
                    button.setAttribute('aria-label', ariaLabel);
                    button.title = ariaLabel;
                }
            };

            radios.forEach(function (radio) {
                radio.addEventListener('change', update);
            });

            filter._gpUpdateLabel = update;
            update();
        });
    }

    function initFilterTagInputs() {
        document.querySelectorAll('[data-gp-filter-tag]').forEach(function (root) {
            if (root.dataset.gpFilterTagInitialized === '1') {
                return;
            }

            root.dataset.gpFilterTagInitialized = '1';

            var input = root.querySelector('[data-gp-filter-tag-input]');
            var chips = root.querySelector('[data-gp-filter-tag-chips]');
            var suggestions = root.querySelector('[data-gp-filter-tag-suggestions]');
            var url = root.getAttribute('data-gp-filter-tag-suggestions-url');
            var fieldName = root.getAttribute('data-gp-filter-tag-name');

            if (!input || !chips || !suggestions || !url || !fieldName) {
                return;
            }

            var timer = null;
            var controller = null;
            var activeIndex = -1;
            var requestId = 0;

            function hideSuggestions() {
                requestId++;
                suggestions.hidden = true;
                suggestions.innerHTML = '';
                activeIndex = -1;
            }

            function hasTag(id, name) {
                var normalizedName = (name || '').trim().toLowerCase();
                var found = false;

                chips.querySelectorAll('[data-gp-filter-tag-chip]').forEach(function (chip) {
                    if ((chip.getAttribute('data-gp-filter-tag-id') || '') === String(id)
                        || (chip.getAttribute('data-gp-filter-tag-label') || '').trim().toLowerCase()
                            === normalizedName) {
                        found = true;
                    }
                });

                return found;
            }

            function addTag(id, name) {
                id = parseInt(id, 10);
                name = (name || '').trim();

                if (!id || !name || hasTag(id, name)) {
                    return;
                }

                var chip = document.createElement('span');
                chip.className = 'gp-tag-chip';
                chip.setAttribute('data-gp-filter-tag-chip', '');
                chip.setAttribute('data-gp-filter-tag-id', String(id));
                chip.setAttribute('data-gp-filter-tag-label', name);

                var label = document.createElement('span');
                label.textContent = name;

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'gp-tag-chip__remove';
                remove.setAttribute('data-gp-filter-tag-remove', '');
                remove.setAttribute('aria-label', 'Retirer ce mot-clé');
                remove.innerHTML = '&times;';

                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = fieldName;
                hidden.value = String(id);

                chip.appendChild(label);
                chip.appendChild(remove);
                chip.appendChild(hidden);
                chips.appendChild(chip);

                input.value = '';
                hideSuggestions();

                var form = root.closest('form[data-gp-filter-form]');

                if (form) {
                    markFilterPending(form, false);
                }
            }

            function renderSuggestions(results, term) {
                suggestions.innerHTML = '';
                activeIndex = -1;

                results.forEach(function (result) {
                    if (!result || parseInt(result.count, 10) <= 0 || hasTag(result.id, result.name)) {
                        return;
                    }

                    var item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'gp-tag-suggestion';
                    item.setAttribute('data-gp-filter-tag-suggestion', '');
                    item.setAttribute('data-gp-filter-tag-id', String(result.id));
                    item.setAttribute('data-gp-filter-tag-label', String(result.name));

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

                if (!suggestions.hidden && term !== '') {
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

            function selectItem(item) {
                if (!item) {
                    return;
                }

                addTag(
                    item.getAttribute('data-gp-filter-tag-id'),
                    item.getAttribute('data-gp-filter-tag-label')
                );
            }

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
                    event.preventDefault();
                    event.stopPropagation();

                    if (activeIndex >= 0 && items[activeIndex]) {
                        selectItem(items[activeIndex]);
                    }

                    return;
                }

                if (event.key === 'Escape') {
                    hideSuggestions();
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
                var item = event.target.closest('[data-gp-filter-tag-suggestion]');

                if (item) {
                    selectItem(item);
                }
            });

            chips.addEventListener('click', function (event) {
                var remove = event.target.closest('[data-gp-filter-tag-remove]');

                if (!remove) {
                    return;
                }

                event.preventDefault();

                var chip = remove.closest('[data-gp-filter-tag-chip]');

                if (chip) {
                    chip.remove();
                    hideSuggestions();

                    var form = root.closest('form[data-gp-filter-form]');

                    if (form) {
                        markFilterPending(form, false);
                    }
                }
            });
        });
    }

    function initAllImagesLoadMore() {
        document.querySelectorAll('[data-gp-all-images]').forEach(function (container) {
            if (container.dataset.gpAllImagesInitialized === '1') {
                return;
            }

            container.dataset.gpAllImagesInitialized = '1';

            var button = container.querySelector('[data-gp-all-images-more]');
            var rows = container.querySelector('[data-gp-grid-rows]');
            var listUrl = container.getAttribute('data-list-url') || '';

            if (!button || !rows || listUrl === '') {
                return;
            }

            var loading = false;
            var hasMore = function () {
                return container.getAttribute('data-has-more') === '1';
            };

            var loadMore = function () {
                if (loading || !hasMore()) {
                    return;
                }

                loading = true;
                button.disabled = true;

                var offset = parseInt(container.getAttribute('data-next-offset') || '0', 10);
                var url = new URL(listUrl, window.location.origin);
                var params = new URLSearchParams(window.location.search);
                params.set('offset', offset);
                params.set(
                    'lastGroupValue',
                    container.getAttribute('data-last-group-value')
                        || container.getAttribute('data-last-author-id')
                        || '0'
                );
                url.search = params.toString();

                fetch(url.toString(), {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('Unable to load images');
                        }
                        return response.json();
                    })
                    .then(function (data) {
                        if (data.html) {
                            rows.insertAdjacentHTML('beforeend', data.html);
                        }

                        container.setAttribute('data-next-offset', String(data.nextOffset || offset));
                        container.setAttribute('data-has-more', data.hasMore ? '1' : '0');
                        container.setAttribute(
                            'data-last-group-value',
                            String(data.lastGroupValue ?? data.lastAuthorId ?? 0)
                        );

                        if (!data.hasMore && button.parentNode) {
                            button.parentNode.removeChild(button);
                        }
                    })
                    .catch(function (error) {
                        console.error(error);
                        button.disabled = false;
                    })
                    .finally(function () {
                        loading = false;

                        if (hasMore() && button.isConnected) {
                            button.disabled = false;
                        }
                    });
            };

            button.addEventListener('click', loadMore);
        });
    }

    function initInfiniteScroll(list) {
        if (list.dataset.owner === '1') {
            return;
        }

        var sentinel = list.querySelector('[data-gallery-sentinel]');
        var loadMoreButton = list.querySelector('[data-gallery-load-more]');
        var loading = false;

        if (!sentinel) {
            return;
        }

        function hasMore() {
            return list.dataset.hasMore === '1';
        }

        function loadMore() {
            if (loading || !hasMore()) {
                return;
            }

            loading = true;
            if (loadMoreButton) {
                loadMoreButton.disabled = true;
            }

            var offset = parseInt(list.dataset.nextOffset || '0', 10);
            var url = new URL(list.dataset.listUrl, window.location.origin);
            var params = new URLSearchParams(window.location.search);
            params.set('offset', offset);
            params.set('lastGroupValue', list.dataset.lastGroupValue || list.dataset.lastAuthorId || '0');
            url.search = params.toString();

            fetch(url.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Unable to load galleries');
                    }
                    return response.json();
                })
                .then(function (data) {
                    var rows = list.querySelector('[data-gp-grid-rows]');

                    if (data.html) {
                        if (rows) {
                            rows.insertAdjacentHTML('beforeend', data.html);
                        } else {
                            sentinel.insertAdjacentHTML('beforebegin', data.html);
                        }
                    }

                    var grid = rows ? rows.closest('[data-gp-grid]') : null;
                    if (grid && window.GalleryPlus && window.GalleryPlus.ImageGrid) {
                        window.GalleryPlus.ImageGrid.syncEmptyState(grid);
                    }

                    list.dataset.nextOffset = String(data.nextOffset || offset);
                    list.dataset.hasMore = data.hasMore ? '1' : '0';
                    list.dataset.lastGroupValue = String(data.lastGroupValue ?? data.lastAuthorId ?? 0);

                    if (!data.hasMore) {
                        sentinel.remove();
                    }
                })
                .catch(function (error) {
                    console.error(error);
                    if (loadMoreButton) {
                        loadMoreButton.disabled = false;
                    }
                })
                .finally(function () {
                    loading = false;
                    if (loadMoreButton && hasMore()) {
                        loadMoreButton.disabled = false;
                    }
                });
        }

        if (loadMoreButton) {
            loadMoreButton.addEventListener('click', loadMore);
        }

        if (window.IntersectionObserver) {
            var observer = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting) {
                    loadMore();
                }
            }, { rootMargin: '400px 0px' });

            observer.observe(sentinel);
        }
    }

    GalleryPlus.registerInitializer(function () {
        initFilterToggle();
        initFilterAutoSubmit();
        initGalleryViewToggle();
        initSortFilters();
        initCommentCounts();
        initMemberFilters();
        initTypeFilters();
        initFilterTagInputs();
        initAllImagesLoadMore();

        var list = document.querySelector('#gallery-plus-list');
        if (!list || list.dataset.galleryPlusInitialized === '1') {
            return;
        }
        list.dataset.galleryPlusInitialized = '1';
        initInfiniteScroll(list);
    });
}(window, document));