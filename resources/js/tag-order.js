(function (window, document, $) {
    'use strict';

    if (!$ || !$.fn || !$.fn.sortable) {
        return;
    }

    function init() {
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

            $tbody.sortable({
                handle: '.gp-tag-drag-handle',
                items: '> tr.gp-tag-row',
                axis: 'y',
                cursor: 'grabbing',
                opacity: 0.9,
                placeholder: 'gp-tag-row-placeholder',
                forcePlaceholderSize: true,
                start: function () {
                    $('body').addClass('gp-tag-sorting');
                },
                stop: function () {
                    $('body').removeClass('gp-tag-sorting');
                },
                update: function () {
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

                    $.ajax({
                        url: url,
                        type: 'POST',
                        dataType: 'json',
                        data: data
                    }).done(function (response) {
                        if (!response || !response.success) {
                            window.location.reload();
                        }
                    }).fail(function () {
                        window.location.reload();
                    });
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    $(document).on('pjax:success', init);
}(window, document, window.jQuery));
