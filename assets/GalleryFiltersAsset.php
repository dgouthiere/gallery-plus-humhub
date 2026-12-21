<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryFiltersAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryGridAsset::class,
    ];

    public $js = [
        'js/gallery-filters.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
