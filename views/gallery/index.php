<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\widgets\GalleryGrid;

/* @var $space \humhub\modules\space\models\Space */
/* @var $search \humhub\modules\gallery_plus\models\GallerySearch */
/* @var $galleries \humhub\modules\gallery_plus\models\Gallery[] */
/* @var $isOwner bool */
/* @var $filtered bool */
/* @var $hasMore bool */
/* @var $canCreate bool */

GalleryAsset::register($this);

$statusOptions = Gallery::getVisibilityShortOptions();
$selectedStatuses = array_map('intval', (array)$search->statuses);

$activeFilterCount = 0;
if (trim((string)$search->keyword) !== '') {
    $activeFilterCount++;
}
if ((string)$search->dateFrom !== '') {
    $activeFilterCount++;
}
if ((string)$search->dateTo !== '') {
    $activeFilterCount++;
}
$activeFilterCount += count($selectedStatuses);
?>

<div class="gallery-plus">
    <div class="gallery-plus__header">
        <div>
            <h2 class="gallery-plus__title"><?= Yii::t('GalleryPlusModule.base', 'Galeries') ?></h2>
            <div class="gallery-plus__subtitle">
                <?= Yii::t('GalleryPlusModule.base', 'Les images de cet espace, organisées en galeries.') ?>
            </div>
        </div>
        <?php if ($canCreate): ?>
            <a class="btn btn-primary gallery-plus__new" href="<?= $space->createUrl('/gallery_plus/gallery/create') ?>">
                <i class="fa fa-picture-o me-1" aria-hidden="true"></i>
                <?= Yii::t('GalleryPlusModule.base', 'Nouvelle Galerie') ?>
            </a>
        <?php endif; ?>
    </div>

    <?= Html::beginForm(
        $space->createUrl('/gallery_plus/gallery'),
        'get',
        ['class' => 'gallery-plus__filters'],
    ) ?>
    <div class="wall-stream-filter-root nav-tabs">
        <div class="wall-stream-filter-head clearfix">
            <a
                href="#"
                class="link wall-stream-filter-toggle filter-toggle-link btn-sm"
                data-gp-filter-toggle
                aria-expanded="<?= $filtered ? 'true' : 'false' ?>"
                aria-controls="gallery-plus-filter-body"
            >
                <i class="fa fa-filter" aria-hidden="true"></i>
                <?= Yii::t('GalleryPlusModule.base', 'Filtrer') ?>
            </a>

            <div class="wall-stream-filter-bar">
                <?php if ($activeFilterCount > 0): ?>
                    <span
                        class="badge rounded-pill bg-secondary"
                        title="<?= Yii::t('GalleryPlusModule.base', 'Filtres actifs') ?>"
                    ><?= $activeFilterCount ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div
            id="gallery-plus-filter-body"
            class="wall-stream-filter-body<?= $filtered ? '' : ' d-none' ?>"
            data-gp-filter-body
        >
            <div class="filter-root container">
                <div class="row">
                    <div class="filter-panel col-md">
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Recherche') ?></strong>

                            <ul class="filter-list">
                                <li>
                                    <?= Html::textInput('GallerySearch[keyword]', (string)$search->keyword, [
                                        'class' => 'form-control form-control-sm',
                                        'placeholder' => Yii::t('GalleryPlusModule.base', 'Titre ou description…'),
                                        'aria-label' => Yii::t('GalleryPlusModule.base', 'Recherche'),
                                    ]) ?>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="filter-panel col-md">
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Modification') ?></strong>

                            <ul class="filter-list">
                                <li>
                                    <label class="gallery-plus-filter-label" for="gallery-search-date-from">
                                        <?= Yii::t('GalleryPlusModule.base', 'Depuis') ?>
                                    </label>
                                    <?= Html::input('date', 'GallerySearch[dateFrom]', (string)$search->dateFrom, [
                                        'id' => 'gallery-search-date-from',
                                        'class' => 'form-control form-control-sm',
                                    ]) ?>
                                </li>
                                <li>
                                    <label class="gallery-plus-filter-label" for="gallery-search-date-to">
                                        <?= Yii::t('GalleryPlusModule.base', 'Jusqu’au') ?>
                                    </label>
                                    <?= Html::input('date', 'GallerySearch[dateTo]', (string)$search->dateTo, [
                                        'id' => 'gallery-search-date-to',
                                        'class' => 'form-control form-control-sm',
                                    ]) ?>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="filter-panel col-md">
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Statut') ?></strong>

                            <ul class="filter-list">
                                <?php foreach ($statusOptions as $value => $label): ?>
                                    <?php $value = (int)$value; ?>
                                    <li>
                                        <label class="gallery-plus-filter-check" for="gallery-status-<?= $value ?>">
                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                name="GallerySearch[statuses][]"
                                                value="<?= $value ?>"
                                                id="gallery-status-<?= $value ?>"
                                                <?= in_array($value, $selectedStatuses, true) ? 'checked' : '' ?>
                                            >
                                            <span><?= Html::encode($label) ?></span>
                                        </label>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="gallery-plus-filters-actions">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa fa-filter me-1" aria-hidden="true"></i>
                        <?= Yii::t('GalleryPlusModule.base', 'Appliquer les filtres') ?>
                    </button>

                    <?php if ($filtered): ?>
                        <a href="<?= $space->createUrl('/gallery_plus/gallery') ?>" class="btn btn-light btn-sm">
                            <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser les filtres') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?= Html::endForm() ?>

    <div
        id="gallery-plus-list"
        class="gallery-plus-list"
        data-owner="<?= $isOwner ? '1' : '0' ?>"
        data-filtered="<?= $filtered ? '1' : '0' ?>"
        data-has-more="<?= $hasMore ? '1' : '0' ?>"
        data-next-offset="<?= count($galleries) ?>"
        data-list-url="<?= $space->createUrl('/gallery_plus/gallery/list') ?>"
    >
        <?= GalleryGrid::widget([
            'id' => 'gallery-plus-grid',
            'galleries' => $galleries,
            'space' => $space,
            'isOwner' => $isOwner,
            'filtered' => $filtered,
        ]) ?>

        <?php if ($hasMore): ?>
            <div class="gallery-plus-sentinel" data-gallery-sentinel>
                <button type="button" class="btn btn-light" data-gallery-load-more>
                    <?= Yii::t('GalleryPlusModule.base', 'Charger plus') ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>
