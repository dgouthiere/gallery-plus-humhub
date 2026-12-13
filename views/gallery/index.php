<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\widgets\GalleryGrid;
use humhub\modules\gallery_plus\widgets\MemberFilter;
use humhub\modules\gallery_plus\widgets\SortFilter;
use humhub\modules\gallery_plus\widgets\TypeFilter;

/* @var $space \humhub\modules\space\models\Space */
/* @var $search \humhub\modules\gallery_plus\models\GallerySearch */
/* @var $galleries \humhub\modules\gallery_plus\models\Gallery[] */
/* @var $isOwner bool */
/* @var $filtered bool */
/* @var $hasMore bool */
/* @var $canCreate bool */
/* @var $memberOptions array<int, string> */
/* @var $genreTagOptions array<int, string> */

GalleryAsset::register($this);

$statusOptions = Gallery::getVisibilityShortOptions();
$selectedStatuses = array_map('intval', (array)$search->statuses);
$selectedMemberIds = $search->normalizedMemberIds();
$selectedGenreTagIds = $search->normalizedGenreTagIds();

$sortOptions = [
    'activity' => Yii::t('GalleryPlusModule.base', 'Dernière activité'),
    'created_desc' => Yii::t('GalleryPlusModule.base', 'Date de création descendante'),
    'title_asc' => Yii::t('GalleryPlusModule.base', 'Titre A-Z'),
    'author_asc' => Yii::t('GalleryPlusModule.base', 'Auteur A-Z'),
];

$currentSearchParams = Yii::$app->request->get('GallerySearch', []);
if (!is_array($currentSearchParams)) {
    $currentSearchParams = [];
}
$mineSearchParams = $currentSearchParams;
$mineSearchParams['mine'] = $search->mine ? 0 : 1;
$mineUrl = $space->createUrl('/gallery_plus/gallery', ['GallerySearch' => $mineSearchParams]);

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
$activeFilterCount += count($selectedMemberIds);
$activeFilterCount += count($selectedGenreTagIds);
if ($search->colorMode !== 'all') {
    $activeFilterCount++;
}
if ($search->mine) {
    $activeFilterCount++;
}

$activeFilterLabel = $activeFilterCount > 1
    ? Yii::t('GalleryPlusModule.base', '{count} filtres actifs', ['count' => $activeFilterCount])
    : Yii::t('GalleryPlusModule.base', '{count} filtre actif', ['count' => $activeFilterCount]);
?>

