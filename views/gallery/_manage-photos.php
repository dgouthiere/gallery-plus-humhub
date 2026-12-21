<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\widgets\ImageDropZone;
use humhub\widgets\form\ActiveForm;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $images GalleryImage[] */
/* @var $isOwner bool */
/* @var $canOperate bool */
/* @var $canContribute bool */
/* @var $fullscreen bool */
/* @var $returnTo string */

$fullscreen = $fullscreen ?? false;
$returnTo = $returnTo ?? '';
$galleryModule = Yii::$app->getModule('gallery_plus');
$maxImages = $galleryModule instanceof Module ? $galleryModule->getMaxImagesPerGallery() : 0;
$imageMaxSize = $galleryModule instanceof Module ? $galleryModule->getCoverMaxSizeBytes() : null;

GalleryImage::preloadTags($images);

$coverImage = $gallery->getDisplayedCoverImage();
$coverImageId = $coverImage !== null ? (string)$coverImage->id : '';
$isFull = $maxImages > 0 && count($images) >= $maxImages;

$existingItems = [];
$hasEditableImages = false;

foreach ($images as $image) {
    if ($image->file === null) {
        continue;
    }

    $tagsUrl = $space->createUrl('/gallery_plus/gallery/image-tags', [
        'id' => $image->id,
        'mode' => 'manage',
    ]);
    $exifUrl = $space->createUrl('/gallery_plus/gallery/image-exif', [
        'id' => $image->id,
    ]);
    $canEditImage = $image->canEditImage(null, $gallery);

    if ($canEditImage) {
        $hasEditableImages = true;
    }

    $menu = [];

    if ($canEditImage) {
        $menu[] = [
            'label' => Yii::t('GalleryPlusModule.base', 'Modifier l’image'),
            'icon' => 'fa-pencil',
            'url' => $tagsUrl,
            'attributes' => [
                'data-action-click' => 'ui.modal.load',
                'data-action-url' => $tagsUrl,
            ],
        ];
    }

    $menu[] = [
        'label' => Yii::t('GalleryPlusModule.base', 'Données EXIF'),
        'icon' => 'fa-camera',
        'url' => $exifUrl,
        'attributes' => [
            'data-action-click' => 'ui.modal.load',
            'data-action-url' => $exifUrl,
        ],
    ];

    if ($canEditImage && !$canOperate) {
        $menu[] = [
            'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
            'icon' => 'fa-trash',
            'action' => 'remove',
            'danger' => true,
        ];
    }

    $itemData = $coverImageId === (string)$image->id ? ['gp-cover' => '1'] : [];

    if (!$canEditImage) {
        $itemData['gp-no-select'] = '1';
    }

    $existingItems[] = [
        'id' => (string)$image->id,
        'title' => $image->getDisplayName(),
        'imageUrl' => $image->getThumbUrl(600),
        'viewerUrl' => $image->getThumbUrl(1600),
        'viewerFullUrl' => $image->getFullUrl(),
        'exifUrl' => $exifUrl,
        'ratio' => $image->getRatio(),
        'alt' => $image->getDisplayName(),
        'existing' => true,
        'data' => $itemData,
        'meta' => $image->getInfoHtml(false, $gallery),
        'menu' => $menu,
    ];
}

$dropMenu = [];

if ($canOperate) {
    $dropMenu[] = [
        'label' => Yii::t('GalleryPlusModule.base', 'Définir comme couverture'),
        'icon' => 'gp-cover-icon',
        'action' => 'cover',
    ];
    $dropMenu[] = [
        'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
        'icon' => 'fa-trash',
        'action' => 'remove',
        'danger' => true,
    ];
}

$uploadLimit = $canContribute ? $maxImages : 1;
?>

<div
    class="gp-manage-photos gp-manage-photos--dropzone"
    data-gp-selection-root="1"
    data-gp-leave-title="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Modifications non enregistrées')) ?>"
    data-gp-leave-message="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Vous avez des modifications non enregistrées. Voulez-vous vraiment quitter sans les enregistrer ?')) ?>"
    data-gp-leave-confirm="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Abandonner les modifications')) ?>"
    data-gp-leave-cancel="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Continuer l’édition')) ?>"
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
            'mode' => 'manage',
        ]); ?>
    <?php endif; ?>

    <?php $form = ActiveForm::begin([
        'action' => $space->createUrl('/gallery_plus/gallery/update-photos', ['id' => $gallery->id]),
        'options' => [
            'enctype' => 'multipart/form-data',
            'data-gallery-submit-once' => '1',
            'data-gp-manage-photos-form' => '1',
            'data-gp-gallery-fullscreen-form' => '1',
        ],
    ]); ?>

    <?php if ($fullscreen): ?>
        <?= Html::hiddenInput('gpFullscreen', '1') ?>
    <?php endif; ?>

    <?php if ($returnTo !== ''): ?>
        <?= Html::hiddenInput('return', $returnTo) ?>
    <?php endif; ?>

    <div class="gp-manage__topbar">
        <div class="form-group gp-manage__save">
            <?= Html::submitButton(
                Yii::t('GalleryPlusModule.base', 'Appliquer les changements'),
                [
                    'class' => 'btn btn-primary btn-sm',
                    'disabled' => true,
                    'data-loading-label' => Yii::t('GalleryPlusModule.base', 'Application…'),
                ],
            ) ?>

            <span class="gp-manage__unsaved" data-gp-manage-unsaved hidden>
                <?= Yii::t('GalleryPlusModule.base', 'Modifications non enregistrées') ?>
            </span>
        </div>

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

    <?= Html::hiddenInput('Gallery[draftState]', '', ['data-gp-manage-draft' => '1']) ?>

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
