<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\widgets\ImageDropZone;
use humhub\widgets\form\ActiveForm;

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $createToken string|null */

$galleryModule = Yii::$app->getModule('gallery_plus');
$imageMaxSize = $galleryModule instanceof Module ? $galleryModule->getCoverMaxSizeBytes() : null;

$existingImageItems = [];

if (!$model->isNewRecord) {
    foreach ($model->images as $image) {
        $file = $image->file;

        if ($file === null) {
            continue;
        }

        $existingImageItems[] = [
            'id' => (string)$image->id,
            'title' => $file->file_name,
            'imageUrl' => $image->getThumbUrl(600),
            'viewerUrl' => $image->getThumbUrl(1600),
            'viewerFullUrl' => $image->getFullUrl(),
            'ratio' => $image->getRatio(),
            'alt' => $file->file_name,
            'existing' => true,
        ];
    }
}

$existingCoverItems = [];

if (!$model->isNewRecord && $model->coverFile !== null) {
    $existingCoverItems[] = [
        'id' => 'cover-' . $model->coverFile->id,
        'title' => $model->coverFile->file_name,
        'imageUrl' => $model->getCoverThumbUrl(800),
        'viewerUrl' => $model->getCoverThumbUrl(1600),
        'viewerFullUrl' => $model->getCoverFullUrl(),
        'ratio' => $model->getCoverRatio(),
        'alt' => $model->coverFile->file_name,
        'existing' => true,
    ];
}
?>

<?php $form = ActiveForm::begin([
    'options' => [
        'enctype' => 'multipart/form-data',
        'data-gallery-submit-once' => '1',
    ],
]); ?>

<?php if (!empty($createToken)): ?>
    <?= Html::hiddenInput('createToken', $createToken) ?>
<?php endif; ?>

<?= $form->field($model, 'title')->textInput(['maxlength' => true]) ?>
<?= $form->field($model, 'description')->textarea(['rows' => 4]) ?>

<div class="mb-3 field-gallery-cover-upload">
    <label class="form-label" for="gallery-plus-cover-input">
        <?= Yii::t('GalleryPlusModule.base', 'Image de couverture') ?>
    </label>

    <?= Html::hiddenInput('Gallery[removeCover]', '0', ['id' => 'gallery-plus-remove-cover']) ?>

    <?= ImageDropZone::widget([
        'name' => 'Gallery[coverUpload]',
        'inputId' => 'gallery-plus-cover-input',
        'minFiles' => 0,
        'maxFiles' => 1,
        'accept' => 'image/*',
        'maxSize' => $imageMaxSize,
        'existingItems' => $existingCoverItems,
        'existingRemoveSelector' => '#gallery-plus-remove-cover',
        'draggable' => false,
        'viewer' => true,
        'menu' => [
            [
                'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
                'icon' => 'fa-trash',
                'action' => 'remove',
                'danger' => true,
            ],
        ],
    ]) ?>

    <?= Html::error($model, 'coverUpload', ['class' => 'invalid-feedback d-block']) ?>
</div>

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
        'placeholder' => Yii::t(
            'GalleryPlusModule.base',
            'Glissez des images ici ou cliquez pour choisir des fichiers.',
        ),
        'existingItems' => $existingImageItems,
        'existingRemoveName' => 'Gallery[removeImages][]',
        'orderName' => 'Gallery[imageOrder]',
        'draggable' => true,
        'viewer' => true,
        'menu' => [
            [
                'label' => Yii::t('GalleryPlusModule.base', 'Retirer'),
                'icon' => 'fa-trash',
                'action' => 'remove',
                'danger' => true,
            ],
        ],
    ]) ?>

    <?= Html::error($model, 'imageUploads', ['class' => 'invalid-feedback d-block']) ?>
</div>

<?= $form->field($model, 'visibility')->dropDownList($model->getVisibilityOptions()) ?>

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
        $space->createUrl('/gallery_plus/gallery'),
        ['class' => 'btn btn-light'],
    ) ?>
</div>

<?php ActiveForm::end(); ?>
