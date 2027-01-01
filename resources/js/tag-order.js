humhub.module('gallery_plus.tagOrder', function (module, require, $) {
    'use strict';

    var client = require('client');

    function init() {
        var sortable = window.GalleryPlus && window.GalleryPlus.Sortable;

        if (!sortable || typeof sortable.init !== 'function') {
            return;
        }

        $('[data-gp-tag-order]').each(function () {
            var $wrapper = $(this);

            if ($wrapper.data('gpTagOrderInitialized')) {
                return;
            }

            var $tbody = $wrapper.find('table > tbody').first();

            if (!$tbody.length) {
                return;
            }

            var url = $wrapper.attr('data-gp-tag-order-url') || '';
            var category = $wrapper.attr('data-gp-tag-category') || '';
            var csrf = $wrapper.attr('data-gp-tag-csrf') || '';
            var csrfParam = $wrapper.attr('data-gp-tag-csrf-param') || '_csrf';

            if (!url) {
                return;
            }

            $wrapper.data('gpTagOrderInitialized', true);

            sortable.init({
                container: $tbody[0],
                itemSelector: 'tr.gp-tag-row',
                handleSelector: '.gp-tag-drag-handle',
                axis: 'y',
                visual: 'clone',
                liveReorder: true,
                cloneClass: 'ui-sortable-helper',
                bodyClass: 'gp-tag-sorting',
                autoScroll: true,
                onReorder: function () {
                    var ids = [];

                    $tbody.find('> tr.gp-tag-row').each(function () {
                        var id = parseInt(this.getAttribute('data-tag-id'), 10);

                        if (id > 0) {
                            ids.push(id);
                        }
                    });

                    var data = {
                        order: ids,
                        category: category
                    };

                    data[csrfParam] = csrf;

                    client.post(url, {
                        data: data,
                        dataType: 'json'
                    }).then(function (response) {
                        var result = response && response.response !== undefined ? response.response : response;
                        if (!result || !result.success) {
                            window.location.reload();
                        }
                    }, function () {
                        window.location.reload();
                    });
                }
            });
        });
    }

    module.export({
        init: init,
        initOnPjaxLoad: true
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
});
