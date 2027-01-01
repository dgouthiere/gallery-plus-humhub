humhub.module('gallery_plus.tagMerge', function (module, require, $) {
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

    function init() {
        $(document)
            .off('change.gallery_plusTagMerge', '[data-gp-tag-merge]')
            .on('change.gallery_plusTagMerge', '[data-gp-tag-merge]', function (event) {
                var root = this;

                if (event.target.matches('[data-gp-tag-merge-select], [data-gp-tag-merge-confirm]')) {
                    update(root);
                }
            });
    }

    module.export({
        init: init,
        initOnPjaxLoad: true
    });

    init();
});
