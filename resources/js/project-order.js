(function (window, document, $) {
    'use strict';

    if (!$ || !$.fn || !$.fn.sortable) {
        return;
    }

    function init() {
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

            $tbody.sortable({
                handle: '.gp-tag-drag-handle',
                items: '> tr.gp-project-row',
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

                    $tbody.find('> tr.gp-project-row').each(function () {
                        var id = parseInt(this.getAttribute('data-project-id'), 10);

                        if (id > 0) {
                            ids.push(id);
                        }
                    });

                    var data = { order: ids };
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
