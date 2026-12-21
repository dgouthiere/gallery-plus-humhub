<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\components\ImageVariant;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\gallery_plus\widgets\GalleryWallEntry;
use humhub\modules\space\models\Space;
use humhub\modules\user\helpers\UserHelper;
use humhub\modules\user\models\User;
use Yii;
use yii\db\Query;

/**
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property int|null $cover_image_id
 * @property int $visibility
 * @property int $publication_visibility
 * @property int $publish_to_stream
 * @property string|null $board_layout
 * @property int $sort_order
 * @property int|null $project_id
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read GalleryImage|null $coverImage
 * @property-read User|null $creator
 * @property-read User|null $lastEditor
 */
class Gallery extends ContentActiveRecord
{
    public const VISIBILITY_DRAFT = 0;
    public const VISIBILITY_MEMBERS = 1;
    public const VISIBILITY_PUBLIC = 2;
    public const BOARD_LAYOUT_MAX_BYTES = 5000000;

    public $wallEntryClass = GalleryWallEntry::class;
    public $autoAddToWall = false;
    public $autoFollow = false;
    public $silentContentCreation = true;
    protected $streamChannel = null;

    /** @var \yii\web\UploadedFile[] */
    public $imageUploads = [];

    /** @var int|string|null author of the images uploaded in this form */
    public $authorId;

    /** @var int|string|null gallery creator selected by an administrator */
    public $creatorId;

    /** @var int[] */
    public $removeImages = [];

    /** @var string|array Ordered existing:<id> / new:<index> image tokens */
    public $imageOrder = [];

    /** @var string|null existing:<id> or new:<index> cover selection */
    public $coverToken;

    /** @var bool whether the current save operation publishes the gallery to the stream */
    private bool $_publishStreamOnSave = false;

    /** @var string|null stream sort date before the current save, restored for simple edits */
    private ?string $_previousStreamSortDate = null;

    protected $createPermission = CreateGallery::class;
    protected $managePermission = ManageAllGalleries::class;

    public function init()
    {
        parent::init();

        if ($this->isNewRecord && $this->publish_to_stream === null) {
            $this->publish_to_stream = 1;
        }

        if ($this->isNewRecord && $this->publication_visibility === null) {
            $this->publication_visibility = self::VISIBILITY_MEMBERS;
        }
    }

    public static function tableName()
    {
        return 'gallery_plus_gallery';
    }

    public function rules()
    {
        $module = Yii::$app->getModule('gallery_plus');
        $space = $this->getSpace();
        $imageMaxSize = $module instanceof Module
            ? $module->getCoverMaxSizeBytes($space)
            : Module::DEFAULT_COVER_MAX_SIZE_MB * 1000 * 1000;
        $maxImages = $module instanceof Module
            ? $module->getMaxImagesPerGallery($space)
            : Module::DEFAULT_MAX_IMAGES;

        $imageUploadRule = [
            ['imageUploads'],
            'file',
            'skipOnEmpty' => true,
            'extensions' => 'png, jpg, jpeg, webp, gif',
            'maxSize' => $imageMaxSize,
            'tooBig' => Yii::t(
                'GalleryPlusModule.base',
                'Le fichier « {file} » dépasse la limite de {formattedLimit}.',
            ),
        ];

        if ($maxImages > 0) {
            $imageUploadRule['maxFiles'] = $maxImages;
        }

        return [
            [['title'], 'trim'],
            [['title'], 'required'],
            [['title'], 'string', 'max' => 255],
            [['description'], 'string'],
            [['cover_image_id', 'sort_order', 'project_id'], 'integer'],
            [['project_id'], 'validateProject'],
            [['visibility'], 'integer'],
            [['publication_visibility'], 'integer'],
            [['publish_to_stream'], 'boolean'],
            [['visibility'], 'in', 'range' => array_keys(self::getVisibilityOptions())],
            [['publication_visibility'], 'in', 'range' => array_keys(self::getPublicationVisibilityOptions())],
            [['removeImages'], 'safe'],
            [['imageOrder'], 'safe'],
            [['coverToken'], 'safe'],
            [['authorId'], 'integer'],
            [['creatorId'], 'integer'],
            $imageUploadRule,
            [['imageUploads'], 'validateImageCount', 'skipOnEmpty' => false],
        ];
    }

