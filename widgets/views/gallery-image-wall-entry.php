<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryWallAsset;
use humhub\modules\gallery_plus\components\ImageVariant;

/* @var $image \humhub\modules\gallery_plus\models\GalleryImage */

GalleryWallAsset::register($this);

$gallery = $image->gallery;
$galleryUrl = $gallery !== null ? $gallery->getUrl() : '';
$imageUrl = $image->getUrl();
$cover = $gallery !== null ? $gallery->getDisplayedCoverImage() : null;
$extraImages = max(0, (int)$image->stream_batch_size - 1);
$alt = $image->getContentDescription();

$moreLabel = $extraImages > 1
    ? Yii::t('GalleryPlusModule.base', '⋯ + {count} images', ['count' => $extraImages])
    : Yii::t('GalleryPlusModule.base', '⋯ + {count} image', ['count' => $extraImages]);
?>
<div class="gallery-plus-activity gallery-plus-activity--update">
    <div class="gallery-plus-activity__update-header">
        <?php if ($cover !== null): ?>
            <img
                class="gallery-plus-activity__mini-cover"
                src="<?= Html::encode($cover->getThumbUrl(ImageVariant::WIDTH_THUMB)) ?>"
                alt=""
                loading="lazy"
                decoding="async"
            >
        <?php endif; ?>

        <div class="gallery-plus-activity__update-heading">
            <div class="gallery-plus-activity__update-kicker">
                <?= Yii::t('GalleryPlusModule.base', 'Mise à jour de la galerie') ?>
            </div>

            <strong class="gallery-plus-activity__title">
                <?php if ($galleryUrl !== ''): ?>
                    <?= Html::a($gallery !== null ? $gallery->title : '', $galleryUrl) ?>
                <?php elseif ($gallery !== null): ?>
                    <?= Html::encode($gallery->title) ?>
                <?php endif; ?>
            </strong>
        </div>
    </div>

    <a class="gallery-plus-activity__media" href="<?= Html::encode($imageUrl) ?>">
        <img
            src="<?= Html::encode($image->getThumbUrl(ImageVariant::WIDTH_WALL)) ?>"
            alt="<?= Html::encode($alt) ?>"
            loading="lazy"
            decoding="async"
        >
    </a>

    <?php if ($extraImages > 0): ?>
        <div class="gallery-plus-activity__more">
            <?= Html::a($moreLabel, $imageUrl) ?>
        </div>
    <?php endif; ?>
</div>
