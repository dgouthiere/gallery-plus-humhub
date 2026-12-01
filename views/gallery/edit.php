<?php

use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\widgets\bootstrap\Button;

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */

GalleryAsset::register($this);
?>

<div class="gallery-plus-form">
    <div class="gallery-plus-form__top">
        <?= Button::back(
            $space->createUrl('/gallery_plus/gallery'),
            Yii::t('GalleryPlusModule.base', 'Retour aux galeries'),
        )->right(false) ?>
    </div>

    <h2><?= Yii::t('GalleryPlusModule.base', 'Modifier la galerie') ?></h2>
    <?= $this->render('_form', ['model' => $model, 'space' => $space, 'createToken' => null]) ?>
</div>
