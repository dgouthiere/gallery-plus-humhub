<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\gallery_plus\assets\GalleryListAsset;
use humhub\modules\gallery_plus\widgets\GalleryFilterPanel;
use humhub\modules\gallery_plus\widgets\GalleryGrid;

/* @var $space \humhub\modules\space\models\Space */
/* @var $search \humhub\modules\gallery_plus\models\GallerySearch */
/* @var $galleries \humhub\modules\gallery_plus\models\Gallery[] */
/* @var $isOwner bool */
/* @var $filtered bool */
/* @var $hasMore bool */
/* @var $canCreate bool */
/* @var $memberOptions array<int, string> */
/* @var $galleryOwnerOptions array<int, string> */
/* @var $genreTagOptions array<int, string> */
/* @var $keywordTagOptions array<int, string> */
/* @var $projectOptions array<int, string> */

GalleryListAsset::register($this);

$lastGroupValue = isset($lastGroupValue) ? (int)$lastGroupValue : 0;
$gridHtml = isset($gridHtml) ? (string)$gridHtml : null;
$nextOffset = isset($nextOffset) ? (int)$nextOffset : count($galleries ?? []);
?>

<div class="gallery-plus">
    <div class="gallery-plus__header">
        <div>
            <h2 class="gallery-plus__title"><?= Yii::t('GalleryPlusModule.base', 'Galeries') ?></h2>
        </div>
        <?php if ($canCreate): ?>
            <a class="btn btn-primary gallery-plus__new" href="<?= $space->createUrl('/gallery_plus/gallery/create') ?>">
                <?= Icon::get('picture-o')->class('me-1') ?>
                <?= Yii::t('GalleryPlusModule.base', 'Nouvelle Galerie') ?>
            </a>
        <?php endif; ?>
    </div>

    <?= GalleryFilterPanel::widget([
        'search' => $search,
        'space' => $space,
        'context' => 'galleries',
        'actionUrl' => $space->createUrl('/gallery_plus/gallery'),
        'resetUrl' => $space->createUrl('/gallery_plus/gallery'),
        'filtered' => $filtered,
        'filterBodyId' => 'gallery-plus-filter-body',
        'headerExtra' => $this->render('_filter-view-toggle'),
        'memberOptions' => $memberOptions,
        'galleryOwnerOptions' => $galleryOwnerOptions ?? [],
        'projectOptions' => $projectOptions,
        'genreTagOptions' => $genreTagOptions,
        'keywordTagOptions' => $keywordTagOptions,
    ]) ?>

    <div
        id="gallery-plus-list"
        class="gallery-plus-list"
        data-owner="<?= $isOwner ? '1' : '0' ?>"
        data-filtered="<?= $filtered ? '1' : '0' ?>"
        data-has-more="<?= $hasMore ? '1' : '0' ?>"
        data-next-offset="<?= (int)$nextOffset ?>"
        data-last-group-value="<?= (int)$lastGroupValue ?>"
        data-last-author-id="<?= (int)$lastGroupValue ?>"
        data-list-url="<?= $space->createUrl('/gallery_plus/gallery/list') ?>"
        data-gp-comment-count-url="<?= Html::encode($space->createUrl('/gallery_plus/gallery/comment-count')) ?>"
    >
        <?php if ($gridHtml !== null): ?>
            <?= $gridHtml ?>
        <?php else: ?>
            <?= GalleryGrid::widget([
                'id' => 'gallery-plus-grid',
                'galleries' => $galleries ?? [],
                'space' => $space,
                'group' => $search->group,
            ]) ?>
        <?php endif; ?>

        <?php if ($hasMore): ?>
            <div class="gallery-plus-sentinel" data-gallery-sentinel>
                <button type="button" class="btn btn-light" data-gallery-load-more>
                    <?= Yii::t('GalleryPlusModule.base', 'Charger plus') ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>
