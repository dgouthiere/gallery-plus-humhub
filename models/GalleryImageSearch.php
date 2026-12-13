<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\user\models\Profile;
use humhub\modules\user\models\User;
use DateTimeImmutable;
use yii\base\Model;
use yii\db\Query;

class GalleryImageSearch extends Model
{
    public $keyword;
    public $dateFrom;
    public $dateTo;
    public $hasLikes = false;
    public $hasComments = false;

    /** @var string all|color|bw */
    public $colorMode = 'all';

    /** @var array<int, int|string> Selected depositing member IDs */
    public $memberIds = [];

    /** @var array<int, int|string> Selected genre tag IDs */
    public $genreTagIds = [];

    /** @var string created_desc|created_asc|title_asc|title_desc|sort_order */
    public $sort = 'created_desc';

    /** @var string none|author|gallery */
    public $group = 'none';

    public function rules()
    {
        return [
            [['keyword'], 'string', 'max' => 255],
            [['dateFrom', 'dateTo'], 'safe'],
            [['hasLikes', 'hasComments'], 'boolean'],
            [['memberIds'], 'safe'],
            [['genreTagIds'], 'safe'],
            [['colorMode'], 'in', 'range' => ['all', 'color', 'bw']],
            [['sort'], 'in', 'range' => ['created_desc', 'created_asc', 'title_asc', 'title_desc', 'sort_order']],
            [['group'], 'in', 'range' => ['none', 'author', 'gallery']],
        ];
    }

    public function hasFilters(): bool
    {
        return ($this->keyword !== null && trim($this->keyword) !== '')
            || ($this->dateFrom !== null && $this->dateFrom !== '')
            || ($this->dateTo !== null && $this->dateTo !== '')
            || $this->hasLikes
            || $this->hasComments
            || $this->colorMode !== 'all'
            || !empty($this->normalizedMemberIds())
            || !empty($this->normalizedGenreTagIds());
    }

    public function buildQuery(Gallery $gallery, bool $applyMemberFilter = true)
    {
        $query = $this->applyFilters($gallery->getImages(), $applyMemberFilter);
        $groupOrder = [];

        if ($this->group === 'author') {
            $query->leftJoin(
                ['gp_image_author' => User::tableName()],
                'gp_image_author.id = gallery_plus_image.created_by',
            );
            $query->leftJoin(
                ['gp_image_profile' => Profile::tableName()],
                'gp_image_profile.user_id = gp_image_author.id',
            );
            $groupOrder = $this->buildGroupOrder();
        }

        $query->orderBy(array_merge($groupOrder, $this->buildSortOrder()));

        return $query;
    }

    /**
     * Build the image query for a set of accessible galleries, ordered by author.
     *
     * @param array<int, int|string> $galleryIds
     */
    public function buildForGalleries(array $galleryIds, bool $applyMemberFilter = true)
    {
        $galleryIds = array_values(array_unique(array_filter(array_map('intval', $galleryIds))));

        if (empty($galleryIds)) {
            return GalleryImage::find()->where(['gallery_plus_image.id' => 0]);
        }

        $query = GalleryImage::find()
            ->andWhere(['gallery_plus_image.gallery_id' => $galleryIds]);

        $query = $this->applyFilters($query, $applyMemberFilter);

        $query->leftJoin(
            ['gp_image_author' => User::tableName()],
            'gp_image_author.id = gallery_plus_image.created_by',
        );
        $query->leftJoin(
            ['gp_image_profile' => Profile::tableName()],
            'gp_image_profile.user_id = gp_image_author.id',
        );
        $query->leftJoin(
            ['gp_image_gallery' => Gallery::tableName()],
            'gp_image_gallery.id = gallery_plus_image.gallery_id',
        );
        $query->orderBy(array_merge($this->buildGroupOrder(), $this->buildSortOrder()));

        return $query;
    }

    /**
     * @return array<string, int>
     */
    private function buildGroupOrder(): array
    {
        if ($this->group === 'author') {
            return [
                'gp_image_profile.lastname' => SORT_ASC,
                'gp_image_profile.firstname' => SORT_ASC,
                'gp_image_author.username' => SORT_ASC,
                'gallery_plus_image.created_by' => SORT_ASC,
            ];
        }

        if ($this->group === 'gallery') {
            return [
                'gp_image_gallery.title' => SORT_ASC,
                'gp_image_gallery.id' => SORT_ASC,
            ];
        }

        return [];
    }

    /**
     * @return array<string, int>
     */
    private function buildSortOrder(): array
    {
        switch ($this->sort) {
            case 'created_asc':
                return [
                    'gallery_plus_image.created_at' => SORT_ASC,
                    'gallery_plus_image.id' => SORT_ASC,
                ];

            case 'title_asc':
                return [
                    'gallery_plus_image.title' => SORT_ASC,
                    'gallery_plus_image.id' => SORT_ASC,
                ];

            case 'title_desc':
                return [
                    'gallery_plus_image.title' => SORT_DESC,
                    'gallery_plus_image.id' => SORT_DESC,
                ];

            case 'sort_order':
                return [
                    'gallery_plus_image.sort_order' => SORT_ASC,
                    'gallery_plus_image.id' => SORT_ASC,
                ];

            case 'created_desc':
            default:
                return [
                    'gallery_plus_image.created_at' => SORT_DESC,
                    'gallery_plus_image.id' => SORT_DESC,
                ];
        }
    }

