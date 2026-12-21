<?php

use humhub\modules\gallery_plus\components\GalleryFilterHelper;
use humhub\modules\gallery_plus\components\ImageFormat;
use humhub\modules\gallery_plus\widgets\MemberFilter;
use humhub\modules\gallery_plus\widgets\SortFilter;
use humhub\modules\gallery_plus\widgets\TypeFilter;

/* @var $space \humhub\modules\space\models\Space */
/* @var $search \humhub\modules\gallery_plus\models\GalleryImageSearch */
/* @var $memberOptions array<int, string> */
/* @var $genreTagOptions array<int, string> */
/* @var $keywordTagOptions array<int, string> */
/* @var $projectOptions array<int, string> */
/* @var $filtered bool */
/* @var $actionUrl string */
/* @var $resetUrl string */
/* @var $galleryId int|null */
/* @var $filterBodyId string */
/* @var $csrf string */
/* @var $csrfParam string */
/* @var $headerExtra string */
/* @var $fullscreen bool */
/* @var $returnTo string */

$fullscreen = $fullscreen ?? false;
$returnTo = $returnTo ?? '';
$selectedGenreTagIds = $search->normalizedGenreTagIds();
$selectedKeywordTagIds = $search->normalizedKeywordTagIds();
$selectedProjectIds = $search->normalizedProjectIds();
$selectedMemberIds = $search->normalizedMemberIds();
$selectedFormats = $search->normalizedFormats();
$formatOptions = ImageFormat::filterOptions();
$formatLabel = Yii::t('GalleryPlusModule.base', 'Tous les formats');
$sortOptions = [
    'created_desc' => Yii::t('GalleryPlusModule.base', 'Plus récentes d’abord'),
    'created_asc' => Yii::t('GalleryPlusModule.base', 'Plus anciennes d’abord'),
    'title_asc' => Yii::t('GalleryPlusModule.base', 'Titre A-Z'),
    'title_desc' => Yii::t('GalleryPlusModule.base', 'Titre Z-A'),
    'sort_order' => Yii::t('GalleryPlusModule.base', 'Ordre de la galerie'),
];
$groupOptions = [
    'none' => Yii::t('GalleryPlusModule.base', 'Aucun regroupement'),
    'author' => Yii::t('GalleryPlusModule.base', 'Par auteur'),
];

if ($galleryId === null) {
    $groupOptions['gallery'] = Yii::t('GalleryPlusModule.base', 'Par galerie');
    $groupOptions['project'] = Yii::t('GalleryPlusModule.base', 'Par projet');
}
$sourceOptions = [
    'all' => Yii::t('GalleryPlusModule.base', 'Toutes les photos'),
    'feed' => Yii::t('GalleryPlusModule.base', 'Fil d’actualité'),
    'gallery' => Yii::t('GalleryPlusModule.base', 'Galeries'),
];
$photoTypeOptions = [
    'all' => Yii::t('GalleryPlusModule.base', 'Toutes'),
    'photo' => Yii::t('GalleryPlusModule.base', 'Photos'),
    'board' => Yii::t('GalleryPlusModule.base', 'Planches'),
];
$filterBodyId = $filterBodyId ?? 'gallery-plus-photo-filter-body';
$filterOpen = $filtered || $search->group !== 'none' || $search->sort !== 'created_desc';

$activeFilterCount = 0;

if ($search->source !== 'all') {
    $activeFilterCount++;
}
if ($search->source !== 'feed' && $search->photoType !== 'all') {
    $activeFilterCount++;
}
if (trim((string)$search->keyword) !== '') {
    $activeFilterCount++;
}
if ((string)$search->dateFrom !== '') {
    $activeFilterCount++;
}
if ((string)$search->dateTo !== '') {
    $activeFilterCount++;
}
if ($search->hasLikes) {
    $activeFilterCount++;
}
if ($search->hasComments) {
    $activeFilterCount++;
}
$activeFilterCount += count($selectedMemberIds);
$activeFilterCount += count($selectedFormats);
if ($search->colorMode !== 'all') {
    $activeFilterCount++;
}
if ($search->source !== 'feed') {
    $activeFilterCount += count($selectedGenreTagIds);
    $activeFilterCount += count($selectedKeywordTagIds);
    $activeFilterCount += count($selectedProjectIds);
}

$activeFilterLabel = $activeFilterCount > 1
    ? Yii::t('GalleryPlusModule.base', '{count} filtres actifs', ['count' => $activeFilterCount])
    : Yii::t('GalleryPlusModule.base', '{count} filtre actif', ['count' => $activeFilterCount]);

$showReset = $activeFilterCount > 0
    || $search->group !== 'none'
    || $search->sort !== 'created_desc';

$searchBlocks = [
    GalleryFilterHelper::search(
        'GalleryImageSearch[keyword]',
        (string)$search->keyword,
        Yii::t('GalleryPlusModule.base', 'Recherche textuelle…'),
        Yii::t('GalleryPlusModule.base', 'Recherche textuelle'),
    ),
];

if ($search->source !== 'feed') {
    $searchBlocks[] = GalleryFilterHelper::project(
        'GalleryImageSearch[projectIds][]',
        $selectedProjectIds,
        $projectOptions,
        'gallery-image-project-filter',
    );
}

if ($galleryId === null) {
    $searchBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Source'),
        TypeFilter::widget([
            'name' => 'GalleryImageSearch[source]',
            'value' => $search->source,
            'options' => $sourceOptions,
            'label' => Yii::t('GalleryPlusModule.base', 'Source'),
            'icon' => 'fa-code-fork',
            'showSelected' => true,
            'id' => 'gallery-image-source',
        ]),
    );
}

