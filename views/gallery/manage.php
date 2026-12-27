<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\BoardAsset;
use humhub\modules\gallery_plus\assets\DropZoneAsset;
use humhub\modules\gallery_plus\assets\GalleryBaseAsset;
use humhub\modules\gallery_plus\assets\GalleryFullscreenAsset;
use humhub\modules\gallery_plus\assets\GalleryGridAsset;
use humhub\modules\gallery_plus\assets\GalleryManageAsset;
use humhub\modules\gallery_plus\components\GalleryNavigationContext;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\widgets\bootstrap\Button;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $images GalleryImage[] */
/* @var $tab string */
/* @var $isOwner bool */
/* @var $canManageContent bool */
/* @var $canOperate bool */
/* @var $canContribute bool */
/* @var $contributors \humhub\modules\gallery_plus\models\GalleryContributor[] */
/* @var $availableContributorOptions array<int, string> */
/* @var $boardEnabled bool */
/* @var $imageCount int */
/* @var $hasCover bool */
/* @var $csrf string */
/* @var $csrfParam string */

GalleryBaseAsset::register($this);
GalleryFullscreenAsset::register($this);

if (in_array($tab, ['photos', 'informations', 'publication'], true)) {
    GalleryManageAsset::register($this);
}

if ($tab === 'photos') {
    DropZoneAsset::register($this);
} elseif ($tab === 'contributors' || $tab === 'danger') {
    GalleryGridAsset::register($this);
}

if ($canOperate && $boardEnabled && $tab === 'board') {
    BoardAsset::register($this);
}

$navigation = GalleryNavigationContext::fromRequest();
$isFullscreen = $navigation->isFullscreen();
$backUrl = $navigation->backUrl($space);
$backLabel = $navigation->backLabel();
$viewUrl = $navigation->url($space, '/gallery_plus/gallery/view', ['id' => $gallery->id]);
$fullscreenUrl = $navigation->fullscreenUrl($space, '/gallery_plus/gallery/manage', [
    'id' => $gallery->id,
    'tab' => $tab,
]);
$exitFullscreenUrl = $navigation->exitFullscreenUrl($space, '/gallery_plus/gallery/manage', [
    'id' => $gallery->id,
    'tab' => $tab,
]);

$tabs = ['photos' => Yii::t('GalleryPlusModule.base', 'Photos')];

if ($canManageContent) {
    $tabs['informations'] = Yii::t('GalleryPlusModule.base', 'Informations');
    $tabs['contributors'] = Yii::t('GalleryPlusModule.base', 'Contributeurs');
    $tabs['publication'] = Yii::t('GalleryPlusModule.base', 'Publication');
}

if ($canOperate && $boardEnabled) {
    $tabs['board'] = Yii::t('GalleryPlusModule.base', 'Planche');
}

if ($canManageContent) {
    $tabs['danger'] = Yii::t('GalleryPlusModule.base', 'Suppression');
}

$visibility = (int)$gallery->visibility;
$statusVariant = $visibility === Gallery::VISIBILITY_DRAFT
    ? 'draft'
    : ($visibility === Gallery::VISIBILITY_PUBLIC ? 'public' : 'members');
$roleLabel = $isOwner
    ? Yii::t('GalleryPlusModule.base', 'Propriétaire')
    : (($canManageContent || $canOperate)
        ? Yii::t('GalleryPlusModule.base', 'Administrateur')
        : Yii::t('GalleryPlusModule.base', 'Contributeur'));
$roleVariant = $isOwner ? 'owner' : (($canManageContent || $canOperate) ? 'admin' : 'contributor');
?>

<div
    class="gallery-plus-manage<?= $isFullscreen ? ' gallery-plus-manage--fullscreen' : '' ?>"
    data-gp-gallery-fullscreen-root="1"
    data-gp-gallery-fullscreen-mode="manage"
    data-gp-gallery-fullscreen-active="<?= $isFullscreen ? '1' : '0' ?>"
    data-gp-autosave-root="1"
    data-gp-msg-saving="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Enregistrement…')) ?>"
    data-gp-msg-saved="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Enregistré')) ?>"
    data-gp-msg-error="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Échec de l’enregistrement')) ?>"
