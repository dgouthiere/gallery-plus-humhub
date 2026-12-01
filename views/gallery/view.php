<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryAsset;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */

GalleryAsset::register($this);
?>

<div class="gallery-plus-view">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h2><?= Html::encode($gallery->title) ?></h2>
            <?php if ($gallery->description): ?>
                <p class="text-muted"><?= nl2br(Html::encode($gallery->description)) ?></p>
            <?php endif; ?>
        </div>
        <a class="btn btn-light" href="<?= $space->createUrl('/gallery_plus/gallery') ?>">
            <?= Yii::t('GalleryPlusModule.base', 'Retour aux galeries') ?>
        </a>
    </div>

    <?php if ($gallery->coverFile !== null): ?>
        <img
            class="gallery-plus-view__cover"
            src="<?= Html::encode($gallery->getCoverUrl()) ?>"
            alt="<?= Html::encode($gallery->title) ?>"
        >
    <?php endif; ?>
</div>
