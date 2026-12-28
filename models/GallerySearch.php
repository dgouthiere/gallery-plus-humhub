<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\models\Content;
use humhub\modules\gallery_plus\components\GalleryFilterRegistry;
use humhub\modules\gallery_plus\components\ImageFormat;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\Profile;
use humhub\modules\user\models\User;
use DateTimeImmutable;
use Yii;
use yii\base\Model;
use yii\db\Expression;
use yii\db\Query;

class GallerySearch extends Model
{
    public $keyword;
    public $dateFrom;
    public $dateTo;

    /** @var array<int, int|string> Selected visibility statuses */
    public $statuses = [];

    /** @var array<int, int|string> Selected depositing member IDs (Photos de) */
    public $memberIds = [];

    /** @var array<int, int|string|string> Selected gallery owner IDs (Galeries de) */
    public $galleryOwnerIds = [];

    /** @var bool */
    public $hasLikes = false;

    /** @var bool */
    public $hasComments = false;

    /** @var string all|photo|board */
    public $photoType = 'all';

    /** @var array<int, int|string> Selected genre tag IDs */
    public $genreTagIds = [];

    /** @var array<int, int|string> Selected keyword tag IDs */
    public $keywordTagIds = [];

    /** @var array<int, int|string> Selected project IDs */
    public $projectIds = [];

    /** @var int|string|null Legacy single project ID */
    public $projectId;

    /** @var string all|color|bw */
    public $colorMode = 'all';

    /** @var array<int, string> Selected formats */
    public $formats = [];

    /** @var bool Restrict to galleries created by the current user */
    public $mine = false;

    /** @var string activity|created_desc|created_asc|title_asc|title_desc|author_asc */
    public $sort = 'created_desc';

    /** @var string none|author|project */
    public $group = 'none';

    /** @var array<string, mixed> Optional filters contributed by other modules */
    public $filters = [];

    public function rules()
    {
        return [
            [['keyword'], 'string', 'max' => 255],
            [['dateFrom', 'dateTo'], 'safe'],
            [['statuses'], 'safe'],
            [['memberIds'], 'safe'],
            [['galleryOwnerIds'], 'safe'],
            [['hasLikes', 'hasComments'], 'boolean'],
            [['photoType'], 'in', 'range' => ['all', 'photo', 'board']],
            [['genreTagIds'], 'safe'],
            [['keywordTagIds'], 'safe'],
            [['projectIds'], 'safe'],
            [['projectId'], 'integer'],
            [['colorMode'], 'in', 'range' => ['all', 'color', 'bw']],
            [['formats'], 'safe'],
            [['mine'], 'boolean'],
            [['filters'], 'safe'],
            [['sort'], 'in', 'range' => ['activity', 'created_desc', 'created_asc', 'title_asc', 'title_desc', 'author_asc']],
            [['group'], 'in', 'range' => ['none', 'author', 'project']],
        ];
    }

    public function hasFilters(): bool
    {
        return $this->keyword !== null && $this->keyword !== ''
            || $this->dateFrom !== null && $this->dateFrom !== ''
            || $this->dateTo !== null && $this->dateTo !== ''
            || !empty($this->normalizedStatuses())
            || !empty($this->normalizedMemberIds())
            || !empty($this->normalizedGalleryOwnerIds())
            || $this->hasLikes
            || $this->hasComments
            || $this->photoType !== 'all'
            || !empty($this->normalizedGenreTagIds())
            || !empty($this->normalizedKeywordTagIds())
            || !empty($this->normalizedProjectIds())
            || $this->colorMode !== 'all'
            || !empty($this->normalizedFormats())
            || (bool)$this->mine
            || GalleryFilterRegistry::hasActive('gallery', (array)$this->filters);
    }

