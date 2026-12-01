<?php

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
?>

<div class="gallery-plus-form">
    <h2><?= Yii::t('GalleryPlusModule.base', 'Modifier la galerie') ?></h2>
    <?= $this->render('_form', ['model' => $model, 'space' => $space, 'createToken' => null]) ?>
</div>
