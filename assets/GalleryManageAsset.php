<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryManageAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryBaseAsset::class,
    ];

    public $js = [
        'js/gallery-manage.js',
        'js/gallery-autosave.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
