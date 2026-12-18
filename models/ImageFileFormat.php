<?php

namespace humhub\modules\gallery_plus\models;

use humhub\components\ActiveRecord;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\components\ImageBlackWhiteDetector;
use humhub\modules\gallery_plus\components\ImageFormat;
use Yii;

/**
 * Cached format and color index for image files that are not GalleryImage
 * records (activity stream posts and comments).
 *
 * @property int $file_id
 * @property int|null $width
 * @property int|null $height
 * @property string|null $format
 * @property int $is_black_white
 * @property string|null $updated_at
 */
class ImageFileFormat extends ActiveRecord
{
    public static function tableName()
    {
        return 'gallery_plus_file_format';
    }

    public function rules()
    {
        return [
            [['file_id'], 'required'],
            [['file_id', 'width', 'height'], 'integer'],
            [['is_black_white'], 'boolean'],
            [['format'], 'string', 'max' => 16],
            [['updated_at'], 'safe'],
        ];
    }

    /**
     * Reads the stored image once and keeps its format index up to date.
     */
    public static function indexFile(File $file): ?self
    {
        $fileId = (int)$file->id;

        if ($fileId <= 0) {
            return null;
        }

        if (stripos((string)$file->mime_type, 'image/') !== 0) {
            return null;
        }

        if ($file->object_model === GalleryImage::class) {
            return null;
        }

        try {
            $content = $file->getStore()->getContent();
        } catch (\Throwable $e) {
            return null;
        }

        if (!is_string($content) || $content === '') {
            return null;
        }

        $detected = ImageFormat::detectFromContent($content);

        if ($detected['width'] === null || $detected['format'] === null) {
            return null;
        }

        try {
            $model = static::findOne(['file_id' => $fileId]);

            if ($model === null) {
                $model = new static(['file_id' => $fileId]);
            }

            $model->width = $detected['width'];
            $model->height = $detected['height'];
            $model->format = $detected['format'];
            $model->is_black_white = ImageBlackWhiteDetector::isBlackAndWhite($content) ? 1 : 0;
            $model->updated_at = date('Y-m-d H:i:s');

            if (!$model->save()) {
                Yii::error($model->getErrors(), 'gallery_plus');
                return null;
            }

            return $model;
        } catch (\Throwable $e) {
            Yii::error($e->getMessage(), 'gallery_plus');
            return null;
        }
    }
}
