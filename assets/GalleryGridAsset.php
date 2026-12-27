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

    public $js = [
        'js/image-grid.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
