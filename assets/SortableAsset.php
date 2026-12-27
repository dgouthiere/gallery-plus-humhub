<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class SortableAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $js = [
        'js/sortable.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
