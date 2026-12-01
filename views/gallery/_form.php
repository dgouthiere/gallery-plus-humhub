<?php

use humhub\helpers\Html;
use humhub\widgets\form\ActiveForm;

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $createToken string|null */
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

    <div class="gallery-plus-cover-upload" data-gallery-cover-upload>
        <?= Html::activeFileInput($model, 'coverUpload', [
            'id' => 'gallery-plus-cover-input',
            'class' => 'gallery-plus-cover-input',
            'accept' => 'image/*',
            'data-gallery-cover-input' => true,
        ]) ?>

        <label
            class="gallery-plus-cover-dropzone"
            for="gallery-plus-cover-input"
            tabindex="0"
            data-gallery-cover-dropzone
        >
            <img
                src="<?= $model->coverFile !== null ? Html::encode($model->getCoverUrl()) : '' ?>"
                alt=""
                class="gallery-plus-cover-preview<?= $model->coverFile !== null ? '' : ' d-none' ?>"
                data-gallery-cover-preview
            >
            <span
                class="gallery-plus-cover-placeholder<?= $model->coverFile !== null ? ' d-none' : '' ?>"
                data-gallery-cover-placeholder
            >
                <?= Yii::t('GalleryPlusModule.base', 'Glissez une image ici ou cliquez pour choisir un fichier.') ?>
            </span>
            <span class="gallery-plus-cover-filename" data-gallery-cover-filename>
                <?= $model->coverFile !== null ? Html::encode($model->coverFile->file_name) : '' ?>
            </span>
        </label>
    </div>

    <?= Html::error($model, 'coverUpload', ['class' => 'invalid-feedback d-block']) ?>
</div>

<?php if (!$model->isNewRecord && $model->coverFile !== null): ?>
    <?= $form->field($model, 'removeCover')->checkbox() ?>
<?php endif; ?>

<?= $form->field($model, 'is_published')->checkbox() ?>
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
