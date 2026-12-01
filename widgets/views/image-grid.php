<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\widgets\ImageGrid;

/* @var $items array<int, array<string, mixed>> */
/* @var $draggable bool */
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
?>
<div<?= Html::renderTagAttributes($attributes) ?>>
    <div class="gp-grid__rows" data-gp-grid-rows>
        <?php foreach ($items as $item): ?>
            <?= $this->renderFile(ImageGrid::viewFile('image-grid-item'), [
                'item' => $item,
                'draggable' => $draggable && !$item['template'],
            ]) ?>
        <?php endforeach; ?>
    </div>

    <?php if ($showEmpty): ?>
        <div class="gp-grid__empty"><?= Html::encode($emptyText) ?></div>
    <?php endif; ?>
</div>
