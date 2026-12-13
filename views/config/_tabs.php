<?php

use humhub\helpers\Html;
use yii\helpers\Url;

$controllerId = Yii::$app->controller->id;
?>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <?= Html::a(
            Yii::t('GalleryPlusModule.base', 'Réglages'),
            Url::to(['/gallery_plus/config']),
            ['class' => 'nav-link' . ($controllerId === 'config' ? ' active' : '')],
        ) ?>
    </li>
    <li class="nav-item">
        <?= Html::a(
            Yii::t('GalleryPlusModule.base', 'Mots-clés des images'),
            Url::to(['/gallery_plus/tag']),
            ['class' => 'nav-link' . ($controllerId === 'tag' ? ' active' : '')],
        ) ?>
    </li>
</ul>
