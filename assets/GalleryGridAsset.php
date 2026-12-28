<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryGridAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryBaseAsset::class,
        SortableAsset::class,
    ];

    public $css = [
        'css/gallery-layout.css',
        'css/gallery-grid.css',
    ];

    public $js = [
        'js/image-grid.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
