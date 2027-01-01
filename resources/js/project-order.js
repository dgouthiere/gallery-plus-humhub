humhub.module('gallery_plus.projectOrder', function (module, require, $) {
    'use strict';

    var client = require('client');

    function init() {
        var sortable = window.GalleryPlus && window.GalleryPlus.Sortable;

        if (!sortable || typeof sortable.init !== 'function') {
            return;
        }

        $('[data-gp-project-order]').each(function () {
            var $wrapper = $(this);

            if ($wrapper.data('gpProjectOrderInitialized')) {
                return;
            }

            var $tbody = $wrapper.find('table > tbody').first();

            if (!$tbody.length) {
                return;
            }

            var url = $wrapper.attr('data-gp-project-order-url') || '';
            var csrf = $wrapper.attr('data-gp-project-csrf') || '';
            var csrfParam = $wrapper.attr('data-gp-project-csrf-param') || '_csrf';

            if (!url) {
                return;
            }

            $wrapper.data('gpProjectOrderInitialized', true);

            sortable.init({
                container: $tbody[0],
                itemSelector: 'tr.gp-project-row',
                handleSelector: '.gp-tag-drag-handle',
                axis: 'y',
                visual: 'clone',
                liveReorder: true,
                cloneClass: 'ui-sortable-helper',
                bodyClass: 'gp-tag-sorting',
                autoScroll: true,
                onReorder: function () {
                    var ids = [];

                    $tbody.find('> tr.gp-project-row').each(function () {
                        var id = parseInt(this.getAttribute('data-project-id'), 10);

                        if (id > 0) {
                            ids.push(id);
                        }
                    });

                    var data = { order: ids };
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
