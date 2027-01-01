<?php

namespace humhub\modules\gallery_plus\widgets;

use humhub\modules\gallery_plus\components\GalleryFilterHelper;
use humhub\modules\gallery_plus\components\GalleryFilterRegistry;
use humhub\modules\gallery_plus\components\ImageFormat;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImageSearch;
use humhub\modules\gallery_plus\models\GallerySearch;
use humhub\modules\space\models\Space;
use Yii;
use yii\base\Widget;

/**
 * Single filter panel shared by the gallery list, the all-photos page and a
 * gallery's photo page.
 */
class GalleryFilterPanel extends Widget
{
    /** @var GallerySearch|GalleryImageSearch */
    public $search;

    public Space $space;

    /** @var string galleries|all-photos|gallery */
    public string $context = 'galleries';

    public string $actionUrl = '';

    public string $resetUrl = '';

    public bool $filtered = false;

    public string $filterBodyId = 'gallery-plus-filter-body';

    public string $formId = 'gallery-plus-filter-nav';

    public string $headerExtra = '';

    /** @var array<int|string, string> */
    public array $memberOptions = [];

    /** @var array<int|string, string> */
    public array $galleryOwnerOptions = [];

    /** @var array<int|string, string> */
    public array $projectOptions = [];

    /** @var array<int, string> */
    public array $genreTagOptions = [];

    /** @var array<int, string> */
    public array $keywordTagOptions = [];

    /** @var array<string, string> */
    public array $hiddenInputs = [];

    public function run(): string
    {
        if (!is_object($this->search)) {
            return '';
        }

        $search = $this->search;
        $isGallerySearch = $search instanceof GallerySearch;
        $formName = $isGallerySearch ? 'GallerySearch' : 'GalleryImageSearch';
        $scope = $isGallerySearch ? 'gallery' : 'image';
        $isGalleryContext = $this->context === 'gallery';

        $keyword = (string)($search->keyword ?? '');
        $selectedKeywordTagIds = method_exists($search, 'normalizedKeywordTagIds')
            ? $search->normalizedKeywordTagIds()
            : [];
        $selectedGenreTagIds = method_exists($search, 'normalizedGenreTagIds')
            ? $search->normalizedGenreTagIds()
            : [];
        $selectedStatuses = method_exists($search, 'normalizedStatuses')
            ? $search->normalizedStatuses()
            : [];
        $selectedFormats = method_exists($search, 'normalizedFormats')
            ? $search->normalizedFormats()
            : [];
        $selectedProjectIds = method_exists($search, 'normalizedProjectIds')
            ? $search->normalizedProjectIds()
            : [];
        $selectedMembers = array_map('strval', (array)($search->memberIds ?? []));
        $selectedOwners = array_map('strval', (array)($search->galleryOwnerIds ?? []));

        $user = Yii::$app->user;

        if ($isGallerySearch && !empty($search->mine) && !$user->isGuest) {
            $selectedOwners[] = 'me';
        }

        $memberOptions = $this->memberOptions;

        if (!$user->isGuest) {
            $memberOptions = ['me' => Yii::t('GalleryPlusModule.base', 'Mes photos')] + $memberOptions;
        }

        $ownerOptions = $this->galleryOwnerOptions;

        if (!$user->isGuest) {
            $ownerOptions = ['me' => Yii::t('GalleryPlusModule.base', 'Mes galeries')] + $ownerOptions;
        }

        $statusOptions = Gallery::getVisibilityShortOptions();
        $formatOptions = ImageFormat::filterOptions();

        if ($isGallerySearch) {
            $sortOptions = [
                'created_desc' => Yii::t('GalleryPlusModule.base', 'Plus récentes d’abord'),
                'created_asc' => Yii::t('GalleryPlusModule.base', 'Plus anciennes d’abord'),
                'title_asc' => Yii::t('GalleryPlusModule.base', 'Titre A-Z'),
                'title_desc' => Yii::t('GalleryPlusModule.base', 'Titre Z-A'),
                'author_asc' => Yii::t('GalleryPlusModule.base', 'Auteur A-Z'),
                'activity' => Yii::t('GalleryPlusModule.base', 'Dernière activité'),
            ];
            $groupOptions = [
                'none' => Yii::t('GalleryPlusModule.base', 'Aucun regroupement'),
                'author' => Yii::t('GalleryPlusModule.base', 'Par auteur'),
                'project' => Yii::t('GalleryPlusModule.base', 'Par projet'),
            ];
        } else {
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

            if (!$isGalleryContext) {
                $groupOptions['gallery'] = Yii::t('GalleryPlusModule.base', 'Par galerie');
                $groupOptions['project'] = Yii::t('GalleryPlusModule.base', 'Par projet');
            }
        }

        $sortValue = (string)($search->sort ?? 'created_desc');
        $groupValue = (string)($search->group ?? 'none');
        $colorMode = (string)($search->colorMode ?? 'all');
        $photoType = (string)($search->photoType ?? 'all');
        $source = property_exists($search, 'source') ? (string)($search->source ?? 'all') : 'all';

        $searchHtml = Yii::$app->view->renderFile(__DIR__ . '/../views/gallery/_filter-search.php', [
            'space' => $this->space,
            'keywordFieldName' => $formName . '[keyword]',
            'tagFieldName' => $formName . '[keywordTagIds][]',
            'keywordValue' => $keyword,
            'selectedIds' => $selectedKeywordTagIds,
            'options' => $this->keywordTagOptions,
        ]);

        $searchBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Recherche / Contient / mots clés'),
            $searchHtml,
        );

