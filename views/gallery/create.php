<?php

use humhub\modules\gallery_plus\assets\GalleryBaseAsset;

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $createToken string */

GalleryBaseAsset::register($this);
?>

<div class="gallery-plus-form">
    <h2><?= Yii::t('GalleryPlusModule.base', 'Nouvelle galerie') ?></h2>
    <?= $this->render('_form', [
        'model' => $model,
        'space' => $space,
        'createToken' => $createToken,
    ]) ?>
</div>
