<?php

namespace humhub\modules\gallery_plus\models;

use Yii;
use yii\base\Model;

class Settings extends Model
{
    public $maxImagesPerGallery = 50;

    public $unlimitedGalleryImages = false;

    public $coverMaxSizeMb;

    public function rules()
    {
        return [
            [['maxImagesPerGallery'], 'required', 'when' => function ($model) {
                return !$model->unlimitedGalleryImages;
            }],
            [['maxImagesPerGallery'], 'integer', 'min' => 1, 'max' => 1000, 'when' => function ($model) {
                return !$model->unlimitedGalleryImages;
            }],
            [['unlimitedGalleryImages'], 'boolean'],
            [['coverMaxSizeMb'], 'required'],
            [['coverMaxSizeMb'], 'integer', 'min' => 1, 'max' => 500],
        ];
    }

    public function attributeLabels()
    {
        return [
            'maxImagesPerGallery' => Yii::t(
                'GalleryPlusModule.base',
                'Nombre maximum de photos par galerie',
            ),
            'unlimitedGalleryImages' => Yii::t('GalleryPlusModule.base', 'Illimité'),
            'coverMaxSizeMb' => Yii::t(
                'GalleryPlusModule.base',
                'Taille maximale des images (Mo)',
            ),
        ];
    }
}
