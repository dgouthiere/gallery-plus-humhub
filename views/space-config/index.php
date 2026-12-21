<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\SpaceSettings;
use humhub\modules\gallery_plus\Module;
use humhub\modules\space\models\Space;
use humhub\widgets\form\ActiveForm;

/* @var $model SpaceSettings */
/* @var $space Space */
/* @var $module Module|null */

$returnUrl = $space->createUrl('/gallery_plus/gallery');
$phpFileLimit = (int)ini_get('max_file_uploads');
?>
<div class="panel panel-default">
    <?= $this->render('_tabs', ['space' => $space]) ?>
    <div class="panel-heading">
        <?= Yii::t('GalleryPlusModule.base', '<strong>GalleryPlus</strong> : réglages de l’espace') ?>
    </div>

    <div class="panel-body">
        <?php $form = ActiveForm::begin(); ?>

        <h4><?= Yii::t('GalleryPlusModule.base', 'Planche à dessin') ?></h4>

        <?= $form->field($model, 'boardEnabled')->checkbox([
            'uncheck' => '0',
        ])->hint(Yii::t(
            'GalleryPlusModule.base',
            'Affiche le bouton « Planche à dessin » dans les galeries de cet espace. Réservé aux propriétaires de galerie et aux administrateurs.',
        )) ?>

        <h4 class="mt-4"><?= Yii::t('GalleryPlusModule.base', 'Photos par galerie') ?></h4>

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

        <?php if ($phpFileLimit > 0): ?>
            <div class="form-text mb-3">
                <?= Yii::t(
                    'GalleryPlusModule.base',
                    'La limite PHP actuelle autorise {count} fichiers par requête.',
                    ['count' => $phpFileLimit],
                ) ?>
            </div>
        <?php endif; ?>

        <h4 class="mt-4"><?= Yii::t('GalleryPlusModule.base', 'Poids des images') ?></h4>

        <?= $form->field($model, 'coverMaxSizeMb')->input('number', [
            'min' => 1,
            'max' => 500,
            'step' => 1,
        ]) ?>

        <?php if ($module instanceof Module): ?>
            <div class="form-text mb-3">
                <?= Yii::t('GalleryPlusModule.base', 'Effective limit currently applied: {limit} Mo.', [
                    'limit' => Yii::$app->formatter->asDecimal(
                        (float)($module->getCoverMaxSizeBytes($space) / 1000000),
                        0,
                    ),
                ]) ?>
            </div>
        <?php endif; ?>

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
