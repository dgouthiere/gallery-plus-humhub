<?php

namespace humhub\modules\gallery_plus\assets;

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
        JuiAsset::class,
        GalleryConfirmAsset::class,
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
