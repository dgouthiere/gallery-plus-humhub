<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class BoardAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/vendor/cropper.min.css',
        'css/gallery-heading.css',
        'css/board.css',
        'css/board-overlay.css',
    ];

    public $js = [
        'js/vendor/fabric.min.js',
        'js/vendor/cropper.min.js',
        'js/board-editor.js',
        'js/board-overlay.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
