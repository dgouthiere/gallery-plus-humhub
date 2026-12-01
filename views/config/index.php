<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\Module;
use humhub\widgets\form\ActiveForm;

/* @var $model \humhub\modules\gallery_plus\models\Settings */
/* @var $module Module */
?>
<div class="panel panel-default">
    <div class="panel-heading">
        <?= Yii::t('GalleryPlusModule.base', '<strong>GalleryPlus</strong> settings') ?>
    </div>

    <div class="panel-body">
        <p class="text-body-secondary">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Define the maximum size allowed when uploading a gallery cover image. The limit is expressed in decimal megabytes (1 Mo = 1 000 000 bytes).',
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
