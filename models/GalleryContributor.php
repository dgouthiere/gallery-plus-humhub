<?php

namespace humhub\modules\gallery_plus\models;

use humhub\components\ActiveRecord;
use humhub\modules\user\models\User;

/**
 * A space member explicitly allowed to add photos to a gallery and manage the
 * photos they added there.
 *
 * @property int $id
 * @property int $gallery_id
 * @property int $user_id
 * @property int|null $created_by
 * @property string|null $created_at
 *
 * @property-read Gallery $gallery
 * @property-read User $user
 */
class GalleryContributor extends ActiveRecord
{
    public static function tableName()
    {
        return 'gallery_plus_gallery_contributor';
    }

    public function rules()
    {
        return [
            [['gallery_id', 'user_id'], 'required'],
            [['gallery_id', 'user_id', 'created_by'], 'integer'],
            [['created_at'], 'safe'],
        ];
    }

    public function getGallery()
    {
        return $this->hasOne(Gallery::class, ['id' => 'gallery_id']);
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public static function isContributor(int $galleryId, int $userId): bool
    {
        if ($galleryId <= 0 || $userId <= 0) {
            return false;
        }

        return static::find()
            ->where(['gallery_id' => $galleryId, 'user_id' => $userId])
            ->exists();
    }
}
