<?php

use humhub\helpers\Html;
use humhub\modules\comment\widgets\CommentLink;
use humhub\modules\content\widgets\ContentObjectLinks;
use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\modules\gallery_plus\models\GalleryImage;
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

GalleryAsset::register($this);

$canManageContent = $gallery->canManageContent();
$canOperate = $gallery->canOperate();
$canContribute = $gallery->canContribute();
$manageLabel = ($canManageContent || $canOperate)
    ? Yii::t('GalleryPlusModule.base', 'Modifier la galerie et/ou ses images')
    : ($canContribute ? Yii::t('GalleryPlusModule.base', 'Contribuer') : null);
$returnToPhotos = (string)Yii::$app->request->get('return', '') === 'photos';
$backUrl = $returnToPhotos
    ? $space->createUrl('/gallery_plus/gallery/all-images')
    : $space->createUrl('/gallery_plus/gallery');
$backLabel = $returnToPhotos
    ? Yii::t('GalleryPlusModule.base', 'Retour aux photos')
    : Yii::t('GalleryPlusModule.base', 'Retour aux galeries');
$isFullscreen = (int)Yii::$app->request->get('gpFullscreen', 0) === 1;
$manageUrl = $space->createUrl('/gallery_plus/gallery/manage', array_merge(
    ['id' => $gallery->id],
    $returnToPhotos ? ['return' => 'photos'] : [],
    $isFullscreen ? ['gpFullscreen' => 1] : [],
));
$currentQuery = Yii::$app->request->get();
unset($currentQuery['gpFullscreen']);
$fullscreenUrl = $space->createUrl('/gallery_plus/gallery/view', array_merge($currentQuery, [
    'id' => $gallery->id,
    'gpFullscreen' => 1,
]));
$exitFullscreenUrl = $space->createUrl('/gallery_plus/gallery/view', array_merge($currentQuery, [
    'id' => $gallery->id,
]));

$galleryLinks = ContentObjectLinks::widget([
    'object' => $gallery,
    'widgetParams' => [
        CommentLink::class => ['mode' => CommentLink::MODE_POPUP],
    ],
]);

GalleryImage::preloadTags($images);
$imageItems = GalleryImageItems::build($images, $space, $gallery, $gallery, false, false, $search->group);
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

    <?= $this->render('_image-filters', [
        'space' => $space,
        'search' => $search,
        'memberOptions' => $memberOptions,
        'genreTagOptions' => $genreTagOptions,
        'keywordTagOptions' => $keywordTagOptions,
        'projectOptions' => $projectOptions,
        'filtered' => $filtered,
        'actionUrl' => $space->createUrl('/gallery_plus/gallery/view'),
        'resetUrl' => $space->createUrl('/gallery_plus/gallery/view', array_merge(
            ['id' => $gallery->id],
            $returnToPhotos ? ['return' => 'photos'] : [],
            $isFullscreen ? ['gpFullscreen' => 1] : [],
        )),
        'galleryId' => $gallery->id,
        'fullscreen' => $isFullscreen,
        'returnTo' => $returnToPhotos ? 'photos' : '',
        'filterBodyId' => 'gallery-plus-photo-filter-body',
        'csrf' => $csrf,
        'csrfParam' => $csrfParam,
        'headerExtra' => !empty($imageItems)
            ? $this->render('_selection-hint', ['hintClass' => 'gallery-plus-selection__hint--filters'])
            : '',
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
