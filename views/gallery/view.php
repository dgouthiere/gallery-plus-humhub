<?php

use humhub\helpers\Html;
use humhub\modules\comment\widgets\CommentLink;
use humhub\modules\content\widgets\ContentObjectLinks;
use humhub\modules\gallery_plus\assets\GalleryFiltersAsset;
use humhub\modules\gallery_plus\assets\GalleryFullscreenAsset;
use humhub\modules\gallery_plus\assets\GalleryManageAsset;
use humhub\modules\gallery_plus\assets\GalleryViewAsset;
use humhub\modules\gallery_plus\components\GalleryNavigationContext;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\widgets\GalleryFilterPanel;
use humhub\modules\gallery_plus\widgets\GalleryImageItems;
use humhub\modules\gallery_plus\widgets\ImageGrid;
use humhub\widgets\bootstrap\Button;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $images \humhub\modules\gallery_plus\models\GalleryImage[] */
/* @var $search \humhub\modules\gallery_plus\models\GalleryImageSearch */
/* @var $filtered bool */
/* @var $initialImageId int */
/* @var $boardEnabled bool */
/* @var $memberOptions array<int, string> */
/* @var $selectedMemberIds int[] */
/* @var $genreTagOptions array<int, string> */
/* @var $keywordTagOptions array<int, string> */
/* @var $projectOptions array<int, string> */
/* @var $csrf string */
/* @var $csrfParam string */

GalleryFiltersAsset::register($this);
GalleryViewAsset::register($this);
GalleryFullscreenAsset::register($this);

$canManageContent = $gallery->canManageContent();
$canOperate = $gallery->canOperate();
$canContribute = $gallery->canContribute();

if ($canManageContent || $canOperate || $canContribute) {
    GalleryManageAsset::register($this);
}

$manageLabel = ($canManageContent || $canOperate)
    ? Yii::t('GalleryPlusModule.base', 'Modifier la galerie et/ou ses images')
    : ($canContribute ? Yii::t('GalleryPlusModule.base', 'Contribuer') : null);
$navigation = GalleryNavigationContext::fromRequest();
$isFullscreen = $navigation->isFullscreen();
$backUrl = $navigation->backUrl($space);
$backLabel = $navigation->backLabel();
$manageUrl = $navigation->url($space, '/gallery_plus/gallery/manage', ['id' => $gallery->id]);
$fullscreenUrl = $navigation->fullscreenUrl($space, '/gallery_plus/gallery/view', ['id' => $gallery->id]);
$exitFullscreenUrl = $navigation->exitFullscreenUrl($space, '/gallery_plus/gallery/view', ['id' => $gallery->id]);

$galleryLinks = ContentObjectLinks::widget([
    'object' => $gallery,
    'widgetParams' => [
        CommentLink::class => ['mode' => CommentLink::MODE_POPUP],
    ],
]);

if (!isset($imageItems) || !is_array($imageItems)) {
    GalleryImage::preloadTags($images);
    $imageItems = GalleryImageItems::build($images, $space, $gallery, $search->group);
}
?>

<div
    class="gallery-plus-view<?= $isFullscreen ? ' gallery-plus-view--fullscreen' : '' ?>"
    data-gp-selection-root="1"
    data-gp-gallery-fullscreen-root="1"
    data-gp-gallery-fullscreen-mode="view"
    data-gp-gallery-fullscreen-active="<?= $isFullscreen ? '1' : '0' ?>"
    data-gp-comment-count-url="<?= Html::encode($space->createUrl('/gallery_plus/gallery/comment-count')) ?>"
>
    <div class="gallery-plus-view__top">
        <div class="gallery-plus-view__top-back">
            <span data-gp-gallery-fullscreen-back<?= $isFullscreen ? ' hidden' : '' ?>>
                <?= Button::back(
                    $backUrl,
                    $backLabel,
                )->right(false) ?>
            </span>

            <?= Html::a(
                '<i class="fa fa-compress me-1" aria-hidden="true"></i>'
                . Html::encode(Yii::t('GalleryPlusModule.base', 'Quitter le mode plein écran')),
                $exitFullscreenUrl,
                [
                    'class' => 'btn btn-light btn-sm',
                    'encode' => false,
                    'data-gp-gallery-fullscreen-exit' => '1',
                    'hidden' => !$isFullscreen,
                    'title' => Yii::t('GalleryPlusModule.base', 'Quitter le mode plein écran'),
                ],
            ) ?>
        </div>

        <div class="gallery-plus-view__top-actions">
            <?php if (!empty($imageItems)): ?>
                <?= Html::a(
                    '<i class="fa fa-expand me-1" aria-hidden="true"></i>'
                    . Html::encode(Yii::t('GalleryPlusModule.base', 'Plein écran')),
                    $fullscreenUrl,
                    [
                        'class' => 'btn btn-light btn-sm',
                        'encode' => false,
                        'data-gp-gallery-fullscreen-enter' => '1',
                        'hidden' => $isFullscreen,
                        'title' => Yii::t('GalleryPlusModule.base', 'Afficher en plein écran'),
                    ],
                ) ?>
            <?php endif; ?>

            <?php if ($manageLabel !== null): ?>
                <?= Html::a(
                    '<i class="fa fa-cog me-1" aria-hidden="true"></i>' . Html::encode($manageLabel),
                    $manageUrl,
                    [
                        'class' => 'btn btn-light btn-sm',
                        'encode' => false,
                        'data-gp-gallery-fullscreen-link' => '1',
                    ],
                ) ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="gallery-plus-view__hero">
        <div class="gallery-plus-view__info">
            <?= $this->render('_gallery-heading', [
                'gallery' => $gallery,
                'titleTag' => 'h2',
                'showDescription' => true,
            ]) ?>

            <?php if ($galleryLinks !== ''): ?>
                <div class="gallery-plus-view__gallery-links">
                    <?= $galleryLinks ?>
                </div>
            <?php endif; ?>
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
        'context' => 'gallery',
        'actionUrl' => $space->createUrl('/gallery_plus/gallery/view'),
        'resetUrl' => $navigation->url($space, '/gallery_plus/gallery/view', ['id' => $gallery->id]),
        'filtered' => $filtered,
        'filterBodyId' => 'gallery-plus-photo-filter-body',
        'headerExtra' => !empty($imageItems)
            ? $this->render('_selection-hint', ['hintClass' => 'gallery-plus-selection__hint--filters'])
            : '',
        'memberOptions' => $memberOptions,
        'projectOptions' => $projectOptions,
        'genreTagOptions' => $genreTagOptions,
        'keywordTagOptions' => $keywordTagOptions,
        'hiddenInputs' => array_merge(
            ['id' => (string)$gallery->id],
            $navigation->contextParams(),
        ),
    ]) ?>

    <div class="gallery-plus-view__images">
        <?= ImageGrid::widget([
            'items' => $imageItems,
            'draggable' => false,
            'reorderUrl' => null,
            'reorderParam' => 'order',
            'viewer' => true,
            'options' => $initialImageId > 0
                ? ['data-gp-viewer-initial-id' => (string)$initialImageId]
                : [],
            'emptyText' => $filtered
                ? Yii::t('GalleryPlusModule.base', 'Aucune photo pour ces filtres.')
                : Yii::t('GalleryPlusModule.base', 'Aucune image dans cette galerie.'),
        ]) ?>
    </div>
</div>
