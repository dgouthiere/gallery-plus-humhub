<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\DropZoneAsset;
use humhub\modules\gallery_plus\components\GalleryNavigationContext;
use humhub\modules\gallery_plus\models\Gallery;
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
$navigation = $navigation ?? GalleryNavigationContext::fromRequest();
$galleryModule = Yii::$app->getModule('gallery_plus');
$imageMaxSize = $galleryModule instanceof Module ? $galleryModule->getCoverMaxSizeBytes($space) : null;
$currentUser = Yii::$app->user->identity;
$canManageUploadAuthor = $model->canManageUploadAuthor($currentUser);
$uploadAuthorOptions = $canManageUploadAuthor ? $model->getAuthorOptions() : [];
$canManageCreator = $canManageUploadAuthor && !empty($uploadAuthorOptions);

$selectedUploadAuthor = (int)($model->authorId ?: ($currentUser !== null ? $currentUser->id : 0));
$selectedGalleryCreator = (int)($model->creatorId ?: ($model->created_by ?: ($currentUser !== null ? $currentUser->id : 0)));
$projectOptions = GalleryProject::getOptionsForSpace($space, !$model->isNewRecord);

if (!$metadataOnly) {
    DropZoneAsset::register($this);
}
?>

<?php
$formConfig = [
    'options' => [
        'enctype' => 'multipart/form-data',
    ],
];

if ($manageForm) {
    $formConfig['options']['data-gp-autosave-form'] = 'metadata';
    $formConfig['options']['data-gp-gallery-fullscreen-form'] = '1';
} else {
    $formConfig['options']['data-gallery-submit-once'] = '1';
}

if ($formAction !== null) {
    $formConfig['action'] = $formAction;
}

$form = ActiveForm::begin($formConfig);
?>

<?php if (!empty($createToken)): ?>
    <?= Html::hiddenInput('createToken', $createToken) ?>
<?php endif; ?>

<?php if ($manageForm): ?>
    <?= Html::hiddenInput('manageReturn', '1') ?>
<?php endif; ?>

<?php if ($manageForm): ?>
    <?= $navigation->hiddenInputs() ?>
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
            'maxFiles' => $galleryModule instanceof Module ? $galleryModule->getMaxImagesPerGallery($space) : 0,
            'accept' => 'image/*',
            'maxSize' => $imageMaxSize,
            'placeholder' => Yii::t(
                'GalleryPlusModule.base',
                'Glissez des images ici ou cliquez pour choisir des fichiers.',
            ),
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

<?php if ($manageForm): ?>
    <div class="form-text">
        <?= Yii::t('GalleryPlusModule.base', 'Les modifications sont enregistrées automatiquement.') ?>
    </div>
    <div class="gp-autosave-error text-danger small mt-2" data-gp-autosave-error hidden></div>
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
<?php endif; ?>

<?php ActiveForm::end(); ?>