    public function validateProject($attribute, $params)
    {
        $value = $this->$attribute;

        if ($value === null || $value === '' || (int)$value <= 0) {
            $this->$attribute = null;

            return;
        }

        $space = $this->getSpace();

        if ($space === null) {
            $this->addError(
                $attribute,
                Yii::t('GalleryPlusModule.base', 'Le projet sélectionné est invalide.'),
            );

            return;
        }

        $project = GalleryProject::find()
            ->where([
                'id' => (int)$value,
                'contentcontainer_id' => GalleryProject::contentContainerId($space),
            ])
            ->one();

        if ($project === null) {
            $this->addError(
                $attribute,
                Yii::t('GalleryPlusModule.base', 'Le projet sélectionné est invalide.'),
            );

            return;
        }

        if ($this->isNewRecord && !$project->isActive()) {
            $this->addError(
                $attribute,
                Yii::t('GalleryPlusModule.base', 'Le projet sélectionné est supprimé.'),
            );

            return;
        }

        $this->$attribute = (int)$project->id;
    }

    public function validateImageCount($attribute, $params)
    {
        $module = Yii::$app->getModule('gallery_plus');
        $space = $this->getSpace();
        $max = $module instanceof Module ? $module->getMaxImagesPerGallery($space) : Module::DEFAULT_MAX_IMAGES;

        if ($max <= 0) {
            return;
        }

        $existing = $this->isNewRecord
            ? 0
            : (int)GalleryImage::find()->where(['gallery_id' => $this->id])->count();

        $removed = 0;

        if (!$this->isNewRecord && !empty($this->removeImages)) {
            $removed = (int)GalleryImage::find()->where([
                'gallery_id' => $this->id,
                'id' => array_map('intval', (array)$this->removeImages),
            ])->count();
        }

        $new = count((array)$this->imageUploads);
        $current = $existing - $removed;

        // Existing galleries may already exceed the limit after importing their
        // former cover as an image. Allow them to be edited, but block new uploads.
        if ($current > $max) {
            if ($new > 0) {
                $this->addError(
                    $attribute,
                    Yii::t('GalleryPlusModule.base', 'Cette galerie ne peut pas contenir plus de {max} photos.', [
                        'max' => $max,
                    ]),
                );
            }

            return;
        }

        if (($current + $new) > $max) {
            $this->addError(
                $attribute,
                Yii::t('GalleryPlusModule.base', 'Cette galerie ne peut pas contenir plus de {max} photos.', [
                    'max' => $max,
                ]),
            );
        }
    }

    public function attributeLabels()
    {
        return [
            'title' => Yii::t('GalleryPlusModule.base', 'Titre'),
            'description' => Yii::t('GalleryPlusModule.base', 'Description'),
            'cover_image_id' => Yii::t('GalleryPlusModule.base', 'Image de couverture'),
            'imageUploads' => Yii::t('GalleryPlusModule.base', 'Images de la galerie'),
            'creatorId' => Yii::t('GalleryPlusModule.base', 'Créateur de la galerie'),
            'visibility' => Yii::t('GalleryPlusModule.base', 'Visibilité'),
            'publish_to_stream' => Yii::t(
                'GalleryPlusModule.base',
                'Publier cette galerie et ses nouvelles images dans le fil de l’espace',
            ),
        ];
    }