    public function buildQuery(Space $space, ?User $user = null, bool $applyMemberFilter = true)
    {
        $query = Gallery::find()->contentContainer($space);
        $isModerator = $user !== null && (
            $space->isAdmin($user)
            || $space->getPermissionManager($user)->can(new ManageAllGalleries())
        );

        if ($isModerator) {
            $query->andWhere(['!=', 'content.state', Content::STATE_DELETED]);
        } else {
            $query->readable();

            if ($user !== null) {
                $query->andWhere([
                    'or',
                    ['gallery_plus_gallery.created_by' => $user->id],
                    ['gallery_plus_gallery.visibility' => [
                        Gallery::VISIBILITY_MEMBERS,
                        Gallery::VISIBILITY_PUBLIC,
                    ]],
                ]);
            } else {
                $query->andWhere(['gallery_plus_gallery.visibility' => Gallery::VISIBILITY_PUBLIC]);
            }
        }

        $statuses = $this->normalizedStatuses();
        if (!empty($statuses)) {
            $query->andWhere(['gallery_plus_gallery.visibility' => $statuses]);
        }

        if ($this->mine && $user !== null) {
            $query->andWhere(['gallery_plus_gallery.created_by' => $user->id]);
        }

        $galleryOwnerIds = $this->normalizedGalleryOwnerIds($user);

        if (!empty($galleryOwnerIds)) {
            $query->andWhere(['gallery_plus_gallery.created_by' => $galleryOwnerIds]);
        }

        $projectIds = $this->normalizedProjectIds();
        if (!empty($projectIds)) {
            $query->andWhere(['gallery_plus_gallery.project_id' => $projectIds]);
        }

        if ($this->photoType === 'board' || $this->photoType === 'photo') {
            $typeImageQuery = (new Query())
                ->select('gi.id')
                ->from(['gi' => 'gallery_plus_image'])
                ->where('gi.gallery_id = gallery_plus_gallery.id')
                ->andWhere(['gi.is_board_export' => $this->photoType === 'board' ? 1 : 0]);

            $query->andWhere(['exists', $typeImageQuery]);
        }

        if ($this->hasLikes || $this->hasComments) {
            $interactionQuery = (new Query())
                ->select('ii.id')
                ->from(['ii' => 'gallery_plus_image'])
                ->innerJoin(
                    ['ic' => 'content'],
                    'ic.object_id = ii.id AND ic.object_model = :gp_image_model',
                    [':gp_image_model' => GalleryImage::class],
                )
                ->where('ii.gallery_id = gallery_plus_gallery.id');

            if ($this->hasLikes) {
                $interactionQuery->andWhere([
                    'exists',
                    (new Query())
                        ->select('rel_like.id')
                        ->from(['rel_like' => 'like'])
                        ->where('rel_like.content_id = ic.id'),
                ]);
            }

            if ($this->hasComments) {
                $interactionQuery->andWhere([
                    'exists',
                    (new Query())
                        ->select('rel_comment.id')
                        ->from(['rel_comment' => 'comment'])
                        ->where('rel_comment.content_id = ic.id'),
                ]);
            }

            $query->andWhere(['exists', $interactionQuery]);
        }

        if ($this->keyword !== null && trim($this->keyword) !== '') {
            $keyword = trim($this->keyword);
            $imageSearchQuery = (new Query())
                ->select('gi.id')
                ->from(['gi' => 'gallery_plus_image'])
                ->leftJoin(['gf' => 'file'], 'gf.id = gi.file_id')
                ->where('gi.gallery_id = gallery_plus_gallery.id')
                ->andWhere([
                    'or',
                    ['like', 'gi.title', $keyword],
                    ['like', 'gi.description', $keyword],
                    ['like', 'gf.file_name', $keyword],
                    ['exists', $this->tagKeywordExistsQuery($keyword, 'gi.id')],
                ]);

            $query->andWhere([
                'or',
                ['like', 'gallery_plus_gallery.title', $keyword],
                ['like', 'gallery_plus_gallery.description', $keyword],
                ['exists', $imageSearchQuery],
            ]);
        }

        $from = $this->parseDate($this->dateFrom, false);
        if ($from !== null) {
            $query->andWhere(['>=', 'gallery_plus_gallery.created_at', $from->format('Y-m-d H:i:s')]);
        }

        $to = $this->parseDate($this->dateTo, true);
        if ($to !== null) {
            $query->andWhere(['<=', 'gallery_plus_gallery.created_at', $to->format('Y-m-d H:i:s')]);
        }

        if ($applyMemberFilter) {
            $memberIds = $this->normalizedMemberIds();

            if (!empty($memberIds)) {
                $query->andWhere([
                    'gallery_plus_gallery.id' => GalleryImage::find()
                        ->select('gallery_id')
                        ->where(['created_by' => $memberIds])
                        ->distinct(),
                ]);
            }
        }

        $genreTagIds = $this->normalizedGenreTagIds();
        $keywordTagIds = $this->normalizedKeywordTagIds();
        $formats = $this->normalizedFormats();

        if (!empty($genreTagIds)
            || !empty($keywordTagIds)
            || $this->colorMode !== 'all'
            || !empty($formats)) {
            $imageQuery = (new Query())
                ->select('gi.id')
                ->from(['gi' => 'gallery_plus_image'])
                ->innerJoin(['c' => 'content'], 'c.object_id = gi.id')
                ->where('gi.gallery_id = gallery_plus_gallery.id')
                ->andWhere(['c.object_model' => GalleryImage::class]);

            if (!empty($genreTagIds)) {
                $imageQuery->andWhere(['exists', $this->tagExistsQuery($genreTagIds, 'genre')]);
            }

            if (!empty($keywordTagIds)) {
                $imageQuery->andWhere(['exists', $this->tagExistsQuery($keywordTagIds, 'keyword')]);
            }

            if ($this->colorMode === 'bw') {
                $imageQuery->andWhere(['gi.is_black_white' => 1]);
            } elseif ($this->colorMode === 'color') {
                $imageQuery->andWhere(['gi.is_black_white' => 0]);
            }

            if (!empty($formats)) {
                $imageQuery->andWhere(['gi.format' => $formats]);
            }

            $query->andWhere(['exists', $imageQuery]);
        }

        GalleryFilterRegistry::apply('gallery', (array)$this->filters, $query, $this);

        $order = [];
        $authorJoined = false;
        $projectJoined = false;

        if ($this->group === 'author') {
            $query->leftJoin(['gp_user' => User::tableName()], 'gp_user.id = gallery_plus_gallery.created_by');
            $query->leftJoin(['gp_profile' => Profile::tableName()], 'gp_profile.user_id = gp_user.id');
            $authorJoined = true;
            $order = [
                'gp_profile.lastname' => SORT_ASC,
                'gp_profile.firstname' => SORT_ASC,
                'gp_user.username' => SORT_ASC,
                'gallery_plus_gallery.created_by' => SORT_ASC,
            ];
        } elseif ($this->group === 'project') {
            $query->leftJoin(
                ['gp_gallery_project' => GalleryProject::tableName()],
                'gp_gallery_project.id = gallery_plus_gallery.project_id',
            );
            $projectJoined = true;
        }

        switch ($this->sort) {
            case 'created_desc':
                $sortOrder = [
                    'gallery_plus_gallery.created_at' => SORT_DESC,
                    'gallery_plus_gallery.id' => SORT_DESC,
                ];
                break;

            case 'created_asc':
                $sortOrder = [
                    'gallery_plus_gallery.created_at' => SORT_ASC,
                    'gallery_plus_gallery.id' => SORT_ASC,
                ];
                break;

            case 'title_asc':
                $sortOrder = [
                    'gallery_plus_gallery.title' => SORT_ASC,
                    'gallery_plus_gallery.id' => SORT_ASC,
                ];
                break;

            case 'title_desc':
                $sortOrder = [
                    'gallery_plus_gallery.title' => SORT_DESC,
                    'gallery_plus_gallery.id' => SORT_DESC,
                ];
                break;

            case 'author_asc':
                if (!$authorJoined) {
                    $query->leftJoin(['gp_user' => User::tableName()], 'gp_user.id = gallery_plus_gallery.created_by');
                    $query->leftJoin(['gp_profile' => Profile::tableName()], 'gp_profile.user_id = gp_user.id');
                }

                $sortOrder = [
                    'gp_profile.lastname' => SORT_ASC,
                    'gp_profile.firstname' => SORT_ASC,
                    'gp_user.username' => SORT_ASC,
                    'gallery_plus_gallery.title' => SORT_ASC,
                    'gallery_plus_gallery.id' => SORT_ASC,
                ];
                break;

            case 'activity':
            default:
                $sortOrder = [
                    'gallery_plus_gallery.updated_at' => SORT_DESC,
                    'gallery_plus_gallery.id' => SORT_DESC,
                ];
                break;
        }

        if ($projectJoined) {
            $query->orderBy(new Expression(
                'CASE WHEN gp_gallery_project.id IS NULL THEN 1 ELSE 0 END ASC, '
                . 'gp_gallery_project.name ASC, gp_gallery_project.id ASC',
            ));
            $query->addOrderBy($sortOrder);
        } else {
            $query->orderBy(array_merge($order, $sortOrder));
        }

        $with = ['content', 'creator.profile', 'coverImage.file'];

        if ($projectJoined) {
            $with[] = 'project';
        }

        $query->with($with);

        return $query;
    }

