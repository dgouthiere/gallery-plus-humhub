<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\widgets\ImageGrid;

/* @var $item array<string, mixed> */
/* @var $draggable bool */
/* @var $viewer bool */

$options = is_array($item['options']) ? $item['options'] : [];

if ((string)$item['section'] !== '') {
    ?>
    <div class="gp-grid__section">
        <span class="gp-grid__section-title"><?= Html::encode($item['section']) ?></span>
    </div>
    <?php
    return;
}

$hasImage = $item['imageUrl'] !== null && $item['imageUrl'] !== '';
$alt = $item['alt'] !== '' ? $item['alt'] : $item['title'];
$datesChanged = (string)$item['changedText'];

$classes = ['gp-grid__item'];
if ($draggable) {
    $classes[] = 'gp-grid__item--draggable';
}
if ($viewer && $hasImage) {
    $classes[] = 'gp-grid__item--viewable';
}
if (!empty($item['caption'])) {
    $classes[] = 'gp-grid__item--caption';
}

if (!empty($item['caption']) && (float)$item['ratio'] < 0.95) {
    $classes[] = 'gp-grid__item--narrow';
}
if (($item['status']['variant'] ?? '') === 'draft') {
    $classes[] = 'gp-grid__item--draft';
}
if (!empty($item['hasComments'])) {
    $classes[] = 'gp-grid__item--has-comments';
}
if (!empty($options['class'])) {
    $classes[] = $options['class'];
}
unset($options['class']);

$ratio = rtrim(rtrim(number_format((float)$item['ratio'], 4, '.', ''), '0'), '.');
$style = '--gp-ratio: ' . ($ratio !== '' ? $ratio : '1') . ';';
if (!empty($options['style'])) {
    $style .= ' ' . $options['style'];
}
unset($options['style']);

$attributes = array_merge($options, [
    'class' => implode(' ', $classes),
    'data-gp-item' => '1',
    'data-gp-item-id' => (string)$item['id'],
    'style' => $style,
]);

if ($item['existing']) {
    $attributes['data-gp-existing'] = '1';
}

if (!$draggable) {
    $attributes['data-gp-draggable'] = 'false';
}

foreach ($item['data'] as $name => $value) {
    $name = preg_replace('/^data-/', '', (string)$name);
    if ($name !== '') {
        $attributes['data-' . $name] = $value;
    }
}

if ($viewer && $hasImage) {
    $attributes['data-gp-viewer-open'] = '1';
    $attributes['data-gp-viewer-url'] = (string)($item['viewerUrl'] ?: $item['imageUrl']);
    $attributes['data-gp-viewer-full-url'] = (string)($item['viewerFullUrl'] ?: $item['viewerUrl'] ?: $item['imageUrl']);
    $attributes['data-gp-viewer-thumb'] = (string)($item['viewerThumb'] ?: $item['imageUrl']);
    $attributes['data-gp-viewer-ratio'] = (string)$item['ratio'];
    $attributes['data-gp-viewer-alt'] = $alt;

    if ((string)$item['exifUrl'] !== '') {
        $attributes['data-gp-viewer-exif-url'] = (string)$item['exifUrl'];
    }
}

$imageTitle = $viewer && $hasImage
    ? Yii::t('GalleryPlusModule.base', 'Voir la photo')
    : '';
