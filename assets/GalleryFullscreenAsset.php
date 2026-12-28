<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryFullscreenAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryBaseAsset::class,
    ];

    public $css = [
        'css/gallery-fullscreen.css',
    ];

    public $js = [
        'js/gallery-fullscreen.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
