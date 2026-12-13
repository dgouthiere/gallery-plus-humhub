<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\BoardAsset;
use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\widgets\bootstrap\Button;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $images GalleryImage[] */
/* @var $imageItems array<int, array<string, mixed>> */
/* @var $tab string */
/* @var $isOwner bool */
/* @var $canOperate bool */
/* @var $canContribute bool */
/* @var $boardEnabled bool */
/* @var $imageCount int */
/* @var $hasCover bool */
/* @var $csrf string */
/* @var $csrfParam string */

GalleryAsset::register($this);

if ($canOperate && $boardEnabled && $tab === 'board') {
    BoardAsset::register($this);
}

$viewUrl = $space->createUrl('/gallery_plus/gallery/view', ['id' => $gallery->id]);
$manageUrl = $space->createUrl('/gallery_plus/gallery/manage', ['id' => $gallery->id]);

$tabs = ['photos' => Yii::t('GalleryPlusModule.base', 'Photos')];

if ($isOwner) {
    $tabs['informations'] = Yii::t('GalleryPlusModule.base', 'Informations');
}

if ($canOperate && $boardEnabled) {
    $tabs['board'] = Yii::t('GalleryPlusModule.base', 'Planche');
}

if ($isOwner) {
    $tabs['publication'] = Yii::t('GalleryPlusModule.base', 'Publication');
    $tabs['danger'] = Yii::t('GalleryPlusModule.base', 'Suppression');
}

$visibility = (int)$gallery->visibility;
$statusVariant = $visibility === Gallery::VISIBILITY_DRAFT
    ? 'draft'
    : ($visibility === Gallery::VISIBILITY_PUBLIC ? 'public' : 'members');
$roleLabel = $isOwner
    ? Yii::t('GalleryPlusModule.base', 'Propriétaire')
    : ($canOperate
        ? Yii::t('GalleryPlusModule.base', 'Administrateur')
        : Yii::t('GalleryPlusModule.base', 'Contributeur'));
$roleVariant = $isOwner ? 'owner' : ($canOperate ? 'admin' : 'contributor');
?>

<div class="gallery-plus-manage">
    <div class="gp-manage__header">
        <div class="gp-manage__back">
            <?= Button::back(
                $viewUrl,
                Yii::t('GalleryPlusModule.base', 'Retour à la galerie'),
            )->right(false) ?>
        </div>

        <?= $this->render('_gallery-heading', [
            'gallery' => $gallery,
            'titleTag' => 'h1',
            'showDescription' => true,
        ]) ?>

        <div class="gp-manage__badges">
            <span class="gp-manage__role gp-manage__role--<?= $roleVariant ?>">
                <?= Html::encode($roleLabel) ?>
            </span>

            <?php if ($statusVariant !== 'members'): ?>
                <span class="gp-manage__status gp-manage__status--<?= $statusVariant ?>">
                    <?= Html::encode($gallery->getVisibilityLabel()) ?>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <ul class="nav nav-tabs gp-manage__tabs">
        <?php foreach ($tabs as $key => $label): ?>
            <li class="nav-item">
                <?= Html::a(
                    Html::encode($label),
                    $space->createUrl('/gallery_plus/gallery/manage', ['id' => $gallery->id, 'tab' => $key]),
                    ['class' => 'nav-link' . ($tab === $key ? ' active' : '')],
                ) ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="gp-manage__panel">
        <?php if ($tab === 'photos'): ?>
            <?= $this->render('_manage-photos', [
                'gallery' => $gallery,
                'space' => $space,
                'imageItems' => $imageItems,
                'imageCount' => $imageCount,
                'isOwner' => $isOwner,
                'canOperate' => $canOperate,
                'canContribute' => $canContribute,
                'csrf' => $csrf,
                'csrfParam' => $csrfParam,
            ]) ?>
        <?php elseif ($tab === 'informations' && $isOwner): ?>
            <?= $this->render('_manage-informations', [
                'gallery' => $gallery,
                'space' => $space,
            ]) ?>
        <?php elseif ($tab === 'board' && $canOperate && $boardEnabled): ?>
            <?= $this->render('_manage-board', [
                'gallery' => $gallery,
                'space' => $space,
                'manageUrl' => $manageUrl,
            ]) ?>
        <?php elseif ($tab === 'publication' && $isOwner): ?>
            <?= $this->render('_manage-publication', [
                'gallery' => $gallery,
                'space' => $space,
                'imageCount' => $imageCount,
                'hasCover' => $hasCover,
                'csrf' => $csrf,
                'csrfParam' => $csrfParam,
            ]) ?>
        <?php elseif ($tab === 'danger' && $isOwner): ?>
            <?= $this->render('_manage-danger', [
                'gallery' => $gallery,
                'space' => $space,
                'csrf' => $csrf,
                'csrfParam' => $csrfParam,
            ]) ?>
        <?php endif; ?>
    </div>
</div>
