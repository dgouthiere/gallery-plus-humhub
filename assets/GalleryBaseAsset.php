<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\assets\CoreBundleAsset;
use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryBaseAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        CoreBundleAsset::class,
        GalleryStyleAsset::class,
        GalleryConfirmAsset::class,
    ];

    public $css = [
        'css/gallery-forms.css',
        'css/gallery-confirm-image.css',
        'css/gallery-manage.css',
    ];

    public $js = [
        'js/gallery-core.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