    public function getImages()
    {
        return $this->hasMany(GalleryImage::class, ['gallery_id' => 'id'])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    /**
     * SHA1 hashes of the images already stored in this gallery.
     *
     * @param int[] $excludeImageIds
     * @return string[]
     */
    public function getImageHashes(array $excludeImageIds = []): array
    {
        if ($this->isNewRecord) {
            return [];
        }

        $excludeImageIds = array_values(array_unique(array_filter(array_map(
            'intval',
            $excludeImageIds,
        ))));

        $query = (new Query())
            ->select('f.hash_sha1')
            ->from(['gi' => GalleryImage::tableName()])
            ->innerJoin(['f' => File::tableName()], 'f.id = gi.file_id')
            ->where(['gi.gallery_id' => $this->id])
            ->andWhere(['not', ['f.hash_sha1' => null]]);

        if (!empty($excludeImageIds)) {
            $query->andWhere(['not in', 'gi.id', $excludeImageIds]);
        }

        $hashes = $query->column();

        $result = [];

        foreach ($hashes as $hash) {
            $hash = strtolower(trim((string)$hash));

            if ($hash !== '') {
                $result[] = $hash;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @return array<int, string> Space members who can be selected as image author
     */
    public function getAuthorOptions(): array
    {
        $space = $this->getSpace();

        if ($space === null) {
            return [];
        }

        $options = [];

        foreach ($space->getMembershipUser()->all() as $member) {
            if ((int)$member->status === User::STATUS_ENABLED) {
                $options[(int)$member->id] = $member->displayName;
            }
        }

        return $options;
    }

    public function getDepositorIds(): array
    {
        return array_map('intval', GalleryImage::find()
            ->select('created_by')
            ->where(['gallery_id' => $this->id])
            ->andWhere(['not', ['created_by' => null]])
            ->distinct()
            ->column());
    }

    public function getCoverImage()
    {
        return $this->hasOne(GalleryImage::class, ['id' => 'cover_image_id']);
    }

    /**
     * Returns the designated cover image, falling back to the first image.
     */
    public function getDisplayedCoverImage(): ?GalleryImage
    {
        $cover = $this->coverImage;

        if ($cover !== null && (int)$cover->gallery_id === (int)$this->id) {
            return $cover;
        }

        return $this->getImages()->one();
    }

    /**
     * Select the cover image. If the preferred image is invalid, keep the
     * current cover when possible, otherwise fall back to the first image.
     */
    public function setCoverImage(?int $preferredImageId): void
    {
        $coverId = $preferredImageId !== null && $preferredImageId > 0
            ? (int)$preferredImageId
            : null;

        if ($coverId !== null) {
            $exists = GalleryImage::find()
                ->where(['id' => $coverId, 'gallery_id' => $this->id])
                ->exists();

            if (!$exists) {
                $coverId = null;
            }
        }

        if ($coverId === null) {
            $current = (int)$this->cover_image_id;

            if ($current > 0) {
                $exists = GalleryImage::find()
                    ->where(['id' => $current, 'gallery_id' => $this->id])
                    ->exists();

                if ($exists) {
                    return;
                }
            }

            $coverId = (int)GalleryImage::find()
                ->where(['gallery_id' => $this->id])
                ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])
                ->select('id')
                ->scalar();

            if ($coverId <= 0) {
                $coverId = null;
            }
        }

        if ((int)$this->cover_image_id !== (int)$coverId) {
            $this->updateAttributes(['cover_image_id' => $coverId]);
            $this->cover_image_id = $coverId;
        }
    }

    /**
     * Persist the submitted image order. IDs not belonging to the gallery are
     * ignored, and images omitted from the submitted order stay at the end.
     *
     * @param array<int, int|string> $ids
     */
    public function reorderImages(array $ids): void
    {
        $allowedIds = array_map('intval', GalleryImage::find()
            ->where(['gallery_id' => $this->id])
            ->select('id')
            ->column());

        if (empty($allowedIds)) {
            return;
        }

        $allowed = array_fill_keys($allowedIds, true);
        $seen = [];
        $position = 0;

        foreach ($ids as $id) {
            $id = (int)$id;

            if (!isset($allowed[$id]) || isset($seen[$id])) {
                continue;
            }

            GalleryImage::updateAll(
                ['sort_order' => $position],
                ['id' => $id, 'gallery_id' => $this->id],
            );

            $seen[$id] = true;
            $position++;
        }

        foreach ($allowedIds as $id) {
            if (isset($seen[$id])) {
                continue;
            }

            GalleryImage::updateAll(
                ['sort_order' => $position],
                ['id' => $id, 'gallery_id' => $this->id],
            );

            $position++;
        }
    }

    public function getCreator()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }

    public function getLastEditor()
    {
        return $this->hasOne(User::class, ['id' => 'updated_by']);
    }

    public function getContentName()
    {
        return Yii::t('GalleryPlusModule.base', 'Galerie');
    }

    public function getContentDescription()
    {
        return $this->description;
    }

    public function getIcon()
    {
        return 'picture-o';
    }

    public static function getVisibilityOptions(): array
    {
        return [
            self::VISIBILITY_DRAFT => Yii::t('GalleryPlusModule.base', 'Brouillon (créateur et administrateurs)'),
            self::VISIBILITY_MEMBERS => Yii::t('GalleryPlusModule.base', 'Visible par les membres de l’espace'),
            self::VISIBILITY_PUBLIC => Yii::t('GalleryPlusModule.base', 'Visible par le public externe'),
        ];
    }

    public static function getVisibilityShortOptions(): array
    {
        return [
            self::VISIBILITY_DRAFT => Yii::t('GalleryPlusModule.base', 'Brouillon'),
            self::VISIBILITY_MEMBERS => Yii::t('GalleryPlusModule.base', 'Membres'),
            self::VISIBILITY_PUBLIC => Yii::t('GalleryPlusModule.base', 'Public'),
        ];
    }

    public static function getPublicationVisibilityOptions(): array
    {
        return [
            self::VISIBILITY_MEMBERS => Yii::t('GalleryPlusModule.base', 'Membres de l’espace uniquement'),
            self::VISIBILITY_PUBLIC => Yii::t('GalleryPlusModule.base', 'Membre de l’espace et public externe'),
        ];
    }

    public function getVisibilityLabel(): string
    {
        return self::getVisibilityShortOptions()[(int)$this->visibility] ?? '';
    }

    public function isPublished(): bool
    {
        return (int)$this->visibility !== self::VISIBILITY_DRAFT;
    }

    public function getPublicationTargetVisibility(): int
    {
        $visibility = (int)$this->visibility;

        if (in_array($visibility, [self::VISIBILITY_MEMBERS, self::VISIBILITY_PUBLIC], true)) {
            return $visibility;
        }

        $target = (int)$this->publication_visibility;

        return in_array($target, [self::VISIBILITY_MEMBERS, self::VISIBILITY_PUBLIC], true)
            ? $target
            : self::VISIBILITY_MEMBERS;
    }

    public function beforeSave($insert)
    {
        $this->project_id = $this->project_id !== null && (int)$this->project_id > 0
            ? (int)$this->project_id
            : null;

        // A title is always stored as a single-line value.
        $this->title = trim(preg_replace('/\s+/u', ' ', (string)$this->title));

        if ($insert) {
            $this->created_at = $this->created_at ?: date('Y-m-d H:i:s');
            $this->created_by = $this->created_by ?: Yii::$app->user->id;
        }

        $this->updated_at = date('Y-m-d H:i:s');
        $this->updated_by = Yii::$app->user->id;

        $isDraft = (int)$this->visibility === self::VISIBILITY_DRAFT;
        $wasDraft = $insert || (int)$this->getOldAttribute('visibility') === self::VISIBILITY_DRAFT;

        $publishedVisibility = (int)$this->visibility;

        if (in_array($publishedVisibility, [self::VISIBILITY_MEMBERS, self::VISIBILITY_PUBLIC], true)) {
            $this->publication_visibility = $publishedVisibility;
        } elseif (!in_array((int)$this->publication_visibility, [self::VISIBILITY_MEMBERS, self::VISIBILITY_PUBLIC], true)) {
            $this->publication_visibility = self::VISIBILITY_MEMBERS;
        }

        // A gallery is announced once, when it is created outside draft or when it
        // leaves the draft state. Simple edits never create a new stream entry.
        $this->_publishStreamOnSave = (bool)$this->publish_to_stream && !$isDraft && $wasDraft;
        $this->_previousStreamSortDate = $this->content->stream_sort_date;

        if ($this->_publishStreamOnSave) {
            $this->streamChannel = 'default';
        } elseif ($insert) {
            $this->streamChannel = null;
        } else {
            // Keep the existing stream state: disabling the option must not remove
            // entries that were already published.
            $this->streamChannel = $this->content->stream_channel;
        }

        $this->content->state = $isDraft
            ? Content::STATE_DRAFT
            : Content::STATE_PUBLISHED;

        $this->content->visibility = $this->getContentVisibility();

        return parent::beforeSave($insert);
    }

    public function afterDelete()
    {
        GalleryContributor::deleteAll(['gallery_id' => $this->id]);

        foreach (GalleryImage::find()->where(['gallery_id' => $this->id])->all() as $image) {
            $image->delete();
        }

        parent::afterDelete();
    }

    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);