?>
<div<?= Html::renderTagAttributes($attributes) ?>>
    <?php if (!empty($item['selectable'])): ?>
        <label class="gp-grid__select" data-gp-select-wrap>
            <input
                type="checkbox"
                class="form-check-input gp-grid__select-input"
                data-gp-select-image
                value="<?= Html::encode((string)$item['id']) ?>"
                aria-label="<?= Yii::t('GalleryPlusModule.base', 'Sélectionner cette image') ?>"
            >
        </label>
    <?php endif; ?>

    <div class="gp-grid__media">
        <?php if ($hasImage || $item['template']): ?>
        <?php if ($item['href'] !== null && $item['href'] !== '' && !$item['template']): ?>
            <a class="gp-grid__link" href="<?= Html::encode($item['href']) ?>" draggable="false"<?= Html::renderTagAttributes($item['linkAttributes']) ?>>
                <img
                    class="gp-grid__image"
                    src="<?= Html::encode((string)$item['imageUrl']) ?>"
                    alt="<?= Html::encode($alt) ?>"
                    <?= $imageTitle !== '' ? 'title="' . Html::encode($imageTitle) . '"' : '' ?>
                    <?= $item['template'] ? 'draggable="false"' : 'loading="lazy" draggable="false"' ?>
                >
            </a>
        <?php else: ?>
            <span class="gp-grid__link">
                <img
                    class="gp-grid__image"
                    src="<?= Html::encode((string)$item['imageUrl']) ?>"
                    alt="<?= Html::encode($alt) ?>"
                    <?= $imageTitle !== '' ? 'title="' . Html::encode($imageTitle) . '"' : '' ?>
                    <?= $item['template'] ? 'draggable="false"' : 'loading="lazy" draggable="false"' ?>
                >
            </span>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($item['href'] !== null && $item['href'] !== ''): ?>
            <a class="gp-grid__link gp-grid__link--empty" href="<?= Html::encode($item['href']) ?>" draggable="false"<?= Html::renderTagAttributes($item['linkAttributes']) ?>>
                <span><?= Html::encode($item['emptyLabel']) ?></span>
            </a>
        <?php else: ?>
            <span class="gp-grid__link gp-grid__link--empty">
                <span><?= Html::encode($item['emptyLabel']) ?></span>
            </span>
        <?php endif; ?>
    <?php endif; ?>

    <div class="gp-grid__overlay">
        <div class="gp-grid__top">
            <div class="gp-grid__title" data-gp-title>
                <?php if ((string)$item['galleryTitle'] !== ''): ?>
                    <span
                        class="gp-grid__gallery-context"
                        title="<?= Html::encode($item['galleryTitle']) ?>"
                    >
                        <?= Html::encode($item['galleryTitle']) ?>
                    </span>
                <?php endif; ?>

                <span class="gp-grid__image-context" title="<?= Html::encode($item['title']) ?>">
                    <?= Html::encode($item['title']) ?>
                </span>
            </div>

            <?php if ($datesChanged !== ''): ?>
                <div class="gp-grid__dates">
                    <div class="gp-grid__date-changed" title="<?= Html::encode($datesChanged) ?>"><?= Html::encode($datesChanged) ?></div>
                </div>
            <?php endif; ?>

            <?php if (!empty($item['menu']) || (string)$item['meta'] !== ''): ?>
                <div class="dropdown">
                    <button
                        type="button"
                        class="gp-grid__toggle"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="<?= !empty($item['menu'])
                            ? Yii::t('GalleryPlusModule.base', 'Informations et options')
                            : Yii::t('GalleryPlusModule.base', 'Informations') ?>"
                    >
                        <i class="fa fa-ellipsis-h" aria-hidden="true"></i>
                    </button>

                    <div class="dropdown-menu dropdown-menu-end gp-grid__menu">
                        <?php if ((string)$item['meta'] !== ''): ?>
                            <div class="gp-grid__meta"><?= $item['meta'] ?></div>
                        <?php endif; ?>

                        <?php if (!empty($item['menu'])): ?>
                            <?php if ((string)$item['meta'] !== ''): ?>
                                <div class="dropdown-divider"></div>
                            <?php endif; ?>

                            <?php foreach ($item['menu'] as $option): ?>
                                <?= $this->renderFile(ImageGrid::viewFile('_menu-option'), ['option' => $option]) ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="gp-grid__bottom">
            <?php if (!empty($item['status'])): ?>
                <div
                    class="gp-grid__status gp-grid__status--<?= Html::encode($item['status']['variant']) ?>"
                    title="<?= Html::encode($item['status']['title'] !== '' ? $item['status']['title'] : $item['status']['label']) ?>"
                ><?= Html::encode($item['status']['label']) ?></div>
            <?php endif; ?>

            <?php if (empty($item['caption']) && (string)$item['addons'] !== ''): ?>
                <div class="gp-grid__addons" data-gp-addons data-gp-no-viewer><?= $item['addons'] ?></div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($item['caption'])): ?>
        <?php
        $captionTitle = (string)($item['captionTitle'] !== ''
            ? $item['captionTitle']
            : (!empty($item['captionTitleFallback']) ? $item['title'] : ''));
        $captionAuthor = (string)$item['captionSubtitle'];
        $captionDescription = (string)$item['description'];
        ?>

        <div class="gp-grid__caption gp-grid__caption--on-image">
            <?php if ($captionTitle !== ''): ?>
                <div class="gp-grid__caption-title" title="<?= Html::encode($captionTitle) ?>">
                    <?= Html::encode($captionTitle) ?>
                </div>
            <?php endif; ?>

            <?php if ($captionAuthor !== ''): ?>
                <div class="gp-grid__caption-author" title="<?= Html::encode($captionAuthor) ?>">
                    <?= Html::encode($captionAuthor) ?>
                </div>
            <?php endif; ?>

            <?php if ($captionDescription !== ''): ?>
                <div class="gp-grid__caption-description"><?= $captionDescription ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    </div>

    <?php if (!empty($item['caption']) && (!empty($item['status']) || (string)$item['addons'] !== '')): ?>
        <div class="gp-grid__footer" data-gp-no-viewer>
            <?php if (!empty($item['status'])): ?>
                <div
                    class="gp-grid__status gp-grid__status--<?= Html::encode($item['status']['variant']) ?>"
                    title="<?= Html::encode($item['status']['title'] !== '' ? $item['status']['title'] : $item['status']['label']) ?>"
                ><?= Html::encode($item['status']['label']) ?></div>
            <?php endif; ?>

            <?php if ((string)$item['addons'] !== ''): ?>
                <div class="gp-grid__addons" data-gp-addons data-gp-no-viewer><?= $item['addons'] ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
