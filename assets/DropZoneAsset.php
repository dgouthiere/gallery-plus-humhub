<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class DropZoneAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $js = [
        'js/image-dropzone.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
