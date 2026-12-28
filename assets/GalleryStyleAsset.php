<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;

/**
 * Shared gallery heading styles only, without pulling every gallery screen
 * stylesheet or interactive scripts.
 */
class GalleryStyleAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/gallery-heading.css',
    ];

    public $js = [];
}
