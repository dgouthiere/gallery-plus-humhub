<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\GalleryProject;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\widgets\ImageDropZone;
use humhub\widgets\form\ActiveForm;

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $createToken string|null */
/* @var $metadataOnly bool */

$metadataOnly = $metadataOnly ?? false;
$formAction = $formAction ?? null;
$manageForm = $manageForm ?? false;
$fullscreen = $fullscreen ?? false;
$returnTo = $returnTo ?? '';
$galleryModule = Yii::$app->getModule('gallery_plus');
$imageMaxSize = $galleryModule instanceof Module ? $galleryModule->getCoverMaxSizeBytes() : null;
$currentUser = Yii::$app->user->identity;
$canManageUploadAuthor = $model->canManageUploadAuthor($currentUser);
$uploadAuthorOptions = $canManageUploadAuthor ? $model->getAuthorOptions() : [];
$canManageCreator = $canManageUploadAuthor && !empty($uploadAuthorOptions);

$selectedUploadAuthor = (int)($model->authorId ?: ($currentUser !== null ? $currentUser->id : 0));
$selectedGalleryCreator = (int)($model->creatorId ?: ($model->created_by ?: ($currentUser !== null ? $currentUser->id : 0)));
$projectOptions = GalleryProject::getOptionsForSpace($space, !$model->isNewRecord);

$coverImage = $model->getDisplayedCoverImage();
$coverImageId = $coverImage !== null ? (string)$coverImage->id : '';
$existingImageItems = [];

if (!$model->isNewRecord && !$metadataOnly) {
    $existingImages = $model->getImages()
        ->with(['creator', 'content', 'file'])
        ->all();
    GalleryImage::preloadTags($existingImages);

    foreach ($existingImages as $image) {
        $file = $image->file;

        if ($file === null) {
            continue;
        }

        $tagsUrl = $space->createUrl('/gallery_plus/gallery/image-tags', ['id' => $image->id]);
        $menu = $image->canEditImage(null, $model)
            ? [[
                'label' => Yii::t('GalleryPlusModule.base', 'Modifier l’image'),
                'icon' => 'fa-pencil',
                'url' => $tagsUrl,
                'attributes' => [
                    'data-action-click' => 'ui.modal.load',
                    'data-action-url' => $tagsUrl,
                ],
            ]]
            : [];

        $existingImageItems[] = [
            'id' => (string)$image->id,
            'title' => $image->getDisplayName(),
            'imageUrl' => $image->getThumbUrl(600),
            'viewerUrl' => $image->getThumbUrl(1600),
            'viewerFullUrl' => $image->getFullUrl(),
            'ratio' => $image->getRatio(),
            'alt' => $image->getDisplayName(),
            'existing' => true,
            'data' => $coverImageId === (string)$image->id ? ['gp-cover' => '1'] : [],
            'meta' => $image->getInfoHtml(false, $model),
            'menu' => $menu,
        ];
    }
}
?>

<?php
$modalForm = $modalForm ?? null;

if ($modalForm !== null) {
    $form = $modalForm;
} else {
    $formConfig = [
        'options' => [
            'enctype' => 'multipart/form-data',
            'data-gallery-submit-once' => '1',
        ],
    ];

    if ($manageForm) {
        $formConfig['options']['data-gp-gallery-fullscreen-form'] = '1';
    }

    if ($formAction !== null) {
        $formConfig['action'] = $formAction;
    }

    $form = ActiveForm::begin($formConfig);
}
?>

<?php if (!empty($createToken)): ?>
    <?= Html::hiddenInput('createToken', $createToken) ?>
<?php endif; ?>

<?php if ($manageForm): ?>
    <?= Html::hiddenInput('manageReturn', '1') ?>
<?php endif; ?>

<?php if ($manageForm && $fullscreen): ?>
    <?= Html::hiddenInput('gpFullscreen', '1') ?>
<?php endif; ?>

<?php if ($manageForm && $returnTo !== ''): ?>
    <?= Html::hiddenInput('return', $returnTo) ?>
<?php endif; ?>

<div class="mb-3 gp-gallery-title-field">
    <?= $form->field($model, 'title')->textInput([
        'maxlength' => 255,
        'class' => 'form-control gallery-plus-compact-field',
    ]) ?>
</div>

