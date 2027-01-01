<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\assets\CoreBundleAsset;
use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryConfirmAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        CoreBundleAsset::class,
    ];

    public $js = [
        'js/gallery-confirm.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
