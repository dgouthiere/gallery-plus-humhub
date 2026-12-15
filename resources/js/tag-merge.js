(function (window, document) {
    'use strict';

    function update(root) {
        var select = root.querySelector('[data-gp-tag-merge-select]');
        var confirm = root.querySelector('[data-gp-tag-merge-confirm]');
        var form = root.closest('form');
        var submit = (form && form.querySelector('[data-gp-tag-merge-submit]'))
            || document.querySelector('[data-gp-tag-merge-submit]');

        if (!select || !submit) {
            return;
        }

        submit.disabled = select.value === '' || !(confirm && confirm.checked);
    }

    document.addEventListener('change', function (event) {
        var root = event.target.closest('[data-gp-tag-merge]');

        if (!root) {
            return;
        }

        if (event.target.matches('[data-gp-tag-merge-select], [data-gp-tag-merge-confirm]')) {
            update(root);
        }
    });
}(window, document));
