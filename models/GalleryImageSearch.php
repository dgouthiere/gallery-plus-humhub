<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\comment\models\Comment;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\components\GalleryFilterRegistry;
use humhub\modules\gallery_plus\components\ImageFormat;
use humhub\modules\post\models\Post;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\Profile;
use humhub\modules\user\models\User;
use DateTimeImmutable;
use Yii;
use yii\base\Model;
use yii\db\Expression;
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

    /** @var array<int, string> Selected formats */
    public $formats = [];

    /** @var array<int, int|string> Selected depositing member IDs (Photos de) */
    public $memberIds = [];

    /** @var array<int, int|string> Selected gallery owner IDs (Galeries de) */
    public $galleryOwnerIds = [];

    /** @var array<int, int|string> Selected visibility statuses */
    public $statuses = [];

    /** @var array<int, int|string> Selected genre tag IDs */
    public $genreTagIds = [];

    /** @var array<int, int|string> Selected keyword tag IDs */
    public $keywordTagIds = [];

    /** @var array<int, int|string> Selected project IDs */
    public $projectIds = [];

    /** @var int|string|null Legacy single project ID */
    public $projectId;

    /** @var string all|feed|gallery */
    public $source = 'all';

    /** @var string all|photo|board */
    public $photoType = 'all';

    /** @var string created_desc|created_asc|title_asc|title_desc|sort_order */
    public $sort = 'created_desc';

    /** @var string none|author|gallery|project */
    public $group = 'none';

    /** @var array<string, mixed> Optional filters contributed by other modules */
    public $filters = [];

    public function rules()
    {
        return [
            [['keyword'], 'string', 'max' => 255],
            [['dateFrom', 'dateTo'], 'safe'],
            [['hasLikes', 'hasComments'], 'boolean'],
            [['memberIds'], 'safe'],
            [['galleryOwnerIds'], 'safe'],
            [['statuses'], 'safe'],
            [['genreTagIds'], 'safe'],
            [['keywordTagIds'], 'safe'],
            [['projectIds'], 'safe'],
            [['projectId'], 'integer'],
            [['colorMode'], 'in', 'range' => ['all', 'color', 'bw']],
            [['formats'], 'safe'],
            [['source'], 'in', 'range' => ['all', 'feed', 'gallery']],
            [['photoType'], 'in', 'range' => ['all', 'photo', 'board']],
            [['sort'], 'in', 'range' => ['created_desc', 'created_asc', 'title_asc', 'title_desc', 'sort_order']],
            [['group'], 'in', 'range' => ['none', 'author', 'gallery', 'project']],
            [['filters'], 'safe'],
        ];
    }

    public function hasFilters(): bool
    {
        return ($this->keyword !== null && trim($this->keyword) !== '')
            || ($this->dateFrom !== null && $this->dateFrom !== '')
            || ($this->dateTo !== null && $this->dateTo !== '')
            || $this->hasLikes
            || $this->hasComments
            || $this->source !== 'all'
            || $this->photoType !== 'all'
            || $this->colorMode !== 'all'
            || !empty($this->normalizedFormats())
            || !empty($this->normalizedMemberIds())
            || !empty($this->normalizedGalleryOwnerIds())
            || !empty($this->normalizedStatuses())
            || !empty($this->normalizedGenreTagIds())
            || !empty($this->normalizedKeywordTagIds())
            || !empty($this->normalizedProjectIds())
            || GalleryFilterRegistry::hasActive('image', (array)$this->filters);
    }

    public function buildQuery(Gallery $gallery, bool $applyMemberFilter = true)
    {
        $query = $this->applyFilters($gallery->getImages(), $applyMemberFilter);
        $query = $this->applyPhotoTypeFilter($query);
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
     * Fetch a page of photo rows across gallery images and images posted in the
     * space stream.
     *
     * @param array<int, int|string> $galleryIds
     * @return array<int, array<string, mixed>>
     */
    public function fetchAllPhotosPage(Space $space, array $galleryIds, int $offset, int $limit): array
    {
        $queries = [];
        $boardsOnly = $this->photoType === 'board';

        if ($this->source !== 'feed') {
            $galleryRows = $this->buildGalleryPhotoRowsQuery($galleryIds);
            if ($galleryRows !== null) {
                $queries[] = $galleryRows;
            }
        }

        if ($this->source !== 'gallery' && !$boardsOnly
            && !GalleryFilterRegistry::shouldExcludeNonGalleryPhotos((array)$this->filters)) {
            $streamRows = $this->buildStreamPhotoRowsQuery($space);
            if ($streamRows !== null) {
                $queries[] = $streamRows;
            }

            $commentRows = $this->buildCommentPhotoRowsQuery($space, $galleryIds);
            if ($commentRows !== null) {
                $queries[] = $commentRows;
            }
        }

        if (empty($queries)) {
            return [];
        }

        $sqlParts = [];
        foreach ($queries as $query) {
            $sqlParts[] = '(' . $query->createCommand()->getRawSql() . ')';
        }

        $sql = implode(' UNION ALL ', $sqlParts)
            . ' ORDER BY ' . $this->buildPhotoOrderSql()
            . ' LIMIT ' . max(0, $limit)
            . ' OFFSET ' . max(0, $offset);

        return Yii::$app->db->createCommand($sql)->queryAll();
    }

    /**
     * @param array<int, int|string> $galleryIds
     */
    private function buildGalleryPhotoRowsQuery(array $galleryIds): ?Query
    {
        $galleryIds = array_values(array_unique(array_filter(array_map('intval', $galleryIds))));

        if (empty($galleryIds)) {
            return null;
        }

        $query = (new Query())
            ->select([
                'source' => new Expression("'gallery'"),
                'source_id' => 'gallery_plus_image.id',
                'content_id' => new Expression('0'),
                'post_id' => new Expression('0'),
                'comment_id' => new Expression('0'),
                'created_at' => 'gallery_plus_image.created_at',
                'sort_title' => new Expression("COALESCE(NULLIF(gallery_plus_image.title, ''), file.file_name, '')"),
                'sort_order' => 'gallery_plus_image.sort_order',
                'created_by' => 'gallery_plus_image.created_by',
                'gallery_id' => 'gallery_plus_image.gallery_id',
                'gallery_title' => 'gp_image_gallery.title',
                'project_id' => new Expression('COALESCE(gp_image_project.id, 0)'),
                'project_name' => 'gp_image_project.name',
                'project_state' => 'gp_image_project.state',
                'project_sort' => new Expression('CASE WHEN gp_image_project.id IS NULL THEN 1 ELSE 0 END'),
                'author_last' => 'gp_image_profile.lastname',
                'author_first' => 'gp_image_profile.firstname',
                'author_username' => 'gp_image_author.username',
            ])
            ->from(['gallery_plus_image' => GalleryImage::tableName()])
            ->leftJoin(['file' => File::tableName()], 'file.id = gallery_plus_image.file_id')
            ->leftJoin(['gp_image_gallery' => Gallery::tableName()], 'gp_image_gallery.id = gallery_plus_image.gallery_id')
            ->leftJoin(['gp_image_project' => GalleryProject::tableName()], 'gp_image_project.id = gp_image_gallery.project_id')
            ->leftJoin(['gp_image_author' => User::tableName()], 'gp_image_author.id = gallery_plus_image.created_by')
            ->leftJoin(['gp_image_profile' => Profile::tableName()], 'gp_image_profile.user_id = gp_image_author.id')
            ->where(['gallery_plus_image.gallery_id' => $galleryIds]);

        $query = $this->applyFilters($query, true, false);

        return $this->applyPhotoTypeFilter($query);
    }

    private function applyPhotoTypeFilter($query)
    {
        if ($this->photoType === 'board') {
            $query->andWhere(['gallery_plus_image.is_board_export' => 1]);
        } elseif ($this->photoType === 'photo') {
            $query->andWhere(['gallery_plus_image.is_board_export' => 0]);
        }

        return $query;
    }

    private function buildStreamPhotoRowsQuery(Space $space): ?Query
    {
        // Stream photos have no gallery tags or gallery metadata. These
        // gallery-only filters therefore exclude non-gallery photos.
        if (!empty($this->normalizedGenreTagIds())
            || !empty($this->normalizedKeywordTagIds())
            || !empty($this->normalizedProjectIds())
            || !empty($this->normalizedStatuses())
            || !empty($this->normalizedGalleryOwnerIds())) {
            return null;
        }

        $readablePosts = Post::find()
            ->contentContainer($space)
            ->readable()
            ->select('post.id');

        $query = (new Query())
            ->select([
                'source' => new Expression("'stream'"),
                'source_id' => 'file.id',
                'content_id' => 'stream_content.id',
                'post_id' => 'stream_post.id',
                'comment_id' => new Expression('0'),
                'created_at' => 'stream_content.created_at',
                'sort_title' => new Expression("COALESCE(NULLIF(stream_post.title, ''), file.file_name, '')"),
                'sort_order' => new Expression('999999'),
                'created_by' => 'stream_content.created_by',
                'gallery_id' => new Expression('0'),
                'gallery_title' => new Expression(':stream_gallery_title', [
                    ':stream_gallery_title' => Yii::t('GalleryPlusModule.base', 'Fil d’actualité'),
                ]),
                'project_id' => new Expression('0'),
                'project_name' => new Expression('NULL'),
                'project_state' => new Expression('NULL'),
                'project_sort' => new Expression('1'),
                'author_last' => 'stream_profile.lastname',
                'author_first' => 'stream_profile.firstname',
                'author_username' => 'stream_user.username',
            ])
            ->from(['file' => File::tableName()])
            ->innerJoin(['stream_content' => Content::tableName()], 'stream_content.id = file.content_id')
            ->innerJoin(['stream_post' => Post::tableName()], 'stream_post.id = stream_content.object_id')
            ->leftJoin(['stream_user' => User::tableName()], 'stream_user.id = stream_content.created_by')
            ->leftJoin(['stream_profile' => Profile::tableName()], 'stream_profile.user_id = stream_user.id')
            ->where(['file.object_model' => Post::class])
            ->andWhere(['stream_content.object_model' => Post::class])
            ->andWhere(['stream_content.state' => Content::STATE_PUBLISHED])
            ->andWhere(['stream_content.stream_channel' => Content::STREAM_CHANNEL_DEFAULT])
            ->andWhere(['stream_content.archived' => 0])
            ->andWhere(['file.state' => File::STATE_PUBLISHED])
            ->andWhere(['like', 'file.mime_type', 'image/'])
            // Show files rendered by the wall entry: visible attachments or
            // images embedded in the rich text. Removed uploads stay attached
            // with show_in_stream = 0 but are no longer referenced in the message.
            ->andWhere(new Expression(
                '(file.show_in_stream = 1 OR POSITION(file.guid IN stream_post.message) > 0)',
            ))
            ->andWhere(['in', 'stream_post.id', $readablePosts]);

        $this->applyFileIndexFilters($query);

        $keyword = trim((string)$this->keyword);
        if ($keyword !== '') {
            $query->andWhere([
                'or',
                ['like', 'file.file_name', $keyword],
                ['like', 'file.title', $keyword],
                ['like', 'stream_post.title', $keyword],
                ['like', 'stream_post.message', $keyword],
            ]);
        }

        $from = $this->parseDate($this->dateFrom, false);
        if ($from !== null) {
            $query->andWhere(['>=', 'stream_content.created_at', $from->format('Y-m-d H:i:s')]);
        }

        $to = $this->parseDate($this->dateTo, true);
        if ($to !== null) {
            $query->andWhere(['<=', 'stream_content.created_at', $to->format('Y-m-d H:i:s')]);
        }

        if ($this->hasLikes) {
            $query->andWhere(['exists', $this->relationExistsForContent('stream_content', 'like')]);
        }

        if ($this->hasComments) {
            $query->andWhere(['exists', $this->relationExistsForContent('stream_content', 'comment')]);
        }

        $memberIds = $this->normalizedMemberIds();
        if (!empty($memberIds)) {
            $query->andWhere(['stream_content.created_by' => $memberIds]);
        }

        return $query;
    }

    /**
     * @param array<int, int|string> $galleryIds
     */
    private function buildCommentPhotoRowsQuery(Space $space, array $galleryIds): ?Query
    {
        if (!empty($this->normalizedGenreTagIds())
            || !empty($this->normalizedKeywordTagIds())
            || !empty($this->normalizedProjectIds())
            || !empty($this->normalizedStatuses())
            || !empty($this->normalizedGalleryOwnerIds())) {
            return null;
        }

        $galleryIds = array_values(array_unique(array_filter(array_map('intval', $galleryIds))));

        $readablePosts = Post::find()
            ->contentContainer($space)
            ->readable()
            ->select('post.id');

        $accessibleGalleryImages = (new Query())
            ->select('gallery_plus_image.id')
            ->from(['gallery_plus_image' => GalleryImage::tableName()])
            ->where(['gallery_plus_image.gallery_id' => $galleryIds]);

        $query = (new Query())
            ->select([
                'source' => new Expression("'comment'"),
                'source_id' => 'file.id',
                'content_id' => 'parent_content.id',
                'post_id' => new Expression('COALESCE(parent_post.id, 0)'),
                'comment_id' => 'stream_comment.id',
                'created_at' => 'stream_comment.created_at',
                'sort_title' => new Expression("COALESCE(NULLIF(parent_post.title, ''), file.file_name, '')"),
                'sort_order' => new Expression('999999'),
                'created_by' => 'stream_comment.created_by',
                'gallery_id' => new Expression('COALESCE(parent_gallery.id, 0)'),
                'gallery_title' => new Expression('COALESCE(parent_gallery.title, :stream_gallery_title)', [
                    ':stream_gallery_title' => Yii::t('GalleryPlusModule.base', 'Fil d’actualité'),
                ]),
                'project_id' => new Expression('COALESCE(parent_project.id, 0)'),
                'project_name' => 'parent_project.name',
                'project_state' => 'parent_project.state',
                'project_sort' => new Expression('CASE WHEN parent_project.id IS NULL THEN 1 ELSE 0 END'),
                'author_last' => 'comment_profile.lastname',
                'author_first' => 'comment_profile.firstname',
                'author_username' => 'comment_user.username',
            ])
            ->from(['file' => File::tableName()])
            ->innerJoin(['stream_comment' => Comment::tableName()], 'stream_comment.id = file.object_id')
            ->innerJoin(['parent_content' => Content::tableName()], 'parent_content.id = stream_comment.content_id')
            ->leftJoin(
                ['parent_post' => Post::tableName()],
                'parent_content.object_model = :parent_post_class AND parent_post.id = parent_content.object_id',
                [':parent_post_class' => Post::class],
            )
            ->leftJoin(
                ['parent_gallery_image' => GalleryImage::tableName()],
                'parent_content.object_model = :parent_gallery_image_class AND parent_gallery_image.id = parent_content.object_id',
                [':parent_gallery_image_class' => GalleryImage::class],
            )
            ->leftJoin(['parent_gallery' => Gallery::tableName()], 'parent_gallery.id = parent_gallery_image.gallery_id')
            ->leftJoin(['parent_project' => GalleryProject::tableName()], 'parent_project.id = parent_gallery.project_id')
            ->leftJoin(['comment_user' => User::tableName()], 'comment_user.id = stream_comment.created_by')
            ->leftJoin(['comment_profile' => Profile::tableName()], 'comment_profile.user_id = comment_user.id')
            ->where(['file.object_model' => Comment::class])
            ->andWhere(['parent_content.contentcontainer_id' => $space->contentContainerRecord->id])
            ->andWhere(['parent_content.state' => Content::STATE_PUBLISHED])
            ->andWhere(['parent_content.stream_channel' => Content::STREAM_CHANNEL_DEFAULT])
            ->andWhere(['parent_content.archived' => 0])
            ->andWhere(['file.state' => File::STATE_PUBLISHED])
            ->andWhere(['like', 'file.mime_type', 'image/'])
            // Same rule as posts: ignore uploads removed from the comment editor.
            ->andWhere(new Expression(
                '(file.show_in_stream = 1 OR POSITION(file.guid IN stream_comment.message) > 0)',
            ))
            ->andWhere([
                'or',
                [
                    'and',
                    ['parent_content.object_model' => Post::class],
                    ['in', 'parent_content.object_id', $readablePosts],
                ],
                [
                    'and',
                    ['parent_content.object_model' => GalleryImage::class],
                    ['in', 'parent_content.object_id', $accessibleGalleryImages],
                ],
            ]);

        $this->applyFileIndexFilters($query);

        $keyword = trim((string)$this->keyword);
        if ($keyword !== '') {
            $query->andWhere([
                'or',
                ['like', 'file.file_name', $keyword],
                ['like', 'file.title', $keyword],
                ['like', 'stream_comment.message', $keyword],
                ['like', 'parent_post.title', $keyword],
                ['like', 'parent_post.message', $keyword],
            ]);
        }

        $from = $this->parseDate($this->dateFrom, false);
        if ($from !== null) {
            $query->andWhere(['>=', 'stream_comment.created_at', $from->format('Y-m-d H:i:s')]);
        }

        $to = $this->parseDate($this->dateTo, true);
        if ($to !== null) {
            $query->andWhere(['<=', 'stream_comment.created_at', $to->format('Y-m-d H:i:s')]);
        }

        if ($this->hasLikes) {
            $query->andWhere(['exists', $this->relationExistsForContent('parent_content', 'like')]);
        }

        if ($this->hasComments) {
            $query->andWhere(['exists', $this->relationExistsForContent('parent_content', 'comment')]);
        }

        $memberIds = $this->normalizedMemberIds();
        if (!empty($memberIds)) {
            $query->andWhere(['stream_comment.created_by' => $memberIds]);
        }

        return $query;
    }

    private function buildPhotoOrderSql(): string
    {
        $parts = [];

        if ($this->group === 'author') {
            $parts[] = 'author_last ASC';
            $parts[] = 'author_first ASC';
            $parts[] = 'author_username ASC';
            $parts[] = 'created_by ASC';
        } elseif ($this->group === 'gallery') {
            $parts[] = 'gallery_title ASC';
            $parts[] = 'gallery_id ASC';
        } elseif ($this->group === 'project') {
            $parts[] = 'project_sort ASC';
            $parts[] = 'project_name ASC';
            $parts[] = 'project_id ASC';
        }

        switch ($this->sort) {
            case 'created_asc':
                $parts[] = 'created_at ASC';
                $parts[] = 'source_id ASC';
                break;

            case 'title_asc':
                $parts[] = 'sort_title ASC';
                $parts[] = 'source_id ASC';
                break;

            case 'title_desc':
                $parts[] = 'sort_title DESC';
                $parts[] = 'source_id DESC';
                break;

            case 'sort_order':
                $parts[] = 'sort_order ASC';
                $parts[] = 'created_at DESC';
                $parts[] = 'source_id DESC';
                break;

            case 'created_desc':
            default:
                $parts[] = 'created_at DESC';
                $parts[] = 'source_id DESC';
                break;
        }

        $parts[] = 'source ASC';

        return implode(', ', $parts);
    }

    private function relationExistsForContent(string $contentAlias, string $table): Query
    {
        return (new Query())
            ->select('stream_relation.id')
            ->from(['stream_relation' => $table])
            ->where('stream_relation.content_id = ' . $contentAlias . '.id');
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

    private function applyFilters($query, bool $applyMemberFilter, bool $joinFile = true)
    {
        if ($this->keyword !== null && trim($this->keyword) !== '') {
            $keyword = trim($this->keyword);
            if ($joinFile) {
                $query->innerJoinWith(['file'], false);
            }
            $query->andWhere([
                'or',
                ['like', 'file.file_name', $keyword],
                ['like', 'gallery_plus_image.title', $keyword],
                ['like', 'gallery_plus_image.description', $keyword],
                ['exists', $this->tagKeywordExistsQuery($keyword)],
                [
                    'exists',
                    (new Query())
                        ->select('gg.id')
                        ->from(['gg' => Gallery::tableName()])
                        ->where('gg.id = gallery_plus_image.gallery_id')
                        ->andWhere([
                            'or',
                            ['like', 'gg.title', $keyword],
                            ['like', 'gg.description', $keyword],
                        ]),
                ],
            ]);
        }

        $statuses = $this->normalizedStatuses();
        if (!empty($statuses)) {
            $query->andWhere([
                'exists',
                (new Query())
                    ->select('gstat.id')
                    ->from(['gstat' => Gallery::tableName()])
                    ->where('gstat.id = gallery_plus_image.gallery_id')
                    ->andWhere(['gstat.visibility' => $statuses]),
            ]);
        }

        $galleryOwnerIds = $this->normalizedGalleryOwnerIds();
        if (!empty($galleryOwnerIds)) {
            $query->andWhere([
                'exists',
                (new Query())
                    ->select('gown.id')
                    ->from(['gown' => Gallery::tableName()])
                    ->where('gown.id = gallery_plus_image.gallery_id')
                    ->andWhere(['gown.created_by' => $galleryOwnerIds]),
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

        $keywordTagIds = $this->normalizedKeywordTagIds();
        if (!empty($keywordTagIds)) {
            $query->andWhere(['exists', $this->tagExistsQuery($keywordTagIds, 'keyword')]);
        }

        $projectIds = $this->normalizedProjectIds();
        if (!empty($projectIds)) {
            $query->andWhere([
                'exists',
                (new Query())
                    ->select('gp_project.id')
                    ->from(['gp_project' => Gallery::tableName()])
                    ->where('gp_project.id = gallery_plus_image.gallery_id')
                    ->andWhere(['gp_project.project_id' => $projectIds]),
            ]);
        }

        if ($this->colorMode === 'bw') {
            $query->andWhere(['gallery_plus_image.is_black_white' => 1]);
        } elseif ($this->colorMode === 'color') {
            $query->andWhere(['gallery_plus_image.is_black_white' => 0]);
        }

        $formats = $this->normalizedFormats();
        if (!empty($formats)) {
            $query->andWhere(['gallery_plus_image.format' => $formats]);
        }

        if ($applyMemberFilter) {
            $memberIds = $this->normalizedMemberIds();

            if (!empty($memberIds)) {
                $query->andWhere(['gallery_plus_image.created_by' => $memberIds]);
            }
        }

        GalleryFilterRegistry::apply('image', (array)$this->filters, $query, $this);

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
    public function normalizedGalleryOwnerIds(): array
    {
        $currentUser = Yii::$app->user->identity;
        $values = $this->galleryOwnerIds;
        $values = is_array($values) ? $values : ($values !== null && $values !== '' ? [$values] : []);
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

        return array_values(array_unique($ids));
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
     * Filters stream/comment rows through the cached file image index.
     */
    private function applyFileIndexFilters(Query $query): Query
    {
        $formats = $this->normalizedFormats();
        $hasColorFilter = in_array($this->colorMode, ['bw', 'color'], true);

        if (empty($formats) && !$hasColorFilter) {
            return $query;
        }

        $query->innerJoin(
            ['gp_file_format' => ImageFileFormat::tableName()],
            'gp_file_format.file_id = file.id',
        );

        if (!empty($formats)) {
            $query->andWhere(['gp_file_format.format' => $formats]);
        }

        if ($this->colorMode === 'bw') {
            $query->andWhere(['gp_file_format.is_black_white' => 1]);
        } elseif ($this->colorMode === 'color') {
            $query->andWhere(['gp_file_format.is_black_white' => 0]);
        }

        return $query;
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
