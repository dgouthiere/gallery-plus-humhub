<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\widgets\ImageGrid;

/* @var $item array<string, mixed> */
/* @var $draggable bool */
/* @var $viewer bool */

$options = is_array($item['options']) ? $item['options'] : [];

$hasImage = $item['imageUrl'] !== null && $item['imageUrl'] !== '';
$alt = $item['alt'] !== '' ? $item['alt'] : $item['title'];

$classes = ['gp-grid__item'];
if ($draggable) {
    $classes[] = 'gp-grid__item--draggable';
}
if ($viewer && $hasImage) {
    $classes[] = 'gp-grid__item--viewable';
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
    $attributes['title'] = Yii::t('GalleryPlusModule.base', 'Voir la photo');
}
?>
<div<?= Html::renderTagAttributes($attributes) ?>>
    <?php if ($hasImage || $item['template']): ?>
        <?php if ($item['href'] !== null && $item['href'] !== '' && !$item['template']): ?>
            <a class="gp-grid__link" href="<?= Html::encode($item['href']) ?>" draggable="false"<?= Html::renderTagAttributes($item['linkAttributes']) ?>>
                <img
                    class="gp-grid__image"
                    src="<?= Html::encode((string)$item['imageUrl']) ?>"
                    alt="<?= Html::encode($alt) ?>"
                    <?= $item['template'] ? 'draggable="false"' : 'loading="lazy" draggable="false"' ?>
                >
            </a>
        <?php else: ?>
            <span class="gp-grid__link">
                <img
                    class="gp-grid__image"
                    src="<?= Html::encode((string)$item['imageUrl']) ?>"
                    alt="<?= Html::encode($alt) ?>"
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
            <div class="gp-grid__title" data-gp-title><?= Html::encode($item['title']) ?></div>

            <?php if (!empty($item['menu'])): ?>
                <div class="dropdown">
                    <button
                        type="button"
                        class="gp-grid__toggle"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="<?= Yii::t('GalleryPlusModule.base', 'Options') ?>"
                    >
                        <i class="fa fa-ellipsis-h" aria-hidden="true"></i>
                    </button>

                    <div class="dropdown-menu dropdown-menu-end gp-grid__menu">
                        <?php if ((string)$item['meta'] !== ''): ?>
                            <div class="gp-grid__meta"><?= $item['meta'] ?></div>
                            <div class="dropdown-divider"></div>
                        <?php endif; ?>

                        <?php foreach ($item['menu'] as $option): ?>
                            <?= $this->renderFile(ImageGrid::viewFile('_menu-option'), ['option' => $option]) ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($item['status'])): ?>
            <div
                class="gp-grid__status gp-grid__status--<?= Html::encode($item['status']['variant']) ?>"
                title="<?= Html::encode($item['status']['title'] !== '' ? $item['status']['title'] : $item['status']['label']) ?>"
            ><?= Html::encode($item['status']['label']) ?></div>
        <?php endif; ?>
    </div>
</div>
