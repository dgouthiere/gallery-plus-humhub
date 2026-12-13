<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\models\ContentTagAddition;
use Yii;

class GalleryImageTagAddition extends ContentTagAddition
{
    public static function tableName()
    {
        return 'gallery_plus_tag_addition';
    }

    public function rules()
    {
        return [
            [['tag_id'], 'integer'],
            [['category'], 'in', 'range' => ['genre', 'keyword']],
            [['description'], 'string', 'max' => 255],
            [['description'], 'trim'],
        ];
    }

    public function attributeLabels()
    {
        return [
            'category' => Yii::t('GalleryPlusModule.base', 'Catégorie'),
            'description' => Yii::t('GalleryPlusModule.base', 'Description courte'),
        ];
    }
}
