<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\gallery_plus\Module;
use Yii;
use yii\base\Model;

class SpaceSettings extends Model
{
    /** @var bool whether the drawing board is available in this space */
    public $boardEnabled = false;

    /** @var int maximum number of photos per gallery */
    public $maxImagesPerGallery = Module::DEFAULT_MAX_IMAGES;

    /** @var bool whether the gallery photo limit is disabled */
    public $unlimitedGalleryImages = false;

    /** @var int maximum image upload size in decimal megabytes */
    public $coverMaxSizeMb = Module::DEFAULT_COVER_MAX_SIZE_MB;

    public function rules()
    {
        return [
            [['boardEnabled', 'unlimitedGalleryImages'], 'boolean'],
            [['maxImagesPerGallery'], 'required', 'when' => function ($model) {
                return !$model->unlimitedGalleryImages;
            }],
            [['maxImagesPerGallery'], 'integer', 'min' => 1, 'max' => 1000, 'when' => function ($model) {
                return !$model->unlimitedGalleryImages;
            }],
            [['coverMaxSizeMb'], 'required'],
            [['coverMaxSizeMb'], 'integer', 'min' => 1, 'max' => 500],
        ];
    }

    public function attributeLabels()
    {
        return [
            'boardEnabled' => Yii::t(
                'GalleryPlusModule.base',
                'Activer la planche à dessin pour cet espace',
            ),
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
