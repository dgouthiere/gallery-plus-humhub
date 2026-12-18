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
/* @var $keywordTagOptions array<int, string> */
/* @var $projectOptions array<int, string> */

GalleryAsset::register($this);

$statusOptions = Gallery::getVisibilityShortOptions();
$selectedStatuses = array_map('intval', (array)$search->statuses);
$selectedMemberIds = $search->normalizedMemberIds();
$selectedGenreTagIds = $search->normalizedGenreTagIds();
$selectedKeywordTagIds = $search->normalizedKeywordTagIds();
$selectedProjectId = $search->normalizedProjectId();

$sortOptions = [
    'created_desc' => Yii::t('GalleryPlusModule.base', 'Plus récentes d’abord'),
    'created_asc' => Yii::t('GalleryPlusModule.base', 'Plus anciennes d’abord'),
    'title_asc' => Yii::t('GalleryPlusModule.base', 'Titre A-Z'),
    'title_desc' => Yii::t('GalleryPlusModule.base', 'Titre Z-A'),
    'activity' => Yii::t('GalleryPlusModule.base', 'Dernière activité'),
];

$groupOptions = [
    'none' => Yii::t('GalleryPlusModule.base', 'Aucun regroupement'),
    'author' => Yii::t('GalleryPlusModule.base', 'Par auteur'),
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
$activeFilterCount += count($selectedKeywordTagIds);
if ($selectedProjectId > 0) {
    $activeFilterCount++;
}
if ($search->colorMode !== 'all') {
    $activeFilterCount++;
}
if ($search->mine) {
    $activeFilterCount++;
}

$activeFilterLabel = $activeFilterCount > 1
    ? Yii::t('GalleryPlusModule.base', '{count} filtres actifs', ['count' => $activeFilterCount])
    : Yii::t('GalleryPlusModule.base', '{count} filtre actif', ['count' => $activeFilterCount]);

$filterOpen = $filtered || $search->group !== 'none' || $search->sort !== 'created_desc';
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
            'id' => 'gallery-plus-filter-nav',
            'class' => 'gallery-plus__filters wallFilterPanel',
            'data-gallery-submit-once' => '1',
            'data-gp-filter-form' => '1',
        ],
    ) ?>

    <?php if ($search->mine): ?>
        <input type="hidden" name="GallerySearch[mine]" value="1">
    <?php endif; ?>

    <div class="wall-stream-filter-root nav-tabs">
        <div class="wall-stream-filter-head clearfix">
            <div class="wall-stream-filter-bar">
                <?php if ($activeFilterCount > 0): ?>
                    <span class="gallery-plus-filter-count">
                        <?= Html::encode($activeFilterLabel) ?>
                    </span>
                <?php endif; ?>

                <?php if ($filterOpen): ?>
                    <a href="<?= $space->createUrl('/gallery_plus/gallery') ?>" class="btn btn-light btn-sm">
                        <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser les filtres') ?>
                    </a>
                <?php endif; ?>

                <div class="gallery-plus-view-toggle" role="group" aria-label="<?= Yii::t('GalleryPlusModule.base', 'Affichage des galeries') ?>">
                    <button type="button" class="btn btn-sm is-active" data-gp-view-toggle="grid" title="<?= Yii::t('GalleryPlusModule.base', 'Grille') ?>" aria-label="<?= Yii::t('GalleryPlusModule.base', 'Grille') ?>">
                        <i class="fa fa-th-large" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="btn btn-sm" data-gp-view-toggle="list" title="<?= Yii::t('GalleryPlusModule.base', 'Liste') ?>" aria-label="<?= Yii::t('GalleryPlusModule.base', 'Liste') ?>">
                        <i class="fa fa-list" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <a
                href="#"
                class="link wall-stream-filter-toggle filter-toggle-link btn-sm"
                data-gp-filter-toggle
                aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>"
                aria-controls="gallery-plus-filter-body"
            >
                <i class="fa fa-filter" aria-hidden="true"></i>
                <?= Yii::t('GalleryPlusModule.base', 'Filtrer') ?>
            </a>
        </div>

        <div
            id="gallery-plus-filter-body"
            class="wall-stream-filter-body<?= $filterOpen ? '' : ' d-none' ?>"
            data-gp-filter-body
        >
            <div class="filter-root container">
                <div class="row">
                    <div class="filter-panel col">
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Recherche') ?></strong>
                            <?= Html::textInput('GallerySearch[keyword]', (string)$search->keyword, [
                                'class' => 'form-control form-control-sm',
                                'placeholder' => Yii::t('GalleryPlusModule.base', 'Rechercher une galerie…'),
                                'aria-label' => Yii::t('GalleryPlusModule.base', 'Rechercher une galerie'),
                            ]) ?>
                        </div>

                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Projet') ?></strong>
                            <?= Html::dropDownList(
                                'GallerySearch[projectId]',
                                $selectedProjectId > 0 ? (string)$selectedProjectId : '',
                                $projectOptions,
                                [
                                    'class' => 'form-select form-select-sm',
                                    'prompt' => Yii::t('GalleryPlusModule.base', 'Tous les projets'),
                                    'aria-label' => Yii::t('GalleryPlusModule.base', 'Projet'),
                                ],
                            ) ?>
                        </div>

                        <?php if (!Yii::$app->user->isGuest): ?>
                            <div class="filter-block">
                                <strong><?= Yii::t('GalleryPlusModule.base', 'Mes galeries') ?></strong>
                                <a
                                    href="<?= Html::encode($mineUrl) ?>"
                                    class="filterInput<?= $search->mine ? ' is-active' : '' ?>"
                                    aria-pressed="<?= $search->mine ? 'true' : 'false' ?>"
                                >
                                    <i class="fa <?= $search->mine ? 'fa-check-square-o' : 'fa-square-o' ?>" aria-hidden="true"></i>
                                    <?= Yii::t('GalleryPlusModule.base', 'Créées par moi') ?>
                                </a>
                            </div>
                        <?php endif; ?>

                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Statut') ?></strong>
                            <?= MemberFilter::widget([
                                'name' => 'GallerySearch[statuses][]',
                                'options' => $statusOptions,
                                'selected' => $selectedStatuses,
                                'label' => Yii::t('GalleryPlusModule.base', 'Tous les statuts'),
                                'icon' => 'fa-flag',
                                'showApplyButton' => false,
                            ]) ?>
                        </div>
                    </div>

                    <div class="filter-panel col">
                        <?php if (!empty($genreTagOptions)): ?>
                            <div class="filter-block">
                                <strong><?= Yii::t('GalleryPlusModule.base', 'Genres') ?></strong>
                                <?= MemberFilter::widget([
                                    'name' => 'GallerySearch[genreTagIds][]',
                                    'options' => $genreTagOptions,
                                    'selected' => $selectedGenreTagIds,
                                    'label' => Yii::t('GalleryPlusModule.base', 'Tous les genres'),
                                    'icon' => 'fa-th-large',
                                    'showApplyButton' => false,
                                ]) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($keywordTagOptions)): ?>
                            <div class="filter-block">
                                <strong><?= Yii::t('GalleryPlusModule.base', 'Mots-clés') ?></strong>
                                <?= $this->render('_keyword-tag-filter', [
                                    'space' => $space,
                                    'fieldName' => 'GallerySearch[keywordTagIds][]',
                                    'selectedIds' => $selectedKeywordTagIds,
                                    'options' => $keywordTagOptions,
                                ]) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($memberOptions)): ?>
                            <div class="filter-block">
                                <strong><?= Yii::t('GalleryPlusModule.base', 'Photos de') ?></strong>
                                <?= MemberFilter::widget([
                                    'name' => 'GallerySearch[memberIds][]',
                                    'options' => $memberOptions,
                                    'selected' => $selectedMemberIds,
                                    'label' => Yii::t('GalleryPlusModule.base', 'Tous les membres'),
                                    'showApplyButton' => false,
                                ]) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="filter-panel col">
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Tri') ?></strong>
                            <?= SortFilter::widget([
                                'name' => 'GallerySearch[sort]',
                                'value' => $search->sort,
                                'options' => $sortOptions,
                            ]) ?>
                        </div>

                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Regrouper par') ?></strong>
                            <?= SortFilter::widget([
                                'name' => 'GallerySearch[group]',
                                'value' => $search->group,
                                'options' => $groupOptions,
                            ]) ?>
                        </div>

                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Couleur') ?></strong>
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
                        </div>

                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Ajouté') ?></strong>
                            <div class="gallery-plus-filter-period">
                                <span class="gallery-plus-filter-date-label">
                                    <?= Yii::t('GalleryPlusModule.base', 'Depuis le') ?>
                                </span>
                                <?= Html::input('date', 'GallerySearch[dateFrom]', (string)$search->dateFrom, [
                                    'id' => 'gallery-search-date-from',
                                    'class' => 'form-control form-control-sm',
                                    'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de début'),
                                ]) ?>
                                <span class="gallery-plus-filter-date-label">
                                    <?= Yii::t('GalleryPlusModule.base', 'Jusqu’au') ?>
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
    </div>
    <?= Html::endForm() ?>

    <?php
    $lastGallery = !empty($galleries) ? $galleries[count($galleries) - 1] : null;
    $lastAuthorId = $lastGallery !== null ? (int)$lastGallery->created_by : 0;
    ?>

    <div
        id="gallery-plus-list"
        class="gallery-plus-list"
        data-owner="<?= $isOwner ? '1' : '0' ?>"
        data-filtered="<?= $filtered ? '1' : '0' ?>"
        data-has-more="<?= $hasMore ? '1' : '0' ?>"
        data-next-offset="<?= count($galleries) ?>"
        data-last-author-id="<?= $lastAuthorId ?>"
        data-list-url="<?= $space->createUrl('/gallery_plus/gallery/list') ?>"
        data-gp-comment-count-url="<?= Html::encode($space->createUrl('/gallery_plus/gallery/comment-count')) ?>"
    >
        <?= GalleryGrid::widget([
            'id' => 'gallery-plus-grid',
            'galleries' => $galleries,
            'space' => $space,
            'isOwner' => $isOwner,
            'filtered' => $filtered,
            'group' => $search->group,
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
