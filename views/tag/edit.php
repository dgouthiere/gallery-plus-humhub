<?php

use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $model GalleryImageTag */
/* @var $space \humhub\modules\space\models\Space */
?>
<?php $form = Modal::beginFormDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Modifier le mot-clé'),
    'footer' => ModalButton::cancel() . ' ' . ModalButton::save()->submit(),
    'form' => [
        'action' => $space->createUrl('/gallery_plus/tag/edit', ['id' => $model->id]),
    ],
]) ?>

<?= $form->field($model, 'name')->textInput(['maxlength' => 100]) ?>
<?= $form->field($model, 'description')->textarea(['rows' => 3, 'maxlength' => 255]) ?>

<?php Modal::endFormDialog(); ?>
