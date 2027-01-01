<?php

use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\gallery_plus\assets\BoardAsset;
use humhub\modules\gallery_plus\assets\GalleryBaseAsset;
use humhub\modules\gallery_plus\Module;
use humhub\widgets\bootstrap\Button;

/* @var $model \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */

GalleryBaseAsset::register($this);

$galleryModule = Yii::$app->getModule('gallery_plus');
$boardEnabled = $galleryModule instanceof Module && $galleryModule->isBoardEnabled($space);
$editUrl = $space->createUrl('/gallery_plus/gallery/edit', ['id' => $model->id]);
$boardOverlayUrl = $space->createUrl('/gallery_plus/gallery/board-overlay', ['id' => $model->id]);

if ($boardEnabled && $model->canEdit()) {
    BoardAsset::register($this);
}
?>

<div class="gallery-plus-form">
    <div class="gallery-plus-form__top d-flex justify-content-between align-items-center gap-2">
        <?= Button::back(
            $space->createUrl('/gallery_plus/gallery/view', ['id' => $model->id]),
            Yii::t('GalleryPlusModule.base', 'Retour à la galerie'),
        )->right(false) ?>

        <?php if ($boardEnabled && $model->canEdit()): ?>
            <?= Html::a(
                Icon::get('object-group')->class('me-1')
                . Html::encode(!empty($model->board_layout)
                    ? Yii::t('GalleryPlusModule.base', 'Reprendre la planche')
                    : Yii::t('GalleryPlusModule.base', 'Créer une planche')),
                $space->createUrl('/gallery_plus/gallery/board', ['id' => $model->id, 'full' => 1]),
                [
                    'class' => 'btn btn-light btn-sm',
                    'encode' => false,
                    'data-gp-board-overlay-url' => $boardOverlayUrl,
                    'data-gp-board-gallery-url' => $editUrl,
                ],
            ) ?>
        <?php endif; ?>
    </div>

    <?= $this->render('_gallery-heading', [
        'gallery' => $model,
        'titleTag' => 'h1',
        'showDescription' => false,
    ]) ?>

    <h2><?= Yii::t('GalleryPlusModule.base', 'Modifier la galerie') ?></h2>
    <?= $this->render('_form', [
        'model' => $model,
        'space' => $space,
        'createToken' => null,
        'metadataOnly' => true,
    ]) ?>
</div>
