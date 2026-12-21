<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;

/**
 * Backward-compatible aggregate bundle. New code should register the focused
 * assets (GalleryBaseAsset, GalleryGridAsset, GalleryViewAsset,
 * GalleryFullscreenAsset) instead.
 */
class GalleryAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryViewAsset::class,
        GalleryFullscreenAsset::class,
        GalleryFiltersAsset::class,
        GalleryManageAsset::class,
        GalleryPublicationAsset::class,
    ];

    public $js = [];
}
