<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryFiltersAsset;
use humhub\modules\gallery_plus\assets\GalleryManageAsset;
use humhub\modules\gallery_plus\assets\GalleryViewAsset;
use humhub\modules\gallery_plus\widgets\GalleryFilterPanel;
use humhub\modules\gallery_plus\widgets\ImageGrid;

/* @var $space \humhub\modules\space\models\Space */
/* @var $search \humhub\modules\gallery_plus\models\GalleryImageSearch */
/* @var $images \humhub\modules\gallery_plus\models\GalleryImage[] */
/* @var $imageItems array<int, array<string, mixed>> */
/* @var $lastGroupValue int */
/* @var $lastAuthorId int */
/* @var $memberOptions array<int, string> */
/* @var $galleryOwnerOptions array<int, string> */
/* @var $genreTagOptions array<int, string> */
/* @var $keywordTagOptions array<int, string> */
/* @var $projectOptions array<int, string> */
/* @var $filtered bool */
/* @var $hasMore bool */
/* @var $nextOffset int */
/* @var $csrf string */
/* @var $csrfParam string */

GalleryFiltersAsset::register($this);
GalleryViewAsset::register($this);

if (!Yii::$app->user->isGuest) {
    GalleryManageAsset::register($this);
}

$listUrl = $space->createUrl('/gallery_plus/gallery/all-images-page');
$lastGroupValue = $lastGroupValue ?? $lastAuthorId ?? 0;
?>

<div
    class="gallery-plus-view gallery-plus-all-images"
    data-gp-all-images
    data-gp-selection-root="1"
    data-list-url="<?= Html::encode($listUrl) ?>"
    data-next-offset="<?= (int)$nextOffset ?>"
    data-has-more="<?= $hasMore ? '1' : '0' ?>"
    data-last-group-value="<?= (int)$lastGroupValue ?>"
    data-last-author-id="<?= (int)$lastGroupValue ?>"
>
    <div class="gallery-plus-view__hero">
        <div class="gallery-plus-view__info">
            <div class="gallery-plus-view__title-row">
                <h2><?= Yii::t('GalleryPlusModule.base', 'Toutes les photos de l’espace') ?></h2>
            </div>
        </div>

        <?php if (!empty($imageItems)): ?>
            <?= $this->render('_selection-controls', [
                'selectedOne' => Yii::t('GalleryPlusModule.base', '1 photo sélectionnée'),
                'selectedMany' => Yii::t('GalleryPlusModule.base', '{count} photos sélectionnées'),
                'showHint' => false,
            ]) ?>
        <?php endif; ?>
    </div>

    <?= GalleryFilterPanel::widget([
        'search' => $search,
        'space' => $space,
        'context' => 'all-photos',
        'actionUrl' => $space->createUrl('/gallery_plus/gallery/all-images'),
        'resetUrl' => $space->createUrl('/gallery_plus/gallery/all-images'),
        'filtered' => $filtered,
        'filterBodyId' => 'gallery-plus-all-images-filter-body',
        'headerExtra' => !empty($imageItems)
            ? $this->render('_selection-hint', ['hintClass' => 'gallery-plus-selection__hint--filters'])
            : '',
        'memberOptions' => $memberOptions,
        'galleryOwnerOptions' => $galleryOwnerOptions ?? [],
        'projectOptions' => $projectOptions,
        'genreTagOptions' => $genreTagOptions,
        'keywordTagOptions' => $keywordTagOptions,
    ]) ?>

    <div class="gallery-plus-view__images">
        <?= ImageGrid::widget([
            'items' => $imageItems,
            'draggable' => false,
            'viewer' => true,
            'emptyText' => $filtered
                ? Yii::t('GalleryPlusModule.base', 'Aucune photo pour ces filtres.')
                : Yii::t('GalleryPlusModule.base', 'Aucune photo dans cet espace.'),
        ]) ?>
    </div>

    <?php if ($hasMore): ?>
        <div class="gallery-plus-all-images__more">
            <button
                type="button"
                class="btn btn-light"
                data-gp-all-images-more
                data-loading-label="<?= Yii::t('GalleryPlusModule.base', 'Chargement…') ?>"
            >
                <?= Yii::t('GalleryPlusModule.base', 'Charger plus') ?>
            </button>
        </div>
    <?php endif; ?>
</div>
