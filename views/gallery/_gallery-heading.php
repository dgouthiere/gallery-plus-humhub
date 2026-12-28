<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\components\ImageVariant;
use humhub\modules\gallery_plus\models\Gallery;

/* @var $gallery Gallery */
/* @var $titleTag string */
/* @var $showDescription bool */
/* @var $showCover bool */

$titleTag = $titleTag ?? 'h1';
$titleTag = in_array($titleTag, ['h1', 'h2', 'h3'], true) ? $titleTag : 'h1';
$showDescription = $showDescription ?? true;
$showCover = $showCover ?? true;
$cover = $showCover ? $gallery->getDisplayedCoverImage() : null;
$coverRatio = $cover !== null ? number_format($cover->getRatio(), 4, '.', '') : '1';
$creator = $gallery->creator;
$authorName = $creator !== null ? trim((string)$creator->displayName) : '';
?>

<div class="gp-gallery-heading">
    <div class="gp-gallery-heading__main">
        <div class="gp-gallery-heading__text">
            <<?= $titleTag ?> class="gp-gallery-heading__title"><?= Html::encode($gallery->title) ?></<?= $titleTag ?>>

            <?php if ($authorName !== ''): ?>
                <div class="gp-gallery-heading__author">
                    <?= Html::encode(Yii::t('GalleryPlusModule.base', 'par {name}', ['name' => $authorName])) ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($showCover && $cover !== null): ?>
            <span
                class="gp-gallery-heading__cover"
                style="--gp-gallery-cover-ratio: <?= $coverRatio ?>;"
            >
                <img
                    src="<?= Html::encode($cover->getThumbUrl(ImageVariant::WIDTH_STRIP, $gallery)) ?>"
                    alt="<?= Html::encode($gallery->title) ?>"
                    decoding="async"
                >
            </span>
        <?php endif; ?>
    </div>

    <?php if ($showDescription && trim((string)$gallery->description) !== ''): ?>
        <div class="gp-gallery-heading__description">
            <?= Html::encode($gallery->description) ?>
        </div>
    <?php endif; ?>
</div>
