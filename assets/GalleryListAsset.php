<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;

/**
 * Styles for the galleries index list/grid cards only.
 */
class GalleryListAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryFiltersAsset::class,
    ];

    public $css = [
        'css/gallery-list.css',
    ];

    public $js = [];
}