        // Content::beforeSave() always refreshes stream_sort_date. Restore it for
        // edits that are not a publication event so the entry does not jump back
        // to the top of the stream.
        if (!$insert && !$this->_publishStreamOnSave && $this->_previousStreamSortDate !== null) {
            $this->content->stream_sort_date = $this->_previousStreamSortDate;
            $this->content->updateAttributes(['stream_sort_date' => $this->_previousStreamSortDate]);
        }

        $this->_publishStreamOnSave = false;
        $this->_previousStreamSortDate = null;

        if (!$insert) {
            $this->syncImageContentSettings();
        }
    }

    public function afterSoftDelete()
    {
        parent::afterSoftDelete();

        $this->syncImageContentSettings(Content::STATE_DELETED);
    }

    public function afterStateChange(?int $newState, ?int $previousState): void
    {
        parent::afterStateChange($newState, $previousState);

        $this->syncImageContentSettings($newState);
    }

    /**
     * Keep image Content records aligned with the gallery visibility and state.
     */
    protected function syncImageContentSettings(?int $state = null): void
    {
        $imageIds = GalleryImage::find()
            ->where(['gallery_id' => $this->id])
            ->select('id')
            ->column();

        if (empty($imageIds)) {
            return;
        }

        Content::updateAll([
            'contentcontainer_id' => $this->content->contentcontainer_id,
            'visibility' => $this->content->visibility,
            'state' => $state ?? $this->content->state,
        ], [
            'object_model' => GalleryImage::class,
            'object_id' => array_map('intval', $imageIds),
        ]);
    }

    public function getContentVisibility(): int
    {
        return (int)$this->visibility === self::VISIBILITY_PUBLIC
            ? Content::VISIBILITY_PUBLIC
            : Content::VISIBILITY_PRIVATE;
    }

    public function canView($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        if ((int)$this->visibility === self::VISIBILITY_DRAFT) {
            if ($space === null || $user === null) {
                return false;
            }

            return (int)$this->created_by === (int)$user->id
                || $user->isSystemAdmin()
                || $space->isAdmin($user)
                || $this->canManageAllGalleries($user);
        }

        return $this->content->canView($user);
    }

    /**
     * Operational editing: organise the gallery, use the board and view drafts.
     * This intentionally does not grant content ownership.
     */
    public function canEdit($user = null): bool
    {
        return $this->canOperate($user);
    }

    public function canOperate($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        if ($space === null || $user === null) {
            return false;
        }

        // Do not call canView() here: for unpublished content, Content::canView()
        // delegates to canEdit(), which would recurse back into canOperate().
        return $this->canManageContent($user);
    }

    /**
     * Content ownership and administration: title, description, tags,
     * publication, contributors and deletion.
     */
    public function canManageContent($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        if ($space === null || $user === null) {
            return false;
        }

        if ($this->isOwner($user)) {
            return true;
        }

        return $user->isSystemAdmin()
            || $space->isAdmin($user)
            || $this->canManageAllGalleries($user);
    }

    public function isOwner($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        return $space !== null
            && $user !== null
            && (int)$this->created_by === (int)$user->id;
    }

    public function isContributor($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);

        if ($user === null || $this->isNewRecord) {
            return false;
        }

        return GalleryContributor::isContributor((int)$this->id, (int)$user->id);
    }

    public function canPublish($user = null): bool
    {
        return $this->canManageContent($user);
    }

    public function canDelete($user = null): bool
    {
        return $this->canManageContent($user);
    }

    public function canContribute($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        if ($space === null || $user === null) {
            return false;
        }

        if ($this->canManageContent($user)) {
            return true;
        }

        $membership = $space->getMembership((int)$user->id);

        return $membership !== null
            && $membership->isMember()
            && $this->isContributor($user);
    }

    public function canManageAllGalleries($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        return $space !== null
            && $user !== null
            && $space->getPermissionManager($user)->can(new ManageAllGalleries());
    }

    public function canManageUploadAuthor($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        if ($space === null || $user === null) {
            return false;
        }

        if ($this->isNewRecord) {
            return $space->getPermissionManager($user)->can(new CreateGallery());
        }

        return $this->canManageContent($user);
    }

    public function getSpace(): ?Space
    {
        $container = $this->content->container;

        return $container instanceof Space ? $container : null;
    }

    public function getProject()
    {
        return $this->hasOne(GalleryProject::class, ['id' => 'project_id']);
    }

    public function getUrl(bool $scheme = false): string
    {
        $space = $this->getSpace();

        return $space !== null
            ? $space->createUrl('/gallery_plus/gallery/view', ['id' => $this->id], $scheme)
            : '';
    }

    public function getCoverUrl(): string
    {
        return $this->getCoverThumbUrl();
    }

    public function getCoverThumbUrl(int $width = ImageVariant::WIDTH_CARD): string
    {
        $cover = $this->getDisplayedCoverImage();

        return $cover !== null ? $cover->getThumbUrl($width, $this) : '';
    }

    public function getCoverFullUrl(): string
    {
        $cover = $this->getDisplayedCoverImage();

        return $cover !== null ? $cover->getFullUrl($this) : '';
    }

    public function getCoverRatio(): float
    {
        $cover = $this->getDisplayedCoverImage();

        return $cover !== null ? $cover->getRatio() : 1.0;
    }
}
