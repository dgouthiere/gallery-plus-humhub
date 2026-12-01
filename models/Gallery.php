<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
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
 * @property int $is_published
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
    public const VISIBILITY_SPACE_OWNER = 0;
    public const VISIBILITY_MEMBERS = 1;
    public const VISIBILITY_PUBLIC = 2;

    public $autoAddToWall = false;
    public $autoFollow = false;
    public $silentContentCreation = true;

    /** @var \yii\web\UploadedFile|null */
    public $coverUpload;

    public $removeCover = false;

    protected $createPermission = CreateGallery::class;
    protected $managePermission = ManageAllGalleries::class;

    public static function tableName()
    {
        return 'gallery_plus_gallery';
    }

    public function rules()
    {
        return [
            [['title'], 'trim'],
            [['title'], 'required'],
            [['title'], 'string', 'max' => 255],
            [['description'], 'string'],
            [['cover_file_id', 'cover_width', 'cover_height', 'sort_order'], 'integer'],
            [['visibility'], 'integer'],
            [['visibility'], 'in', 'range' => array_keys(self::getVisibilityOptions())],
            [['is_published'], 'boolean'],
            [['removeCover'], 'boolean'],
            [['coverUpload'], 'file', 'skipOnEmpty' => true, 'extensions' => 'png, jpg, jpeg, webp, gif', 'maxSize' => 10 * 1024 * 1024],
        ];
    }

    public function attributeLabels()
    {
        return [
            'title' => Yii::t('GalleryPlusModule.base', 'Titre'),
            'description' => Yii::t('GalleryPlusModule.base', 'Description'),
            'coverUpload' => Yii::t('GalleryPlusModule.base', 'Image de couverture'),
            'is_published' => Yii::t('GalleryPlusModule.base', 'Publié'),
            'visibility' => Yii::t('GalleryPlusModule.base', 'Visibilité'),
        ];
    }

    public function getCoverFile()
    {
        return $this->hasOne(File::class, ['id' => 'cover_file_id']);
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
            self::VISIBILITY_SPACE_OWNER => Yii::t('GalleryPlusModule.base', 'Non visible'),
            self::VISIBILITY_MEMBERS => Yii::t('GalleryPlusModule.base', 'Membres de l\'espace'),
            self::VISIBILITY_PUBLIC => Yii::t('GalleryPlusModule.base', 'Public externe'),
        ];
    }

    public function getVisibilityLabel(): string
    {
        return self::getVisibilityOptions()[(int)$this->visibility] ?? '';
    }

    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = $this->created_at ?: date('Y-m-d H:i:s');
            $this->created_by = $this->created_by ?: Yii::$app->user->id;
        }

        $this->updated_at = date('Y-m-d H:i:s');
        $this->updated_by = Yii::$app->user->id;

        $this->content->state = $this->is_published
            ? Content::STATE_PUBLISHED
            : Content::STATE_DRAFT;

        $this->content->visibility = $this->getContentVisibility();

        return parent::beforeSave($insert);
    }

    public function afterDelete()
    {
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
        switch ((int)$this->visibility) {
            case self::VISIBILITY_SPACE_OWNER:
                return Content::VISIBILITY_OWNER;
            case self::VISIBILITY_PUBLIC:
                return Content::VISIBILITY_PUBLIC;
            default:
                return Content::VISIBILITY_PRIVATE;
        }
    }

    public function canView($user = null): bool
    {
        $user = UserHelper::getUserByParam($user);
        $space = $this->getSpace();

        if ((int)$this->visibility === self::VISIBILITY_SPACE_OWNER) {
            return $space !== null && $user !== null && $space->isAdmin($user);
        }

        if (!$this->is_published) {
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
