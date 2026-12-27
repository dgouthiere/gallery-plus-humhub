<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryBaseAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryStyleAsset::class,
        GalleryConfirmAsset::class,
    ];

    public $js = [
        'js/gallery-core.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