<div class="mb-3 gp-gallery-project-field">
    <label class="form-label" for="gallery-plus-project">
        <?= Yii::t('GalleryPlusModule.base', 'Projet') ?>
    </label>
    <?= Html::activeDropDownList($model, 'project_id', $projectOptions, [
        'id' => 'gallery-plus-project',
        'class' => 'form-select gallery-plus-compact-field',
        'prompt' => Yii::t('GalleryPlusModule.base', 'Aucun projet'),
    ]) ?>
    <?php if ($model->isNewRecord && empty($projectOptions)): ?>
        <div class="form-text">
            <?= Yii::t('GalleryPlusModule.base', 'Aucun projet actif n’est disponible dans cet espace.') ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($canManageCreator): ?>
    <div class="mb-3 gp-gallery-author-field">
        <label class="form-label" for="gallery-plus-creator">
            <?= Yii::t('GalleryPlusModule.base', 'Auteur') ?>
        </label>

        <?= Html::dropDownList(
            'Gallery[creatorId]',
            $selectedGalleryCreator,
            $uploadAuthorOptions,
            [
                'id' => 'gallery-plus-creator',
                'class' => 'form-select gallery-plus-compact-field',
            ],
        ) ?>

        <div class="form-text gallery-plus-help-small">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Si besoin d’attribuer la galerie à un autre membre de l’espace.',
            ) ?>
        </div>
        <?= Html::error($model, 'creatorId', ['class' => 'invalid-feedback d-block']) ?>
    </div>
<?php endif; ?>

<div class="mb-3">
    <?= $form->field($model, 'description')->textarea([
        'rows' => 4,
        'style' => 'resize: vertical; min-height: 120px;',
    ]) ?>
</div>

<?php if (!$metadataOnly): ?>
    <div class="mb-3 field-gallery-images">
        <label class="form-label" for="gallery-plus-images-input">
            <?= Yii::t('GalleryPlusModule.base', 'Images de la galerie') ?>
        </label>

        <?= ImageDropZone::widget([
            'name' => 'Gallery[imageUploads][]',
            'inputId' => 'gallery-plus-images-input',
            'minFiles' => 0,
            'maxFiles' => $galleryModule instanceof Module ? $galleryModule->getMaxImagesPerGallery() : 0,
            'accept' => 'image/*',
            'maxSize' => $imageMaxSize,
            'existingHashes' => $model->getImageHashes(),
            'placeholder' => Yii::t(
                'GalleryPlusModule.base',
                'Glissez des images ici ou cliquez pour choisir des fichiers.',
            ),
            'existingItems' => $existingImageItems,
            'existingRemoveName' => 'Gallery[removeImages][]',
            'orderName' => 'Gallery[imageOrder]',
            'coverName' => 'Gallery[coverToken]',
            'draggable' => true,
            'viewer' => true,
            'menu' => [
                [
                    'label' => Yii::t('GalleryPlusModule.base', 'Définir comme couverture'),
                    'icon' => 'gp-cover-icon',
                    'action' => 'cover',
                ],
                [
                    'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
                    'icon' => 'fa-trash',
                    'action' => 'remove',
                    'danger' => true,
                ],
            ],
        ]) ?>

        <?= $this->render('_upload-errors', ['model' => $model]) ?>
    </div>

    <?php if ($canManageUploadAuthor && !empty($uploadAuthorOptions)): ?>
        <div class="mb-3">
            <label class="form-label" for="gallery-plus-upload-author">
                <?= Yii::t('GalleryPlusModule.base', 'Auteur des nouvelles images') ?>
            </label>

            <?= Html::dropDownList(
                'Gallery[authorId]',
                $selectedUploadAuthor,
                $uploadAuthorOptions,
                [
                    'id' => 'gallery-plus-upload-author',
                    'class' => 'form-select',
                ],
            ) ?>

            <div class="form-text">
                <?= Yii::t(
                    'GalleryPlusModule.base',
                    'Les images ajoutées dans ce formulaire seront attribuées à ce membre.',
                ) ?>
            </div>
            <?= Html::error($model, 'authorId', ['class' => 'invalid-feedback d-block']) ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($modalForm !== null): ?>
    <div class="text-danger" data-gp-gallery-edit-error></div>
<?php else: ?>
    <div class="form-group">
        <?= Html::submitButton(
            Yii::t('GalleryPlusModule.base', 'Enregistrer'),
            [
                'class' => 'btn btn-primary',
                'data-loading-label' => Yii::t('GalleryPlusModule.base', 'Enregistrement…'),
            ],
        ) ?>
        <?= Html::a(
            Yii::t('GalleryPlusModule.base', 'Annuler'),
            $model->isNewRecord
                ? $space->createUrl('/gallery_plus/gallery')
                : $space->createUrl('/gallery_plus/gallery/view', ['id' => $model->id]),
            ['class' => 'btn btn-light'],
        ) ?>
    </div>

    <?php ActiveForm::end(); ?>
<?php endif; ?>
