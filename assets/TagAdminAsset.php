<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\assets\CoreBundleAsset;
use humhub\components\assets\AssetBundle;
use yii\web\View;

class TagAdminAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/tag-admin.css',
    ];

    public $js = [
        'js/tag-order.js',
        'js/tag-merge.js',
    ];

    public $depends = [
        CoreBundleAsset::class,
        SortableAsset::class,
        GalleryConfirmAsset::class,
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
