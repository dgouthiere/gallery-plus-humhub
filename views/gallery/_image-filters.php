<?php

use humhub\helpers\Html;
use humhub\modules\gallery_plus\widgets\MemberFilter;
use humhub\modules\gallery_plus\widgets\TypeFilter;

/* @var $space \humhub\modules\space\models\Space */
/* @var $search \humhub\modules\gallery_plus\models\GalleryImageSearch */
/* @var $memberOptions array<int, string> */
/* @var $genreTagOptions array<int, string> */
/* @var $filtered bool */
/* @var $actionUrl string */
/* @var $resetUrl string */
/* @var $galleryId int|null */
/* @var $filterBodyId string */
/* @var $sortNote string|null */
/* @var $csrf string */
/* @var $csrfParam string */

$selectedGenreTagIds = $search->normalizedGenreTagIds();
$selectedMemberIds = $search->normalizedMemberIds();
$filterBodyId = $filterBodyId ?? 'gallery-plus-photo-filter-body';
$sortNote = $sortNote ?? null;
$csrf = $csrf ?? '';
$csrfParam = $csrfParam ?? '_csrf';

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
if ($search->hasLikes) {
    $activeFilterCount++;
}
if ($search->hasComments) {
    $activeFilterCount++;
}
$activeFilterCount += count($selectedMemberIds);
$activeFilterCount += count($selectedGenreTagIds);
if ($search->colorMode !== 'all') {
    $activeFilterCount++;
}

$activeFilterLabel = $activeFilterCount > 1
    ? Yii::t('GalleryPlusModule.base', '{count} filtres actifs', ['count' => $activeFilterCount])
    : Yii::t('GalleryPlusModule.base', '{count} filtre actif', ['count' => $activeFilterCount]);
?>

<?= Html::beginForm(
    $actionUrl,
    'get',
    [
        'class' => 'gallery-plus__filters gallery-plus-view__filters',
        'data-gallery-submit-once' => '1',
    ],
) ?>

<?php if ($galleryId !== null): ?>
    <?= Html::hiddenInput('id', (string)$galleryId) ?>
<?php endif; ?>

<div class="wall-stream-filter-root nav-tabs">
    <div class="wall-stream-filter-head clearfix">
        <a
            href="#"
            class="link wall-stream-filter-toggle filter-toggle-link btn-sm"
            data-gp-filter-toggle
            aria-expanded="<?= $filtered ? 'true' : 'false' ?>"
            aria-controls="<?= Html::encode($filterBodyId) ?>"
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

        <?php if ($sortNote !== null && $sortNote !== ''): ?>
            <div class="gallery-plus-filter-head__right">
                <div class="gallery-plus-filter-sort-note">
                    <i class="fa fa-sort-alpha-asc" aria-hidden="true"></i>
                    <?= Html::encode($sortNote) ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div
        id="<?= Html::encode($filterBodyId) ?>"
        class="wall-stream-filter-body<?= $filtered ? '' : ' d-none' ?>"
        data-gp-filter-body
    >
        <div class="filter-root container">
            <div class="gallery-plus-filter-lines">
                <div class="gallery-plus-filter-line gallery-plus-filter-line--primary">
                    <div class="gallery-plus-filter-search">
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
                            <a href="<?= Html::encode($resetUrl) ?>" class="btn btn-light btn-sm">
                                <?= Yii::t('GalleryPlusModule.base', 'Réinitialiser les filtres') ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="gallery-plus-filter-line gallery-plus-filter-line--facets">
                    <?php if (!empty($genreTagOptions)): ?>
                        <?= MemberFilter::widget([
                            'name' => 'GalleryImageSearch[genreTagIds][]',
                            'options' => $genreTagOptions,
                            'selected' => $selectedGenreTagIds,
                            'label' => Yii::t('GalleryPlusModule.base', 'Genres'),
                            'icon' => 'fa-th-large',
                            'showApplyButton' => false,
                        ]) ?>
                    <?php endif; ?>

                    <?php if (!empty($memberOptions)): ?>
                        <?= MemberFilter::widget([
                            'name' => 'GalleryImageSearch[memberIds][]',
                            'options' => $memberOptions,
                            'selected' => $selectedMemberIds,
                            'label' => Yii::t('GalleryPlusModule.base', 'Photos de'),
                            'showApplyButton' => false,
                        ]) ?>
                    <?php endif; ?>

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

                    <?= MemberFilter::widget([
                        'name' => 'GalleryImageSearch[hasLikes]',
                        'options' => $interactionOptions,
                        'optionNames' => [
                            1 => 'GalleryImageSearch[hasLikes]',
                            2 => 'GalleryImageSearch[hasComments]',
                        ],
                        'selected' => $selectedInteractions,
                        'label' => Yii::t('GalleryPlusModule.base', 'Interactions'),
                        'icon' => 'fa-comments',
                        'showApplyButton' => false,
                    ]) ?>

                    <div class="gallery-plus-filter-period">
                        <span class="gallery-plus-filter-period-label">
                            <?= Yii::t('GalleryPlusModule.base', 'Ajouté') ?>
                        </span>
                        <span class="gallery-plus-filter-date-label">
                            <?= Yii::t('GalleryPlusModule.base', 'entre') ?>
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
                            <?= Yii::t('GalleryPlusModule.base', 'et') ?>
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
        </div>
    </div>
</div>
<?= Html::endForm() ?>
