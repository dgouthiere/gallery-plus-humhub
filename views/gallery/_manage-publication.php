<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\Gallery;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $imageCount int */
/* @var $hasCover bool */
/* @var $csrf string */
/* @var $csrfParam string */

$isDraft = (int)$gallery->visibility === Gallery::VISIBILITY_DRAFT;
$canPublish = $imageCount > 0 && $hasCover;
$publishUrl = $space->createUrl('/gallery_plus/gallery/publish', ['id' => $gallery->id]);
$unpublishUrl = $space->createUrl('/gallery_plus/gallery/unpublish', ['id' => $gallery->id]);
$managePhotosUrl = $space->createUrl('/gallery_plus/gallery/manage', [
    'id' => $gallery->id,
    'tab' => 'photos',
]);
$statusLabel = $gallery->getVisibilityLabel();
?>

<div class="gp-manage-publication">
    <div class="gp-manage-publication__status">
        <span class="text-body-secondary"><?= Yii::t('GalleryPlusModule.base', 'Statut actuel') ?></span>
        <strong><?= Html::encode($statusLabel) ?></strong>
    </div>

    <ul class="gp-manage-checklist">
        <li class="<?= trim((string)$gallery->title) !== '' ? 'is-ok' : 'is-missing' ?>">
            <i class="fa <?= trim((string)$gallery->title) !== '' ? 'fa-check' : 'fa-times' ?>" aria-hidden="true"></i>
            <?= Yii::t('GalleryPlusModule.base', 'Un titre') ?>
        </li>
        <li class="<?= $imageCount > 0 ? 'is-ok' : 'is-missing' ?>">
            <i class="fa <?= $imageCount > 0 ? 'fa-check' : 'fa-times' ?>" aria-hidden="true"></i>
            <?= Yii::t('GalleryPlusModule.base', 'Au moins une image') ?>
            <span class="text-body-secondary">(<?= (int)$imageCount ?>)</span>
        </li>
        <li class="<?= $hasCover ? 'is-ok' : 'is-missing' ?>">
            <i class="fa <?= $hasCover ? 'fa-check' : 'fa-times' ?>" aria-hidden="true"></i>
            <?= Yii::t('GalleryPlusModule.base', 'Une couverture') ?>
        </li>
        <li class="<?= trim((string)$gallery->description) !== '' ? 'is-ok' : 'is-recommended' ?>">
            <i class="fa <?= trim((string)$gallery->description) !== '' ? 'fa-check' : 'fa-circle-o' ?>" aria-hidden="true"></i>
            <?= Yii::t('GalleryPlusModule.base', 'Une description (recommandée)') ?>
        </li>
    </ul>

    <?php if (!$canPublish): ?>
        <div class="alert alert-danger">
            <?= Yii::t(
                'GalleryPlusModule.base',
                'Impossible de publier : la galerie est vide ou sans couverture.',
            ) ?>
            <?= Html::a(
                Yii::t('GalleryPlusModule.base', 'Ajouter des photos'),
                $managePhotosUrl,
                ['class' => 'alert-link'],
            ) ?>
        </div>
    <?php endif; ?>

    <?php if ($isDraft): ?>
        <form method="post" action="<?= Html::encode($publishUrl) ?>" class="gp-manage-publish-form">
            <?= Html::hiddenInput($csrfParam, $csrf) ?>

            <fieldset class="mb-3" <?= $canPublish ? '' : 'disabled' ?>>
                <legend class="form-label">
                    <?= Yii::t('GalleryPlusModule.base', 'Publier pour') ?>
                </legend>

                <label class="form-check">
                    <input
                        class="form-check-input"
                        type="radio"
                        name="target"
                        value="<?= (int)Gallery::VISIBILITY_MEMBERS ?>"
                        checked
                    >
                    <span class="form-check-label">
                        <?= Yii::t('GalleryPlusModule.base', 'Les membres de l’espace') ?>
                    </span>
                </label>

                <label class="form-check">
                    <input
                        class="form-check-input"
                        type="radio"
                        name="target"
                        value="<?= (int)Gallery::VISIBILITY_PUBLIC ?>"
                    >
                    <span class="form-check-label">
                        <?= Yii::t('GalleryPlusModule.base', 'Le public externe') ?>
                    </span>
                </label>
            </fieldset>

            <label class="form-check mb-3">
                <input
                    class="form-check-input"
                    type="checkbox"
                    name="publish_to_stream"
                    value="1"
                    <?= (bool)$gallery->publish_to_stream ? 'checked' : '' ?>
                >
                <span class="form-check-label">
                    <?= Yii::t('GalleryPlusModule.base', 'Publier aussi dans le fil de l’espace') ?>
                </span>
            </label>

            <button type="submit" class="btn btn-primary" <?= $canPublish ? '' : 'disabled' ?>>
                <i class="fa fa-bullhorn me-1" aria-hidden="true"></i>
                <?= Yii::t('GalleryPlusModule.base', 'Publier la galerie') ?>
            </button>
        </form>
    <?php else: ?>
        <form
            method="post"
            action="<?= Html::encode($unpublishUrl) ?>"
            data-gp-grid
            data-gp-confirm-title="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Remettre en brouillon')) ?>"
            data-gp-confirm-cancel="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Annuler')) ?>"
        >
            <?= Html::hiddenInput($csrfParam, $csrf) ?>

            <button
                type="submit"
                class="btn btn-light"
                data-gp-confirm="<?= Html::encode(Yii::t(
                    'GalleryPlusModule.base',
                    'La galerie ne sera plus visible par les membres. Continuer ?',
                )) ?>"
            >
                <i class="fa fa-eye-slash me-1" aria-hidden="true"></i>
                <?= Yii::t('GalleryPlusModule.base', 'Remettre en brouillon') ?>
            </button>
        </form>
    <?php endif; ?>
</div>
