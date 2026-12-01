<?php

namespace humhub\modules\gallery_plus;

use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\modules\content\components\ContentContainerModule;
use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;
use Yii;

class Module extends ContentContainerModule
{
    public function getContentContainerTypes()
    {
        return [Space::class];
    }

    public function getContentContainerName(ContentContainerActiveRecord $container)
    {
        return Yii::t('GalleryPlusModule.base', 'Galeries');
    }

    public function getContentContainerDescription(ContentContainerActiveRecord $container)
    {
        return Yii::t('GalleryPlusModule.base', 'Gérez les galeries de cet espace.');
    }

    public function getContainerPermissions($contentContainer = null)
    {
        return [
            new CreateGallery(['contentContainer' => $contentContainer]),
            new ManageAllGalleries(['contentContainer' => $contentContainer]),
        ];
    }
}
