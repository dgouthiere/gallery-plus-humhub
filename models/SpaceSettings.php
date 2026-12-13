<?php

namespace humhub\modules\gallery_plus\models;

use Yii;
use yii\base\Model;

class SpaceSettings extends Model
{
    /** @var bool whether the drawing board is available in this space */
    public $boardEnabled = false;

    public function rules()
    {
        return [
            [['boardEnabled'], 'boolean'],
        ];
    }

    public function attributeLabels()
    {
        return [
            'boardEnabled' => Yii::t(
                'GalleryPlusModule.base',
                'Activer la planche à dessin pour cet espace',
            ),
        ];
    }
}