    private function applyFilters($query, bool $applyMemberFilter)
    {
        if ($this->keyword !== null && trim($this->keyword) !== '') {
            $keyword = trim($this->keyword);
            $query->innerJoinWith(['file'], false);
            $query->andWhere([
                'or',
                ['like', 'file.file_name', $keyword],
                ['like', 'gallery_plus_image.title', $keyword],
                ['like', 'gallery_plus_image.description', $keyword],
                ['exists', $this->tagKeywordExistsQuery($keyword)],
            ]);
        }

        $from = $this->parseDate($this->dateFrom, false);
        if ($from !== null) {
            $query->andWhere(['>=', 'gallery_plus_image.created_at', $from->format('Y-m-d H:i:s')]);
        }

        $to = $this->parseDate($this->dateTo, true);
        if ($to !== null) {
            $query->andWhere(['<=', 'gallery_plus_image.created_at', $to->format('Y-m-d H:i:s')]);
        }

        if ($this->hasLikes) {
            $query->andWhere(['exists', $this->contentRelationExistsQuery('like')]);
        }

        if ($this->hasComments) {
            $query->andWhere(['exists', $this->contentRelationExistsQuery('comment')]);
        }

        $genreTagIds = $this->normalizedGenreTagIds();
        if (!empty($genreTagIds)) {
            $query->andWhere(['exists', $this->tagExistsQuery($genreTagIds, 'genre')]);
        }

        if ($this->colorMode === 'bw') {
            $query->andWhere(['gallery_plus_image.is_black_white' => 1]);
        } elseif ($this->colorMode === 'color') {
            $query->andWhere(['gallery_plus_image.is_black_white' => 0]);
        }

        if ($applyMemberFilter) {
            $memberIds = $this->normalizedMemberIds();

            if (!empty($memberIds)) {
                $query->andWhere(['gallery_plus_image.created_by' => $memberIds]);
            }
        }

        return $query;
    }

    /**
     * @return int[]
     */
    public function normalizedMemberIds(): array
    {
        $ids = array_map('intval', (array)$this->memberIds);
        $ids = array_filter($ids, function ($id) {
            return $id > 0;
        });

        return array_values(array_unique($ids));
    }

    /**
     * @return int[]
     */
    public function normalizedGenreTagIds(): array
    {
        return $this->normalizeIds($this->genreTagIds);
    }

    /**
     * @param array<int, int|string> $values
     * @return int[]
     */
    private function normalizeIds(array $values): array
    {
        $ids = array_map('intval', $values);
        $ids = array_filter($ids, function ($id) {
            return $id > 0;
        });

        return array_values(array_unique($ids));
    }

    private function contentRelationExistsQuery(string $table): Query
    {
        return (new Query())
            ->select('c.id')
            ->from(['c' => 'content'])
            ->innerJoin(['x' => $table], 'x.content_id = c.id')
            ->where('c.object_id = gallery_plus_image.id')
            ->andWhere(['c.object_model' => GalleryImage::class]);
    }

    /**
     * @param int[] $tagIds
     */
    private function tagKeywordExistsQuery(string $keyword): Query
    {
        return (new Query())
            ->select('ctr.id')
            ->from(['ctr' => 'content_tag_relation'])
            ->innerJoin(['c' => 'content'], 'c.id = ctr.content_id')
            ->innerJoin(['ct' => 'content_tag'], 'ct.id = ctr.tag_id')
            ->where('c.object_id = gallery_plus_image.id')
            ->andWhere(['c.object_model' => GalleryImage::class])
            ->andWhere(['ct.module_id' => 'gallery_plus', 'ct.type' => GalleryImageTag::class])
            ->andWhere(['like', 'ct.name', $keyword]);
    }

    private function tagExistsQuery(array $tagIds, string $category): Query
    {
        return (new Query())
            ->select('ctr.id')
            ->from(['ctr' => 'content_tag_relation'])
            ->innerJoin(['c' => 'content'], 'c.id = ctr.content_id')
            ->innerJoin(['ct' => 'content_tag'], 'ct.id = ctr.tag_id')
            ->innerJoin(['tag_addition' => 'gallery_plus_tag_addition'], 'tag_addition.tag_id = ct.id')
            ->where('c.object_id = gallery_plus_image.id')
            ->andWhere(['c.object_model' => GalleryImage::class])
            ->andWhere(['ct.id' => $tagIds])
            ->andWhere(['tag_addition.category' => $category])
            ->andWhere(['ct.module_id' => 'gallery_plus', 'ct.type' => GalleryImageTag::class]);
    }

    private function parseDate(?string $value, bool $endOfDay): ?DateTimeImmutable
    {
        if (empty($value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false) {
            return null;
        }

        return $endOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);
    }
}
