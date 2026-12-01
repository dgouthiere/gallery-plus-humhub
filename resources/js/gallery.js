(function () {
    'use strict';

    function initGalleryPlus() {
        initSubmitOnce();
        initCoverUpload();

        var list = document.querySelector('#gallery-plus-list');
        if (!list || list.dataset.galleryPlusInitialized === '1') {
            return;
        }
        list.dataset.galleryPlusInitialized = '1';

        updateCardHeight(list);

        if (window.ResizeObserver) {
            new ResizeObserver(function () {
                updateCardHeight(list);
            }).observe(list);
        } else {
            window.addEventListener('resize', function () {
                updateCardHeight(list);
            });
        }

        initInfiniteScroll(list);
        initDragAndDrop(list);
    }

    function initSubmitOnce() {
        document.querySelectorAll('form[data-gallery-submit-once]').forEach(function (form) {
            if (form.dataset.gallerySubmitInitialized === '1') {
                return;
            }
            form.dataset.gallerySubmitInitialized = '1';

            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                if (form.dataset.gallerySubmitting === '1') {
                    event.preventDefault();
                    return;
                }

                form.dataset.gallerySubmitting = '1';

                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                    var label = button.dataset.loadingLabel || '…';

                    button.disabled = true;

                    if (button.tagName === 'BUTTON') {
                        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' + label;
                    } else {
                        button.value = label;
                    }
                });
            });
        });
    }

    function initCoverUpload() {
        document.querySelectorAll('[data-gallery-cover-upload]').forEach(function (wrapper) {
            if (wrapper.dataset.galleryCoverInitialized === '1') {
                return;
            }
            wrapper.dataset.galleryCoverInitialized = '1';

            var input = wrapper.querySelector('[data-gallery-cover-input]');
            var dropzone = wrapper.querySelector('[data-gallery-cover-dropzone]');
            var preview = wrapper.querySelector('[data-gallery-cover-preview]');
            var placeholder = wrapper.querySelector('[data-gallery-cover-placeholder]');
            var filename = wrapper.querySelector('[data-gallery-cover-filename]');

            if (!input || !dropzone || !preview || !placeholder || !filename) {
                return;
            }

            function showFile(file) {
                if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                    return;
                }

                if (preview.dataset.objectUrl) {
                    URL.revokeObjectURL(preview.dataset.objectUrl);
                }

                var objectUrl = URL.createObjectURL(file);
                preview.dataset.objectUrl = objectUrl;
                preview.src = objectUrl;
                preview.classList.remove('d-none');
                placeholder.classList.add('d-none');
                filename.textContent = file.name;
                filename.title = file.name;
            }

            input.addEventListener('change', function () {
                if (input.files && input.files[0]) {
                    showFile(input.files[0]);
                }
            });

            ['dragenter', 'dragover'].forEach(function (eventName) {
                dropzone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    dropzone.classList.add('is-dragover');
                });
            });

            ['dragleave', 'dragend'].forEach(function (eventName) {
                dropzone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    dropzone.classList.remove('is-dragover');
                });
            });

            dropzone.addEventListener('drop', function (event) {
                event.preventDefault();
                event.stopPropagation();
                dropzone.classList.remove('is-dragover');

                var files = event.dataTransfer ? event.dataTransfer.files : null;
                if (!files || !files[0]) {
                    return;
                }

                try {
                    var transfer = new DataTransfer();
                    transfer.items.add(files[0]);
                    input.files = transfer.files;
                } catch (error) {
                    console.error(error);
                    return;
                }

                showFile(files[0]);
            });

            dropzone.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    input.click();
                }
            });
        });
    }

    function updateCardHeight(list) {
        var gap = 16;
        var width = list.getBoundingClientRect().width;

        if (width <= 0) {
            return;
        }

        var hasNewButton = list.querySelector('.gallery-plus-new') !== null;
        var units = hasNewButton ? 7 : 6;
        var gaps = hasNewButton ? 4 : 3;
        var height = (width - (gaps * gap)) / units;
        height = Math.max(120, Math.min(300, height));
        list.style.setProperty('--gallery-card-h', height + 'px');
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
                    if (data.html) {
                        sentinel.insertAdjacentHTML('beforebegin', data.html);
                    }

                    list.dataset.nextOffset = String(data.nextOffset || offset);
                    list.dataset.hasMore = data.hasMore ? '1' : '0';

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

    function initDragAndDrop(list) {
        if (list.dataset.owner !== '1' || list.dataset.filtered === '1') {
            return;
        }

        var dragged = null;

        list.addEventListener('dragstart', function (event) {
            var handle = event.target.closest('.gallery-plus-card__drag');
            if (!handle) {
                return;
            }

            dragged = handle.closest('.gallery-plus-card');
            if (!dragged) {
                return;
            }

            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', dragged.dataset.galleryId || '');
            dragged.classList.add('is-dragging');
        });

        list.addEventListener('dragover', function (event) {
            if (!dragged) {
                return;
            }

            var target = event.target.closest('.gallery-plus-card');
            if (!target || target === dragged) {
                return;
            }

            event.preventDefault();

            var rect = target.getBoundingClientRect();
            var before = event.clientX < (rect.left + (rect.width / 2));

            list.insertBefore(dragged, before ? target : target.nextSibling);
        });

        list.addEventListener('drop', function (event) {
            if (!dragged) {
                return;
            }

            event.preventDefault();
            saveOrder(list);
        });

        list.addEventListener('dragend', function () {
            if (dragged) {
                dragged.classList.remove('is-dragging');
            }
            dragged = null;
        });
    }

    function saveOrder(list) {
        var cards = list.querySelectorAll('.gallery-plus-card');
        var params = new URLSearchParams();
        params.set('_csrf', list.dataset.csrf || '');

        cards.forEach(function (card, index) {
            params.append('order[' + index + ']', card.dataset.galleryId || '');
        });

        fetch(list.dataset.reorderUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: params.toString()
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Unable to save gallery order');
                }
                return response.json();
            })
            .then(function (data) {
                if (!data.success) {
                    throw new Error('Unable to save gallery order');
                }
            })
            .catch(function (error) {
                console.error(error);
                window.location.reload();
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGalleryPlus);
    } else {
        initGalleryPlus();
    }
})();
