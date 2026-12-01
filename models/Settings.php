<?php

namespace humhub\modules\gallery_plus\models;

use Yii;
use yii\base\Model;

class Settings extends Model
{
    public $coverMaxSizeMb;

    public function rules()
    {
        return [
            [['coverMaxSizeMb'], 'required'],
            [['coverMaxSizeMb'], 'integer', 'min' => 1, 'max' => 500],
        ];
    }

    public function attributeLabels()
    {
        return [
            'coverMaxSizeMb' => Yii::t(
                'GalleryPlusModule.base',
                'Taille maximale des images de couverture (Mo)',
            ),
        ];
    }
}
