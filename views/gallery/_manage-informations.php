<?php

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $fullscreen bool */
/* @var $returnTo string */

$fullscreen = $fullscreen ?? false;
$returnTo = $returnTo ?? '';
$editUrl = $space->createUrl('/gallery_plus/gallery/edit', ['id' => $gallery->id]);
?>

<div class="gp-manage-informations">
    <p class="text-body-secondary">
        <?= Yii::t(
            'GalleryPlusModule.base',
            'Le titre, la description et les tags servent à présenter la galerie. La publication se gère dans l’onglet Publication.',
        ) ?>
    </p>

    <?= $this->render('_form', [
        'model' => $gallery,
        'space' => $space,
        'createToken' => null,
        'metadataOnly' => true,
        'formAction' => $editUrl,
        'manageForm' => true,
        'fullscreen' => $fullscreen,
        'returnTo' => $returnTo,
    ]) ?>
</div>
