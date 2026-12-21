<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;

/**
 * Styles for gallery and image entries rendered in the activity stream.
 */
class GalleryWallAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/gallery-wall.css',
    ];

    public $js = [];
}
