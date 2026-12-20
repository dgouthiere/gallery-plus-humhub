<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\assets\GalleryAsset;
use humhub\modules\gallery_plus\components\GalleryFilterHelper;
use humhub\modules\gallery_plus\components\ImageFormat;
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
$selectedProjectIds = $search->normalizedProjectIds();
$selectedFormats = $search->normalizedFormats();
$formatOptions = ImageFormat::filterOptions();
$formatLabel = Yii::t('GalleryPlusModule.base', 'Tous les formats');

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
    'project' => Yii::t('GalleryPlusModule.base', 'Par projet'),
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
$activeFilterCount += count($selectedProjectIds);
if ($search->colorMode !== 'all') {
    $activeFilterCount++;
}
$activeFilterCount += count($selectedFormats);
if ($search->mine) {
    $activeFilterCount++;
}

$activeFilterLabel = $activeFilterCount > 1
    ? Yii::t('GalleryPlusModule.base', '{count} filtres actifs', ['count' => $activeFilterCount])
    : Yii::t('GalleryPlusModule.base', '{count} filtre actif', ['count' => $activeFilterCount]);

$filterOpen = $filtered || $search->group !== 'none' || $search->sort !== 'created_desc';

$showReset = $activeFilterCount > 0
    || $search->group !== 'none'
    || $search->sort !== 'created_desc';

$searchBlocks = [
    GalleryFilterHelper::search(
        'GallerySearch[keyword]',
        (string)$search->keyword,
        Yii::t('GalleryPlusModule.base', 'Rechercher une galerie…'),
        Yii::t('GalleryPlusModule.base', 'Rechercher une galerie'),
    ),
    GalleryFilterHelper::project(
        'GallerySearch[projectIds][]',
        $selectedProjectIds,
        $projectOptions,
        'gallery-search-project-filter',
    ),
];

if (!Yii::$app->user->isGuest) {
    $mineIcon = $search->mine ? 'fa-check-square-o' : 'fa-square-o';
    $mineContent = '<a href="' . Html::encode($mineUrl) . '" class="filterInput'
        . ($search->mine ? ' is-active' : '')
        . '" aria-pressed="' . ($search->mine ? 'true' : 'false') . '">'
        . '<i class="fa ' . $mineIcon . '" aria-hidden="true"></i> '
        . Html::encode(Yii::t('GalleryPlusModule.base', 'Créées par moi'))
        . '</a>';

    $searchBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Mes galeries'),
        $mineContent,
    );
}

$searchBlocks[] = GalleryFilterHelper::block(
    Yii::t('GalleryPlusModule.base', 'Statut'),
    MemberFilter::widget([
        'name' => 'GallerySearch[statuses][]',
        'options' => $statusOptions,
        'selected' => $selectedStatuses,
        'label' => Yii::t('GalleryPlusModule.base', 'Tous les statuts'),
        'icon' => 'fa-flag',
        'showApplyButton' => false,
    ]),
);

$taxonomyBlocks = [];

if (!empty($genreTagOptions)) {
    $taxonomyBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Genres'),
        MemberFilter::widget([
            'name' => 'GallerySearch[genreTagIds][]',
            'options' => $genreTagOptions,
            'selected' => $selectedGenreTagIds,
            'label' => Yii::t('GalleryPlusModule.base', 'Tous les genres'),
            'icon' => 'fa-th-large',
            'showApplyButton' => false,
        ]),
    );
}

if (!empty($keywordTagOptions)) {
    $taxonomyBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Mots-clés'),
        $this->render('_keyword-tag-filter', [
            'space' => $space,
            'fieldName' => 'GallerySearch[keywordTagIds][]',
            'selectedIds' => $selectedKeywordTagIds,
            'options' => $keywordTagOptions,
        ]),
    );
}

