<?php

namespace humhub\modules\gallery_plus\assets;

use humhub\components\assets\AssetBundle;
use yii\web\View;

class GalleryPublicationAsset extends AssetBundle
{
    public $sourcePath = '@gallery_plus/resources';

    public $depends = [
        GalleryBaseAsset::class,
    ];

    public $js = [
        'js/gallery-publication.js',
    ];

    public $jsOptions = [
        'position' => View::POS_END,
    ];
}
