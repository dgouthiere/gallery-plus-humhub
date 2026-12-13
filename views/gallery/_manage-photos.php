<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\widgets\ImageGrid;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $imageItems array<int, array<string, mixed>> */
/* @var $imageCount int */
/* @var $isOwner bool */
/* @var $canOperate bool */
/* @var $canContribute bool */

$contributeUrl = $space->createUrl('/gallery_plus/gallery/contribute', [
    'id' => $gallery->id,
    'return' => 'manage',
]);
?>

<div class="gp-manage-photos">
    <div class="gp-manage-photos__bar">
        <?php if ($canContribute): ?>
            <?= Html::a(
                '<i class="fa fa-plus me-1" aria-hidden="true"></i>'
                . Html::encode(Yii::t('GalleryPlusModule.base', 'Ajouter des photos')),
                $contributeUrl,
                ['class' => 'btn btn-light btn-sm', 'encode' => false],
            ) ?>
        <?php endif; ?>

        <?php if ($canOperate && $imageCount > 1): ?>
            <span class="gp-manage-photos__hint">
                <?= Yii::t('GalleryPlusModule.base', 'Glissez les images pour modifier leur ordre.') ?>
            </span>
        <?php endif; ?>
    </div>

    <?php if (!$isOwner && $canOperate): ?>
        <div class="alert alert-light border gp-manage__notice">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Vous pouvez organiser l’ordre et la couverture. Les informations, la publication et la suppression sont réservées au propriétaire.',
            ) ?>
        </div>
    <?php endif; ?>

    <?= ImageGrid::widget([
        'items' => $imageItems,
        'draggable' => $canOperate,
        'reorderUrl' => $canOperate
            ? $space->createUrl('/gallery_plus/gallery/reorder-images', ['id' => $gallery->id])
            : null,
        'reorderParam' => 'order',
        'viewer' => true,
        'emptyText' => Yii::t('GalleryPlusModule.base', 'Aucune image dans cette galerie.'),
    ]) ?>
</div>
