<?php

use humhub\widgets\bootstrap\Button;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */

$footer = ModalButton::cancel() . ' ' . Button::save()->submit();

$form = Modal::beginFormDialog([
    'title' => Yii::t('GalleryPlusModule.base', 'Modifier la galerie'),
    'footer' => $footer,
    'form' => [
        'action' => $space->createUrl('/gallery_plus/gallery/edit', ['id' => $model->id]),
        'options' => [
            'data-gp-gallery-edit-form' => '1',
        ],
    ],
]);
?>

<?= $this->render('_form', [
    'model' => $model,
    'space' => $space,
    'createToken' => null,
    'metadataOnly' => true,
    'modalForm' => $form,
]) ?>

<?php Modal::endFormDialog(); ?>
