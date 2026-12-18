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

$galleryModule = Yii::$app->getModule('gallery_plus');
$maxImages = $galleryModule instanceof Module ? $galleryModule->getMaxImagesPerGallery() : 0;
$imageMaxSize = $galleryModule instanceof Module ? $galleryModule->getCoverMaxSizeBytes() : null;

GalleryImage::preloadTags($images);

$coverImage = $gallery->getDisplayedCoverImage();
$coverImageId = $coverImage !== null ? (string)$coverImage->id : '';
$currentUser = Yii::$app->user->identity;
$canManageUploadAuthor = $gallery->canManageUploadAuthor($currentUser);
$uploadAuthorOptions = $canManageUploadAuthor ? $gallery->getAuthorOptions() : [];
$selectedUploadAuthor = (int)($gallery->authorId ?: ($currentUser !== null ? $currentUser->id : 0));
$isFull = $maxImages > 0 && count($images) >= $maxImages;

$existingItems = [];
$hasEditableImages = false;

foreach ($images as $image) {
    if ($image->file === null) {
        continue;
    }

    $tagsUrl = $space->createUrl('/gallery_plus/gallery/image-tags', ['id' => $image->id]);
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

        if (!$canOperate) {
            $menu[] = [
                'label' => Yii::t('GalleryPlusModule.base', 'Supprimer'),
                'icon' => 'fa-trash',
                'url' => $space->createUrl('/gallery_plus/gallery/delete-image', [
                    'id' => $image->id,
                    'returnUrl' => Yii::$app->request->url,
                ]),
                'method' => 'post',
                'danger' => true,
                'confirm' => Yii::t('GalleryPlusModule.base', 'Supprimer cette image ?'),
                'formAttributes' => [
                    'data-gp-confirm-title' => Yii::t('GalleryPlusModule.base', 'Confirmer la suppression'),
                    'data-gp-confirm-cancel' => Yii::t('GalleryPlusModule.base', 'Annuler'),
                    'data-gp-confirm-image' => $image->getDisplayName(),
                    'data-gp-confirm-thumb' => $image->getThumbUrl(800),
                    'data-gp-no-viewer' => '1',
                ],
                'loadingLabel' => Yii::t('GalleryPlusModule.base', 'Suppression…'),
            ];
        }
    }

    $existingItems[] = [
        'id' => (string)$image->id,
        'title' => $image->getDisplayName(),
        'imageUrl' => $image->getThumbUrl(600),
        'viewerUrl' => $image->getThumbUrl(1600),
        'viewerFullUrl' => $image->getFullUrl(),
        'ratio' => $image->getRatio(),
        'alt' => $image->getDisplayName(),
        'existing' => true,
        'selectable' => $canEditImage,
        'data' => $coverImageId === (string)$image->id ? ['gp-cover' => '1'] : [],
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

<div class="gp-manage-photos gp-manage-photos--dropzone">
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
        <?php $bulkTagsFormUrl = $space->createUrl('/gallery_plus/gallery/bulk-image-tags-form', ['id' => $gallery->id]); ?>
        <div
            class="gp-bulk-tags"
            data-gp-bulk-tags="1"
            data-gp-msg-selected-one="<?= Html::encode(Yii::t('GalleryPlusModule.base', '1 image sélectionnée')) ?>"
            data-gp-msg-selected-many="<?= Html::encode(Yii::t('GalleryPlusModule.base', '{count} images sélectionnées')) ?>"
        >
            <button type="button" class="btn btn-light btn-sm" data-gp-bulk-toggle aria-pressed="false">
                <i class="fa fa-check-square-o me-1" aria-hidden="true"></i>
                <span><?= Yii::t('GalleryPlusModule.base', 'Sélectionner') ?></span>
            </button>

            <div class="gp-bulk-tags__bar" data-gp-bulk-bar hidden>
                <span class="gp-bulk-tags__count" data-gp-bulk-count></span>

                <button
                    type="button"
                    class="btn btn-primary btn-sm"
                    data-gp-bulk-assign
                    data-action-click="ui.modal.load"
                    data-action-url="<?= Html::encode($bulkTagsFormUrl) ?>"
                    disabled
                >
                    <i class="fa fa-tag me-1" aria-hidden="true"></i>
                    <?= Yii::t('GalleryPlusModule.base', 'Assigner un tag') ?>
                </button>

                <button type="button" class="btn btn-light btn-sm" data-gp-bulk-clear disabled>
                    <?= Yii::t('GalleryPlusModule.base', 'Tout désélectionner') ?>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <?php $form = ActiveForm::begin([
        'action' => $space->createUrl('/gallery_plus/gallery/update-photos', ['id' => $gallery->id]),
        'options' => [
            'enctype' => 'multipart/form-data',
            'data-gallery-submit-once' => '1',
        ],
    ]); ?>

    <?= ImageDropZone::widget([
        'name' => 'Gallery[imageUploads][]',
        'inputId' => 'gallery-plus-manage-photos-input',
        'minFiles' => 0,
        'maxFiles' => $uploadLimit,
        'accept' => 'image/*',
        'maxSize' => $imageMaxSize,
        'existingItems' => $existingItems,
        'existingHashes' => $gallery->getImageHashes(),
        'existingRemoveName' => $canOperate ? 'Gallery[removeImages][]' : null,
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

    <?php if ($canManageUploadAuthor && !empty($uploadAuthorOptions)): ?>
        <div class="mb-3">
            <label class="form-label" for="gallery-plus-manage-photos-author">
                <?= Yii::t('GalleryPlusModule.base', 'Auteur des nouvelles photos') ?>
            </label>

            <?= Html::dropDownList(
                'Gallery[authorId]',
                $selectedUploadAuthor,
                $uploadAuthorOptions,
                [
                    'id' => 'gallery-plus-manage-photos-author',
                    'class' => 'form-select',
                ],
            ) ?>

            <div class="form-text">
                <?= Yii::t(
                    'GalleryPlusModule.base',
                    'Les photos ajoutées seront attribuées à ce membre.',
                ) ?>
            </div>
            <?= Html::error($gallery, 'authorId', ['class' => 'invalid-feedback d-block']) ?>
        </div>
    <?php endif; ?>

    <div class="form-group">
        <?= Html::submitButton(
            Yii::t('GalleryPlusModule.base', 'Enregistrer les photos'),
            [
                'class' => 'btn btn-primary',
                'data-loading-label' => Yii::t('GalleryPlusModule.base', 'Enregistrement…'),
            ],
        ) ?>
    </div>

    <?php ActiveForm::end() ?>
</div>