<div class="gallery-plus">
    <div class="gallery-plus__header">
        <div>
            <h2 class="gallery-plus__title"><?= Yii::t('GalleryPlusModule.base', 'Galeries') ?></h2>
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
        [
            'class' => 'gallery-plus__filters',
            'data-gallery-submit-once' => '1',
        ],
    ) ?>

    <?php if ($search->mine): ?>
        <input type="hidden" name="GallerySearch[mine]" value="1">
    <?php endif; ?>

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

            <?php if ($activeFilterCount > 0): ?>
                <span class="gallery-plus-filter-count">
                    <span aria-hidden="true">&middot;</span>
                    <?= Html::encode($activeFilterLabel) ?>
                </span>
            <?php endif; ?>

            <div class="gallery-plus-filter-head__right">
                <div class="gallery-plus-toolbar__sort">
                    <span><?= Yii::t('GalleryPlusModule.base', 'Tri par') ?></span>
                    <?= SortFilter::widget([
                        'name' => 'GallerySearch[sort]',
                        'value' => $search->sort,
                        'options' => $sortOptions,
                    ]) ?>
                </div>

                <div class="gallery-plus-view-toggle" role="group" aria-label="<?= Yii::t('GalleryPlusModule.base', 'Affichage des galeries') ?>">
                    <button type="button" class="btn btn-sm is-active" data-gp-view-toggle="grid" title="<?= Yii::t('GalleryPlusModule.base', 'Grille') ?>" aria-label="<?= Yii::t('GalleryPlusModule.base', 'Grille') ?>">
                        <i class="fa fa-th-large" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="btn btn-sm" data-gp-view-toggle="list" title="<?= Yii::t('GalleryPlusModule.base', 'Liste') ?>" aria-label="<?= Yii::t('GalleryPlusModule.base', 'Liste') ?>">
                        <i class="fa fa-list" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>

        <div
            id="gallery-plus-filter-body"
            class="wall-stream-filter-body<?= $filtered ? '' : ' d-none' ?>"
            data-gp-filter-body
        >
            <div class="filter-root container">
                <div class="gallery-plus-filter-lines">
                    <div class="gallery-plus-filter-line gallery-plus-filter-line--primary">
                        <div class="gallery-plus-toolbar__search">
                            <?= Html::textInput('GallerySearch[keyword]', (string)$search->keyword, [
                                'class' => 'form-control form-control-sm',
                                'placeholder' => Yii::t('GalleryPlusModule.base', 'Rechercher une galerie…'),
                                'aria-label' => Yii::t('GalleryPlusModule.base', 'Rechercher une galerie'),
                            ]) ?>
                        </div>

                        <?php if (!Yii::$app->user->isGuest): ?>
                            <a
                                href="<?= Html::encode($mineUrl) ?>"
                                class="btn btn-sm gallery-plus-mine-toggle<?= $search->mine ? ' is-active' : '' ?>"
                                aria-pressed="<?= $search->mine ? 'true' : 'false' ?>"
                            >
                                <i class="fa fa-user me-1" aria-hidden="true"></i>
                                <?= Yii::t('GalleryPlusModule.base', 'Mes galeries') ?>
                            </a>
                        <?php endif; ?>

                        <div class="gallery-plus-filter-actions">
                            <button
                                type="submit"
                                class="btn btn-primary btn-sm"
                                data-loading-label="<?= Yii::t('GalleryPlusModule.base', 'Filtrage…') ?>"
                            >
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

                    <div class="gallery-plus-filter-line gallery-plus-filter-line--facets">
                        <?php if (!empty($genreTagOptions)): ?>
                            <?= MemberFilter::widget([
                                'name' => 'GallerySearch[genreTagIds][]',
                                'options' => $genreTagOptions,
                                'selected' => $selectedGenreTagIds,
                                'label' => Yii::t('GalleryPlusModule.base', 'Genres'),
                                'icon' => 'fa-th-large',
                                'showApplyButton' => false,
                            ]) ?>
                        <?php endif; ?>

                        <?php if (!empty($memberOptions)): ?>
                            <?= MemberFilter::widget([
                                'name' => 'GallerySearch[memberIds][]',
                                'options' => $memberOptions,
                                'selected' => $selectedMemberIds,
                                'label' => Yii::t('GalleryPlusModule.base', 'Photos de'),
                                'showApplyButton' => false,
                            ]) ?>
                        <?php endif; ?>

                        <?= TypeFilter::widget([
                            'name' => 'GallerySearch[colorMode]',
                            'value' => $search->colorMode,
                            'options' => [
                                'all' => Yii::t('GalleryPlusModule.base', 'Toutes'),
                                'color' => Yii::t('GalleryPlusModule.base', 'Couleur'),
                                'bw' => Yii::t('GalleryPlusModule.base', 'N/B'),
                            ],
                            'id' => 'gallery-image-color-mode-list',
                        ]) ?>

                        <?= MemberFilter::widget([
                            'name' => 'GallerySearch[statuses][]',
                            'options' => $statusOptions,
                            'selected' => $selectedStatuses,
                            'label' => Yii::t('GalleryPlusModule.base', 'Statut'),
                            'icon' => 'fa-flag',
                            'showApplyButton' => false,
                        ]) ?>

                        <div class="gallery-plus-filter-period">
                            <span class="gallery-plus-filter-period-label">
                                <?= Yii::t('GalleryPlusModule.base', 'Ajouté') ?>
                            </span>
                            <span class="gallery-plus-filter-date-label">
                                <?= Yii::t('GalleryPlusModule.base', 'entre') ?>
                            </span>
                            <?= Html::input('date', 'GallerySearch[dateFrom]', (string)$search->dateFrom, [
                                'id' => 'gallery-search-date-from',
                                'class' => 'form-control form-control-sm',
                                'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de début'),
                            ]) ?>
                            <span class="gallery-plus-filter-date-label">
                                <?= Yii::t('GalleryPlusModule.base', 'et') ?>
                            </span>
                            <?= Html::input('date', 'GallerySearch[dateTo]', (string)$search->dateTo, [
                                'id' => 'gallery-search-date-to',
                                'class' => 'form-control form-control-sm',
                                'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de fin'),
                            ]) ?>
                        </div>
                    </div>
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
        data-gp-comment-count-url="<?= Html::encode($space->createUrl('/gallery_plus/gallery/comment-count')) ?>"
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
