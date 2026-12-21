<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;

/**
 * Shared gallery styles, also used by stream wall entries without loading the
 * interactive gallery scripts.
 */
class GalleryStyleAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/gallery-heading.css',
        'css/gallery.css',
    ];

    public $js = [];
}
