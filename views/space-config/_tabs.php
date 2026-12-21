<?php

use humhub\helpers\Html;

/* @var $space \humhub\modules\space\models\Space */

$controllerId = Yii::$app->controller->id;
$spaceConfigUrl = $space->createUrl('/gallery_plus/space-config');
$tagUrl = $space->createUrl('/gallery_plus/tag');
$projectUrl = $space->createUrl('/gallery_plus/project');
?>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a href="<?= Html::encode($spaceConfigUrl) ?>" class="nav-link<?= $controllerId === 'space-config' ? ' active' : '' ?>">
            <?= Yii::t('GalleryPlusModule.base', 'Réglages') ?>
        </a>
    </li>
    <li class="nav-item">
        <a href="<?= Html::encode($tagUrl) ?>" class="nav-link<?= $controllerId === 'tag' ? ' active' : '' ?>">
            <?= Yii::t('GalleryPlusModule.base', 'Mots-clés des images') ?>
        </a>
    </li>
    <li class="nav-item">
        <a href="<?= Html::encode($projectUrl) ?>" class="nav-link<?= $controllerId === 'project' ? ' active' : '' ?>">
            <?= Yii::t('GalleryPlusModule.base', 'Projets') ?>
        </a>
    </li>
</ul>
