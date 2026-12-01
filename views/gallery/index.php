<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\widgets\form\ActiveForm;

/* @var $space \humhub\modules\space\models\Space */
/* @var $search \humhub\modules\gallery_plus\models\GallerySearch */
/* @var $galleries \humhub\modules\gallery_plus\models\Gallery[] */
/* @var $isOwner bool */
/* @var $filtered bool */
/* @var $hasMore bool */
/* @var $canCreate bool */

GalleryAsset::register($this);
?>

<div class="gallery-plus">
    <div class="gallery-plus__header">
        <div>
            <h2 class="gallery-plus__title"><?= Yii::t('GalleryPlusModule.base', 'Galeries') ?></h2>
            <div class="gallery-plus__subtitle">
                <?= Yii::t('GalleryPlusModule.base', 'Les images de cet espace, organisées en galeries.') ?>
            </div>
        </div>
    </div>

    <?php $form = ActiveForm::begin([
        'method' => 'get',
        'action' => $space->createUrl('/gallery_plus/gallery'),
        'options' => ['class' => 'gallery-plus__filters'],
    ]); ?>
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <?= $form->field($search, 'keyword')
                ->textInput(['placeholder' => Yii::t('GalleryPlusModule.base', 'Titre ou description…')])
                ->label(Yii::t('GalleryPlusModule.base', 'Recherche')) ?>
        </div>
        <div class="col-md-3">
            <?= $form->field($search, 'dateFrom')->input('date')
                ->label(Yii::t('GalleryPlusModule.base', 'Modifiée depuis')) ?>
        </div>
        <div class="col-md-3">
            <?= $form->field($search, 'dateTo')->input('date')
                ->label(Yii::t('GalleryPlusModule.base', 'Modifiée jusqu’au')) ?>
        </div>
        <div class="col-md-2 mb-3 d-flex align-items-end">
            <button type="submit" class="btn btn-primary w-100"><?= Yii::t('GalleryPlusModule.base', 'Filtrer') ?></button>
        </div>
    </div>
    <?php if ($filtered): ?>
        <div class="mt-2">
            <a href="<?= $space->createUrl('/gallery_plus/gallery') ?>" class="btn btn-sm btn-light">
                <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser les filtres') ?>
            </a>
        </div>
    <?php endif; ?>
    <?php ActiveForm::end(); ?>

    <div
        id="gallery-plus-list"
        class="gallery-plus-list"
        data-owner="<?= $isOwner ? '1' : '0' ?>"
        data-filtered="<?= $filtered ? '1' : '0' ?>"
        data-has-more="<?= $hasMore ? '1' : '0' ?>"
        data-next-offset="<?= count($galleries) ?>"
        data-list-url="<?= $space->createUrl('/gallery_plus/gallery/list') ?>"
        data-reorder-url="<?= $space->createUrl('/gallery_plus/gallery/reorder') ?>"
        data-csrf="<?= Yii::$app->request->csrfToken ?>"
    >
        <?php if ($canCreate): ?>
            <a class="gallery-plus-new" href="<?= $space->createUrl('/gallery_plus/gallery/create') ?>">
                <span><?= Yii::t('GalleryPlusModule.base', 'Nouvelle galerie') ?></span>
            </a>
        <?php endif; ?>

        <?php foreach ($galleries as $gallery): ?>
            <?= $this->render('_card', [
                'gallery' => $gallery,
                'space' => $space,
                'isOwner' => $isOwner,
                'filtered' => $filtered,
                'canEdit' => $gallery->canEdit(),
                'canDelete' => $gallery->canDelete(),
            ]) ?>
        <?php endforeach; ?>

        <?php if (empty($galleries)): ?>
            <div class="gallery-plus-empty">
                <?= Yii::t('GalleryPlusModule.base', 'Aucune galerie pour le moment.') ?>
            </div>
        <?php endif; ?>

        <?php if ($hasMore): ?>
            <div class="gallery-plus-sentinel" data-gallery-sentinel>
                <button type="button" class="btn btn-light" data-gallery-load-more>
                    <?= Yii::t('GalleryPlusModule.base', 'Charger plus') ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>
