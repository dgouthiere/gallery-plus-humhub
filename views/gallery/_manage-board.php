<?php

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $boardData array<string, mixed>|null */

if (empty($boardData)) {
    ?>
    <p class="text-body-secondary mb-0">
        <?= Yii::t('GalleryPlusModule.base', 'La planche n’est pas disponible pour cette galerie.') ?>
    </p>
    <?php

    return;
}

$fullBoardUrl = $space->createUrl('/gallery_plus/gallery/board', [
    'id' => $gallery->id,
    'full' => 1,
]);
$boardOverlayUrl = $space->createUrl('/gallery_plus/gallery/board-overlay', [
    'id' => $gallery->id,
]);
$manageBoardUrl = $space->createUrl('/gallery_plus/gallery/manage', [
    'id' => $gallery->id,
    'tab' => 'board',
]);
?>

<div class="gp-manage-board gp-manage-board--embedded">
    <?= $this->render('board', array_merge($boardData, [
        'overlay' => false,
        'embedded' => true,
        'fullBoardUrl' => $fullBoardUrl,
        'overlayUrl' => $boardOverlayUrl,
        'manageBoardUrl' => $manageBoardUrl,
    ])) ?>
</div>
