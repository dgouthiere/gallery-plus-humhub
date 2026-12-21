<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\models\Gallery;

/* @var $gallery \humhub\modules\gallery_plus\models\Gallery */
/* @var $space \humhub\modules\space\models\Space */
/* @var $imageCount int */
/* @var $hasCover bool */
/* @var $fullscreen bool */
/* @var $returnTo string */
/* @var $csrf string */
/* @var $csrfParam string */

$fullscreen = $fullscreen ?? false;
$returnTo = $returnTo ?? '';
$isDraft = !$gallery->isPublished();
$canPublish = $imageCount > 0 && $hasCover;
$selectedTarget = $gallery->getPublicationTargetVisibility();
$updateUrl = $space->createUrl('/gallery_plus/gallery/update-publication', ['id' => $gallery->id]);
$managePhotosUrl = $space->createUrl('/gallery_plus/gallery/manage', array_merge(
    ['id' => $gallery->id, 'tab' => 'photos'],
    $returnTo !== '' ? ['return' => $returnTo] : [],
    $fullscreen ? ['gpFullscreen' => 1] : [],
));
$targetOptions = Gallery::getPublicationVisibilityOptions();
?>

<div class="gp-manage-publication">
    <form
        method="post"
        action="<?= Html::encode($updateUrl) ?>"
        class="gp-manage-publish-form"
        data-gp-publication-form="1"
        data-gallery-submit-once="1"
        data-gp-gallery-fullscreen-form="1"
    >
        <?= Html::hiddenInput($csrfParam, $csrf) ?>
        <?php if ($fullscreen): ?>
            <?= Html::hiddenInput('gpFullscreen', '1') ?>
        <?php endif; ?>
        <?php if ($returnTo !== ''): ?>
            <?= Html::hiddenInput('return', $returnTo) ?>
        <?php endif; ?>

        <fieldset class="mb-3">
            <legend class="form-label">
                <?= Yii::t('GalleryPlusModule.base', 'Statut') ?>
            </legend>

            <div class="form-check">
                <input
                    class="form-check-input"
                    type="radio"
                    name="status"
                    id="gp-publication-status-draft"
                    value="draft"
                    <?= $isDraft ? 'checked' : '' ?>
                >
                <label class="form-check-label" for="gp-publication-status-draft">
                    <?= Yii::t('GalleryPlusModule.base', 'Brouillon') ?>
                </label>
            </div>

            <div class="form-check">
                <input
                    class="form-check-input"
                    type="radio"
                    name="status"
                    id="gp-publication-status-published"
                    value="published"
                    <?= !$isDraft ? 'checked' : '' ?>
                    <?= $canPublish ? '' : 'disabled' ?>
                >
                <label class="form-check-label" for="gp-publication-status-published">
                    <?= Yii::t('GalleryPlusModule.base', 'Publié') ?>
                </label>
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
                <div class="alert alert-danger mb-0">
                    <?= Yii::t(
                        'GalleryPlusModule.base',
                        'Impossible de publier : la galerie est vide ou sans couverture.',
                    ) ?>
                    <?= Html::a(
                        Yii::t('GalleryPlusModule.base', 'Ajouter des photos'),
                        $managePhotosUrl,
                        [
                            'class' => 'alert-link',
                            'data-gp-gallery-fullscreen-link' => '1',
                        ],
                    ) ?>
                </div>
            <?php endif; ?>
        </fieldset>

        <fieldset class="mb-3">
            <legend class="form-label">
                <?= Yii::t('GalleryPlusModule.base', 'Portée de publication') ?>
            </legend>

            <?php foreach ($targetOptions as $value => $label): ?>
                <div class="form-check">
                    <input
                        class="form-check-input"
                        type="radio"
                        name="publication_visibility"
                        id="gp-publication-target-<?= (int)$value ?>"
                        value="<?= (int)$value ?>"
                        <?= $selectedTarget === (int)$value ? 'checked' : '' ?>
                    >
                    <label class="form-check-label" for="gp-publication-target-<?= (int)$value ?>">
                        <?= Html::encode($label) ?>
                    </label>
                </div>
            <?php endforeach; ?>

            <label class="form-check">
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
        </fieldset>

        <div class="d-flex flex-wrap align-items-center gap-3">
            <button
                type="submit"
                class="btn btn-primary"
                data-loading-label="<?= Html::encode(Yii::t('GalleryPlusModule.base', 'Enregistrement…')) ?>"
                disabled
            >
                <?= Yii::t('GalleryPlusModule.base', 'Enregistrer') ?>
            </button>

            <span class="gp-manage__unsaved" data-gp-publication-unsaved hidden>
                <?= Yii::t('GalleryPlusModule.base', 'Modifications non enregistrées') ?>
            </span>
        </div>
    </form>
</div>
