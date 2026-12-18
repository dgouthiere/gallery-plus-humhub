<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\SpaceSettings;
use humhub\modules\space\models\Space;
use humhub\widgets\form\ActiveForm;

/* @var $model SpaceSettings */
/* @var $space Space */

$returnUrl = $space->createUrl('/gallery_plus/gallery');
?>
<div class="panel panel-default">
    <?= $this->render('_tabs', ['space' => $space]) ?>
    <div class="panel-heading">
        <?= Yii::t('GalleryPlusModule.base', '<strong>GalleryPlus</strong> : réglages de l’espace') ?>
    </div>

    <div class="panel-body">
        <?php $form = ActiveForm::begin(); ?>

        <?= $form->field($model, 'boardEnabled')->checkbox([
            'uncheck' => '0',
        ])->hint(Yii::t(
            'GalleryPlusModule.base',
            'Affiche le bouton « Planche à dessin » dans les galeries de cet espace. Réservé aux propriétaires de galerie et aux administrateurs.',
        )) ?>

        <div class="form-group">
            <?= Html::submitButton(
                Yii::t('GalleryPlusModule.base', 'Enregistrer'),
                [
                    'class' => 'btn btn-primary',
                    'data-loading-label' => Yii::t('GalleryPlusModule.base', 'Enregistrement…'),
                ],
            ) ?>
            <?= Html::a(
                Yii::t('GalleryPlusModule.base', 'Retour aux galeries'),
                $returnUrl,
                ['class' => 'btn btn-light'],
            ) ?>
        </div>

        <?php ActiveForm::end(); ?>
    </div>
</div>
