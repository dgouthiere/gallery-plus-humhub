<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryViewAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryGridAsset::class,
        GalleryManageAsset::class,
    ];

    public $css = [
        'css/gallery-viewer.css',
    ];

    public $js = [
        'js/image-viewer.js',
        'js/image-selection.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
