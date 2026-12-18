<?php

namespace humhub\modules\gallery_plus;

use humhub\helpers\ControllerHelper;
use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\components\GalleryPlusStreamFilter;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\gallery_plus\models\ImageFileFormat;
use humhub\modules\ui\menu\MenuLink;
use Yii;

class Events
{
    public static function onFileAfterNewStoredFile($event)
    {
        $file = $event->sender;

        if ($file instanceof File) {
            ImageFileFormat::indexFile($file);
        }
    }

    public static function onBeforeRequest($event)
    {
        $stream = Yii::$app->getModule('stream');

        if ($stream === null) {
            return;
        }

        $ignore = (array)$stream->streamSuppressQueryIgnore;

        foreach ([Gallery::class, GalleryImage::class] as $contentClass) {
            if (!in_array($contentClass, $ignore, true)) {
                $ignore[] = $contentClass;
            }
        }

        $stream->streamSuppressQueryIgnore = $ignore;
    }

    public static function onStreamQueryBeforeFilter($event)
    {
        $event->sender->addFilterHandler(new GalleryPlusStreamFilter());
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
            'isActive' => ControllerHelper::isActivePath('gallery_plus')
                && !ControllerHelper::isActivePath('gallery_plus', 'gallery', 'all-images'),
        ]));

        $menu->addEntry(new MenuLink([
            'label' => Yii::t('GalleryPlusModule.base', 'Photos'),
            'url' => $menu->space->createUrl('/gallery_plus/gallery/all-images'),
            'icon' => 'camera',
            'isActive' => ControllerHelper::isActivePath('gallery_plus', 'gallery', 'all-images'),
        ]));
    }
}