>
    <div class="gp-manage__header">
        <div class="gp-manage__top">
            <div class="gp-manage__top-back">
                <span data-gp-gallery-fullscreen-back<?= $isFullscreen ? ' hidden' : '' ?>>
                    <?= Button::back(
                        $backUrl,
                        $backLabel,
                    )->right(false) ?>
                </span>

                <?= Html::a(
                    '<i class="fa fa-compress me-1" aria-hidden="true"></i>'
                    . Html::encode(Yii::t('GalleryPlusModule.base', 'Quitter le mode plein écran')),
                    $exitFullscreenUrl,
                    [
                        'class' => 'btn btn-light btn-sm',
                        'encode' => false,
                        'data-gp-gallery-fullscreen-exit' => '1',
                        'hidden' => !$isFullscreen,
                        'title' => Yii::t('GalleryPlusModule.base', 'Quitter le mode plein écran'),
                    ],
                ) ?>
            </div>

            <div class="gp-manage__top-actions">
                <?php if ($tab !== 'board'): ?>
                    <?= Html::a(
                        '<i class="fa fa-expand me-1" aria-hidden="true"></i>'
                        . Html::encode(Yii::t('GalleryPlusModule.base', 'Plein écran')),
                        $fullscreenUrl,
                        [
                            'class' => 'btn btn-light btn-sm',
                            'encode' => false,
                            'data-gp-gallery-fullscreen-enter' => '1',
                            'hidden' => $isFullscreen,
                            'title' => Yii::t('GalleryPlusModule.base', 'Afficher en plein écran'),
                        ],
                    ) ?>
                <?php endif; ?>

                <?php if ($gallery->canView()): ?>
                    <?= Html::a(
                        '<i class="fa fa-eye me-1" aria-hidden="true"></i>'
                        . Html::encode(Yii::t('GalleryPlusModule.base', 'Visualiser la galerie et/ou ses images')),
                        $viewUrl,
                        [
                            'class' => 'btn btn-light btn-sm',
                            'encode' => false,
                            'data-gp-gallery-fullscreen-link' => '1',
                        ],
                    ) ?>
                <?php endif; ?>
            </div>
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

            <span
                class="gp-manage__autosave gp-autosave-indicator"
                data-gp-autosave-indicator
                role="status"
                aria-live="polite"
                hidden
            ></span>
        </div>
    </div>

    <ul class="nav nav-tabs gp-manage__tabs">
        <?php foreach ($tabs as $key => $label): ?>
            <li class="nav-item">
                <?= Html::a(
                    Html::encode($label),
                    $navigation->url($space, '/gallery_plus/gallery/manage', [
                        'id' => $gallery->id,
                        'tab' => $key,
                    ]),
                    [
                        'class' => 'nav-link' . ($tab === $key ? ' active' : ''),
                        'data-gp-gallery-fullscreen-link' => '1',
                    ],
                ) ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="gp-manage__panel">
        <?php if ($tab === 'photos'): ?>
            <?= $this->render('_manage-photos', [
                'gallery' => $gallery,
                'space' => $space,
                'images' => $images,
                'isOwner' => $isOwner,
                'canOperate' => $canOperate,
                'canContribute' => $canContribute,
                'navigation' => $navigation,
                'csrf' => $csrf,
                'csrfParam' => $csrfParam,
            ]) ?>
        <?php elseif ($tab === 'informations' && $canManageContent): ?>
            <?= $this->render('_manage-informations', [
                'gallery' => $gallery,
                'space' => $space,
                'navigation' => $navigation,
            ]) ?>
        <?php elseif ($tab === 'contributors' && $canManageContent): ?>
            <?= $this->render('_manage-contributors', [
                'gallery' => $gallery,
                'space' => $space,
                'contributors' => $contributors,
                'availableContributorOptions' => $availableContributorOptions,
                'navigation' => $navigation,
                'csrf' => $csrf,
                'csrfParam' => $csrfParam,
            ]) ?>
        <?php elseif ($tab === 'board' && $canOperate && $boardEnabled): ?>
            <?= $this->render('_manage-board', [
                'gallery' => $gallery,
                'space' => $space,
                'boardData' => $boardData,
            ]) ?>
        <?php elseif ($tab === 'publication' && $canManageContent): ?>
            <?= $this->render('_manage-publication', [
                'gallery' => $gallery,
                'space' => $space,
                'imageCount' => $imageCount,
                'hasCover' => $hasCover,
                'navigation' => $navigation,
                'csrf' => $csrf,
                'csrfParam' => $csrfParam,
            ]) ?>
        <?php elseif ($tab === 'danger' && $canManageContent): ?>
            <?= $this->render('_manage-danger', [
                'gallery' => $gallery,
                'space' => $space,
                'csrf' => $csrf,
                'csrfParam' => $csrfParam,
            ]) ?>
        <?php endif; ?>
    </div>
</div>
