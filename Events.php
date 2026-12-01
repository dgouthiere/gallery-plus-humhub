<?php

namespace humhub\modules\gallery_plus;

use humhub\helpers\ControllerHelper;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\ui\menu\MenuLink;
use Yii;

class Events
{
    public static function onBeforeRequest($event)
    {
        $stream = Yii::$app->getModule('stream');

        if ($stream === null) {
            return;
        }

        $excludes = (array)$stream->streamExcludes;

        if (!in_array(Gallery::class, $excludes, true)) {
            $excludes[] = Gallery::class;
            $stream->streamExcludes = $excludes;
        }
    }

    public static function onSpaceMenuInit($event)
    {
        $menu = $event->sender;

        if ($menu->space === null || !$menu->space->moduleManager->isEnabled('gallery_plus')) {
            return;
        }

        $menu->addEntry(new MenuLink([
            'label' => Yii::t('GalleryPlusModule.base', 'Galeries'),
            'url' => $menu->space->createUrl('/gallery_plus/gallery'),
            'icon' => 'picture-o',
            'isActive' => ControllerHelper::isActivePath('gallery_plus'),
        ]));
    }
}
