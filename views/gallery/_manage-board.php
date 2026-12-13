<?php

use humhub\helpers\Html;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $manageUrl string */

$boardFullUrl = $space->createUrl('/gallery_plus/gallery/board', ['id' => $gallery->id, 'full' => 1]);
$boardOverlayUrl = $space->createUrl('/gallery_plus/gallery/board-overlay', ['id' => $gallery->id]);
$manageBoardUrl = $space->createUrl('/gallery_plus/gallery/manage', [
    'id' => $gallery->id,
    'tab' => 'board',
]);
$hasBoard = !empty($gallery->board_layout);
?>

<div class="gp-manage-board">
    <div class="gp-manage-board__card">
        <div>
            <h3><?= Yii::t('GalleryPlusModule.base', 'Planche de la galerie') ?></h3>
            <p class="text-body-secondary mb-0">
                <?= $hasBoard
                    ? Yii::t('GalleryPlusModule.base', 'Une planche est déjà enregistrée pour cette galerie.')
                    : Yii::t('GalleryPlusModule.base', 'Aucune planche n’a encore été créée.') ?>
            </p>
        </div>

        <?= Html::a(
            '<i class="fa fa-object-group me-1" aria-hidden="true"></i>'
            . Html::encode($hasBoard
                ? Yii::t('GalleryPlusModule.base', 'Reprendre la planche')
                : Yii::t('GalleryPlusModule.base', 'Créer une planche')),
            $boardFullUrl,
            [
                'class' => 'btn btn-primary btn-sm',
                'encode' => false,
                'data-gp-board-overlay-url' => $boardOverlayUrl,
                'data-gp-board-gallery-url' => $manageBoardUrl,
            ],
        ) ?>
    </div>

    <p class="text-body-secondary small">
        <?= Yii::t(
            'GalleryPlusModule.base',
            'La planche s’ouvre dans l’éditeur plein écran. La réinitialisation est disponible dans l’éditeur.',
        ) ?>
    </p>
</div>
