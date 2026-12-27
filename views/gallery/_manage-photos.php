<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\components\GalleryNavigationContext;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\widgets\GalleryImageItems;
use humhub\modules\gallery_plus\widgets\ImageDropZone;
use humhub\widgets\form\ActiveForm;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $images GalleryImage[] */
/* @var $isOwner bool */
/* @var $canOperate bool */
/* @var $canContribute bool */
/* @var $navigation GalleryNavigationContext */

$navigation = $navigation ?? GalleryNavigationContext::fromRequest();
$galleryModule = Yii::$app->getModule('gallery_plus');
$maxImages = $galleryModule instanceof Module ? $galleryModule->getMaxImagesPerGallery($space) : 0;
$imageMaxSize = $galleryModule instanceof Module ? $galleryModule->getCoverMaxSizeBytes($space) : null;

GalleryImage::preloadTags($images);

$isFull = $maxImages > 0 && count($images) >= $maxImages;
$existingItems = GalleryImageItems::buildManageItems($images, $gallery, $space);
$hasEditableImages = false;

foreach ($images as $image) {
    if ($image->file !== null && $image->canEditImage(null, $gallery)) {
        $hasEditableImages = true;
        break;
    }
}

$dropMenu = GalleryImageItems::manageActionMenu($gallery);

$uploadLimit = $canContribute ? $maxImages : 1;
$coverImage = $gallery->getDisplayedCoverImage();
$coverImageId = $coverImage !== null ? (int)$coverImage->id : 0;
$uploadUrl = $space->createUrl('/gallery_plus/gallery/upload-photos', ['id' => $gallery->id]);
$setCoverUrl = $space->createUrl('/gallery_plus/gallery/set-cover', ['id' => $gallery->id]);
$removeImagesUrl = $space->createUrl('/gallery_plus/gallery/remove-images', ['id' => $gallery->id]);
$reorderImagesUrl = $space->createUrl('/gallery_plus/gallery/reorder-images', ['id' => $gallery->id]);
?>

<div
    class="gp-manage-photos gp-manage-photos--dropzone"
    data-gp-selection-root="1"
    data-gp-autosave="photos"
    data-gp-csrf="<?= Html::encode($csrf) ?>"
    data-gp-csrf-name="<?= Html::encode($csrfParam) ?>"
    data-gp-upload-url="<?= Html::encode($uploadUrl) ?>"
    data-gp-cover-url="<?= Html::encode($setCoverUrl) ?>"
    data-gp-remove-url="<?= Html::encode($removeImagesUrl) ?>"
    data-gp-order-url="<?= Html::encode($reorderImagesUrl) ?>"
    data-gp-cover-id="<?= $coverImageId ?>"
    data-gp-msg-error="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Impossible d’enregistrer les modifications.')) ?>"
    data-gp-msg-remove-title="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Retirer la photo')) ?>"
    data-gp-msg-remove-body="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Retirer cette photo de la galerie ? Cette action est définitive.')) ?>"
    data-gp-msg-remove-confirm="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Retirer')) ?>"
    data-gp-msg-remove-cancel="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Annuler')) ?>"
>
    <?php if (!$isOwner && !$canOperate && $canContribute): ?>
        <div class="alert alert-light border gp-manage__notice">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Vous pouvez ajouter des photos à cette galerie et gérer les photos que vous avez ajoutées.',
            ) ?>
        </div>
    <?php endif; ?>

    <?php if ($isFull): ?>
        <div class="alert alert-info">
            <?= Yii::t('GalleryPlusModule.base', 'Cette galerie est pleine. Retirez une photo pour en ajouter une autre.') ?>
        </div>
    <?php endif; ?>

    <?php if ($hasEditableImages): ?>
        <?php $bulkTagsFormUrl = $space->createUrl('/gallery_plus/gallery/bulk-image-tags-form', [
            'id' => $gallery->id,
        ]); ?>
    <?php endif; ?>

    <?php $form = ActiveForm::begin([
        'action' => $space->createUrl('/gallery_plus/gallery/update-photos', ['id' => $gallery->id]),
        'options' => [
            'enctype' => 'multipart/form-data',
            'data-gp-manage-photos-form' => '1',
            'data-gp-gallery-fullscreen-form' => '1',
        ],
    ]); ?>

    <?= $navigation->hiddenInputs() ?>

    <div class="gp-manage__topbar">
        <?php if ($hasEditableImages): ?>
            <?= $this->render('_selection-controls', [
                'selectedOne' => Yii::t('GalleryPlusModule.base', '1 image sélectionnée'),
                'selectedMany' => Yii::t('GalleryPlusModule.base', '{count} images sélectionnées'),
                'actionLabel' => Yii::t('GalleryPlusModule.base', 'Assigner un tag'),
                'actionType' => 'modal',
                'actionIcon' => 'fa-tag',
                'actionAttributes' => [
                    'data-action-click' => 'ui.modal.load',
                    'data-action-url' => $bulkTagsFormUrl,
                ],
            ]) ?>
        <?php endif; ?>
    </div>

    <?= ImageDropZone::widget([
        'name' => 'Gallery[imageUploads][]',
        'inputId' => 'gallery-plus-manage-photos-input',
        'minFiles' => 0,
        'maxFiles' => $uploadLimit,
        'accept' => 'image/*',
        'maxSize' => $imageMaxSize,
        'existingItems' => $existingItems,
        'existingHashes' => $gallery->getImageHashes(),
        'existingRemoveName' => ($canOperate || $canContribute) ? 'Gallery[removeImages][]' : null,
        'orderName' => $canOperate ? 'Gallery[imageOrder]' : null,
        'coverName' => $canOperate ? 'Gallery[coverToken]' : null,
        'draggable' => $canOperate,
        'viewer' => true,
        'menu' => $dropMenu,
        'placeholder' => Yii::t(
            'GalleryPlusModule.base',
            'Glissez des photos ici ou cliquez pour en ajouter.',
        ),
        'help' => $canOperate
            ? Yii::t('GalleryPlusModule.base', 'Glissez les photos pour modifier leur ordre.')
            : ($maxImages > 0
                ? Yii::t('GalleryPlusModule.base', 'Maximum {max} photos par galerie.', ['max' => $maxImages])
                : Yii::t('GalleryPlusModule.base', 'Le nombre de photos est illimité.')),
    ]) ?>

    <?= $this->render('_upload-errors', ['model' => $gallery]) ?>

    <?php ActiveForm::end() ?>
</div>
