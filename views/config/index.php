<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\Module;
use humhub\widgets\form\ActiveForm;

/* @var $model \humhub\modules\gallery_plus\models\Settings */
/* @var $module Module */
?>
<?= $this->renderFile(Yii::$app->getModule('gallery_plus')->getViewPath() . '/config/_tabs.php') ?>

<div class="panel panel-default">
    <div class="panel-heading">
        <?= Yii::t('GalleryPlusModule.base', '<strong>GalleryPlus</strong> settings') ?>
    </div>

    <div class="panel-body">
        <p class="text-body-secondary">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Define the maximum size allowed when uploading gallery images, including cover and gallery images. The limit is expressed in decimal megabytes (1 Mo = 1 000 000 bytes).',
            ) ?>
        </p>

        <p class="text-body-secondary">
            <?= Yii::t('GalleryPlusModule.base', 'Effective limit currently applied: {limit} Mo.', [
                'limit' => Yii::$app->formatter->asDecimal(
                    (float)($module->getCoverMaxSizeBytes() / 1000000),
                    0,
                ),
            ]) ?>
        </p>

        <?php $form = ActiveForm::begin(); ?>

        <h4><?= Yii::t('GalleryPlusModule.base', 'Photos par galerie') ?></h4>

        <?= $form->field($model, 'maxImagesPerGallery')->input('number', [
            'min' => 1,
            'max' => 1000,
            'step' => 1,
        ]) ?>

        <?= $form->field($model, 'unlimitedGalleryImages')->checkbox() ?>

        <div class="form-text mb-3">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Lorsque l’option Illimité est cochée, le nombre maximum de photos par galerie n’est pas limité.',
            ) ?>
        </div>

        <?php $phpFileLimit = (int)ini_get('max_file_uploads'); ?>
        <?php if ($phpFileLimit > 0): ?>
            <div class="form-text mb-3">
                <?= Yii::t(
                    'GalleryPlusModule.base',
                    'La limite PHP actuelle autorise {count} fichiers par requête.',
                    ['count' => $phpFileLimit],
                ) ?>
            </div>
        <?php endif; ?>

        <h4><?= Yii::t('GalleryPlusModule.base', 'Poids des images') ?></h4>

        <?= $form->field($model, 'coverMaxSizeMb')->input('number', [
            'min' => 1,
            'max' => 500,
            'step' => 1,
        ]) ?>

        <div class="form-group">
            <?= Html::submitButton(
                Yii::t('GalleryPlusModule.base', 'Enregistrer'),
                ['class' => 'btn btn-primary'],
            ) ?>
        </div>

        <?php ActiveForm::end(); ?>
    </div>
</div>
