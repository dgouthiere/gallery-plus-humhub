<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\assets\CoreBundleAsset;
use humhub\components\assets\AssetBundle;
use yii\web\View;

class SortableAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        CoreBundleAsset::class,
    ];

    public $js = [
        'js/sortable.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
