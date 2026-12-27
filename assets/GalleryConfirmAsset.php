<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryConfirmAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/confirm.css',
    ];

    public $js = [
        'js/gallery-confirm.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
