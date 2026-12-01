<?php

namespace humhub\modules\gallery_plus\models;

use humhub\components\ActiveRecord;
use humhub\modules\file\models\File;
use Yii;

/**
 * @property int $id
 * @property int $gallery_id
 * @property int|null $file_id
 * @property int|null $width
 * @property int|null $height
 * @property int $sort_order
 * @property string|null $created_at
 * @property int|null $created_by
 * @property-read Gallery $gallery
 * @property-read File|null $file
 */
class GalleryImage extends ActiveRecord
{
    public static function tableName()
    {
        return 'gallery_plus_image';
    }

    public function rules()
    {
        return [
            [['gallery_id'], 'required'],
            [['gallery_id', 'file_id', 'width', 'height', 'sort_order', 'created_by'], 'integer'],
            [['created_at'], 'safe'],
        ];
    }

    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = $this->created_at ?: date('Y-m-d H:i:s');
            $this->created_by = $this->created_by ?: Yii::$app->user->id;
        }

        return parent::beforeSave($insert);
    }

    public function afterDelete()
    {
        if (!empty($this->file_id)) {
            $file = File::findOne(['id' => $this->file_id]);

            if ($file !== null) {
                $file->delete();
            }
        }

        parent::afterDelete();
    }

    public function getGallery()
    {
        return $this->hasOne(Gallery::class, ['id' => 'gallery_id']);
    }

    public function getFile()
    {
        return $this->hasOne(File::class, ['id' => 'file_id']);
    }

    public function getRatio(): float
    {
        $width = (int)$this->width;
        $height = (int)$this->height;

        return $width > 0 && $height > 0 ? $width / $height : 1.0;
    }

    public function getThumbUrl(int $width = 800): string
    {
        $gallery = $this->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        return $space !== null
            ? $space->createUrl('/gallery_plus/gallery/image', ['id' => $this->id, 'w' => $width])
            : '';
    }

    public function getFullUrl(): string
    {
        $gallery = $this->gallery;
        $space = $gallery !== null ? $gallery->getSpace() : null;

        return $space !== null
            ? $space->createUrl('/gallery_plus/gallery/image', ['id' => $this->id])
            : '';
    }
}
