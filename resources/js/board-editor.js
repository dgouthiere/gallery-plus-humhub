(function (window, document) {
    'use strict';

    if (!window.fabric || !window.Cropper) {
        return;
    }

    var fabric = window.fabric;
    var DEFAULT_TEXT_COLOR = '#212529';

    fabric.perfLimitSizeTotal = 16 * 1024 * 1024;
    fabric.maxCacheSideLimit = 8192;

    if (fabric.IText && !fabric.IText.prototype.__gpEditingBorder) {
        var gpOriginalRenderCursorOrSelection = fabric.IText.prototype.renderCursorOrSelection;

        fabric.IText.prototype.renderCursorOrSelection = function () {
            gpOriginalRenderCursorOrSelection.apply(this, arguments);

            if (!this.isEditing || !this.canvas || !this.canvas.contextTop) {
                return;
            }

            var context = this.canvas.contextTop;
            var previousBorderColor = this.borderColor;

            this.borderColor = (this._savedProps && this._savedProps.borderColor)
                || fabric.Object.prototype.borderColor
                || '#0d6efd';

            try {
                this.canvas._renderControls(context, {
                    hasBorders: true,
                    hasControls: false
                });
            } catch (error) {
                // Ignore border rendering issues while editing.
            }

            this.borderColor = previousBorderColor;
        };

        fabric.IText.prototype.__gpEditingBorder = true;
    }

    function initBoard(container) {
        if (!container || container.dataset.gpBoardInitialized === '1') {
            return;
        }

        container.dataset.gpBoardInitialized = '1';

        var imageData = [];

        try {
            imageData = JSON.parse(container.dataset.gpBoardImages || '[]');
        } catch (error) {
            imageData = [];
        }

        var imageMap = {};
        imageData.forEach(function (image) {
            imageMap[String(image.id)] = image;
        });

        var storedLayout = null;

        try {
            storedLayout = JSON.parse(container.dataset.gpBoardLayout || 'null');
        } catch (error) {
            storedLayout = null;
        }

        var saveUrl = container.dataset.gpBoardSaveUrl || '';
        var resetUrl = container.dataset.gpBoardResetUrl || '';
        var csrf = container.dataset.gpBoardCsrf || '';
        var csrfParam = container.dataset.gpBoardCsrfParam || '_csrf';
        var formatKeepTitle = container.dataset.gpBoardFormatKeepTitle || 'Nouveau format';
        var formatKeepBody = container.dataset.gpBoardFormatKeepBody || 'Nouveau format : {format}. Conserver ce format ?';
        var formatKeepOk = container.dataset.gpBoardFormatKeepOk || 'Conserver';
        var formatRevertText = container.dataset.gpBoardFormatRevert || 'Revenir à l’ancien format';
        var resetConfirmTitle = container.dataset.gpBoardResetConfirmTitle || 'Réinitialiser la planche';
        var resetConfirmBody = container.dataset.gpBoardResetConfirmBody || 'La composition enregistrée sera effacée. Continuer ?';
        var resetConfirmOk = container.dataset.gpBoardResetConfirmOk || 'Réinitialiser';
        var confirmCancelText = container.dataset.gpBoardConfirmCancel || 'Annuler';
        var canvasElement = container.querySelector('#gp-board-canvas');
        var canvasWrap = container.querySelector('[data-gp-board-canvas-wrap]');
        var canvasStage = container.querySelector('[data-gp-board-canvas-stage]');
        var canvasSheet = container.querySelector('[data-gp-board-sheet]');
        var gridButton = container.querySelector('[data-gp-board-grid]');
        var snapButton = container.querySelector('[data-gp-board-snap-toggle]');
        var thumbs = container.querySelector('[data-gp-board-thumbs]');
        var presetSelect = container.querySelector('[data-gp-board-preset]');
        var widthInput = container.querySelector('[data-gp-board-width]');
        var heightInput = container.querySelector('[data-gp-board-height]');
        var dpiInput = container.querySelector('[data-gp-board-dpi]');
        var applyFormatButton = container.querySelector('[data-gp-board-apply-format]');
        var undoButton = container.querySelector('[data-gp-board-undo]');
        var redoButton = container.querySelector('[data-gp-board-redo]');
        var newButton = container.querySelector('[data-gp-board-new]');
        var saveButton = container.querySelector('[data-gp-board-save]');
        var saveSpinner = container.querySelector('[data-gp-board-save-spinner]');
        var exportUrl = container.dataset.gpBoardExportUrl || '';
        var exportButton = container.querySelector('[data-gp-board-export]');
        var exportSpinner = container.querySelector('[data-gp-board-export-spinner]');
        var addTextButton = container.querySelector('[data-gp-board-add-text]');
        var backLink = container.querySelector('[data-gp-board-back]');
        var textTools = container.querySelector('[data-gp-board-text-tools]');
        var fontSelect = container.querySelector('[data-gp-board-font]');
        var fontSizeInput = container.querySelector('[data-gp-board-font-size]');
        var textColorInput = container.querySelector('[data-gp-board-text-color]');
        var boldButton = container.querySelector('[data-gp-board-bold]');
        var italicButton = container.querySelector('[data-gp-board-italic]');
        var alignButtons = container.querySelectorAll('[data-gp-board-align]');
        var messageBox = container.querySelector('[data-gp-board-message]');
        var loadingOverlay = container.querySelector('[data-gp-board-loading]');
        var cropOverlay = container.querySelector('[data-gp-board-crop-overlay]');
        var cropImage = container.querySelector('[data-gp-board-crop-image]');
        var cropApplyButton = container.querySelector('[data-gp-board-crop-apply]');
        var cropCancelButtons = container.querySelectorAll(
            '[data-gp-board-crop-cancel], [data-gp-board-crop-close]'
        );
        var cropRatioButtons = container.querySelectorAll('[data-gp-board-crop-ratio]');
        var selectionTools = container.querySelector('[data-gp-board-selection-tools]');
        var objectCropButton = container.querySelector('[data-gp-board-object-crop]');

        if (!canvasElement || !canvasWrap || !presetSelect) {
            return;
        }

        var textFonts = fontSelect
            ? Array.prototype.map.call(fontSelect.options, function (option) {
                return option.value;
            }).filter(function (value) {
                return !!value;
            })
            : [];

        if (!textFonts.length) {
            textFonts = ['Arial'];
        }

        function setFontSelectValue(fontFamily) {
            if (!fontSelect) {
                return;
            }

            var legacy = fontSelect.querySelector('[data-gp-font-extra]');

            if (legacy && legacy.parentNode) {
                legacy.parentNode.removeChild(legacy);
            }

            if (!fontFamily) {
                fontSelect.value = '';
                return;
            }

            if (textFonts.indexOf(fontFamily) === -1) {
                var option = document.createElement('option');
                option.value = fontFamily;
                option.textContent = String(fontFamily).split(',')[0].trim();
                option.setAttribute('data-gp-font-extra', '1');
                fontSelect.insertBefore(option, fontSelect.firstChild);
            }

            fontSelect.value = fontFamily;
        }

        var textToolsSize = {width: 0, height: 0};
        var objectToolsSize = {width: 0, height: 0};
        var wrapOffset = {left: 0, top: 0};
        var containerSize = {width: 0, height: 0};
        var spacePressed = false;
        var shiftPressed = false;
        var shiftMarqueeBase = null;
        var shiftMarqueeActive = false;
        var shiftMarqueeStart = null;
        var shiftMarqueePointer = null;
        var shiftMarqueeOverlay = null;

        function updateWrapOffset() {
            if (!container || !canvasWrap) {
                return;
            }

            var containerRect = container.getBoundingClientRect();
            var wrapRect = canvasWrap.getBoundingClientRect();
            wrapOffset.left = wrapRect.left - containerRect.left;
            wrapOffset.top = wrapRect.top - containerRect.top;
            containerSize.width = container.clientWidth;
            containerSize.height = container.clientHeight;
            textToolsSize.width = 0;
            textToolsSize.height = 0;
            objectToolsSize.width = 0;
            objectToolsSize.height = 0;
        }

        if (textTools && canvasWrap) {
            container.appendChild(textTools);
            textTools.classList.add('gp-board__text-tools--floating');
        }

        var format = {
            widthCm: storedLayout && storedLayout.widthCm ? Number(storedLayout.widthCm) : 36,
            heightCm: storedLayout && storedLayout.heightCm ? Number(storedLayout.heightCm) : 24,
            dpi: storedLayout && storedLayout.dpi ? Number(storedLayout.dpi) : 300,
            canvasWidth: storedLayout && storedLayout.canvasWidth ? Number(storedLayout.canvasWidth) : null,
            canvasHeight: storedLayout && storedLayout.canvasHeight ? Number(storedLayout.canvasHeight) : null,
            preset: storedLayout && storedLayout.preset ? String(storedLayout.preset) : null
        };

        var canvas = null;
        var history = [];
        var historyIndex = -1;
        var isRestoring = false;
        var loadToken = 0;
        var guideLines = [];
        var snapThreshold = 6;
        var snapEnabled = true;
        var gridVisible = false;
        var viewScale = 1;
        var viewX = 0;
        var viewY = 0;
        var fitScale = 1;
        var panState = null;
        var draggedImageId = null;
        var cropImageObject = null;
        var cropper = null;
        var messageTimer = null;
        var cropLoadToken = 0;
        var resizeRaf = null;
        var baseWidth = 0;
        var baseHeight = 0;
        var padLeft = 0;
        var padTop = 0;
        var padRight = 0;
        var padBottom = 0;
        var renderScale = 1;
        var renderScaleTimer = null;
        var imageLevelTimer = null;
        var workspaceCoverageTimer = null;
        var formatApplyTimer = null;
        var panRaf = null;
        var stageMetrics = {width: 0, height: 0, grid: 0};
        var formatDecisionActive = false;
        var formatDecisionCard = null;
        var textDefaults = {
            fontFamily: textFonts[0],
            fontSize: 32,
            fill: DEFAULT_TEXT_COLOR,
            fontWeight: 'normal',
            fontStyle: 'normal',
            textAlign: 'left'
        };

        widthInput.value = String(format.widthCm);
        heightInput.value = String(format.heightCm);

        function cmToPx(cm, dpi) {
            return Math.round((cm / 2.54) * dpi);
        }

        function isTextObject(object) {
            return !!object
                && (object.type === 'textbox'
                    || object.type === 'i-text'
                    || object.type === 'text');
        }

        function isAlignableObject(object) {
            return !!object && (object.type === 'image'
                || object.type === 'activeSelection'
                || isTextObject(object));
        }

        function alignmentExcludedObjects(target) {
            if (!target) {
                return [];
            }

            if (target.type === 'activeSelection' && typeof target.getObjects === 'function') {
                return target.getObjects();
            }

            return [target];
        }

        function clampNumber(value, min, max, fallback) {
            var number = Number(value);

            if (!isFinite(number)) {
                return fallback;
            }

            return Math.min(max, Math.max(min, number));
        }

        function textColorValue(value) {
            if (typeof value === 'string') {
                if (/^#[0-9a-f]{6}$/i.test(value)) {
                    return value;
                }

                if (/^#[0-9a-f]{3}$/i.test(value)) {
                    return '#' + value[1] + value[1] + value[2] + value[2] + value[3] + value[3];
                }
            }

            return DEFAULT_TEXT_COLOR;
        }

        function boardWidth() {
            return baseWidth || (canvas ? canvas.getWidth() : 1);
        }

        function boardHeight() {
            return baseHeight || (canvas ? canvas.getHeight() : 1);
        }

        function deviceRatio() {
            return Math.max(1, Number(window.devicePixelRatio) || 1);
        }

        function computeCanvasSize(widthCm, heightCm) {
            var area = availableCanvasArea();
            var width = area.width;
            var height = width * (heightCm / widthCm);

            if (height > area.height) {
                height = area.height;
                width = height * (widthCm / heightCm);
            }

            return {
                width: Math.max(200, Math.round(width)),
                height: Math.max(200, Math.round(height))
            };
        }

        function availableCanvasArea() {
            return {
                width: Math.max(200, Math.floor(canvasWrap.clientWidth - 32)),
                height: Math.max(200, Math.floor(canvasWrap.clientHeight - 32))
            };
        }

        function memoryBudgetBytes() {
            var gb = Number(window.navigator.deviceMemory) || 4;
            gb = Math.min(8, Math.max(1, gb));

            return Math.min(320, Math.max(96, gb * 60)) * 1024 * 1024;
        }

        function canvasPixelBudget() {
            return (memoryBudgetBytes() * 0.5) / 8;
        }

        function viewWidth() {
            return Math.max(1, baseWidth + padLeft + padRight);
        }

        function viewHeight() {
            return Math.max(1, baseHeight + padTop + padBottom);
        }

        function boardScreenX(x) {
            return viewX + (padLeft + x) * viewScale;
        }

        function boardScreenY(y) {
            return viewY + (padTop + y) * viewScale;
        }

        function defaultOverflowPad() {
            return Math.round(Math.min(320, Math.max(120, Math.min(baseWidth, baseHeight) * 0.2)));
        }

        function workspacePadMinimum() {
            if (!canvasWrap || !baseWidth || !baseHeight) {
                return {x: 0, y: 0};
            }

            var scale = Math.max(0.05, viewScale);
            var neededWidth = canvasWrap.clientWidth / scale;
            var neededHeight = canvasWrap.clientHeight / scale;

            return {
                x: Math.max(0, Math.ceil(neededWidth - baseWidth)),
                y: Math.max(0, Math.ceil(neededHeight - baseHeight))
            };
        }

        function resetOverflowPads() {
            var pad = defaultOverflowPad();
            padLeft = pad;
            padTop = pad;
            padRight = pad;
            padBottom = pad;
        }

        function updateOverflowPads() {
            if (!canvas || !baseWidth) {
                return false;
            }

            var margin = defaultOverflowPad();
            var workspace = workspacePadMinimum();
            var limit = Math.round(Math.max(baseWidth, baseHeight) * 1.5);
            var minX = 0;
            var minY = 0;
            var maxX = baseWidth;
            var maxY = baseHeight;

            canvas.getObjects().forEach(function (object) {
                if (object.gpGuide) {
                    return;
                }

                var rect = object.getBoundingRect(true, true);
                minX = Math.min(minX, rect.left);
                minY = Math.min(minY, rect.top);
                maxX = Math.max(maxX, rect.left + rect.width);
                maxY = Math.max(maxY, rect.top + rect.height);
            });

            // La surface du canvas doit toujours couvrir toute la zone de travail
            // visible : sinon les objets sont coupés au bord de `upper-canvas`.
            var nextLeft = Math.max(
                workspace.x,
                Math.min(limit, Math.max(margin, Math.ceil(-minX) + margin))
            );
            var nextTop = Math.max(
                workspace.y,
                Math.min(limit, Math.max(margin, Math.ceil(-minY) + margin))
            );
            var nextRight = Math.max(
                workspace.x,
                Math.min(limit, Math.max(margin, Math.ceil(maxX - baseWidth) + margin))
            );
            var nextBottom = Math.max(
                workspace.y,
                Math.min(limit, Math.max(margin, Math.ceil(maxY - baseHeight) + margin))
            );

            if (nextLeft === padLeft
                && nextTop === padTop
                && nextRight === padRight
                && nextBottom === padBottom) {
                return false;
            }

            viewX -= (nextLeft - padLeft) * viewScale;
            viewY -= (nextTop - padTop) * viewScale;
            padLeft = nextLeft;
            padTop = nextTop;
            padRight = nextRight;
            padBottom = nextBottom;

            return true;
        }

        function refreshOverflowPads() {
            if (updateOverflowPads()) {
                applySurfaceSize();
                scheduleImageLevels(120);
            }
        }

        function maxRenderScale() {
            if (!baseWidth || !baseHeight) {
                return 1;
            }

            var width = viewWidth();
            var height = viewHeight();
            var byPixels = Math.sqrt(canvasPixelBudget() / (width * height));
            var bySide = Math.min(8192 / width, 8192 / height);

            return Math.max(0.05, Math.min(4, byPixels, bySide));
        }

        function desiredRenderScale() {
            return Math.max(0.05, Math.min(maxRenderScale(), viewScale * deviceRatio()));
        }

        function imageEntry(object) {
            if (!object || object.gpImageId === null || object.gpImageId === undefined) {
                return null;
            }

            return imageMap[String(object.gpImageId)] || null;
        }

        function entrySources(entry) {
            var levels = Array.isArray(entry && entry.sources) ? entry.sources.slice() : [];

            if (!levels.length && entry) {
                if (entry.preview) {
                    levels.push({width: Number(entry.previewWidth) || 1000, url: entry.preview});
                }

                if (entry.url) {
                    levels.push({
                        width: Number(entry.width) || Number(entry.previewWidth) || 1000,
                        url: entry.url,
                        full: true
                    });
                }
            }

            levels = levels.filter(function (level) {
                return !!level && !!level.url;
            });

            levels.sort(function (a, b) {
                return (Number(a.width) || 0) - (Number(b.width) || 0);
            });

            return levels;
        }

        function entryAspect(entry) {
            var width = Number(entry && entry.width) || Number(entry && entry.previewWidth) || 0;
            var height = Number(entry && entry.height) || Number(entry && entry.previewHeight) || 0;

            return width > 0 && height > 0 ? height / width : 1;
        }

        function levelBytes(entry, level) {
            var width = Number(level && level.width) || 0;

            if (!(width > 0)) {
                width = Number(entry && entry.width) || Number(entry && entry.previewWidth) || 240;
            }

            return width * width * entryAspect(entry) * 4;
        }

        function sourceBytes(object) {
            var width = Number(object && object.gpPreviewWidth) || Number(object && object.width) || 0;
            var height = Number(object && object.gpPreviewHeight) || Number(object && object.height) || 0;

            return Math.max(0, width * height * 4);
        }

        function imageBudgetBytes() {
            var canvasBytes = 2
                * Math.max(1, viewWidth() * renderScale)
                * Math.max(1, viewHeight() * renderScale)
                * 4;

            return Math.max(32 * 1024 * 1024, memoryBudgetBytes() - canvasBytes - 24 * 1024 * 1024);
        }

        function objectIsVisible(object) {
            if (!canvas || !canvasWrap || !object) {
                return false;
            }

            var rect = object.getBoundingRect(true, true);
            var margin = 48;
            var left = boardScreenX(rect.left);
            var top = boardScreenY(rect.top);
            var right = left + rect.width * viewScale;
            var bottom = top + rect.height * viewScale;

            return right >= -margin
                && left <= canvasWrap.clientWidth + margin
                && bottom >= -margin
                && top <= canvasWrap.clientHeight + margin;
        }

        function requiredSourceWidth(object, entry) {
            var visualWidth = Math.abs((Number(object.width) || 0) * (Number(object.scaleX) || 1));
            var devicePixels = visualWidth * Math.min(viewScale * deviceRatio(), renderScale);
            var regionWidth = Number(entry && entry.width) || 0;

            if (object.gpCrop && Number(object.gpPreviewWidth) > 0 && regionWidth > 0) {
                regionWidth = Math.abs(Number(object.gpCrop.width) || 0)
                    * regionWidth
                    / Number(object.gpPreviewWidth);
            } else if (!(regionWidth > 0)) {
                regionWidth = Number(object.gpPreviewWidth) || Number(object.width) || 0;
            }

            if (!(regionWidth > 0)) {
                regionWidth = devicePixels;
            }

            return Math.max(1, Math.min(regionWidth, devicePixels));
        }

        function chooseSourceLevel(entry, targetWidth, allowance) {
            var levels = entrySources(entry);

            if (!levels.length) {
                return null;
            }

            var fitting = levels.filter(function (level) {
                return levelBytes(entry, level) <= allowance;
            });

            if (!fitting.length) {
                return levels[0];
            }

            for (var i = 0; i < fitting.length; i++) {
                if ((Number(fitting[i].width) || 0) >= targetWidth) {
                    return fitting[i];
                }
            }

            return fitting[fitting.length - 1];
        }

        function shouldSwapSource(object, level, required, force) {
            if (!level || !level.url || object._gpSourceUrl === level.url) {
                return false;
            }

            var currentWidth = Number(object.gpPreviewWidth) || 0;
            var nextWidth = Number(level.width) || 0;

            if (!(nextWidth > 0)) {
                return false;
            }

            if (!(currentWidth > 0)) {
                return true;
            }

            var needed = required * 0.85;

            if (force && nextWidth < currentWidth) {
                return true;
            }

            if (currentWidth < needed) {
                return nextWidth > currentWidth;
            }

            return nextWidth >= needed && nextWidth < currentWidth * 0.6;
        }

        function setObjectSource(object, level, done) {
            if (!level || !level.url || object._gpSourceUrl === level.url) {
                if (typeof done === 'function') {
                    done();
                }

                return;
            }

            var token = (object._gpLoadToken || 0) + 1;
            object._gpLoadToken = token;

            var image = new Image();
            image.decoding = 'async';

            image.onload = function () {
                if (token !== object._gpLoadToken || !canvas || !canvas.contains(object)) {
                    return;
                }

                var fromWidth = Number(object.gpPreviewWidth) || Number(object.width) || 0;
                var fromHeight = Number(object.gpPreviewHeight) || Number(object.height) || 0;
                var toWidth = image.naturalWidth || image.width || 0;
                var toHeight = image.naturalHeight || image.height || 0;

                if (!(fromWidth > 0 && fromHeight > 0 && toWidth > 0 && toHeight > 0)) {
                    return;
                }

                var factorX = toWidth / fromWidth;
                var factorY = toHeight / fromHeight;
                var visualWidth = (Number(object.width) || fromWidth) * (Number(object.scaleX) || 1);
                var visualHeight = (Number(object.height) || fromHeight) * (Number(object.scaleY) || 1);
                var targetWidth = (Number(object.width) || fromWidth) * factorX;
                var targetHeight = (Number(object.height) || fromHeight) * factorY;

                object.setElement(image);
                object.set({
                    width: targetWidth,
                    height: targetHeight,
                    scaleX: visualWidth / targetWidth,
                    scaleY: visualHeight / targetHeight,
                    cropX: (Number(object.cropX) || 0) * factorX,
                    cropY: (Number(object.cropY) || 0) * factorY,
                    gpPreviewWidth: toWidth,
                    gpPreviewHeight: toHeight,
                    objectCaching: false
                });

                if (object.gpCrop) {
                    object.gpCrop = {
                        x: (Number(object.gpCrop.x) || 0) * factorX,
                        y: (Number(object.gpCrop.y) || 0) * factorY,
                        width: (Number(object.gpCrop.width) || 0) * factorX,
                        height: (Number(object.gpCrop.height) || 0) * factorY
                    };
                }

                object._gpSourceUrl = level.url;
                object.setCoords();

                if (!panState) {
                    canvas.requestRenderAll();
                }

                if (typeof done === 'function') {
                    done();
                }
            };

            image.onerror = function () {
                if (token === object._gpLoadToken) {
                    object._gpSourceUrl = null;
                }
            };

            image.src = level.url;
        }

        function refreshImageLevels() {
            if (!canvas || !baseWidth || isRestoring) {
                return;
            }

            if (canvas._currentTransform || panState) {
                scheduleImageLevels(320);
                return;
            }

            if (cropOverlay && cropOverlay.classList.contains('is-open')) {
                scheduleImageLevels(500);
                return;
            }

            var objects = canvas.getObjects().filter(function (object) {
                return object.type === 'image' && imageEntry(object);
            });

            if (!objects.length) {
                return;
            }

            var budget = imageBudgetBytes();
            var used = 0;
            var items = objects.map(function (object) {
                var entry = imageEntry(object);
                var bytes = sourceBytes(object);

                used += bytes;

                return {
                    object: object,
                    entry: entry,
                    bytes: bytes,
                    visible: objectIsVisible(object),
                    required: requiredSourceWidth(object, entry)
                };
            });

            items.sort(function (a, b) {
                if (a.visible !== b.visible) {
                    return a.visible ? -1 : 1;
                }

                return b.required - a.required;
            });

            items.forEach(function (item) {
                var object = item.object;
                var entry = item.entry;
                var currentWidth = Number(object.gpPreviewWidth) || 0;
                var overBudget = used > budget;

                if (!item.visible) {
                    var smallest = entrySources(entry)[0];

                    if (overBudget && smallest
                        && currentWidth > (Number(smallest.width) || 0) + 1) {
                        setObjectSource(object, smallest);
                        used += levelBytes(entry, smallest) - item.bytes;
                    }

                    return;
                }

                var currentBytes = sourceBytes(object);
                var available = Math.max(
                    levelBytes(entry, {width: 240}),
                    budget - (used - currentBytes)
                );
                var maxWidth = Math.sqrt(available / (4 * entryAspect(entry)));
                var target = Math.max(240, Math.min(item.required, maxWidth));
                var level = chooseSourceLevel(entry, target, available);
                var force = overBudget && levelBytes(entry, level) < currentBytes;

                if (shouldSwapSource(object, level, item.required, force)) {
                    setObjectSource(object, level);
                    used += levelBytes(entry, level) - currentBytes;
                }
            });
        }

        function scheduleRenderScale() {
            window.clearTimeout(renderScaleTimer);
            renderScaleTimer = window.setTimeout(function () {
                renderScaleTimer = null;

                if (canvas && (canvas._currentTransform || panState)) {
                    scheduleRenderScale();
                    return;
                }

                if (applyRenderScale(desiredRenderScale())) {
                    scheduleImageLevels(0);
                }
            }, 180);
        }

        function scheduleWorkspaceCoverage() {
            window.clearTimeout(workspaceCoverageTimer);
            workspaceCoverageTimer = window.setTimeout(function () {
                workspaceCoverageTimer = null;
                refreshOverflowPads();
            }, 140);
        }

        function scheduleImageLevels(delay) {
            window.clearTimeout(imageLevelTimer);
            imageLevelTimer = window.setTimeout(function () {
                imageLevelTimer = null;
                refreshImageLevels();
            }, typeof delay === 'number' ? delay : 260);
        }

        function applySurfaceSize() {
            if (!canvas) {
                return;
            }

            var maxScale = maxRenderScale();

            if (renderScale > maxScale) {
                renderScale = maxScale;
            }

            var width = Math.max(1, Math.round(viewWidth() * renderScale));
            var height = Math.max(1, Math.round(viewHeight() * renderScale));
            var translateX = Math.round(padLeft * renderScale);
            var translateY = Math.round(padTop * renderScale);

            canvas.setDimensions({width: width, height: height});
            canvas.setViewportTransform([
                renderScale, 0, 0, renderScale, translateX, translateY
            ]);
            applyViewTransform();
            canvas.requestRenderAll();
        }

        function applyRenderScale(scale) {
            if (!canvas) {
                return false;
            }

            scale = Math.max(0.05, Math.min(maxRenderScale(), Number(scale) || 1));

            if (Math.abs(scale - renderScale) < 0.001) {
                return false;
            }

            renderScale = scale;
            applySurfaceSize();

            return true;
        }

        function setBoardSize(width, height) {
            baseWidth = Math.max(200, Math.round(width));
            baseHeight = Math.max(200, Math.round(height));
            resetOverflowPads();
            renderScale = Math.max(0.05, Math.min(renderScale, maxRenderScale()));

            if (canvas) {
                applySurfaceSize();
            }
        }

        function applyViewTransform(panOnly) {            if (!canvas || !canvasStage) {
                return;
            }

            var pixelRatio = deviceRatio();
            var translateX = Math.round(viewX * pixelRatio) / pixelRatio;
            var translateY = Math.round(viewY * pixelRatio) / pixelRatio;

            if (!panOnly) {
                var backingWidth = Math.max(1, Math.round(viewWidth() * renderScale));
                var backingHeight = Math.max(1, Math.round(viewHeight() * renderScale));
                var gridSize = 40 * renderScale;

                if (stageMetrics.width !== backingWidth) {
                    canvasStage.style.width = backingWidth + 'px';
                    stageMetrics.width = backingWidth;
                }

                if (stageMetrics.height !== backingHeight) {
                    canvasStage.style.height = backingHeight + 'px';
                    stageMetrics.height = backingHeight;
                }

                if (canvasSheet) {
                    canvasSheet.style.left = Math.round(padLeft * renderScale) + 'px';
                    canvasSheet.style.top = Math.round(padTop * renderScale) + 'px';
                    canvasSheet.style.width = Math.max(1, Math.round(baseWidth * renderScale)) + 'px';
                    canvasSheet.style.height = Math.max(1, Math.round(baseHeight * renderScale)) + 'px';
                }

                if (stageMetrics.grid !== gridSize) {
                    if (canvasSheet) {
                        canvasSheet.style.backgroundSize = gridSize + 'px ' + gridSize + 'px';
                    }
                    stageMetrics.grid = gridSize;
                }

                canvas.defaultCursor = canvasCursor();
                canvas.hoverCursor = shiftPressed ? 'crosshair' : 'move';
            }

            canvasStage.style.transform = 'translate3d('
                + translateX + 'px, '
                + translateY + 'px, 0) scale('
                + (viewScale / renderScale) + ')';

            positionTextTools();
            positionObjectTools();
        }

        function clampViewToWorkspace() {
            if (!canvas || !canvasWrap) {
                return;
            }

            var boardWidth = baseWidth * viewScale;
            var boardHeight = baseHeight * viewScale;
            var wrapWidth = canvasWrap.clientWidth;
            var wrapHeight = canvasWrap.clientHeight;
            var left = viewX + padLeft * viewScale;
            var top = viewY + padTop * viewScale;

            if (boardWidth <= wrapWidth) {
                left = Math.max(0, Math.min(wrapWidth - boardWidth, left));
            } else {
                // Garde la surface du canvas au-dessus de toute la zone visible.
                left = Math.max(
                    wrapWidth - boardWidth - padRight * viewScale,
                    Math.min(padLeft * viewScale, left)
                );
            }

            if (boardHeight <= wrapHeight) {
                top = Math.max(0, Math.min(wrapHeight - boardHeight, top));
            } else {
                top = Math.max(
                    wrapHeight - boardHeight - padBottom * viewScale,
                    Math.min(padTop * viewScale, top)
                );
            }

            viewX = left - padLeft * viewScale;
            viewY = top - padTop * viewScale;
        }

        function schedulePanTransform() {
            if (panRaf !== null) {
                return;
            }

            panRaf = window.requestAnimationFrame(function () {
                panRaf = null;
                applyViewTransform(true);
            });
        }

        function endPan() {
            if (!panState) {
                return;
            }

            panState = null;

            if (panRaf !== null) {
                window.cancelAnimationFrame(panRaf);
                panRaf = null;
            }

            applyViewTransform(true);

            if (canvas) {
                canvas.skipTargetFind = spacePressed;
                canvas.selection = false;
                canvas.setCursor(canvasCursor());
                canvas.requestRenderAll();
            }

            scheduleImageLevels();
        }

        function fitCanvasDisplay(force) {
            if (!canvas || !canvasWrap || !canvasStage) {
                return;
            }

            if (!force && Math.abs(viewScale - fitScale) > 0.001) {
                return;
            }

            updateWrapOffset();

            var width = Math.max(1, canvasWrap.clientWidth);
            var height = Math.max(1, canvasWrap.clientHeight);
            var padding = 16;
            var fit = Math.min(
                1,
                (width - padding * 2) / Math.max(1, baseWidth),
                (height - padding * 2) / Math.max(1, baseHeight)
            );

            fit = Math.max(0.05, fit);
            fitScale = fit;
            viewScale = fit;
            refreshOverflowPads();
            viewX = (width - baseWidth * fit) / 2 - padLeft * fit;
            viewY = (height - baseHeight * fit) / 2 - padTop * fit;

            applyViewTransform();
            canvas.requestRenderAll();
        }

        function scheduleCanvasFit() {
            if (resizeRaf !== null) {
                return;
            }

            resizeRaf = window.requestAnimationFrame(function () {
                resizeRaf = null;
                fitCanvasDisplay();
                refreshOverflowPads();
                scheduleRenderScale();
                scheduleImageLevels();
            });
        }

        function fitBoardPageHeight() {
            if (!container || container.classList.contains('gp-board--overlay')) {
                return;
            }

            var top = Math.max(0, container.getBoundingClientRect().top);
            var height = Math.max(320, window.innerHeight - top - 48);
            container.style.height = height + 'px';
        }

        function presetOptions() {
            var result = {};

            Array.prototype.forEach.call(presetSelect.options, function (option) {
                result[option.value] = {
                    width: option.dataset.width ? Number(option.dataset.width) : null,
                    height: option.dataset.height ? Number(option.dataset.height) : null,
                    max: option.dataset.max === '1'
                };
            });

            return result;
        }

        var presets = presetOptions();

        function syncPresetFromFormat() {
            var match = null;

            if (format.preset === 'max' && !presets.max) {
                format.preset = null;
            }

            Object.keys(presets).forEach(function (key) {
                var preset = presets[key];

                if (preset.width === null || preset.height === null) {
                    return;
                }

                if (Math.abs(preset.width - format.widthCm) < 0.01
                    && Math.abs(preset.height - format.heightCm) < 0.01) {
                    match = key;
                }
            });

            presetSelect.value = match || 'custom';
        }

        function showMessage(text, success) {
            if (!messageBox) {
                return;
            }

            messageBox.textContent = text;
            messageBox.classList.remove('d-none', 'is-success', 'is-error');
            messageBox.classList.add(success ? 'is-success' : 'is-error');

            window.clearTimeout(messageTimer);
            messageTimer = window.setTimeout(function () {
                messageBox.classList.add('d-none');
            }, 6000);
        }

        function setLoading(isLoading) {
            if (loadingOverlay) {
                loadingOverlay.classList.toggle('d-none', !isLoading);
            }

            if (applyFormatButton) {
                applyFormatButton.disabled = isLoading;
            }

            if (saveButton) {
                saveButton.disabled = isLoading;
            }

            if (exportButton) {
                exportButton.disabled = isLoading;
            }

            if (addTextButton) {
                addTextButton.disabled = isLoading;
            }
        }

        function confirmAction(options) {
            var modal = null;

            try {
                modal = window.humhub && window.humhub.require
                    ? window.humhub.require('ui.modal')
                    : null;
            } catch (error) {
                modal = null;
            }

            if (modal && modal.globalConfirm && typeof modal.confirm === 'function') {
                return modal.confirm(options).then(function (confirmed) {
                    return !!confirmed;
                });
            }

            return Promise.resolve(window.confirm(options.body || ''));
        }

        function clearGuides() {
            if (!canvas || guideLines.length === 0) {
                return;
            }

            guideLines.forEach(function (line) {
                canvas.remove(line);
            });
            guideLines = [];
            canvas.requestRenderAll();
        }

        function addGuideLine(orientation, position) {
            if (!canvas) {
                return;
            }

            var line = new fabric.Line(
                orientation === 'v'
                    ? [position, 0, position, boardHeight()]
                    : [0, position, boardWidth(), position],
                {
                    stroke: '#0d6efd',
                    strokeWidth: 1,
                    strokeDashArray: [4, 4],
                    selectable: false,
                    evented: false,
                    excludeFromExport: true,
                    opacity: 0.8,
                    strokeUniform: true
                }
            );

            line.gpGuide = true;
            guideLines.push(line);
            canvas.add(line);
        }

        function findSnap(activeLines, targetLines) {
            var best = null;

            activeLines.forEach(function (activeLine) {
                targetLines.forEach(function (targetLine) {
                    var delta = targetLine - activeLine;

                    if (Math.abs(delta) <= snapThreshold
                        && (best === null || Math.abs(delta) < Math.abs(best.delta))) {
                        best = {delta: delta, line: targetLine};
                    }
                });
            });

            return best;
        }

        function collectTargetLines(excludeTarget) {
            var targetX = [0, boardWidth() / 2, boardWidth()];
            var targetY = [0, boardHeight() / 2, boardHeight()];
            var excluded = alignmentExcludedObjects(excludeTarget);

            canvas.getObjects().forEach(function (object) {
                if (excluded.indexOf(object) !== -1
                    || object.gpGuide
                    || !isAlignableObject(object)) {
                    return;
                }

                var rect = object.getBoundingRect(true, true);
                targetX.push(rect.left, rect.left + rect.width / 2, rect.left + rect.width);
                targetY.push(rect.top, rect.top + rect.height / 2, rect.top + rect.height);
            });

            return {x: targetX, y: targetY};
        }

        function snapRect(rect, excludeTarget) {
            if (!snapEnabled) {
                return {
                    deltaX: 0,
                    deltaY: 0,
                    guideX: null,
                    guideY: null,
                    hasX: false,
                    hasY: false
                };
            }

            var targets = collectTargetLines(excludeTarget);
            var activeX = [
                rect.left,
                rect.left + rect.width / 2,
                rect.left + rect.width
            ];
            var activeY = [
                rect.top,
                rect.top + rect.height / 2,
                rect.top + rect.height
            ];
            var bestX = findSnap(activeX, targets.x);
            var bestY = findSnap(activeY, targets.y);

            return {
                deltaX: bestX ? bestX.delta : 0,
                deltaY: bestY ? bestY.delta : 0,
                guideX: bestX ? bestX.line : null,
                guideY: bestY ? bestY.line : null,
                hasX: bestX !== null,
                hasY: bestY !== null
            };
        }

        function scalingSnapThreshold() {
            return Math.max(snapThreshold, 6 / Math.max(0.05, viewScale));
        }

        function scalingEdgePairs(rect, origin, axis) {
            var start = axis === 'x' ? rect.left : rect.top;
            var size = axis === 'x' ? rect.width : rect.height;
            var end = start + size;
            var anchorOrigin = axis === 'x' ? origin.x : origin.y;

            if (anchorOrigin === 'center') {
                var center = start + size / 2;

                return [
                    {edge: start, anchor: center},
                    {edge: end, anchor: center}
                ];
            }

            if (anchorOrigin === 'left' || anchorOrigin === 'top') {
                return [{edge: end, anchor: start}];
            }

            if (anchorOrigin === 'right' || anchorOrigin === 'bottom') {
                return [{edge: start, anchor: end}];
            }

            return [];
        }

        function findScalingSnap(target, rect, origin, allowX, allowY) {
            var targetLines = collectTargetLines(target);
            var threshold = scalingSnapThreshold();
            var best = null;

            function consider(axis, edge, anchor, line) {
                var span = edge - anchor;

                if (Math.abs(span) < 0.5) {
                    return;
                }

                var distance = Math.abs(line - edge);

                if (distance > threshold) {
                    return;
                }

                var factor = 1 + (line - edge) / span;

                if (!isFinite(factor) || factor < 0.02 || factor > 50) {
                    return;
                }

                if (!best || distance < best.distance) {
                    best = {
                        axis: axis,
                        line: line,
                        factor: factor,
                        distance: distance
                    };
                }
            }

            if (allowX) {
                scalingEdgePairs(rect, origin, 'x').forEach(function (pair) {
                    targetLines.x.forEach(function (line) {
                        consider('x', pair.edge, pair.anchor, line);
                    });
                });
            }

            if (allowY) {
                scalingEdgePairs(rect, origin, 'y').forEach(function (pair) {
                    targetLines.y.forEach(function (line) {
                        consider('y', pair.edge, pair.anchor, line);
                    });
                });
            }

            return best;
        }

        function snapScalingObject(target) {
            clearGuides();

            if (!snapEnabled || !isAlignableObject(target) || !canvas._currentTransform) {
                return;
            }

            var transform = canvas._currentTransform;
            var action = transform.action;
            var allowX = action === 'scaleX' || action === 'scale' || action === 'resizing';
            var allowY = action === 'scaleY' || action === 'scale';

            if (!allowX && !allowY) {
                return;
            }

            var angle = Math.abs(((Number(target.angle) || 0) % 180 + 180) % 180);

            if (angle > 0.5 && angle < 179.5) {
                return;
            }

            var rect = target.getBoundingRect(true, true);
            var origin = {
                x: transform.originX || target.originX,
                y: transform.originY || target.originY
            };
            var best = findScalingSnap(target, rect, origin, allowX, allowY);

            if (!best) {
                return;
            }

            if (action === 'resizing') {
                var anchor = target.translateToOriginPoint(
                    target.getCenterPoint(),
                    origin.x,
                    origin.y
                );
                var width = Math.max(8, (Number(target.width) || 0) * best.factor);

                target.set('width', width);

                if (typeof target.initDimensions === 'function') {
                    target.initDimensions();
                }

                target.setPositionByOrigin(anchor, origin.x, origin.y);
                target.setCoords();
                addGuideLine('v', best.line);
                canvas.requestRenderAll();
                return;
            }

            var scaleX = Math.abs(Number(target.scaleX) || 1);
            var scaleY = Math.abs(Number(target.scaleY) || 1);

            if (best.axis === 'x') {
                scaleX = target.scaleX * best.factor;

                if (action === 'scaleX' || action === 'scale') {
                    scaleY = action === 'scaleX' ? scaleX : target.scaleY * best.factor;
                }
            } else {
                scaleY = target.scaleY * best.factor;

                if (action === 'scaleY' || action === 'scale') {
                    scaleX = action === 'scaleY' ? scaleY : target.scaleX * best.factor;
                }
            }

            scaleX = clampNumber(scaleX, 0.01, 20, 1);
            scaleY = clampNumber(scaleY, 0.01, 20, 1);

            var anchor = target.translateToOriginPoint(
                target.getCenterPoint(),
                origin.x,
                origin.y
            );

            target.set({scaleX: scaleX, scaleY: scaleY});
            target.setPositionByOrigin(anchor, origin.x, origin.y);
            target.setCoords();

            addGuideLine(best.axis === 'x' ? 'v' : 'h', best.line);
            canvas.requestRenderAll();
        }

        function snapObject(target) {
            clearGuides();

            if (!snapEnabled || !isAlignableObject(target)) {
                return;
            }

            var rect = target.getBoundingRect(true, true);
            var snap = snapRect(rect, target);

            if (snap.hasX) {
                target.set({left: target.left + snap.deltaX});
                target.setCoords();
                addGuideLine('v', snap.guideX);
            }

            if (snap.hasY) {
                target.set({top: target.top + snap.deltaY});
                target.setCoords();
                addGuideLine('h', snap.guideY);
            }

            if (snap.hasX || snap.hasY) {
                canvas.requestRenderAll();
            }
        }

        function setGridVisible(visible) {
            gridVisible = !!visible;

            if (canvasSheet) {
                canvasSheet.classList.toggle('is-grid', gridVisible);
            } else if (canvasStage) {
                canvasStage.classList.toggle('is-grid', gridVisible);
            }

            if (gridButton) {
                gridButton.classList.toggle('is-active', gridVisible);
                gridButton.setAttribute('aria-pressed', gridVisible ? 'true' : 'false');
                gridButton.title = gridVisible ? 'Masquer la grille' : 'Afficher la grille';
            }
        }

        function setSnapEnabled(enabled) {
            snapEnabled = !!enabled;

            if (!snapEnabled) {
                clearGuides();
            }

            if (snapButton) {
                snapButton.classList.toggle('is-active', snapEnabled);
                snapButton.setAttribute('aria-pressed', snapEnabled ? 'true' : 'false');
                snapButton.title = snapEnabled
                    ? 'Désactiver l’alignement automatique'
                    : 'Activer l’alignement automatique';
            }
        }

        function snapshot() {
            clearGuides();

            var json = canvas.toJSON([
                'gpImageId',
                'gpCrop',
                'gpPreviewWidth',
                'gpPreviewHeight',
            ]);

            json.background = '';
            json.backgroundImage = null;
            json.gpBoardWidth = baseWidth;
            json.gpBoardHeight = baseHeight;
            json.gpBoardWidthCm = format.widthCm;
            json.gpBoardHeightCm = format.heightCm;
            json.gpBoardDpi = format.dpi;
            json.gpBoardPreset = format.preset || null;

            return JSON.stringify(json);
        }

        function updateHistoryButtons() {
            if (undoButton) {
                undoButton.disabled = historyIndex <= 0;
            }

            if (redoButton) {
                redoButton.disabled = historyIndex < 0 || historyIndex >= history.length - 1;
            }
        }

        function pushHistory() {
            if (isRestoring || !canvas) {
                return;
            }

            var value = snapshot();

            if (history[historyIndex] === value) {
                return;
            }

            history = history.slice(0, historyIndex + 1);
            history.push(value);

            if (history.length > 50) {
                history.shift();
            }

            historyIndex = history.length - 1;
            updateHistoryButtons();
        }

        function restoreSnapshot(value) {
            if (!value) {
                return;
            }

            var data;

            try {
                data = JSON.parse(value);
            } catch (error) {
                return;
            }

            var boardWidthValue = Number(data.gpBoardWidth) || baseWidth;
            var boardHeightValue = Number(data.gpBoardHeight) || baseHeight;
            var widthCm = Number(data.gpBoardWidthCm) || format.widthCm;
            var heightCm = Number(data.gpBoardHeightCm) || format.heightCm;
            var dpi = Number(data.gpBoardDpi) || format.dpi;
            var preset = data.gpBoardPreset || null;

            delete data.gpBoardWidth;
            delete data.gpBoardHeight;
            delete data.gpBoardWidthCm;
            delete data.gpBoardHeightCm;
            delete data.gpBoardDpi;
            delete data.gpBoardPreset;

            format.widthCm = widthCm;
            format.heightCm = heightCm;
            format.dpi = dpi;
            format.canvasWidth = boardWidthValue;
            format.canvasHeight = boardHeightValue;
            format.preset = preset;

            widthInput.value = String(widthCm);
            heightInput.value = String(heightCm);

            // Conserve le zoom et la position écran du coin supérieur gauche de la planche.
            var originX = viewX + padLeft * viewScale;
            var originY = viewY + padTop * viewScale;

            isRestoring = true;
            setBoardSize(boardWidthValue, boardHeightValue);
            refreshOverflowPads();

            viewX = originX - padLeft * viewScale;
            viewY = originY - padTop * viewScale;
            applyViewTransform();
            syncPresetFromFormat();

            canvas.loadFromJSON(data, function () {
                isRestoring = false;
                canvas.setBackgroundColor(null);
                prepareImageObjects();
                refreshOverflowPads();
                canvas.renderAll();
                updateToolbar();
                updateHistoryButtons();
                scheduleImageLevels(0);
                scheduleRenderScale();
            });
        }

        function undo() {
            if (historyIndex <= 0) {
                return;
            }

            historyIndex--;
            restoreSnapshot(history[historyIndex]);
        }

        function redo() {
            if (historyIndex < 0 || historyIndex >= history.length - 1) {
                return;
            }

            historyIndex++;
            restoreSnapshot(history[historyIndex]);
        }

        function updateToolbar() {
            var active = canvas ? canvas.getActiveObject() : null;

            applySelectionOptions();
            updateSelectionTools();
            syncTextTools();
            updateHistoryButtons();

            if (active) {
                lockObjectTransform(active, isTextObject(active));
            }
        }

        function bindThumb(button) {
            if (!button || button.dataset.gpBoardBound === '1') {
                return;
            }

            button.dataset.gpBoardBound = '1';

            button.addEventListener('click', function () {
                var image = imageMap[button.dataset.gpBoardImageId];

                if (image) {
                    addImage(image, boardWidth() / 2, boardHeight() / 2);
                }
            });

            button.addEventListener('dragstart', function (event) {
                draggedImageId = button.dataset.gpBoardImageId;
                event.dataTransfer.setData('text/plain', draggedImageId);
                event.dataTransfer.effectAllowed = 'copy';
            });

            button.addEventListener('dragend', function () {
                draggedImageId = null;
                clearGuides();
            });
        }

        function thumbnailSize(image) {
            var button = thumbs
                ? thumbs.querySelector('[data-gp-board-image-id="' + image.id + '"]')
                : null;
            var thumb = button ? button.querySelector('img') : null;

            if (thumb) {
                var rect = thumb.getBoundingClientRect();

                if (rect.width > 0 && rect.height > 0) {
                    return {width: rect.width, height: rect.height};
                }
            }

            var ratio = Number(image.ratio) || 1;
            var maxWidth = 160;
            var maxHeight = 80;
            var width = maxWidth;
            var height = width / ratio;

            if (height > maxHeight) {
                height = maxHeight;
                width = height * ratio;
            }

            return {width: width, height: height};
        }

        function addImage(image, x, y) {
            var levels = entrySources(image);
            var initial = levels.length ? levels[0] : {url: image.preview || image.url, width: 240};
            var initialUrl = initial.url;

            fabric.Image.fromURL(initialUrl, function (img) {
                if (!img) {
                    return;
                }

                var thumb = thumbnailSize(image);
                var scaleX = thumb.width > 0 ? thumb.width / img.width : 1;
                var scaleY = thumb.height > 0 ? thumb.height / img.height : 1;

                img.set({
                    left: x,
                    top: y,
                    originX: 'center',
                    originY: 'center',
                    scaleX: scaleX,
                    scaleY: scaleY,
                    objectCaching: false
                });

                img.gpImageId = Number(image.id);
                img.gpPreviewWidth = img.width;
                img.gpPreviewHeight = img.height;
                img.gpCrop = null;
                img._gpSourceUrl = initialUrl;
                lockObjectTransform(img, false);

                canvas.add(img);
                canvas.setActiveObject(img);
                refreshOverflowPads();
                canvas.renderAll();
                updateToolbar();
                scheduleImageLevels(0);
            });
        }

        function lockObjectTransform(object, isText) {
            if (!object) {
                return;
            }

            object.lockScalingFlip = true;
            object.lockSkewingX = true;
            object.lockSkewingY = true;
            object.skewX = 0;
            object.skewY = 0;
            object.flipX = false;
            object.flipY = false;
            object.scaleX = Math.abs(Number(object.scaleX) || 1);
            object.scaleY = Math.abs(Number(object.scaleY) || 1);

            if (!isText) {
                var uniformScale = (object.scaleX + object.scaleY) / 2;
                object.scaleX = uniformScale;
                object.scaleY = uniformScale;

                if (typeof object.setControlsVisibility === 'function') {
                    object.setControlsVisibility({
                        ml: true,
                        mr: true,
                        mt: true,
                        mb: true,
                        tl: true,
                        tr: true,
                        bl: true,
                        br: true,
                        mtr: true
                    });
                }
            }

            if (typeof object.setCoords === 'function') {
                object.setCoords();
            }
        }

        function prepareImageObjects() {
            if (!canvas) {
                return;
            }

            canvas.getObjects().forEach(function (object) {
                if (isTextObject(object)) {
                    normalizeTextObject(object);
                    return;
                }

                if (object.type !== 'image') {
                    return;
                }

                object.objectCaching = false;
                lockObjectTransform(object, false);

                if (!object._gpSourceUrl) {
                    try {
                        object._gpSourceUrl = object.getSrc();
                    } catch (error) {
                        object._gpSourceUrl = null;
                    }
                }
            });
        }

        function isBoldText(object) {
            return String(object.fontWeight) === 'bold' || Number(object.fontWeight) >= 600;
        }

        function syncTextTools() {
            var active = canvas ? canvas.getActiveObject() : null;
            var isText = isTextObject(active);

            if (textTools) {
                var wasHidden = textTools.classList.contains('d-none');
                textTools.classList.toggle('d-none', !isText);

                if (isText && wasHidden) {
                    textToolsSize.width = 0;
                    textToolsSize.height = 0;
                }
            }

            if (!isText) {
                return;
            }

            textDefaults.fontFamily = active.fontFamily || textDefaults.fontFamily;
            textDefaults.fontSize = Number(active.fontSize) || textDefaults.fontSize;
            textDefaults.fill = textColorValue(active.fill);
            textDefaults.fontWeight = isBoldText(active) ? 'bold' : 'normal';
            textDefaults.fontStyle = active.fontStyle === 'italic' ? 'italic' : 'normal';
            textDefaults.textAlign = ['left', 'center', 'right'].indexOf(active.textAlign) !== -1
                ? active.textAlign
                : 'left';

            if (fontSelect) {
                setFontSelectValue(active.fontFamily);
            }

            if (fontSizeInput) {
                fontSizeInput.value = String(Math.round(textDefaults.fontSize));
            }

            if (textColorInput) {
                textColorInput.value = textDefaults.fill;
            }

            if (boldButton) {
                boldButton.classList.toggle('is-active', textDefaults.fontWeight === 'bold');
            }

            if (italicButton) {
                italicButton.classList.toggle('is-active', textDefaults.fontStyle === 'italic');
            }

            alignButtons.forEach(function (button) {
                button.classList.toggle(
                    'is-active',
                    button.dataset.gpBoardAlign === textDefaults.textAlign
                );
            });

            updateWrapOffset();
            positionTextTools();
        }

        function selectedObjects() {
            if (!canvas) {
                return [];
            }

            var active = canvas.getActiveObject();

            if (!active) {
                return [];
            }

            if (active.type === 'activeSelection') {
                return active.getObjects().slice();
            }

            return [active];
        }

        function applySelectionOptions() {
            if (!canvas) {
                return;
            }

            var active = canvas.getActiveObject();

            if (active && active.type === 'activeSelection') {
                lockObjectTransform(active, false);
            }
        }

        function setCanvasSelection(objects) {
            if (!canvas) {
                return;
            }

            canvas.discardActiveObject();

            var list = (objects || []).filter(function (object) {
                return object && object.canvas === canvas && !object.gpGuide;
            });

            if (list.length === 1) {
                canvas.setActiveObject(list[0]);
            } else if (list.length > 1) {
                var group = new fabric.ActiveSelection(list, {canvas: canvas});
                group.lockUniScaling = true;
                canvas.setActiveObject(group);
            }

            canvas.requestRenderAll();
            updateToolbar();
        }

        function toggleSelectionObject(object) {
            var selected = selectedObjects();
            var index = selected.indexOf(object);

            if (index >= 0) {
                selected.splice(index, 1);
            } else {
                selected.push(object);
            }

            setCanvasSelection(selected);
        }

        function selectAllObjects() {
            if (!canvas) {
                return;
            }

            setCanvasSelection(canvas.getObjects().filter(function (object) {
                return !object.gpGuide && object.selectable;
            }));
        }

        function updateSelectionTools() {
            if (!selectionTools) {
                return;
            }

            var active = canvas ? canvas.getActiveObject() : null;

            if (!active || isTextObject(active)) {
                selectionTools.classList.add('d-none');
                return;
            }

            selectionTools.classList.remove('d-none');
            objectToolsSize.width = 0;
            objectToolsSize.height = 0;

            if (objectCropButton) {
                objectCropButton.classList.toggle('d-none', active.type !== 'image');
            }

            positionObjectTools();
        }

        function positionObjectTools() {
            if (!selectionTools || selectionTools.classList.contains('d-none')) {
                return;
            }

            var active = canvas ? canvas.getActiveObject() : null;

            if (!active) {
                return;
            }

            var rect = active.getBoundingRect(true, true);
            var width = objectToolsSize.width || selectionTools.offsetWidth || 0;
            var height = objectToolsSize.height || selectionTools.offsetHeight || 0;
            var left = wrapOffset.left + viewX + (padLeft + rect.left) * viewScale;
            var top = wrapOffset.top + viewY + (padTop + rect.top) * viewScale;
            var x = left + rect.width * viewScale / 2 - width / 2;
            var y = top - height - 10 - 48 * viewScale;

            objectToolsSize.width = width;
            objectToolsSize.height = height;

            if (y < 4) {
                y = top + rect.height * viewScale + 10;
            }

            x = Math.max(4, Math.min(containerSize.width - width - 4, x));
            y = Math.max(4, Math.min(containerSize.height - height - 4, y));

            selectionTools.style.left = Math.round(x) + 'px';
            selectionTools.style.top = Math.round(y) + 'px';
        }

        function findObjectAtEvent(event) {
            if (!canvas || canvas.skipTargetFind) {
                return null;
            }

            return canvas.findTarget(event, true) || null;
        }

        function boardPointFromClient(clientX, clientY) {
            var rect = canvasWrap.getBoundingClientRect();

            return {
                x: (clientX - rect.left - viewX) / viewScale - padLeft,
                y: (clientY - rect.top - viewY) / viewScale - padTop
            };
        }

        function shiftMarqueeRect() {
            if (!shiftMarqueeStart || !shiftMarqueePointer) {
                return null;
            }

            var start = boardPointFromClient(shiftMarqueeStart.x, shiftMarqueeStart.y);
            var end = boardPointFromClient(shiftMarqueePointer.x, shiftMarqueePointer.y);

            return {
                left: Math.min(start.x, end.x),
                top: Math.min(start.y, end.y),
                right: Math.max(start.x, end.x),
                bottom: Math.max(start.y, end.y)
            };
        }

        function objectsInBoardRect(rect) {
            if (!canvas || !rect) {
                return [];
            }

            return canvas.getObjects().filter(function (object) {
                if (!object || object.gpGuide || !object.selectable || !object.visible) {
                    return false;
                }

                var bounds = object.getBoundingRect(true, true);

                return bounds.left < rect.right
                    && bounds.left + bounds.width > rect.left
                    && bounds.top < rect.bottom
                    && bounds.top + bounds.height > rect.top;
            });
        }

        function shiftMarqueeOverlayElement() {
            if (!shiftMarqueeOverlay) {
                shiftMarqueeOverlay = document.createElement('div');
                shiftMarqueeOverlay.className = 'gp-board__marquee';
                shiftMarqueeOverlay.setAttribute('data-gp-board-marquee', '1');
                document.body.appendChild(shiftMarqueeOverlay);
            }

            return shiftMarqueeOverlay;
        }

        function updateShiftMarqueeOverlay() {
            if (!shiftMarqueeActive || !shiftMarqueeStart || !shiftMarqueePointer) {
                return;
            }

            var overlay = shiftMarqueeOverlayElement();
            var left = Math.min(shiftMarqueeStart.x, shiftMarqueePointer.x);
            var top = Math.min(shiftMarqueeStart.y, shiftMarqueePointer.y);

            overlay.style.left = Math.round(left) + 'px';
            overlay.style.top = Math.round(top) + 'px';
            overlay.style.width = Math.round(Math.abs(shiftMarqueePointer.x - shiftMarqueeStart.x)) + 'px';
            overlay.style.height = Math.round(Math.abs(shiftMarqueePointer.y - shiftMarqueeStart.y)) + 'px';
            overlay.classList.add('is-visible');
        }

        function onShiftMarqueeMove(event) {
            if (!shiftMarqueeActive) {
                return;
            }

            shiftMarqueePointer = {x: event.clientX, y: event.clientY};
            updateShiftMarqueeOverlay();
        }

        function onShiftMarqueeUp(event) {
            if (!shiftMarqueeActive) {
                return;
            }

            if (typeof event.clientX === 'number') {
                shiftMarqueePointer = {x: event.clientX, y: event.clientY};
            }

            finishShiftMarquee();
        }

        function onShiftMarqueeBlur() {
            finishShiftMarquee();
        }

        function onShiftMarqueeWindowOut(event) {
            if (!shiftMarqueeActive || event.relatedTarget) {
                return;
            }

            finishShiftMarquee();
        }

        function onShiftMarqueeForeignDown() {
            if (shiftMarqueeActive) {
                finishShiftMarquee();
            }
        }

        function onShiftMarqueeVisibilityChange() {
            if (document.hidden) {
                finishShiftMarquee();
            }
        }

        function bindShiftMarqueeListeners() {
            window.addEventListener('mousemove', onShiftMarqueeMove, true);
            window.addEventListener('mouseup', onShiftMarqueeUp, true);
            window.addEventListener('mousedown', onShiftMarqueeForeignDown, true);
            window.addEventListener('mouseout', onShiftMarqueeWindowOut, true);
            window.addEventListener('blur', onShiftMarqueeBlur);
            document.addEventListener('visibilitychange', onShiftMarqueeVisibilityChange);
        }

        function unbindShiftMarqueeListeners() {
            window.removeEventListener('mousemove', onShiftMarqueeMove, true);
            window.removeEventListener('mouseup', onShiftMarqueeUp, true);
            window.removeEventListener('mousedown', onShiftMarqueeForeignDown, true);
            window.removeEventListener('mouseout', onShiftMarqueeWindowOut, true);
            window.removeEventListener('blur', onShiftMarqueeBlur);
            document.removeEventListener('visibilitychange', onShiftMarqueeVisibilityChange);
        }

        function startShiftMarquee(event) {
            event.preventDefault();

            if (shiftMarqueeActive) {
                unbindShiftMarqueeListeners();
            }

            shiftMarqueeBase = selectedObjects();
            shiftMarqueeStart = {x: event.clientX, y: event.clientY};
            shiftMarqueePointer = {x: event.clientX, y: event.clientY};
            shiftMarqueeActive = true;
            canvas.selection = false;
            document.body.classList.add('gp-board--shift-marquee');
            updateShiftMarqueeOverlay();
            bindShiftMarqueeListeners();
        }

        function finishShiftMarquee() {
            if (!shiftMarqueeActive) {
                return;
            }

            var base = shiftMarqueeBase || [];
            var rect = shiftMarqueeRect();
            var dragged = !!rect
                && (rect.right - rect.left > 1 || rect.bottom - rect.top > 1);

            shiftMarqueeActive = false;
            shiftMarqueeBase = null;
            shiftMarqueeStart = null;
            shiftMarqueePointer = null;

            unbindShiftMarqueeListeners();
            document.body.classList.remove('gp-board--shift-marquee');

            if (shiftMarqueeOverlay) {
                shiftMarqueeOverlay.classList.remove('is-visible');
            }

            if (!canvas) {
                return;
            }

            var merged = base.slice();

            if (dragged) {
                objectsInBoardRect(rect).forEach(function (object) {
                    if (merged.indexOf(object) === -1) {
                        merged.push(object);
                    }
                });
            }

            if (merged.length) {
                setCanvasSelection(merged);
            } else {
                canvas.discardActiveObject();
                canvas.requestRenderAll();
                updateToolbar();
            }
        }

        function onWrapMouseDownCapture(event) {
            if (!canvas || event.button !== 0
                || (event.target !== canvas.upperCanvasEl && !canvas.upperCanvasEl.contains(event.target))) {
                return;
            }

            if (spacePressed) {
                canvas.selection = false;
                shiftMarqueeBase = null;
                return;
            }

            if (isEditingField()) {
                return;
            }

            if (event.shiftKey) {
                var shiftTarget = findObjectAtEvent(event);

                if (shiftTarget) {
                    canvas.selection = false;
                    shiftMarqueeBase = null;
                    event.preventDefault();
                    event.stopPropagation();
                    toggleSelectionObject(shiftTarget);
                    return;
                }

                startShiftMarquee(event);
                return;
            }

            canvas.selection = false;
            shiftMarqueeBase = null;
        }

        function setActiveTextProperty(property, value, recordHistory) {
            var active = canvas ? canvas.getActiveObject() : null;

            if (!isTextObject(active)) {
                return;
            }

            active.set(property, value);

            if (typeof active.initDimensions === 'function') {
                active.initDimensions();
            }

            active.setCoords();
            textDefaults[property] = value;
            refreshOverflowPads();
            canvas.requestRenderAll();

            if (recordHistory !== false) {
                pushHistory();
            }

            syncTextTools();
        }

        function toggleTextBold() {
            var active = canvas ? canvas.getActiveObject() : null;

            if (!isTextObject(active)) {
                return;
            }

            setActiveTextProperty('fontWeight', isBoldText(active) ? 'normal' : 'bold');
        }

        function toggleTextItalic() {
            var active = canvas ? canvas.getActiveObject() : null;

            if (!isTextObject(active)) {
                return;
            }

            setActiveTextProperty('fontStyle', active.fontStyle === 'italic' ? 'normal' : 'italic');
        }

        function configureTextControls(object) {
            if (!object || typeof object.setControlsVisibility !== 'function') {
                return;
            }

            object.setControlsVisibility({
                tl: false,
                tr: false,
                bl: false,
                br: false,
                mt: false,
                mb: false,
                ml: true,
                mr: true,
                mtr: true
            });
            object.lockScalingY = true;
            object.lockScalingFlip = true;
            object.lockSkewingX = true;
            object.lockSkewingY = true;
            object.skewX = 0;
            object.skewY = 0;
            object.flipX = false;
            object.flipY = false;
            object.scaleX = Math.abs(Number(object.scaleX) || 1);
            object.scaleY = Math.abs(Number(object.scaleY) || 1);
            object.lockUniScaling = true;
            object.editingBorderColor = '#0d6efd';
            object.borderColor = '#0d6efd';
        }

        function normalizeTextObject(object) {
            if (!isTextObject(object)) {
                return false;
            }

            var scaleX = Math.abs(Number(object.scaleX)) || 1;
            var scaleY = Math.abs(Number(object.scaleY)) || 1;

            if (Math.abs(scaleX - 1) < 0.0001 && Math.abs(scaleY - 1) < 0.0001) {
                configureTextControls(object);
                return false;
            }

            var width = Math.max(8, (Number(object.width) || 0) * scaleX);
            var fontSize = Math.max(8, Math.min(200, Math.round(
                (Number(object.fontSize) || 32) * scaleY
            )));

            object.set({
                width: width,
                fontSize: fontSize,
                scaleX: 1,
                scaleY: 1
            });

            if (typeof object.initDimensions === 'function') {
                object.initDimensions();
            }

            configureTextControls(object);
            object.setCoords();

            return true;
        }

        function positionTextTools() {
            if (!textTools || !canvas || !canvasWrap || !textToolsSize) {
                return;
            }

            if (textTools.classList.contains('d-none')) {
                return;
            }

            var active = canvas.getActiveObject();

            if (!isTextObject(active)) {
                return;
            }

            var rect = active.getBoundingRect(true, true);
            var left = wrapOffset.left + viewX + (padLeft + rect.left) * viewScale;
            var top = wrapOffset.top + viewY + (padTop + rect.top) * viewScale;
            var width = textToolsSize.width || textTools.offsetWidth || 0;
            var height = textToolsSize.height || textTools.offsetHeight || 0;

            textToolsSize.width = width;
            textToolsSize.height = height;

            var x = left + rect.width * viewScale / 2 - width / 2;
            var y = top - height - 10 - 48 * viewScale;

            if (y < 4) {
                y = top + rect.height * viewScale + 10;
            }

            x = Math.max(4, Math.min(containerSize.width - width - 4, x));
            y = Math.max(4, Math.min(containerSize.height - height - 4, y));

            textTools.style.left = Math.round(x) + 'px';
            textTools.style.top = Math.round(y) + 'px';
        }

        function addText() {
            if (!canvas) {
                return;
            }

            var margin = 24;
            var maxWidth = Math.max(120, boardWidth() - margin * 2);
            var width = Math.min(maxWidth, Math.max(120, Math.round(boardWidth() * 0.6)), 480);
            var text = new fabric.Textbox('Votre texte', {
                left: margin,
                top: margin,
                originX: 'left',
                originY: 'top',
                width: width,
                fontFamily: textDefaults.fontFamily,
                fontSize: textDefaults.fontSize,
                fill: textDefaults.fill,
                fontWeight: textDefaults.fontWeight,
                fontStyle: textDefaults.fontStyle,
                textAlign: textDefaults.textAlign,
                editable: true,
                selectable: true,
                evented: true,
                objectCaching: false
            });

            configureTextControls(text);
            canvas.add(text);
            canvas.bringToFront(text);
            canvas.setActiveObject(text);
            refreshOverflowPads();
            text.enterEditing();
            text.selectAll();
            canvas.requestRenderAll();
            updateToolbar();
        }

        function appendThumb(image) {
            if (!thumbs || !image || imageMap[String(image.id)]) {
                return;
            }

            imageMap[String(image.id)] = image;

            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'gp-board__thumb';
            button.draggable = true;
            button.dataset.gpBoardImageId = String(image.id);
            button.title = image.title;

            var img = document.createElement('img');
            img.src = image.thumb;
            img.alt = '';
            img.loading = 'lazy';
            img.decoding = 'async';

            var label = document.createElement('span');
            label.textContent = image.title;

            button.appendChild(img);
            button.appendChild(label);
            thumbs.appendChild(button);
            bindThumb(button);
        }

        function sanitizeTextObject(object) {
            object.text = String(object.text || '').slice(0, 2000);
            object.fontFamily = typeof object.fontFamily === 'string' && object.fontFamily.trim() !== ''
                ? object.fontFamily.trim().slice(0, 200)
                : textFonts[0];
            object.fontSize = Math.round(clampNumber(object.fontSize, 8, 200, 32));
            object.fill = textColorValue(object.fill);
            object.fontWeight = isBoldText(object) ? 'bold' : 'normal';
            object.fontStyle = object.fontStyle === 'italic' ? 'italic' : 'normal';
            object.textAlign = ['left', 'center', 'right', 'justify'].indexOf(object.textAlign) !== -1
                ? object.textAlign
                : 'left';
            object.left = clampNumber(object.left, -100000, 100000, 0);
            object.top = clampNumber(object.top, -100000, 100000, 0);
            object.scaleX = clampNumber(object.scaleX, 0.01, 20, 1);
            object.scaleY = clampNumber(object.scaleY, 0.01, 20, 1);
            object.angle = clampNumber(object.angle, -3600, 3600, 0);
            object.width = clampNumber(object.width, 10, 5000, 300);
            object.height = clampNumber(object.height, 10, 5000, 100);
            object.editable = true;
            object.selectable = true;
            object.evented = true;
            object.objectCaching = false;

            var textScaleX = Math.abs(Number(object.scaleX)) || 1;
            var textScaleY = Math.abs(Number(object.scaleY)) || 1;

            if (Math.abs(textScaleX - 1) > 0.0001 || Math.abs(textScaleY - 1) > 0.0001) {
                object.width = Math.max(8, (Number(object.width) || 0) * textScaleX);
                object.fontSize = Math.max(8, Math.min(200, Math.round(
                    (Number(object.fontSize) || 32) * textScaleY
                )));
                object.scaleX = 1;
                object.scaleY = 1;
            }

            object.skewX = 0;
            object.skewY = 0;
            object.flipX = false;
            object.flipY = false;

            return object;
        }

        function sanitizeFabricJson(fabricJson) {
            var clone;

            try {
                clone = JSON.parse(JSON.stringify(fabricJson));
            } catch (error) {
                return {objects: []};
            }

            if (!clone || !Array.isArray(clone.objects)) {
                clone = clone || {};
                clone.objects = [];
            }

            clone.background = '';
            clone.backgroundImage = null;

            clone.objects = clone.objects.filter(function (object) {
                return isTextObject(object)
                    || (object
                        && object.type === 'image'
                        && object.gpImageId !== null
                        && object.gpImageId !== undefined
                        && imageMap[String(object.gpImageId)]);
            }).map(function (object) {
                if (isTextObject(object)) {
                    return sanitizeTextObject(object);
                }

                var entry = imageMap[String(object.gpImageId)];
                var storedPreviewWidth = Number(object.gpPreviewWidth) || 0;
                var storedPreviewHeight = Number(object.gpPreviewHeight) || 0;
                var previewWidth = Number(entry.previewWidth) || 1000;
                var previewHeight = Number(entry.previewHeight) || previewWidth;
                var previewSrc = entry.preview || entry.url;
                var originalWidth = Number(entry.width) || 0;
                var originalHeight = Number(entry.height) || 0;
                var isLegacy = !(storedPreviewWidth > 0 && storedPreviewHeight > 0);

                if (isLegacy && originalWidth > 0 && originalHeight > 0) {
                    var factorX = previewWidth / originalWidth;
                    var factorY = previewHeight / originalHeight;

                    object.cropX = (Number(object.cropX) || 0) * factorX;
                    object.cropY = (Number(object.cropY) || 0) * factorY;
                    object.width = (Number(object.width) || originalWidth) * factorX;
                    object.height = (Number(object.height) || originalHeight) * factorY;
                    object.scaleX = (Number(object.scaleX) || 1) / factorX;
                    object.scaleY = (Number(object.scaleY) || 1) / factorY;

                    if (object.gpCrop) {
                        object.gpCrop = {
                            x: (Number(object.gpCrop.x) || 0) * factorX,
                            y: (Number(object.gpCrop.y) || 0) * factorY,
                            width: (Number(object.gpCrop.width) || 0) * factorX,
                            height: (Number(object.gpCrop.height) || 0) * factorY
                        };
                    }

                    object.gpPreviewWidth = previewWidth;
                    object.gpPreviewHeight = previewHeight;
                    object.src = previewSrc;
                } else if (isLegacy) {
                    // Missing original dimensions: keep the legacy full-resolution source.
                    object.src = entry.url;
                } else {
                    if (storedPreviewWidth !== previewWidth || storedPreviewHeight !== previewHeight) {
                        var scaleFactorX = previewWidth / storedPreviewWidth;
                        var scaleFactorY = previewHeight / storedPreviewHeight;

                        object.cropX = (Number(object.cropX) || 0) * scaleFactorX;
                        object.cropY = (Number(object.cropY) || 0) * scaleFactorY;
                        object.width = (Number(object.width) || storedPreviewWidth) * scaleFactorX;
                        object.height = (Number(object.height) || storedPreviewHeight) * scaleFactorY;
                        object.scaleX = (Number(object.scaleX) || 1) / scaleFactorX;
                        object.scaleY = (Number(object.scaleY) || 1) / scaleFactorY;

                        if (object.gpCrop) {
                            object.gpCrop = {
                                x: (Number(object.gpCrop.x) || 0) * scaleFactorX,
                                y: (Number(object.gpCrop.y) || 0) * scaleFactorY,
                                width: (Number(object.gpCrop.width) || 0) * scaleFactorX,
                                height: (Number(object.gpCrop.height) || 0) * scaleFactorY
                            };
                        }
                    }

                    object.gpPreviewWidth = previewWidth;
                    object.gpPreviewHeight = previewHeight;
                    object.src = previewSrc;
                }

                return object;
            });

            return clone;
        }

        function createCanvas() {
            var hasStoredLayout = !!(storedLayout && storedLayout.fabric);

            if (hasStoredLayout) {
                setLoading(true);
            }

            var size = format.canvasWidth && format.canvasHeight
                ? {width: format.canvasWidth, height: format.canvasHeight}
                : computeCanvasSize(format.widthCm, format.heightCm);

            format.canvasWidth = size.width;
            format.canvasHeight = size.height;
            baseWidth = Math.max(200, Math.round(size.width));
            baseHeight = Math.max(200, Math.round(size.height));
            resetOverflowPads();

            canvas = new fabric.Canvas(canvasElement, {
                width: Math.round(viewWidth()),
                height: Math.round(viewHeight()),
                preserveObjectStacking: true,
                selection: false,
                selectionColor: 'rgba(13, 110, 253, 0.12)',
                selectionBorderColor: '#0d6efd',
                selectionLineWidth: 1,
                controlsAboveOverlay: true,
                enableRetinaScaling: false
            });
            canvas.setViewportTransform([1, 0, 0, 1, padLeft, padTop]);
            canvas.uniformScaling = true;
            canvas.uniScaleKey = null;

            if (canvas.contextContainer) {
                canvas.contextContainer.imageSmoothingEnabled = true;
                canvas.contextContainer.imageSmoothingQuality = 'high';
            }

            fabric.Object.prototype.set({
                borderColor: '#0d6efd',
                cornerColor: '#0d6efd',
                cornerStyle: 'circle',
                cornerSize: 9,
                transparentCorners: false,
                padding: 2,
                lockUniScaling: true,
                lockScalingFlip: true,
                lockSkewingX: true,
                lockSkewingY: true
            });

            var rotateCursor = 'url("data:image/svg+xml;charset=utf-8,'
                + encodeURIComponent(
                    '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24">'
                    + '<path d="M20 12a8 8 0 1 1-2.34-5.66" fill="none" stroke="#fff" stroke-width="4"/>'
                    + '<path d="M20 12a8 8 0 1 1-2.34-5.66" fill="none" stroke="#000" stroke-width="2"/>'
                    + '<path d="M20 4v6h-6" fill="none" stroke="#fff" stroke-width="4"/>'
                    + '<path d="M20 4v6h-6" fill="none" stroke="#000" stroke-width="2"/>'
                    + '</svg>'
                )
                + '") 12 12, crosshair';

            if (fabric.Object.prototype.controls && fabric.Object.prototype.controls.mtr) {
                fabric.Object.prototype.controls.mtr.cursorStyle = rotateCursor;
            }

            canvas.on('selection:created', updateToolbar);
            canvas.on('selection:updated', updateToolbar);
            canvas.on('selection:cleared', updateToolbar);
            canvas.on('selection:cleared', function (event) {
                removeEmptyTextObjects(event.deselected);
            });
            canvas.on('object:moving', function (event) {
                snapObject(event.target);
                positionTextTools();
                positionObjectTools();
            });
            canvas.on('mouse:up', clearGuides);
            canvas.on('object:resizing', function (event) {
                snapScalingObject(event.target);
                positionTextTools();
                positionObjectTools();
            });
            canvas.on('object:scaling', function (event) {
                var target = event.target;

                if (!target) {
                    return;
                }

                if (isTextObject(target)) {
                    target.set('scaleY', 1);
                    snapScalingObject(target);
                    positionTextTools();
                    positionObjectTools();
                    return;
                }

                var action = canvas._currentTransform ? canvas._currentTransform.action : '';

                if (action === 'scaleX') {
                    target.set('scaleY', Math.abs(target.scaleX));
                } else if (action === 'scaleY') {
                    target.set('scaleX', Math.abs(target.scaleY));
                } else {
                    var sx = Math.abs(Number(target.scaleX) || 1);
                    var sy = Math.abs(Number(target.scaleY) || 1);
                    var uniform = Math.max(sx, sy);

                    if (Math.abs(sx - sy) > 0.0001) {
                        target.set({scaleX: uniform, scaleY: uniform});
                    }
                }

                if (target.skewX || target.skewY) {
                    target.set({skewX: 0, skewY: 0});
                }

                snapScalingObject(target);
                target.setCoords();
                positionObjectTools();
            });
            canvas.on('object:rotating', function (event) {
                if (!snapEnabled || !event.target) {
                    return;
                }

                var angle = Number(event.target.angle) || 0;
                var normalized = ((angle % 360) + 360) % 360;
                var snapped = Math.round(normalized / 45) * 45;

                if (Math.abs(normalized - snapped) <= 5) {
                    var center = event.target.getCenterPoint();
                    event.target.set('angle', snapped);
                    event.target.setPositionByOrigin(center, 'center', 'center');
                    event.target.setCoords();
                }

                positionObjectTools();
            });
            canvas.on('mouse:down', function (event) {
                if (event.e.button !== 0) {
                    return;
                }

                if (event.e.shiftKey || event.e.ctrlKey || event.e.metaKey) {
                    return;
                }

                if (!spacePressed && event.target) {
                    return;
                }

                panState = {
                    x: event.e.clientX,
                    y: event.e.clientY,
                    viewX: viewX,
                    viewY: viewY
                };
                canvas.skipTargetFind = true;
                canvas.setCursor('grabbing');
            });
            canvas.on('mouse:move', function (event) {
                if (!panState) {
                    return;
                }

                viewX = panState.viewX + (event.e.clientX - panState.x);
                viewY = panState.viewY + (event.e.clientY - panState.y);
                clampViewToWorkspace();
                schedulePanTransform();
            });
            canvas.on('mouse:up', function () {
                endPan();

                if (canvas) {
                    canvas.selection = false;
                }
            });

            canvasWrap.addEventListener('mousedown', onWrapMouseDownCapture, true);

            window.addEventListener('mouseup', endPan);
            window.addEventListener('blur', endPan);
            window.addEventListener('blur', releaseSpace);

            canvasWrap.addEventListener('wheel', function (event) {
                if (!canvas) {
                    return;
                }

                event.preventDefault();

                var rect = canvasWrap.getBoundingClientRect();
                var pointerX = event.clientX - rect.left;
                var pointerY = event.clientY - rect.top;
                var factor = event.deltaY < 0 ? 1.1 : (1 / 1.1);
                var nextScale = Math.max(0.05, Math.min(4, viewScale * factor));

                if (nextScale === viewScale) {
                    return;
                }

                var worldX = (pointerX - viewX) / viewScale;
                var worldY = (pointerY - viewY) / viewScale;

                viewScale = nextScale;
                viewX = pointerX - worldX * viewScale;
                viewY = pointerY - worldY * viewScale;
                clampViewToWorkspace();
                applyViewTransform();
                scheduleWorkspaceCoverage();
                scheduleRenderScale();
                scheduleImageLevels();
            }, {passive: false});

            canvas.on('text:editing:exited', function () {
                container.dataset.gpBoardDirty = '1';
                refreshOverflowPads();
                pushHistory();
                updateToolbar();
                positionTextTools();
            });
            canvas.on('object:modified', function (event) {
                if (isRestoring) {
                    return;
                }

                if (isTextObject(event.target)) {
                    normalizeTextObject(event.target);
                    updateToolbar();
                }

                // Ne pas redimensionner la surface du canvas quand un objet est
                // simplement déplacé/redimensionné : cela provoquait un redessin
                // complet (et un saut visuel) au relâchement.
                container.dataset.gpBoardDirty = '1';
                pushHistory();
                positionTextTools();
            });
            canvas.on('object:added', function (event) {
                if (!isRestoring && !(event.target && event.target.gpGuide)) {
                    container.dataset.gpBoardDirty = '1';
                    pushHistory();
                }
            });
            canvas.on('object:removed', function (event) {
                if (!isRestoring && !(event.target && event.target.gpGuide)) {
                    container.dataset.gpBoardDirty = '1';
                    pushHistory();
                }
            });

            if (hasStoredLayout) {
                var sanitizedLayout = sanitizeFabricJson(storedLayout.fabric);
                var objectCount = sanitizedLayout.objects ? sanitizedLayout.objects.length : 0;

                if (objectCount === 0) {
                    setLoading(false);
                    pushHistory();
                } else {
                    isRestoring = true;
                    var token = ++loadToken;
                    var loadGuard = window.setTimeout(function () {
                        if (token !== loadToken || !isRestoring) {
                            return;
                        }

                        isRestoring = false;
                        setLoading(false);
                        showMessage('La planche n’a pas pu être chargée entièrement.', false);
                    }, 15000);

                    try {
                        canvas.loadFromJSON(sanitizedLayout, function () {
                            window.clearTimeout(loadGuard);

                            if (token !== loadToken) {
                                return;
                            }

                            isRestoring = false;
                            canvas.setBackgroundColor(null);
                            prepareImageObjects();
                            refreshOverflowPads();
                            canvas.renderAll();
                            history = [];
                            historyIndex = -1;
                            pushHistory();
                            updateToolbar();
                            setLoading(false);
                            scheduleImageLevels(0);

                            if (canvas.getObjects().length === 0) {
                                showMessage(
                                    'La planche enregistrée est vide ou ses images ne sont plus disponibles.',
                                    false,
                                );
                            }
                        });
                    } catch (error) {
                        window.clearTimeout(loadGuard);

                        if (token === loadToken) {
                            isRestoring = false;
                            setLoading(false);
                            showMessage('La planche n’a pas pu être chargée.', false);
                        }
                    }
                }
            } else {
                pushHistory();
                setLoading(false);
            }

            syncPresetFromFormat();
            updateToolbar();
            fitCanvasDisplay(true);
        }

        function applyFormat() {
            if (isRestoring) {
                return;
            }

            var dpi = 300;
            var oldWidthCm = Number(format.widthCm) || 36;
            var oldHeightCm = Number(format.heightCm) || 24;
            var widthCm = Number(widthInput.value);
            var heightCm = Number(heightInput.value);

            if (!(widthCm > 0) || !(heightCm > 0)) {
                return;
            }

            // Conserve l'échelle actuelle en pixels par centimètre : augmenter la
            // largeur n'allonge que la droite, augmenter la hauteur n'allonge que le bas.
            var size = {
                width: Math.max(200, Math.round(baseWidth * (widthCm / oldWidthCm))),
                height: Math.max(200, Math.round(baseHeight * (heightCm / oldHeightCm)))
            };

            var oldWidth = baseWidth;
            var oldHeight = baseHeight;
            var geometryChanged = size.width !== oldWidth || size.height !== oldHeight;

            if (geometryChanged) {
                clearGuides();

                // Enregistre l'état courant (taille actuelle) avant de redimensionner,
                // pour que l'annulation restaure exactement la scène visible.
                pushHistory();
            }

            format.widthCm = widthCm;
            format.heightCm = heightCm;
            format.dpi = dpi;
            format.canvasWidth = size.width;
            format.canvasHeight = size.height;
            format.preset = null;

            if (geometryChanged) {
                // Le coin supérieur gauche reste l'origine du repère : on agrandit ou
                // réduit la planche vers la droite/bas sans déplacer les objets ni
                // changer le zoom de la vue.
                var originX = viewX + padLeft * viewScale;
                var originY = viewY + padTop * viewScale;

                setBoardSize(size.width, size.height);
                refreshOverflowPads();

                viewX = originX - padLeft * viewScale;
                viewY = originY - padTop * viewScale;
                applyViewTransform();

                scheduleRenderScale();
                scheduleImageLevels(0);
            }

            canvas.requestRenderAll();
            syncPresetFromFormat();
            pushHistory();
            updateToolbar();
            container.dataset.gpBoardDirty = '1';
        }

        function showFormatDecision(previousFormat, previousFabric, previousDirty, widthCm, heightCm, isMax) {
            hideFormatDecision();

            formatDecisionActive = true;
            applyFormatButton.disabled = true;
            setBackLinkDisabled(true);
            [newButton, saveButton, exportButton].forEach(function (button) {
                if (button) {
                    button.disabled = true;
                }
            });
            container.classList.add('gp-board--format-decision');

            var card = document.createElement('div');
            card.className = 'gp-board-format-decision';
            card.setAttribute('data-gp-board-format-decision', '1');

            var formatLabel = (isMax ? 'Max — ' : '')
                + String(widthCm).replace('.', ',')
                + ' × '
                + String(heightCm).replace('.', ',')
                + ' cm';
            var text = document.createElement('div');
            text.className = 'gp-board-format-decision__text';

            var title = document.createElement('div');
            title.className = 'gp-board-format-decision__title';
            title.textContent = formatKeepTitle.replace('{format}', formatLabel);

            var hint = document.createElement('div');
            hint.className = 'gp-board-format-decision__hint';
            hint.textContent = formatKeepBody;

            text.appendChild(title);
            text.appendChild(hint);

            var actions = document.createElement('div');
            actions.className = 'gp-board-format-decision__actions';

            var revertButton = document.createElement('button');
            revertButton.type = 'button';
            revertButton.className = 'btn btn-light btn-sm';
            revertButton.textContent = formatRevertText;
            revertButton.setAttribute('data-gp-format-revert', '1');

            var keepButton = document.createElement('button');
            keepButton.type = 'button';
            keepButton.className = 'btn btn-primary btn-sm';
            keepButton.textContent = formatKeepOk;
            keepButton.setAttribute('data-gp-format-keep', '1');

            actions.appendChild(revertButton);
            actions.appendChild(keepButton);
            card.appendChild(text);
            card.appendChild(actions);
            container.appendChild(card);
            formatDecisionCard = card;

            var editListener = function (event) {
                if (event && event.target && event.target.gpGuide) {
                    return;
                }

                resolveFormatDecision(true);
            };

            var detachEditListeners = function () {
                canvas.off('object:added', editListener);
                canvas.off('object:removed', editListener);
                canvas.off('object:modified', editListener);
                canvas.off('text:editing:exited', editListener);
            };

            var resolveFormatDecision = function (keep) {
                if (!formatDecisionActive) {
                    return;
                }

                detachEditListeners();
                hideFormatDecision();

                if (!keep) {
                    revertFormat(previousFormat, previousFabric, previousDirty);
                }
            };

            revertButton.addEventListener('click', function () {
                resolveFormatDecision(false);
            });

            keepButton.addEventListener('click', function () {
                resolveFormatDecision(true);
            });

            canvas.on('object:added', editListener);
            canvas.on('object:removed', editListener);
            canvas.on('object:modified', editListener);
            canvas.on('text:editing:exited', editListener);

            container.dispatchEvent(new CustomEvent('gp:board:format-decision', {
                bubbles: true,
                detail: {active: true}
            }));
        }

        function hideFormatDecision() {
            if (formatDecisionCard && formatDecisionCard.parentNode) {
                formatDecisionCard.parentNode.removeChild(formatDecisionCard);
            }

            formatDecisionCard = null;
            formatDecisionActive = false;
            applyFormatButton.disabled = false;
            setBackLinkDisabled(false);
            [newButton, saveButton, exportButton].forEach(function (button) {
                if (button) {
                    button.disabled = false;
                }
            });
            container.classList.remove('gp-board--format-decision');

            container.dispatchEvent(new CustomEvent('gp:board:format-decision', {
                bubbles: true,
                detail: {active: false}
            }));
        }

        function setBackLinkDisabled(disabled) {
            if (!backLink) {
                return;
            }

            backLink.classList.toggle('disabled', disabled);
            backLink.setAttribute('aria-disabled', disabled ? 'true' : 'false');

            if (disabled) {
                backLink.setAttribute('tabindex', '-1');
            } else {
                backLink.removeAttribute('tabindex');
            }
        }

        function revertFormat(previousFormat, previousFabric, previousDirty) {
            format.widthCm = previousFormat.widthCm;
            format.heightCm = previousFormat.heightCm;
            format.dpi = previousFormat.dpi;
            format.canvasWidth = previousFormat.canvasWidth;
            format.canvasHeight = previousFormat.canvasHeight;
            format.preset = previousFormat.preset || null;

            widthInput.value = String(format.widthCm);
            heightInput.value = String(format.heightCm);

            setBoardSize(previousFormat.canvasWidth, previousFormat.canvasHeight);
            canvas.setBackgroundColor(null);
            isRestoring = true;

            canvas.loadFromJSON(previousFabric, function () {
                isRestoring = false;
                canvas.setBackgroundColor(null);
                prepareImageObjects();
                canvas.renderAll();

                history = [];
                historyIndex = -1;
                pushHistory();
                syncPresetFromFormat();
                updateToolbar();
                fitCanvasDisplay(true);
                scheduleRenderScale();
                scheduleImageLevels(0);

                if (previousDirty) {
                    container.dataset.gpBoardDirty = '1';
                } else {
                    delete container.dataset.gpBoardDirty;
                }
            });
        }

        function openCrop(imageObject) {
            var image = imageMap[String(imageObject.gpImageId)];

            if (!image || !cropOverlay || !cropImage) {
                return;
            }

            var levels = entrySources(image);
            var previewWidth = Number(image.previewWidth) || 1600;
            var previewLevel = null;

            for (var i = 0; i < levels.length; i++) {
                if ((Number(levels[i].width) || 0) >= previewWidth) {
                    previewLevel = levels[i];
                    break;
                }
            }

            if (!previewLevel && levels.length) {
                previewLevel = levels[levels.length - 1];
            }

            var openOverlay = function () {
                cropImageObject = imageObject;
                var token = ++cropLoadToken;

                if (cropper) {
                    cropper.destroy();
                    cropper = null;
                }

                cropRatioButtons.forEach(function (button) {
                    button.classList.toggle('is-active', button.dataset.gpBoardCropRatio === 'free');
                });

                cropImage.removeAttribute('src');
                cropImage.onload = function () {
                    if (token !== cropLoadToken) {
                        return;
                    }

                    cropImage.onload = null;

                    cropper = new window.Cropper(cropImage, {
                        viewMode: 1,
                        autoCropArea: 0.9,
                        responsive: true,
                        background: false,
                        aspectRatio: NaN,
                        ready: function () {
                            if (cropImageObject && cropImageObject.gpCrop) {
                                try {
                                    cropper.setData(cropImageObject.gpCrop);
                                } catch (error) {
                                    // Ignore invalid old crop data.
                                }
                            }
                        }
                    });
                };

                cropImage.src = imageObject._gpSourceUrl || image.preview || image.url;
                cropOverlay.classList.add('is-open');

                if (cropImage.complete && cropImage.naturalWidth > 0) {
                    cropImage.onload();
                }
            };

            if (previewLevel
                && (Number(imageObject.gpPreviewWidth) || 0) < (Number(previewLevel.width) || 0) * 0.95) {
                setObjectSource(imageObject, previewLevel, openOverlay);
            } else {
                openOverlay();
            }
        }

        function closeCrop() {
            cropLoadToken++;

            if (cropper) {
                cropper.destroy();
                cropper = null;
            }

            if (cropOverlay) {
                cropOverlay.classList.remove('is-open');
            }

            cropImageObject = null;
        }

        function applyCrop() {
            if (!cropper || !cropImageObject) {
                return;
            }

            var data = cropper.getData(true);

            if (!data || data.width <= 0 || data.height <= 0) {
                return;
            }

            var object = cropImageObject;
            var oldCropX = object.cropX || 0;
            var oldCropY = object.cropY || 0;
            var oldCropWidth = object.width;
            var oldCropHeight = object.height;
            var dxSource = (data.x + data.width / 2) - (oldCropX + oldCropWidth / 2);
            var dySource = (data.y + data.height / 2) - (oldCropY + oldCropHeight / 2);
            var dx = dxSource * object.scaleX;
            var dy = dySource * object.scaleY;
            var angle = (object.angle || 0) * Math.PI / 180;
            var newLeft = object.left + dx * Math.cos(angle) - dy * Math.sin(angle);
            var newTop = object.top + dx * Math.sin(angle) + dy * Math.cos(angle);

            object.set({
                cropX: data.x,
                cropY: data.y,
                width: data.width,
                height: data.height,
                left: newLeft,
                top: newTop
            });

            object.gpCrop = {
                x: data.x,
                y: data.y,
                width: data.width,
                height: data.height
            };
            object.setCoords();

            refreshOverflowPads();
            canvas.renderAll();
            closeCrop();
            pushHistory();
            updateToolbar();
        }

        function removeEmptyTextObjects(objects) {
            if (isRestoring || !canvas) {
                return;
            }

            var toRemove = (objects || []).filter(function (object) {
                return isTextObject(object)
                    && object.canvas === canvas
                    && String(object.text || '').trim() === '';
            });

            if (!toRemove.length) {
                return;
            }

            var wasRestoring = isRestoring;
            isRestoring = true;
            toRemove.forEach(function (object) {
                canvas.remove(object);
            });
            isRestoring = wasRestoring;

            container.dataset.gpBoardDirty = '1';
            refreshOverflowPads();
            canvas.requestRenderAll();
            updateToolbar();
            pushHistory();
        }

        function deleteActive() {
            var active = canvas ? canvas.getActiveObject() : null;

            if (!active) {
                return;
            }

            var objects = active.type === 'activeSelection'
                ? active.getObjects().slice()
                : [active];
            var wasRestoring = isRestoring;

            isRestoring = true;
            canvas.discardActiveObject();
            objects.forEach(function (object) {
                canvas.remove(object);
            });
            isRestoring = wasRestoring;

            container.dataset.gpBoardDirty = '1';
            refreshOverflowPads();
            canvas.renderAll();
            updateToolbar();
            pushHistory();
        }

        function rectsIntersect(a, b) {
            return a.left < b.left + b.width
                && a.left + a.width > b.left
                && a.top < b.top + b.height
                && a.top + a.height > b.top;
        }

        function layerFront() {
            var active = canvas.getActiveObject();

            if (!active) {
                return;
            }

            if (active.type === 'activeSelection') {
                active.getObjects().slice().forEach(function (object) {
                    canvas.bringForward(object);
                    object.setCoords();
                });
                active.setCoords();
            } else {
                var objects = canvas.getObjects();
                var index = objects.indexOf(active);

                if (index < 0) {
                    return;
                }

                var rect = active.getBoundingRect(true, true);
                var target = null;

                for (var i = index + 1; i < objects.length; i++) {
                    var candidate = objects[i];

                    if (candidate.gpGuide) {
                        continue;
                    }

                    if (rectsIntersect(rect, candidate.getBoundingRect(true, true))) {
                        target = candidate;
                        break;
                    }
                }

                if (target) {
                    var steps = objects.indexOf(target) - index;

                    for (var step = 0; step < steps; step++) {
                        canvas.bringForward(active);
                    }
                } else if (index < objects.length - 1) {
                    canvas.bringForward(active);
                }

                active.setCoords();
            }

            canvas.requestRenderAll();
            container.dataset.gpBoardDirty = '1';
            pushHistory();
            updateToolbar();
        }

        function layerBack() {
            var active = canvas.getActiveObject();

            if (!active) {
                return;
            }

            if (active.type === 'activeSelection') {
                active.getObjects().slice().reverse().forEach(function (object) {
                    canvas.sendBackwards(object);
                    object.setCoords();
                });
                active.setCoords();
            } else {
                var objects = canvas.getObjects();
                var index = objects.indexOf(active);

                if (index < 0) {
                    return;
                }

                var rect = active.getBoundingRect(true, true);
                var target = null;

                for (var i = index - 1; i >= 0; i--) {
                    var candidate = objects[i];

                    if (candidate.gpGuide) {
                        continue;
                    }

                    if (rectsIntersect(rect, candidate.getBoundingRect(true, true))) {
                        target = candidate;
                        break;
                    }
                }

                if (target) {
                    var steps = index - objects.indexOf(target);

                    for (var step = 0; step < steps; step++) {
                        canvas.sendBackwards(active);
                    }
                } else if (index > 0) {
                    canvas.sendBackwards(active);
                }

                active.setCoords();
            }

            canvas.requestRenderAll();
            container.dataset.gpBoardDirty = '1';
            pushHistory();
            updateToolbar();
        }

        function dataUrlToBlob(dataUrl) {
            var parts = dataUrl.split(',');
            var match = parts[0].match(/:(.*?);/);
            var mime = match ? match[1] : 'image/jpeg';
            var binary = window.atob(parts[1] || '');
            var length = binary.length;
            var bytes = new Uint8Array(length);

            for (var i = 0; i < length; i++) {
                bytes[i] = binary.charCodeAt(i);
            }

            return new Blob([bytes], {type: mime});
        }

        function resetBoard() {
            if (!resetUrl || !canvas) {
                return;
            }

            confirmAction({
                header: resetConfirmTitle,
                body: resetConfirmBody,
                confirmText: resetConfirmOk,
                cancelText: confirmCancelText
            }).then(function (confirmed) {
                if (confirmed) {
                    doResetBoard();
                }
            });
        }

        function doResetBoard() {
            if (newButton) {
                newButton.disabled = true;
            }

            var formData = new FormData();
            formData.append(csrfParam, csrf);

            fetch(resetUrl, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data.success) {
                        throw new Error(data.message || 'Impossible de réinitialiser la planche.');
                    }

                    loadToken++;
                    isRestoring = false;
                    canvas.clear();
                    canvas.setBackgroundColor(null, function () {
                        canvas.renderAll();
                    });
                    canvas.discardActiveObject();

                    presetSelect.value = 'max';
                    applyFormat();

                    history = [];
                    historyIndex = -1;
                    pushHistory();
                    updateToolbar();
                    setLoading(false);
                    delete container.dataset.gpBoardDirty;
                    showMessage(data.message, true);
                })
                .catch(function (error) {
                    showMessage(error.message || 'Impossible de réinitialiser la planche.', false);
                })
                .finally(function () {
                    if (newButton) {
                        newButton.disabled = false;
                    }
                });
        }

        function buildExportFabricJson() {
            var json = canvas.toJSON([
                'gpImageId',
                'gpCrop',
                'gpPreviewWidth',
                'gpPreviewHeight',
            ]);

            json.background = '';
            json.backgroundImage = null;

            json.objects = (json.objects || []).filter(function (object) {
                return isTextObject(object)
                    || (object
                        && object.type === 'image'
                        && object.gpImageId !== null
                        && object.gpImageId !== undefined
                        && imageMap[String(object.gpImageId)]);
            }).map(function (object) {
                if (isTextObject(object)) {
                    return object;
                }

                var entry = imageMap[String(object.gpImageId)];
                var previewWidth = Number(object.gpPreviewWidth)
                    || Number(entry.previewWidth)
                    || 1000;
                var previewHeight = Number(object.gpPreviewHeight)
                    || Number(entry.previewHeight)
                    || previewWidth;
                var fullWidth = Number(entry.width) || previewWidth;
                var fullHeight = Number(entry.height) || previewHeight;
                var factorX = fullWidth / previewWidth;
                var factorY = fullHeight / previewHeight;

                object.cropX = (Number(object.cropX) || 0) * factorX;
                object.cropY = (Number(object.cropY) || 0) * factorY;
                object.width = (Number(object.width) || previewWidth) * factorX;
                object.height = (Number(object.height) || previewHeight) * factorY;
                object.scaleX = (Number(object.scaleX) || 1) / factorX;
                object.scaleY = (Number(object.scaleY) || 1) / factorY;
                object.src = entry.url;

                if (object.gpCrop) {
                    object.gpCrop = {
                        x: (Number(object.gpCrop.x) || 0) * factorX,
                        y: (Number(object.gpCrop.y) || 0) * factorY,
                        width: (Number(object.gpCrop.width) || 0) * factorX,
                        height: (Number(object.gpCrop.height) || 0) * factorY
                    };
                }

                return object;
            });

            return json;
        }

        function renderExportDataUrl(callback, errorCallback) {
            var exportWidth = cmToPx(format.widthCm, format.dpi);
            var multiplier = exportWidth / Math.max(1, baseWidth);
            var exportCanvas = new fabric.StaticCanvas(null, {
                width: baseWidth,
                height: baseHeight,
                backgroundColor: '#ffffff',
                enableRetinaScaling: false
            });

            if (exportCanvas.contextContainer) {
                exportCanvas.contextContainer.imageSmoothingEnabled = true;
                exportCanvas.contextContainer.imageSmoothingQuality = 'high';
            }
            var finished = false;
            var guard = window.setTimeout(function () {
                fail(new Error('Le rendu de la planche a expiré.'));
            }, 60000);

            function fail(error) {
                if (finished) {
                    return;
                }

                finished = true;
                window.clearTimeout(guard);
                exportCanvas.dispose();
                errorCallback(error);
            }

            try {
                exportCanvas.loadFromJSON(buildExportFabricJson(), function () {
                    if (finished) {
                        return;
                    }

                    exportCanvas.setBackgroundColor('#ffffff');

                    var dataUrl;

                    try {
                        dataUrl = exportCanvas.toDataURL({
                            format: 'jpeg',
                            quality: 0.92,
                            multiplier: multiplier,
                            enableRetinaScaling: false
                        });
                    } catch (error) {
                        fail(error);
                        return;
                    }

                    finished = true;
                    window.clearTimeout(guard);
                    exportCanvas.dispose();
                    callback(dataUrl);
                });
            } catch (error) {
                fail(error);
            }
        }

        function buildLayout() {
            clearGuides();

            var fabricJson = canvas.toJSON([
                'gpImageId',
                'gpCrop',
                'gpPreviewWidth',
                'gpPreviewHeight',
            ]);

            fabricJson.background = '';
            fabricJson.backgroundImage = null;

            return {
                widthCm: format.widthCm,
                heightCm: format.heightCm,
                dpi: format.dpi,
                canvasWidth: baseWidth,
                canvasHeight: baseHeight,
                preset: format.preset || null,
                fabric: fabricJson
            };
        }

        function setButtonBusy(button, spinner, busy) {
            if (button) {
                button.disabled = busy;
            }

            if (spinner) {
                spinner.classList.toggle('d-none', !busy);
            }
        }

        function saveBoard() {
            if (!saveUrl || !canvas) {
                return;
            }

            var layout = buildLayout();
            setButtonBusy(saveButton, saveSpinner, true);

            var formData = new FormData();
            formData.append('layout', JSON.stringify(layout));
            formData.append(csrfParam, csrf);

            fetch(saveUrl, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data.success) {
                        throw new Error(data.message || 'Impossible d’enregistrer la planche.');
                    }

                    delete container.dataset.gpBoardDirty;
                    container.dispatchEvent(new CustomEvent('gp:board:saved', {
                        bubbles: true,
                        detail: {layout: layout}
                    }));
                    showMessage(data.message, true);
                })
                .catch(function (error) {
                    showMessage(error.message || 'Impossible d’enregistrer la planche.', false);
                })
                .finally(function () {
                    setButtonBusy(saveButton, saveSpinner, false);
                });
        }

        function exportBoard() {
            if (!exportUrl || !canvas) {
                return;
            }

            var layout = buildLayout();
            setButtonBusy(exportButton, exportSpinner, true);

            renderExportDataUrl(function (dataUrl) {
                var blob;

                try {
                    blob = dataUrlToBlob(dataUrl);
                } catch (error) {
                    showMessage('Impossible de préparer l’image de la planche.', false);
                    setButtonBusy(exportButton, exportSpinner, false);
                    return;
                }

                var formData = new FormData();
                formData.append('layout', JSON.stringify(layout));
                formData.append('image', blob, 'planche.jpg');
                formData.append(csrfParam, csrf);

                fetch(exportUrl, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (data) {
                        if (!data.success) {
                            throw new Error(data.message || 'Impossible d’exporter la planche.');
                        }

                        delete container.dataset.gpBoardDirty;
                        showMessage(data.message, true);
                        appendThumb(data.image);
                        container.dispatchEvent(new CustomEvent('gp:board:exported', {
                            bubbles: true,
                            detail: { image: data.image }
                        }));
                    })
                    .catch(function (error) {
                        showMessage(error.message || 'Impossible d’exporter la planche.', false);
                    })
                    .finally(function () {
                        setButtonBusy(exportButton, exportSpinner, false);
                    });
            }, function () {
                showMessage('Impossible de générer l’image de la planche.', false);
                setButtonBusy(exportButton, exportSpinner, false);
            });
        }

        // Thumbnail interactions.
        Array.prototype.forEach.call(
            container.querySelectorAll('[data-gp-board-image-id]'),
            bindThumb
        );

        function canvasPointFromEvent(event) {
            if (!canvas) {
                return {x: 0, y: 0};
            }

            var pointer = canvas.getPointer(event);

            return {x: pointer.x, y: pointer.y};
        }

        function dragPreview(event) {
            if (!canvas) {
                return null;
            }

            var id = draggedImageId || event.dataTransfer.getData('text/plain');
            var image = imageMap[id];

            if (!image) {
                return null;
            }

            var thumb = thumbnailSize(image);
            var point = canvasPointFromEvent(event);
            var snap = snapRect({
                left: point.x - thumb.width / 2,
                top: point.y - thumb.height / 2,
                width: thumb.width,
                height: thumb.height
            }, null);

            clearGuides();

            if (snap.hasX) {
                addGuideLine('v', snap.guideX);
            }

            if (snap.hasY) {
                addGuideLine('h', snap.guideY);
            }

            return {
                image: image,
                x: point.x + snap.deltaX,
                y: point.y + snap.deltaY
            };
        }

        canvasWrap.addEventListener('dragover', function (event) {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
            dragPreview(event);
        });

        canvasWrap.addEventListener('dragleave', function (event) {
            if (!event.relatedTarget || !canvasWrap.contains(event.relatedTarget)) {
                clearGuides();
            }
        });

        canvasWrap.addEventListener('drop', function (event) {
            event.preventDefault();

            var preview = dragPreview(event);
            clearGuides();

            if (preview) {
                addImage(preview.image, preview.x, preview.y);
            }
        });

        if (undoButton) {
            undoButton.addEventListener('click', undo);
        }

        if (redoButton) {
            redoButton.addEventListener('click', redo);
        }

        if (saveButton) {
            saveButton.addEventListener('click', saveBoard);
        }

        if (exportButton) {
            exportButton.addEventListener('click', exportBoard);
        }

        if (newButton) {
            newButton.addEventListener('click', resetBoard);
        }

        container.querySelectorAll('[data-gp-board-action]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                var action = button.dataset.gpBoardAction;

                if (action === 'front') {
                    layerFront();
                } else if (action === 'back') {
                    layerBack();
                } else if (action === 'crop') {
                    var active = canvas.getActiveObject();

                    if (active && active.type === 'image') {
                        openCrop(active);
                    }
                } else if (action === 'delete') {
                    deleteActive();
                }
            });
        });

        if (gridButton) {
            gridButton.addEventListener('click', function () {
                setGridVisible(!gridVisible);
            });
        }

        if (snapButton) {
            snapButton.addEventListener('click', function () {
                setSnapEnabled(!snapEnabled);
            });
        }

        function isEditingField() {
            var active = canvas ? canvas.getActiveObject() : null;
            var element = document.activeElement;
            var tag = element ? element.tagName : '';

            return !!(active && active.isEditing)
                || tag === 'INPUT'
                || tag === 'TEXTAREA'
                || tag === 'SELECT'
                || (element && element.isContentEditable);
        }

        function canvasCursor() {
            if (shiftPressed) {
                return 'crosshair';
            }

            return 'grab';
        }

        function setShiftPressed(pressed) {
            if (shiftPressed === pressed) {
                return;
            }

            shiftPressed = pressed;

            if (!canvas) {
                return;
            }

            canvas.hoverCursor = pressed ? 'crosshair' : 'move';
            canvas.defaultCursor = canvasCursor();

            if (!panState) {
                canvas.setCursor(canvasCursor());
            }
        }

        function setSpacePressed(pressed) {
            if (spacePressed === pressed) {
                return;
            }

            spacePressed = pressed;

            if (!canvas) {
                return;
            }

            canvas.skipTargetFind = pressed;
            canvas.selection = false;
            canvas.defaultCursor = canvasCursor();

            if (!panState) {
                canvas.setCursor(canvasCursor());
            }
        }

        function onBoardKeyDown(event) {
            var key = event.key;
            var ctrl = event.ctrlKey || event.metaKey;

            if (document.querySelector('.modal.show')
                || (cropOverlay && cropOverlay.classList.contains('is-open'))) {
                return;
            }

            if (key === 'Shift') {
                if (!isEditingField()) {
                    setShiftPressed(true);
                }

                return;
            }

            if (key === ' ' || key === 'Spacebar') {
                if (isEditingField()) {
                    return;
                }

                event.preventDefault();
                setSpacePressed(true);
                return;
            }

            if (isEditingField()) {
                return;
            }

            if (ctrl && (key === 'z' || key === 'Z')) {
                event.preventDefault();

                if (event.shiftKey) {
                    redo();
                } else {
                    undo();
                }

                return;
            }

            if (ctrl && (key === 'y' || key === 'Y')) {
                event.preventDefault();
                redo();
                return;
            }

            if (ctrl && (key === 'a' || key === 'A')) {
                event.preventDefault();
                selectAllObjects();
                return;
            }

            if (key === 'Delete' && !event.altKey) {
                event.preventDefault();
                deleteActive();
            }
        }

        function onBoardKeyUp(event) {
            if (event.key === ' ' || event.key === 'Spacebar') {
                setSpacePressed(false);
            }

            if (event.key === 'Shift') {
                setShiftPressed(false);
            }
        }

        function releaseSpace() {
            setSpacePressed(false);
            setShiftPressed(false);
        }

        document.addEventListener('keydown', onBoardKeyDown);
        document.addEventListener('keyup', onBoardKeyUp);
        window.addEventListener('blur', releaseSpace);

        if (thumbs) {
            thumbs.addEventListener('wheel', function (event) {
                if (Math.abs(event.deltaY) <= Math.abs(event.deltaX)) {
                    return;
                }

                event.preventDefault();
                thumbs.scrollLeft += event.deltaY;
            }, {passive: false});
        }

        var shortcutsPanel = container.querySelector('.gp-board__shortcuts');

        if (shortcutsPanel) {
            shortcutsPanel.addEventListener('wheel', function (event) {
                event.stopPropagation();
            }, {passive: true});
        }

        if (addTextButton) {
            addTextButton.addEventListener('click', addText);
        }

        if (fontSelect) {
            fontSelect.addEventListener('change', function () {
                setActiveTextProperty('fontFamily', fontSelect.value);
            });
        }

        if (fontSizeInput) {
            fontSizeInput.addEventListener('change', function () {
                var size = Math.round(clampNumber(fontSizeInput.value, 8, 200, 32));
                fontSizeInput.value = String(size);
                setActiveTextProperty('fontSize', size);
            });
        }

        if (textColorInput) {
            textColorInput.addEventListener('input', function () {
                setActiveTextProperty('fill', textColorInput.value, false);
            });
            textColorInput.addEventListener('change', function () {
                setActiveTextProperty('fill', textColorInput.value);
            });
        }

        if (boldButton) {
            boldButton.addEventListener('click', toggleTextBold);
        }

        if (italicButton) {
            italicButton.addEventListener('click', toggleTextItalic);
        }

        alignButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                setActiveTextProperty('textAlign', button.dataset.gpBoardAlign);
            });
        });

        if (applyFormatButton) {
            applyFormatButton.addEventListener('click', applyFormat);
        }

        if (backLink) {
            backLink.addEventListener('click', function (event) {
                if (formatDecisionActive || container.dataset.gpBoardDirty !== '1') {
                    return;
                }

                var href = backLink.getAttribute('href');

                if (!href) {
                    return;
                }

                event.preventDefault();

                confirmAction({
                    header: 'Quitter la planche',
                    body: 'Les modifications non enregistrées seront perdues. Quitter ?',
                    confirmText: 'Quitter',
                    cancelText: confirmCancelText
                }).then(function (confirmed) {
                    if (confirmed) {
                        window.location.href = href;
                    }
                });
            });
        }

        presetSelect.addEventListener('change', function () {
            var preset = presets[presetSelect.value];

            if (preset && preset.width !== null && preset.height !== null) {
                widthInput.value = String(preset.width);
                heightInput.value = String(preset.height);
            }

            applyFormat();
        });

        function scheduleFormatApply() {
            window.clearTimeout(formatApplyTimer);
            formatApplyTimer = window.setTimeout(function () {
                formatApplyTimer = null;
                applyFormat();
            }, 280);
        }

        [widthInput, heightInput].forEach(function (input) {
            input.addEventListener('input', function () {
                scheduleFormatApply();
            });

            input.addEventListener('change', function () {
                window.clearTimeout(formatApplyTimer);
                formatApplyTimer = null;
                applyFormat();
            });
        });

        if (cropApplyButton) {
            cropApplyButton.addEventListener('click', applyCrop);
        }

        cropCancelButtons.forEach(function (button) {
            button.addEventListener('click', closeCrop);
        });

        cropRatioButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                if (!cropper) {
                    return;
                }

                var value = button.dataset.gpBoardCropRatio;
                cropper.setAspectRatio(value === 'free' ? NaN : Number(value));

                cropRatioButtons.forEach(function (other) {
                    other.classList.toggle('is-active', other === button);
                });
            });
        });

        if (window.ResizeObserver) {
            var observedWidth = canvasWrap.clientWidth;
            var observedHeight = canvasWrap.clientHeight;
            var wrapObserver = new window.ResizeObserver(function () {
                if (observedWidth === canvasWrap.clientWidth
                    && observedHeight === canvasWrap.clientHeight) {
                    return;
                }

                observedWidth = canvasWrap.clientWidth;
                observedHeight = canvasWrap.clientHeight;
                scheduleCanvasFit();
            });

            wrapObserver.observe(canvasWrap);
        }

        function onWindowResize() {
            fitBoardPageHeight();
            scheduleCanvasFit();
        }

        window.addEventListener('resize', onWindowResize);

        if (!(storedLayout && storedLayout.fabric)) {
            var defaultSize = computeCanvasSize(36, 24);
            format.widthCm = 36;
            format.heightCm = 24;
            format.canvasWidth = defaultSize.width;
            format.canvasHeight = defaultSize.height;
            format.preset = null;
            widthInput.value = String(format.widthCm);
            heightInput.value = String(format.heightCm);
        }

        fitBoardPageHeight();
        createCanvas();
        setGridVisible(false);
        setSnapEnabled(true);
        applyRenderScale(desiredRenderScale());
        fitCanvasDisplay(true);
        scheduleImageLevels(250);

        window.addEventListener('load', scheduleCanvasFit);
        window.setTimeout(scheduleCanvasFit, 400);
        window.setTimeout(scheduleCanvasFit, 1200);
        window.setTimeout(scheduleCanvasFit, 2500);
        window.setTimeout(scheduleCanvasFit, 4000);

        container.__gpBoardDestroy = function () {
            try {
                if (cropper) {
                    cropper.destroy();
                    cropper = null;
                }
            } catch (error) {
                // Ignore teardown issues from a partially initialized cropper.
            }

            if (wrapObserver) {
                wrapObserver.disconnect();
                wrapObserver = null;
            }

            window.removeEventListener('resize', onWindowResize);
            window.removeEventListener('mouseup', endPan);
            window.removeEventListener('blur', endPan);
            window.removeEventListener('blur', releaseSpace);
            document.removeEventListener('keydown', onBoardKeyDown);
            document.removeEventListener('keyup', onBoardKeyUp);
            canvasWrap.removeEventListener('mousedown', onWrapMouseDownCapture, true);
            unbindShiftMarqueeListeners();
            document.body.classList.remove('gp-board--shift-marquee');

            if (shiftMarqueeOverlay && shiftMarqueeOverlay.parentNode) {
                shiftMarqueeOverlay.parentNode.removeChild(shiftMarqueeOverlay);
            }

            shiftMarqueeOverlay = null;
            shiftMarqueeActive = false;
            shiftMarqueeStart = null;
            shiftMarqueePointer = null;
            shiftMarqueeBase = null;

            if (panRaf !== null) {
                window.cancelAnimationFrame(panRaf);
                panRaf = null;
            }

            if (workspaceCoverageTimer !== null) {
                window.clearTimeout(workspaceCoverageTimer);
                workspaceCoverageTimer = null;
            }

            if (canvas) {
                canvas.dispose();
                canvas = null;
            }

            delete container.dataset.gpBoardInitialized;
            delete container.__gpBoardDestroy;
        };
    }

    function init() {
        document.querySelectorAll('[data-gp-board]').forEach(initBoard);
    }

    function destroy(root) {
        (root || document).querySelectorAll('[data-gp-board]').forEach(function (board) {
            if (typeof board.__gpBoardDestroy === 'function') {
                board.__gpBoardDestroy();
            }
        });
    }

    window.GalleryPlusBoard = {
        init: init,
        destroy: destroy
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}(window, document));
