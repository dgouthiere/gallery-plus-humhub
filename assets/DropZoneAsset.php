<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class DropZoneAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryViewAsset::class,
    ];

    public $css = [
        'css/gallery-dropzone.css',
    ];

    public $js = [
        'js/image-dropzone.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
