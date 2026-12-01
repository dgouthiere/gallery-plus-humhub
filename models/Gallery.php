<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\Module;
use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;
use humhub\modules\user\helpers\UserHelper;
use humhub\modules\user\models\User;
use Yii;

/**
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property int|null $cover_file_id
 * @property int|null $cover_width
 * @property int|null $cover_height
 * @property int $visibility
 * @property int $sort_order
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property File|null $coverFile
 * @property User|null $creator
 */
class Gallery extends ContentActiveRecord
{
    public const VISIBILITY_DRAFT = 0;
    public const VISIBILITY_MEMBERS = 1;
    public const VISIBILITY_PUBLIC = 2;

    public $autoAddToWall = false;
    public $autoFollow = false;
    public $silentContentCreation = true;
    protected $streamChannel = null;

    /** @var \yii\web\UploadedFile|null */
    public $coverUpload;

    /** @var \yii\web\UploadedFile[] */
    public $imageUploads = [];

    public $removeCover = false;

    /** @var int[] */
    public $removeImages = [];

    /** @var string|array Ordered existing:<id> / new:<index> image tokens */
    public $imageOrder = [];

    protected $createPermission = CreateGallery::class;
    protected $managePermission = ManageAllGalleries::class;

    public static function tableName()
    {
        return 'gallery_plus_gallery';
    }

    public function rules()
    {
        $module = Yii::$app->getModule('gallery_plus');
        $coverMaxSize = $module instanceof Module
            ? $module->getCoverMaxSizeBytes()
            : Module::DEFAULT_COVER_MAX_SIZE_MB * 1000 * 1000;
        $maxImages = $module instanceof Module
            ? $module->getMaxImagesPerGallery()
            : Module::DEFAULT_MAX_IMAGES;

        $imageUploadRule = [
            ['imageUploads'],
            'file',
            'skipOnEmpty' => true,
            'extensions' => 'png, jpg, jpeg, webp, gif',
            'maxSize' => $coverMaxSize,
        ];

        if ($maxImages > 0) {
            $imageUploadRule['maxFiles'] = $maxImages;
        }

        return [
            [['title'], 'trim'],
            [['title'], 'required'],
            [['title'], 'string', 'max' => 255],
            [['description'], 'string'],
            [['cover_file_id', 'cover_width', 'cover_height', 'sort_order'], 'integer'],
            [['visibility'], 'integer'],
            [['visibility'], 'in', 'range' => array_keys(self::getVisibilityOptions())],
            [['removeCover'], 'boolean'],
            [['removeImages'], 'safe'],
            [['imageOrder'], 'safe'],
            [['coverUpload'], 'file', 'skipOnEmpty' => true, 'extensions' => 'png, jpg, jpeg, webp, gif', 'maxSize' => $coverMaxSize],
            $imageUploadRule,
            [['imageUploads'], 'validateImageCount', 'skipOnEmpty' => false],
        ];
    }

    public function validateImageCount($attribute, $params)
    {
        $module = Yii::$app->getModule('gallery_plus');
        $max = $module instanceof Module ? $module->getMaxImagesPerGallery() : Module::DEFAULT_MAX_IMAGES;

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

        if (($existing - $removed + $new) > $max) {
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
            'coverUpload' => Yii::t('GalleryPlusModule.base', 'Image de couverture'),
            'imageUploads' => Yii::t('GalleryPlusModule.base', 'Images de la galerie'),
            'visibility' => Yii::t('GalleryPlusModule.base', 'Visibilité'),
        ];
    }

    public function getCoverFile()
    {
        return $this->hasOne(File::class, ['id' => 'cover_file_id']);
    }

    public function getImages()
    {
        return $this->hasMany(GalleryImage::class, ['gallery_id' => 'id'])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    public function getCreator()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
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

    public function getVisibilityLabel(): string
    {
        return self::getVisibilityShortOptions()[(int)$this->visibility] ?? '';
    }

    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = $this->created_at ?: date('Y-m-d H:i:s');
            $this->created_by = $this->created_by ?: Yii::$app->user->id;
        }

        $this->updated_at = date('Y-m-d H:i:s');
        $this->updated_by = Yii::$app->user->id;

        $this->content->state = (int)$this->visibility === self::VISIBILITY_DRAFT
            ? Content::STATE_DRAFT
            : Content::STATE_PUBLISHED;

        $this->content->visibility = $this->getContentVisibility();

        return parent::beforeSave($insert);
    }

    public function afterDelete()
    {
        foreach (GalleryImage::find()->where(['gallery_id' => $this->id])->all() as $image) {
            $image->delete();
        }

        if (!empty($this->cover_file_id)) {
            $file = File::findOne(['id' => $this->cover_file_id]);
            if ($file !== null) {
                $file->delete();
            }
        }

        parent::afterDelete();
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
                || $space->isAdmin($user)
                || $this->canManageAllGalleries($user);
        }

        return $this->content->canView($user);
    }

    public function canEdit($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        if ($space === null || $user === null || !$this->canView($user)) {
            return false;
        }

        if ($space->isAdmin($user) || $this->canManageAllGalleries($user)) {
            return true;
        }

        if ((int)$this->created_by === (int)$user->id) {
            return $space->getPermissionManager($user)->can(new CreateGallery());
        }

        return false;
    }

    public function canDelete($user = null): bool
    {
        return $this->canEdit($user);
    }

    public function canManageAllGalleries($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        return $space !== null
            && $user !== null
            && $space->getPermissionManager($user)->can(new ManageAllGalleries());
    }

    public function getSpace(): ?Space
    {
        $container = $this->content->container;

        return $container instanceof Space ? $container : null;
    }

    public function getCoverUrl(): string
    {
        return $this->getCoverThumbUrl();
    }

    public function getCoverThumbUrl(int $width = 1200): string
    {
        $space = $this->getSpace();

        return $space !== null
            ? $space->createUrl('/gallery_plus/gallery/cover', ['id' => $this->id, 'w' => $width])
            : '';
    }

    public function getCoverFullUrl(): string
    {
        $space = $this->getSpace();

        return $space !== null
            ? $space->createUrl('/gallery_plus/gallery/cover', ['id' => $this->id])
            : '';
    }

    public function getCoverRatio(): float
    {
        $width = (int)$this->cover_width;
        $height = (int)$this->cover_height;

        if ($width <= 0 || $height <= 0) {
            return 1.0;
        }

        return $width / $height;
    }
}
