(function (window, document) {
    'use strict';

    var GalleryPlus = window.GalleryPlus = window.GalleryPlus || {};

    function initPublicationForm() {
        var form = document.querySelector('form[data-gp-publication-form]');

        if (!form || form.dataset.gpPublicationInitialized === '1') {
            return;
        }

        form.dataset.gpPublicationInitialized = '1';

        var statusInputs = Array.prototype.slice.call(
            form.querySelectorAll('input[name="status"]')
        );
        var scopeInputs = Array.prototype.slice.call(
            form.querySelectorAll('input[name="publication_visibility"]')
        );
        var streamInput = form.querySelector('input[name="publish_to_stream"]');
        var saveButton = form.querySelector('button[type="submit"], input[type="submit"]');
        var unsavedIndicator = form.querySelector('[data-gp-publication-unsaved]');

        function checkedValue(inputs, fallback) {
            var checked = inputs.find(function (input) {
                return input.checked;
            });

            return checked ? checked.value : fallback;
        }

        var initial = {
            status: checkedValue(statusInputs, ''),
            scope: checkedValue(scopeInputs, ''),
            stream: !!(streamInput && streamInput.checked)
        };

        function syncForm() {
            var status = checkedValue(statusInputs, initial.status);
            var scope = checkedValue(scopeInputs, initial.scope);
            var stream = !!(streamInput && streamInput.checked);
            var changed = status !== initial.status
                || scope !== initial.scope
                || stream !== initial.stream;

            if (saveButton) {
                saveButton.disabled = !changed;
            }

            if (unsavedIndicator) {
                unsavedIndicator.hidden = !changed;
            }
        }

        statusInputs.concat(scopeInputs).forEach(function (input) {
            input.addEventListener('change', syncForm);
        });

        if (streamInput) {
            streamInput.addEventListener('change', syncForm);
        }

        syncForm();
    }

    GalleryPlus.registerInitializer(function () {
        initPublicationForm();
    });
}(window, document));