if ($search->source !== 'feed') {
    $searchBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Photos / Planches'),
        TypeFilter::widget([
            'name' => 'GalleryImageSearch[photoType]',
            'value' => $search->photoType,
            'options' => $photoTypeOptions,
            'label' => Yii::t('GalleryPlusModule.base', 'Photos / Planches'),
            'icon' => 'fa-object-group',
            'showSelected' => true,
            'id' => 'gallery-image-photo-type',
        ]),
    );
}

$taxonomyBlocks = [];

if (!empty($genreTagOptions) && $search->source !== 'feed') {
    $taxonomyBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Genres'),
        MemberFilter::widget([
            'name' => 'GalleryImageSearch[genreTagIds][]',
            'options' => $genreTagOptions,
            'selected' => $selectedGenreTagIds,
            'label' => Yii::t('GalleryPlusModule.base', 'Tous les genres'),
            'icon' => 'fa-th-large',
            'showApplyButton' => false,
        ]),
    );
}

if (!empty($keywordTagOptions) && $search->source !== 'feed') {
    $taxonomyBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Mots-clés'),
        $this->render('_keyword-tag-filter', [
            'space' => $space,
            'fieldName' => 'GalleryImageSearch[keywordTagIds][]',
            'selectedIds' => $selectedKeywordTagIds,
            'options' => $keywordTagOptions,
        ]),
    );
}

$taxonomyBlocks[] = GalleryFilterHelper::block(
    Yii::t('GalleryPlusModule.base', 'Couleur'),
    TypeFilter::widget([
        'name' => 'GalleryImageSearch[colorMode]',
        'value' => $search->colorMode,
        'options' => [
            'all' => Yii::t('GalleryPlusModule.base', 'Toutes'),
            'color' => Yii::t('GalleryPlusModule.base', 'Couleur'),
            'bw' => Yii::t('GalleryPlusModule.base', 'N/B'),
        ],
        'label' => Yii::t('GalleryPlusModule.base', 'Toutes'),
        'showSelected' => true,
        'id' => 'gallery-image-color-mode-photo',
    ]),
);

$taxonomyBlocks[] = GalleryFilterHelper::block(
    Yii::t('GalleryPlusModule.base', 'Format'),
    MemberFilter::widget([
        'name' => 'GalleryImageSearch[formats][]',
        'options' => $formatOptions,
        'selected' => $selectedFormats,
        'label' => $formatLabel,
        'icon' => 'fa-expand',
        'showApplyButton' => false,
        'id' => 'gallery-image-format',
    ]),
);

$appearanceBlocks = [];

if (!empty($memberOptions)) {
    $appearanceBlocks[] = GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Photos de'),
        MemberFilter::widget([
            'name' => 'GalleryImageSearch[memberIds][]',
            'options' => $memberOptions,
            'selected' => $selectedMemberIds,
            'label' => Yii::t('GalleryPlusModule.base', 'Tous les membres'),
            'showApplyButton' => false,
        ]),
    );
}

$interactionOptions = [
    1 => Yii::t('GalleryPlusModule.base', 'Avec j’aime'),
    2 => Yii::t('GalleryPlusModule.base', 'Avec commentaires'),
];
$selectedInteractions = [];

if ($search->hasLikes) {
    $selectedInteractions[] = 1;
}
if ($search->hasComments) {
    $selectedInteractions[] = 2;
}

$appearanceBlocks[] = GalleryFilterHelper::block(
    Yii::t('GalleryPlusModule.base', 'Interactions'),
    MemberFilter::widget([
        'name' => 'GalleryImageSearch[hasLikes]',
        'options' => $interactionOptions,
        'optionNames' => [
            1 => 'GalleryImageSearch[hasLikes]',
            2 => 'GalleryImageSearch[hasComments]',
        ],
        'selected' => $selectedInteractions,
        'label' => Yii::t('GalleryPlusModule.base', 'Toutes'),
        'icon' => 'fa-comments',
        'showApplyButton' => false,
    ]),
);

$appearanceBlocks[] = GalleryFilterHelper::dateRange(
    'GalleryImageSearch[dateFrom]',
    'GalleryImageSearch[dateTo]',
    (string)$search->dateFrom,
    (string)$search->dateTo,
    'gallery-image-created-from',
    'gallery-image-created-to',
);

$sortingBlocks = [
    GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Tri'),
        SortFilter::widget([
            'name' => 'GalleryImageSearch[sort]',
            'value' => $search->sort,
            'options' => $sortOptions,
        ]),
    ),
    GalleryFilterHelper::block(
        Yii::t('GalleryPlusModule.base', 'Regrouper par'),
        SortFilter::widget([
            'name' => 'GalleryImageSearch[group]',
            'value' => $search->group,
            'options' => $groupOptions,
        ]),
    ),
];
?>

<?= $this->render('_filter-canvas', [
    'actionUrl' => $actionUrl,
    'resetUrl' => $resetUrl,
    'filterOpen' => $filterOpen,
    'activeFilterCount' => $activeFilterCount,
    'activeFilterLabel' => $activeFilterLabel,
    'showReset' => $showReset,
    'filterBodyId' => $filterBodyId,
    'formClass' => 'gallery-plus-view__filters',
    'headerExtra' => $headerExtra ?? '',
    'panels' => [
        'search' => $searchBlocks,
        'taxonomy' => $taxonomyBlocks,
        'appearance' => $appearanceBlocks,
        'sorting' => $sortingBlocks,
    ],
    'hiddenInputs' => array_merge(
        $galleryId !== null ? ['id' => (string)$galleryId] : [],
        $returnTo !== '' ? ['return' => $returnTo] : [],
        $fullscreen ? ['gpFullscreen' => '1'] : [],
    ),
]) ?>