$taxonomyBlocks[] = GalleryFilterHelper::block(
    Yii::t('GalleryPlusModule.base', 'Couleur'),
    TypeFilter::widget([
        'name' => 'GallerySearch[colorMode]',
        'value' => $search->colorMode,
        'options' => [
            'all' => Yii::t('GalleryPlusModule.base', 'Toutes'),
            'color' => Yii::t('GalleryPlusModule.base', 'Couleur'),
            'bw' => Yii::t('GalleryPlusModule.base', 'N/B'),
        ],
        'label' => Yii::t('GalleryPlusModule.base', 'Toutes'),
        'showSelected' => true,
        'id' => 'gallery-image-color-mode-list',
    ]),
);

$taxonomyBlocks[] = GalleryFilterHelper::block(
    Yii::t('GalleryPlusModule.base', 'Format'),
    MemberFilter::widget([
        'name' => 'GallerySearch[formats][]',
        'options' => $formatOptions,
        'selected' => $selectedFormats,
        'label' => $formatLabel,
        'icon' => 'fa-expand',
        'showApplyButton' => false,
        'id' => 'gallery-search-format',
    ]),
);

$appearanceBlocks = [];

if (!empty($memberOptions)) {
    $appearanceBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Photos de'),
        MemberFilter::widget([
            'name' => 'GallerySearch[memberIds][]',
            'options' => $memberOptions,
            'selected' => $selectedMemberIds,
            'label' => Yii::t('GalleryPlusModule.base', 'Tous les membres'),
            'showApplyButton' => false,
        ]),
    );
}

$appearanceBlocks[] = GalleryFilterHelper::dateRange(
    'GallerySearch[dateFrom]',
    'GallerySearch[dateTo]',
    (string)$search->dateFrom,
    (string)$search->dateTo,
    'gallery-search-date-from',
    'gallery-search-date-to',
);

$sortingBlocks = [
    GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Tri'),
        SortFilter::widget([
            'name' => 'GallerySearch[sort]',
            'value' => $search->sort,
            'options' => $sortOptions,
        ]),
    ),
    GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Regrouper par'),
        SortFilter::widget([
            'name' => 'GallerySearch[group]',
            'value' => $search->group,
            'options' => $groupOptions,
        ]),
    ),
];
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

    <?= $this->render('_filter-canvas', [
        'actionUrl' => $space->createUrl('/gallery_plus/gallery'),
        'resetUrl' => $space->createUrl('/gallery_plus/gallery'),
        'filterOpen' => $filterOpen,
        'activeFilterCount' => $activeFilterCount,
        'activeFilterLabel' => $activeFilterLabel,
        'showReset' => $showReset,
        'filterBodyId' => 'gallery-plus-filter-body',
        'panels' => [
            'search' => $searchBlocks,
            'taxonomy' => $taxonomyBlocks,
            'appearance' => $appearanceBlocks,
            'sorting' => $sortingBlocks,
        ],
        'hiddenInputs' => $search->mine ? ['GallerySearch[mine]' => '1'] : [],
        'headerExtra' => $this->render('_filter-view-toggle'),
    ]) ?>

    <?php
    $lastGallery = !empty($galleries) ? $galleries[count($galleries) - 1] : null;
    $lastGroupValue = 0;

    if ($lastGallery !== null) {
        if ($search->group === 'author') {
            $lastGroupValue = (int)$lastGallery->created_by;
        } elseif ($search->group === 'project') {
            $lastGroupValue = (int)$lastGallery->project_id;
        }
    }
    ?>

    <div
        id="gallery-plus-list"
        class="gallery-plus-list"
        data-owner="<?= $isOwner ? '1' : '0' ?>"
        data-filtered="<?= $filtered ? '1' : '0' ?>"
        data-has-more="<?= $hasMore ? '1' : '0' ?>"
        data-next-offset="<?= count($galleries) ?>"
        data-last-group-value="<?= $lastGroupValue ?>"
        data-last-author-id="<?= $lastGroupValue ?>"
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
