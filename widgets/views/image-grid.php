<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\gallery_plus\widgets\ImageGrid;

/* @var $items array<int, array<string, mixed>> */
/* @var $draggable bool */
/* @var $viewer bool */
/* @var $reorderUrl string|null */
/* @var $reorderParam string */
/* @var $csrf string */
/* @var $emptyText string */
/* @var $showEmpty bool */
/* @var $options array<string, mixed> */

$attributes = is_array($options) ? $options : [];

$classes = ['gp-grid'];
if (empty($items)) {
    $classes[] = 'is-empty';
}
if (!empty($attributes['class'])) {
    $classes[] = $attributes['class'];
}
unset($attributes['class']);

$attributes = array_merge($attributes, [
    'class' => implode(' ', $classes),
    'data-gp-grid' => '1',
    'data-gp-draggable' => $draggable ? '1' : '0',
]);

if ($reorderUrl !== null && $reorderUrl !== '') {
    $attributes['data-gp-reorder-url'] = $reorderUrl;
    $attributes['data-gp-reorder-param'] = $reorderParam;
    $attributes['data-gp-csrf'] = (string)$csrf;
}

if ($viewer) {
    $attributes['data-gp-viewer'] = '1';
    $attributes['data-gp-viewer-prev-label'] = Yii::t('GalleryPlusModule.base', 'Voir la photo précédente');
    $attributes['data-gp-viewer-next-label'] = Yii::t('GalleryPlusModule.base', 'Voir la photo suivante');
    $attributes['data-gp-viewer-close-label'] = Yii::t('GalleryPlusModule.base', 'Fermer le visualisateur');
    $attributes['data-gp-viewer-dialog-label'] = Yii::t('GalleryPlusModule.base', 'Visualiseur d’images');
    $attributes['data-gp-viewer-open-label'] = Yii::t('GalleryPlusModule.base', 'Voir la photo');
    $attributes['data-gp-viewer-exif-label'] = Yii::t('GalleryPlusModule.base', 'Données EXIF');
    $attributes['data-gp-viewer-exif-title'] = Yii::t('GalleryPlusModule.base', 'Afficher les données EXIF');
    $attributes['data-gp-viewer-full-label'] = Yii::t('GalleryPlusModule.base', 'Original');
    $attributes['data-gp-viewer-full-title'] = Yii::t(
        'GalleryPlusModule.base',
        'Afficher l’image en qualité originale',
    );
    $attributes['data-gp-viewer-full-loading'] = Yii::t(
        'GalleryPlusModule.base',
        'Chargement de l’image originale…',
    );
    $attributes['data-gp-viewer-icon-close'] = (string)Icon::get('times');
    $attributes['data-gp-viewer-icon-prev'] = (string)Icon::get('chevron-left');
    $attributes['data-gp-viewer-icon-next'] = (string)Icon::get('chevron-right');
    $attributes['data-gp-viewer-icon-exif'] = (string)Icon::get('ellipsis-h');
    $attributes['data-gp-viewer-icon-full'] = (string)Icon::get('picture-o');
    $attributes['data-gp-viewer-icon-full-loading'] = (string)Icon::get('refresh')->class('fa-spin');
}
?>
<div<?= Html::renderTagAttributes($attributes) ?>>
    <div class="gp-grid__rows" data-gp-grid-rows>
        <?php foreach ($items as $item): ?>
            <?= $this->renderFile(ImageGrid::viewFile('image-grid-item'), [
                'item' => $item,
                'draggable' => $draggable && !$item['template'],
                'viewer' => $viewer && !$item['template'],
            ]) ?>
        <?php endforeach; ?>
    </div>

    <?php if ($showEmpty): ?>
        <div class="gp-grid__empty"><?= Html::encode($emptyText) ?></div>
    <?php endif; ?>
</div>
