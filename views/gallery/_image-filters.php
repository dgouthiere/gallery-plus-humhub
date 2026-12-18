<?php

use humhub\helpers\Html;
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

$selectedGenreTagIds = $search->normalizedGenreTagIds();
$selectedKeywordTagIds = $search->normalizedKeywordTagIds();
$selectedProjectId = $search->normalizedProjectId();
$selectedMemberIds = $search->normalizedMemberIds();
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
    'gallery' => Yii::t('GalleryPlusModule.base', 'Par galerie'),
];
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
$csrf = $csrf ?? '';
$csrfParam = $csrfParam ?? '_csrf';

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
if ($search->source !== 'feed') {
    $activeFilterCount += count($selectedGenreTagIds);
    $activeFilterCount += count($selectedKeywordTagIds);

    if ($selectedProjectId > 0) {
        $activeFilterCount++;
    }

    if ($search->colorMode !== 'all') {
        $activeFilterCount++;
    }
}

$activeFilterLabel = $activeFilterCount > 1
    ? Yii::t('GalleryPlusModule.base', '{count} filtres actifs', ['count' => $activeFilterCount])
    : Yii::t('GalleryPlusModule.base', '{count} filtre actif', ['count' => $activeFilterCount]);
?>

<?= Html::beginForm(
    $actionUrl,
    'get',
    [
        'id' => 'gallery-plus-filter-nav',
        'class' => 'gallery-plus__filters gallery-plus-view__filters wallFilterPanel',
        'data-gallery-submit-once' => '1',
        'data-gp-filter-form' => '1',
    ],
) ?>

