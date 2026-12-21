<?php

use humhub\helpers\Html;

/* @var $hintClass string|null */

$hintClass = trim('gallery-plus-selection__hint ' . ($hintClass ?? ''));
?>

<span class="<?= Html::encode($hintClass) ?>">
    <?= Yii::t('GalleryPlusModule.base', 'Maj+clic : sélectionner une série · Ctrl+clic : sélectionner plusieurs photos · Échap : annuler la sélection') ?>
</span>
