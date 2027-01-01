<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\assets\CoreBundleAsset;
use humhub\components\assets\AssetBundle;
use yii\jui\JuiAsset;
use yii\web\View;

class ProjectAdminAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $css = [
        'css/tag-admin.css',
    ];

    public $js = [
        'js/project-order.js',
    ];

    public $depends = [
        CoreBundleAsset::class,
        JuiAsset::class,
        GalleryConfirmAsset::class,
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