<?php if ($galleryId !== null): ?>
    <?= Html::hiddenInput('id', (string)$galleryId) ?>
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
                <a href="<?= Html::encode($resetUrl) ?>" class="btn btn-light btn-sm">
                    <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser les filtres') ?>
                </a>
            <?php endif; ?>
        </div>

        <a
            href="#"
            class="link wall-stream-filter-toggle filter-toggle-link btn-sm"
            data-gp-filter-toggle
            aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>"
            aria-controls="<?= Html::encode($filterBodyId) ?>"
        >
            <i class="fa fa-filter" aria-hidden="true"></i>
            <?= Yii::t('GalleryPlusModule.base', 'Filtrer') ?>
        </a>
    </div>

    <div
        id="<?= Html::encode($filterBodyId) ?>"
        class="wall-stream-filter-body<?= $filterOpen ? '' : ' d-none' ?>"
        data-gp-filter-body
    >
        <div class="filter-root container">
            <div class="row">
                <div class="filter-panel col">
                    <div class="filter-block">
                        <strong><?= Yii::t('GalleryPlusModule.base', 'Recherche') ?></strong>
                        <?= Html::textInput(
                            'GalleryImageSearch[keyword]',
                            (string)$search->keyword,
                            [
                                'class' => 'form-control form-control-sm',
                                'placeholder' => Yii::t('GalleryPlusModule.base', 'Recherche textuelle…'),
                                'aria-label' => Yii::t('GalleryPlusModule.base', 'Recherche textuelle'),
                            ],
                        ) ?>
                    </div>

                    <div class="filter-block">
                        <strong><?= Yii::t('GalleryPlusModule.base', 'Ajouté') ?></strong>
                        <div class="gallery-plus-filter-period">
                            <span class="gallery-plus-filter-date-label">
                                <?= Yii::t('GalleryPlusModule.base', 'Depuis le') ?>
                            </span>
                            <?= Html::input(
                                'date',
                                'GalleryImageSearch[dateFrom]',
                                (string)$search->dateFrom,
                                [
                                    'id' => 'gallery-image-created-from',
                                    'class' => 'form-control form-control-sm',
                                    'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de début'),
                                ],
                            ) ?>
                            <span class="gallery-plus-filter-date-label">
                                <?= Yii::t('GalleryPlusModule.base', 'Jusqu’au') ?>
                            </span>
                            <?= Html::input(
                                'date',
                                'GalleryImageSearch[dateTo]',
                                (string)$search->dateTo,
                                [
                                    'id' => 'gallery-image-created-to',
                                    'class' => 'form-control form-control-sm',
                                    'aria-label' => Yii::t('GalleryPlusModule.base', 'Date de fin'),
                                ],
                            ) ?>
                        </div>
                    </div>
                </div>

                <div class="filter-panel col">
                    <?php if ($search->source !== 'feed'): ?>
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Projet') ?></strong>
                            <?= Html::dropDownList(
                                'GalleryImageSearch[projectId]',
                                $selectedProjectId > 0 ? (string)$selectedProjectId : '',
                                $projectOptions,
                                [
                                    'class' => 'form-select form-select-sm',
                                    'prompt' => Yii::t('GalleryPlusModule.base', 'Tous les projets'),
                                    'aria-label' => Yii::t('GalleryPlusModule.base', 'Projet'),
                                ],
                            ) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($genreTagOptions) && $search->source !== 'feed'): ?>
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Genres') ?></strong>
                            <?= MemberFilter::widget([
                                'name' => 'GalleryImageSearch[genreTagIds][]',
                                'options' => $genreTagOptions,
                                'selected' => $selectedGenreTagIds,
                                'label' => Yii::t('GalleryPlusModule.base', 'Tous les genres'),
                                'icon' => 'fa-th-large',
                                'showApplyButton' => false,
                            ]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($keywordTagOptions) && $search->source !== 'feed'): ?>
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Mots-clés') ?></strong>
                            <?= $this->render('_keyword-tag-filter', [
                                'space' => $space,
                                'fieldName' => 'GalleryImageSearch[keywordTagIds][]',
                                'selectedIds' => $selectedKeywordTagIds,
                                'options' => $keywordTagOptions,
                            ]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($memberOptions)): ?>
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Photos de') ?></strong>
                            <?= MemberFilter::widget([
                                'name' => 'GalleryImageSearch[memberIds][]',
                                'options' => $memberOptions,
                                'selected' => $selectedMemberIds,
                                'label' => Yii::t('GalleryPlusModule.base', 'Tous les membres'),
                                'showApplyButton' => false,
                            ]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($galleryId === null): ?>
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Source') ?></strong>
                            <?= TypeFilter::widget([
                                'name' => 'GalleryImageSearch[source]',
                                'value' => $search->source,
                                'options' => $sourceOptions,
                                'label' => Yii::t('GalleryPlusModule.base', 'Source'),
                                'icon' => 'fa-code-fork',
                                'showSelected' => true,
                                'id' => 'gallery-image-source',
                            ]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($search->source !== 'feed'): ?>
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Photos / Planches') ?></strong>
                            <?= TypeFilter::widget([
                                'name' => 'GalleryImageSearch[photoType]',
                                'value' => $search->photoType,
                                'options' => $photoTypeOptions,
                                'label' => Yii::t('GalleryPlusModule.base', 'Photos / Planches'),
                                'icon' => 'fa-object-group',
                                'showSelected' => true,
                                'id' => 'gallery-image-photo-type',
                            ]) ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="filter-panel col">
                    <div class="filter-block">
                        <strong><?= Yii::t('GalleryPlusModule.base', 'Tri') ?></strong>
                        <?= SortFilter::widget([
                            'name' => 'GalleryImageSearch[sort]',
                            'value' => $search->sort,
                            'options' => $sortOptions,
                        ]) ?>
                    </div>

                    <div class="filter-block">
                        <strong><?= Yii::t('GalleryPlusModule.base', 'Regrouper par') ?></strong>
                        <?= SortFilter::widget([
                            'name' => 'GalleryImageSearch[group]',
                            'value' => $search->group,
                            'options' => $groupOptions,
                        ]) ?>
                    </div>

                    <?php if ($search->source !== 'feed'): ?>
                        <div class="filter-block">
                            <strong><?= Yii::t('GalleryPlusModule.base', 'Couleur') ?></strong>
                            <?= TypeFilter::widget([
                                'name' => 'GalleryImageSearch[colorMode]',
                                'value' => $search->colorMode,
                                'options' => [
                                    'all' => Yii::t('GalleryPlusModule.base', 'Toutes'),
                                    'color' => Yii::t('GalleryPlusModule.base', 'Couleur'),
                                    'bw' => Yii::t('GalleryPlusModule.base', 'N/B'),
                                ],
                                'id' => 'gallery-image-color-mode-photo',
                            ]) ?>
                        </div>
                    <?php endif; ?>

                    <?php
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
                    ?>

                    <div class="filter-block">
                        <strong><?= Yii::t('GalleryPlusModule.base', 'Interactions') ?></strong>
                        <?= MemberFilter::widget([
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
                        ]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?= Html::endForm() ?>
