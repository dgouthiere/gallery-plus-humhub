<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/gallery.css',
    ];

    public $js = [
        'js/image-viewer.js',
        'js/image-grid.js',
        'js/image-dropzone.js',
        'js/gallery.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