        $projectBlock = !empty($this->projectOptions)
            ? GalleryFilterHelper::project(
                $formName . '[projectIds][]',
                $selectedProjectIds,
                $this->projectOptions,
                'gallery-filter-project',
            )
            : null;

        $genreBlock = !empty($this->genreTagOptions)
            ? GalleryFilterHelper::block(
                Yii::t('GalleryPlusModule.base', 'Genres'),
                MemberFilter::widget([
                    'name' => $formName . '[genreTagIds][]',
                    'options' => $this->genreTagOptions,
                    'selected' => $selectedGenreTagIds,
                    'label' => Yii::t('GalleryPlusModule.base', 'Tous les genres'),
                    'icon' => 'fa-th-large',
                    'showApplyButton' => false,
                    'id' => 'gallery-filter-genres',
                ]),
            )
            : null;

        $sortBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Tri'),
            SortFilter::widget([
                'name' => $formName . '[sort]',
                'value' => $sortValue,
                'options' => $sortOptions,
            ]),
        );

        $dateBlock = GalleryFilterHelper::dateRange(
            $formName . '[dateFrom]',
            $formName . '[dateTo]',
            (string)($search->dateFrom ?? ''),
            (string)($search->dateTo ?? ''),
            'gallery-filter-date-from',
            'gallery-filter-date-to',
        );

        $extraBlocks = GalleryFilterHelper::extraBlocksWithIds($scope, (array)($search->filters ?? []), $formName);
        $vitrineBlock = $extraBlocks['vitrine'] ?? null;
        unset($extraBlocks['vitrine']);
        $remainingExtraBlocks = array_values($extraBlocks);

        $colorBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Couleur'),
            TypeFilter::widget([
                'name' => $formName . '[colorMode]',
                'value' => $colorMode,
                'options' => [
                    'all' => Yii::t('GalleryPlusModule.base', 'Toutes'),
                    'color' => Yii::t('GalleryPlusModule.base', 'Couleur'),
                    'bw' => Yii::t('GalleryPlusModule.base', 'N/B'),
                ],
                'label' => Yii::t('GalleryPlusModule.base', 'Toutes'),
                'showSelected' => true,
                'id' => 'gallery-filter-color-mode',
            ]),
        );

        $groupBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Regrouper par'),
            SortFilter::widget([
                'name' => $formName . '[group]',
                'value' => $groupValue,
                'options' => $groupOptions,
            ]),
        );

        $galleryOwnerBlock = !$isGalleryContext && !empty($ownerOptions)
            ? GalleryFilterHelper::block(
                Yii::t('GalleryPlusModule.base', 'Galeries de'),
                MemberFilter::widget([
                    'name' => $formName . '[galleryOwnerIds][]',
                    'options' => $ownerOptions,
                    'selected' => $selectedOwners,
                    'label' => Yii::t('GalleryPlusModule.base', 'Tous les membres'),
                    'icon' => 'fa-user-circle',
                    'showApplyButton' => false,
                    'id' => 'gallery-filter-owners',
                ]),
            )
            : null;

        $statusBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Statut'),
            MemberFilter::widget([
                'name' => $formName . '[statuses][]',
                'options' => $statusOptions,
                'selected' => $selectedStatuses,
                'label' => Yii::t('GalleryPlusModule.base', 'Tous les statuts'),
                'icon' => 'fa-flag',
                'showApplyButton' => false,
                'id' => 'gallery-filter-statuses',
            ]),
        );

        $formatBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Format'),
            MemberFilter::widget([
                'name' => $formName . '[formats][]',
                'options' => $formatOptions,
                'selected' => $selectedFormats,
                'label' => Yii::t('GalleryPlusModule.base', 'Tous les formats'),
                'icon' => 'fa-expand',
                'showApplyButton' => false,
                'id' => 'gallery-filter-formats',
            ]),
        );

        $memberBlock = !empty($memberOptions)
            ? GalleryFilterHelper::block(
                Yii::t('GalleryPlusModule.base', 'Photos de'),
                MemberFilter::widget([
                    'name' => $formName . '[memberIds][]',
                    'options' => $memberOptions,
                    'selected' => $selectedMembers,
                    'label' => Yii::t('GalleryPlusModule.base', 'Tous les membres'),
                    'icon' => 'fa-users',
                    'showApplyButton' => false,
                    'id' => 'gallery-filter-members',
                ]),
            )
            : null;

        $selectedInteractions = [];

        if (!empty($search->hasLikes)) {
            $selectedInteractions[] = 1;
        }

        if (!empty($search->hasComments)) {
            $selectedInteractions[] = 2;
        }

        $interactionsBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Interactions'),
            MemberFilter::widget([
                'name' => $formName . '[hasLikes]',
                'options' => [
                    1 => Yii::t('GalleryPlusModule.base', 'Avec j’aime'),
                    2 => Yii::t('GalleryPlusModule.base', 'Avec commentaires'),
                ],
                'optionNames' => [
                    1 => $formName . '[hasLikes]',
                    2 => $formName . '[hasComments]',
                ],
                'selected' => $selectedInteractions,
                'label' => Yii::t('GalleryPlusModule.base', 'Toutes'),
                'icon' => 'fa-comments',
                'showApplyButton' => false,
                'id' => 'gallery-filter-interactions',
            ]),
        );

        $plancheBlock = GalleryFilterHelper::block(
            Yii::t('GalleryPlusModule.base', 'Planche'),
            TypeFilter::widget([
                'name' => $formName . '[photoType]',
                'value' => $photoType,
                'options' => [
                    'all' => Yii::t('GalleryPlusModule.base', 'Toutes'),
                    'photo' => Yii::t('GalleryPlusModule.base', 'Photos'),
                    'board' => Yii::t('GalleryPlusModule.base', 'Planches'),
                ],
                'label' => Yii::t('GalleryPlusModule.base', 'Toutes'),
                'icon' => 'fa-object-group',
                'showSelected' => true,
                'id' => 'gallery-filter-photo-type',
            ]),
        );

        $sourceBlock = $this->context === 'all-photos'
            ? GalleryFilterHelper::block(
                Yii::t('GalleryPlusModule.base', 'Source'),
                TypeFilter::widget([
                    'name' => $formName . '[source]',
                    'value' => $source,
                    'options' => [
                        'all' => Yii::t('GalleryPlusModule.base', 'Toutes les photos'),
                        'feed' => Yii::t('GalleryPlusModule.base', 'Fil d’actualité'),
                        'gallery' => Yii::t('GalleryPlusModule.base', 'Galeries'),
                    ],
                    'label' => Yii::t('GalleryPlusModule.base', 'Toutes les photos'),
                    'icon' => 'fa-inbox',
                    'showSelected' => true,
                    'id' => 'gallery-filter-source',
                ]),
            )
            : null;

        $cells = [
            ['slot' => 'search', 'block' => $searchBlock],
            ['slot' => 'project', 'block' => $projectBlock],
            ['slot' => 'genre', 'block' => $genreBlock],
            ['slot' => 'sort', 'block' => $sortBlock],

            ['slot' => 'date', 'block' => $dateBlock],
            ['slot' => 'vitrine', 'block' => $vitrineBlock],
            ['slot' => 'color', 'block' => $colorBlock],
            ['slot' => 'group', 'block' => $groupBlock],

            ['slot' => 'gallery-owner', 'block' => $galleryOwnerBlock],
            ['slot' => 'status', 'block' => $statusBlock],
            ['slot' => 'format', 'block' => $formatBlock],
            ['slot' => 'empty-3-4', 'block' => null],

            ['slot' => 'member', 'block' => $memberBlock],
            ['slot' => 'interactions', 'block' => $interactionsBlock],
            ['slot' => 'planche', 'block' => $plancheBlock],
            ['slot' => 'empty-4-4', 'block' => null],
        ];

        if ($sourceBlock !== null) {
            $cells[] = ['slot' => 'source', 'block' => $sourceBlock];
        }

        foreach ($remainingExtraBlocks as $index => $block) {
            $cells[] = ['slot' => 'extra-' . ($index + 1), 'block' => $block];
        }

        $activeFilterCount = 0;

        if (trim($keyword) !== '') {
            $activeFilterCount++;
        }
        if ((string)($search->dateFrom ?? '') !== '') {
            $activeFilterCount++;
        }
        if ((string)($search->dateTo ?? '') !== '') {
            $activeFilterCount++;
        }
        if (!empty($selectedStatuses)) {
            $activeFilterCount++;
        }
        if (!empty($selectedMembers)) {
            $activeFilterCount++;
        }
        if (!$isGalleryContext && !empty($selectedOwners)) {
            $activeFilterCount++;
        }
        if (!empty($selectedGenreTagIds)) {
            $activeFilterCount++;
        }
        if (!empty($selectedKeywordTagIds)) {
            $activeFilterCount++;
        }
        if (!empty($selectedProjectIds)) {
            $activeFilterCount++;
        }
        if ($colorMode !== 'all') {
            $activeFilterCount++;
        }
        if (!empty($selectedFormats)) {
            $activeFilterCount++;
        }
        if (!empty($search->hasLikes)) {
            $activeFilterCount++;
        }
        if (!empty($search->hasComments)) {
            $activeFilterCount++;
        }
        if ($photoType !== 'all') {
            $activeFilterCount++;
        }
        if ($this->context === 'all-photos' && $source !== 'all') {
            $activeFilterCount++;
        }

        $activeFilterCount += GalleryFilterRegistry::countActive($scope, (array)($search->filters ?? []));

        if ($activeFilterCount > 1) {
            $activeFilterLabel = Yii::t(
                'GalleryPlusModule.base',
                '{count} filtres actifs',
                ['count' => $activeFilterCount],
            );
        } else {
            $activeFilterLabel = Yii::t(
                'GalleryPlusModule.base',
                '{count} filtre actif',
                ['count' => $activeFilterCount],
            );
        }

        $filterOpen = $this->filtered
            || $activeFilterCount > 0
            || $groupValue !== 'none'
            || $sortValue !== 'created_desc';

        return $this->render('gallery-filter-panel', [
            'formId' => $this->formId,
            'actionUrl' => $this->actionUrl,
            'resetUrl' => $this->resetUrl,
            'context' => $this->context,
            'filterOpen' => $filterOpen,
            'filterBodyId' => $this->filterBodyId,
            'headerExtra' => $this->headerExtra,
            'hiddenInputs' => $this->hiddenInputs,
            'cells' => $cells,
            'activeFilterCount' => $activeFilterCount,
            'activeFilterLabel' => $activeFilterLabel,
        ]);
    }
}