    /**
     * @return int[]
     */
    public function normalizedStatuses(): array
    {
        $allowed = array_map('intval', array_keys(Gallery::getVisibilityOptions()));
        $statuses = array_map('intval', (array)$this->statuses);

        return array_values(array_intersect($statuses, $allowed));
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
    public function normalizedGalleryOwnerIds(?User $user = null): array
    {
        $currentUser = $user ?? Yii::$app->user->identity;
        $values = is_array($this->galleryOwnerIds)
            ? $this->galleryOwnerIds
            : ($this->galleryOwnerIds !== null && $this->galleryOwnerIds !== '' ? [$this->galleryOwnerIds] : []);
        $ids = [];

        foreach ($values as $value) {
            if (in_array((string)$value, ['me', 'mine', 'mes'], true)) {
                if ($currentUser !== null) {
                    $ids[] = (int)$currentUser->id;
                }
                continue;
            }

            $id = (int)$value;

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        if ($this->mine && $currentUser !== null) {
            $ids[] = (int)$currentUser->id;
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * @return int[]
     */
    public function normalizedGenreTagIds(): array
    {
        return $this->normalizeIds($this->genreTagIds);
    }

    /**
     * @return int[]
     */
    public function normalizedKeywordTagIds(): array
    {
        return $this->normalizeIds($this->keywordTagIds);
    }

    /**
     * @return int[]
     */
    public function normalizedProjectIds(): array
    {
        $values = is_array($this->projectIds)
            ? $this->projectIds
            : ($this->projectIds !== null && $this->projectIds !== '' ? [$this->projectIds] : []);

        if (empty($values) && $this->projectId !== null && $this->projectId !== '') {
            $values = [$this->projectId];
        }

        $ids = array_map('intval', $values);
        $ids = array_filter($ids, function ($id) {
            return $id > 0;
        });

        return array_values(array_unique($ids));
    }

    /**
     * @return string[]
     */
    public function normalizedFormats(): array
    {
        $values = is_array($this->formats)
            ? $this->formats
            : ($this->formats !== null && $this->formats !== '' ? [$this->formats] : []);
        $allowed = ImageFormat::concreteValues();
        $formats = [];

        foreach ($values as $value) {
            if (is_string($value) && in_array($value, $allowed, true)) {
                $formats[] = $value;
            }
        }

        return array_values(array_unique($formats));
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

    /**
     * @param int[] $tagIds
     */
    private function tagExistsQuery(array $tagIds, string $category): Query
    {
        return (new Query())
            ->select('ctr.id')
            ->from(['ctr' => 'content_tag_relation'])
            ->innerJoin(['ct' => 'content_tag'], 'ct.id = ctr.tag_id')
            ->innerJoin(['tag_addition' => 'gallery_plus_tag_addition'], 'tag_addition.tag_id = ct.id')
            ->where('ctr.content_id = c.id')
            ->andWhere(['ct.id' => $tagIds])
            ->andWhere(['tag_addition.category' => $category])
            ->andWhere(['ct.module_id' => 'gallery_plus', 'ct.type' => GalleryImageTag::class]);
    }

    private function tagKeywordExistsQuery(string $keyword, string $imageIdColumn): Query
    {
        return (new Query())
            ->select('ctr.id')
            ->from(['ctr' => 'content_tag_relation'])
            ->innerJoin(['tc' => 'content'], 'tc.id = ctr.content_id')
            ->innerJoin(['ct' => 'content_tag'], 'ct.id = ctr.tag_id')
            ->where('tc.object_id = ' . $imageIdColumn)
            ->andWhere(['tc.object_model' => GalleryImage::class])
            ->andWhere(['ct.module_id' => 'gallery_plus', 'ct.type' => GalleryImageTag::class])
            ->andWhere(['like', 'ct.name', $keyword]);
    }

    /**
     * Members owning at least one gallery matching the current filters
     * (except the gallery owner filter itself).
     *
     * @return array<int, string> member ID => display name
     */
    public function getGalleryCreatorOptions(Space $space, ?User $user = null): array
    {
        $clone = clone $this;
        $clone->galleryOwnerIds = [];
        $clone->mine = false;
        $query = $clone->buildQuery($space, $user, true);
        $ids = (clone $query)
            ->orderBy(null)
            ->select('gallery_plus_gallery.created_by')
            ->andWhere(['not', ['gallery_plus_gallery.created_by' => null]])
            ->distinct()
            ->column();

        return self::getMemberOptions($ids);
    }

    /**
     * Members who have deposited at least one image in a gallery matching the
     * current filters (except the member filter itself).
     *
     * @return array<int, string> member ID => display name
     */
    public function getDepositingMembers(Space $space, ?User $user = null): array
    {
        $query = $this->buildQuery($space, $user, false);
        $galleryIds = (clone $query)->select('gallery_plus_gallery.id');

        $createdByIds = GalleryImage::find()
            ->select('created_by')
            ->where(['gallery_id' => $galleryIds])
            ->andWhere(['not', ['created_by' => null]])
            ->distinct()
            ->column();

        return self::getMemberOptions($createdByIds);
    }

    /**
     * @param array<int, int|string> $ids
     * @return array<int, string>
     */
    public static function getMemberOptions(array $ids): array
    {
        $ids = array_map('intval', $ids);
        $ids = array_filter($ids, function ($id) {
            return $id > 0;
        });

        if (empty($ids)) {
            return [];
        }

        $users = User::find()
            ->where(['id' => array_values(array_unique($ids))])
            ->andWhere(['status' => User::STATUS_ENABLED])
            ->orderBy(['username' => SORT_ASC])
            ->all();

        $options = [];

        foreach ($users as $user) {
            $options[(int)$user->id] = $user->displayName;
        }

        return self::sortMemberOptions($options);
    }

    /**
     * Sort member filter options alphabetically by displayed name while keeping
     * the member ID keys intact.
     *
     * @param array<int|string, string> $options
     * @return array<int|string, string>
     */
    public static function sortMemberOptions(array $options): array
    {
        if (count($options) < 2) {
            return $options;
        }

        $collator = null;

        if (class_exists(\Collator::class)) {
            try {
                $collator = new \Collator('fr_FR');
            } catch (\Throwable $e) {
                $collator = null;
            }
        }

        $keys = array_keys($options);
        usort($keys, static function ($keyA, $keyB) use ($options, $collator): int {
            $labelA = (string)$options[$keyA];
            $labelB = (string)$options[$keyB];

            if ($collator !== null) {
                $comparison = $collator->compare($labelA, $labelB);
            } else {
                $comparison = strnatcasecmp(self::foldForSort($labelA), self::foldForSort($labelB));
            }

            if ($comparison !== 0) {
                return $comparison;
            }

            if (is_numeric($keyA) && is_numeric($keyB)) {
                return (int)$keyA <=> (int)$keyB;
            }

            return strcmp((string)$keyA, (string)$keyB);
        });

        $sorted = [];

        foreach ($keys as $key) {
            $sorted[$key] = $options[$key];
        }

        return $sorted;
    }

    private static function foldForSort(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');

        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($value, \Normalizer::FORM_D);

            if (is_string($normalized)) {
                $value = preg_replace('/\p{Mn}+/u', '', $normalized) ?? $value;
            }
        }

        return $value;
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
