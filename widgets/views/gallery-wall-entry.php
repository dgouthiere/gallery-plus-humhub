<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryAsset;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */

GalleryAsset::register($this);

$cover = $gallery->getDisplayedCoverImage();
$url = $gallery->getUrl();
?>
<div class="gallery-plus-activity gallery-plus-activity--gallery">
    <div class="gallery-plus-activity__header">
        <strong class="gallery-plus-activity__title">
            <?= Html::a($gallery->title, $url) ?>
        </strong>

        <?php if ($gallery->description): ?>
            <div class="gallery-plus-activity__description">
                <?= Html::encode($gallery->description) ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($cover !== null): ?>
        <a class="gallery-plus-activity__media" href="<?= Html::encode($url) ?>">
            <img
                src="<?= Html::encode($cover->getThumbUrl(1200)) ?>"
                alt="<?= Html::encode($gallery->title) ?>"
                loading="lazy"
            >
        </a>
    <?php endif; ?>
</div>
