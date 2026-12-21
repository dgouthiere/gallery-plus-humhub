<?php

namespace humhub\modules\gallery_plus;

use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\modules\content\components\ContentContainerModule;
use humhub\modules\gallery_plus\models\GalleryImageTag;
use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;
use Yii;
use yii\helpers\StringHelper;

class Module extends ContentContainerModule
{
    public const DEFAULT_COVER_MAX_SIZE_MB = 10;

    public const DEFAULT_MAX_IMAGES = 50;

    public function getCoverMaxSizeMb(?Space $space = null): int
    {
        if ($space === null) {
            return self::DEFAULT_COVER_MAX_SIZE_MB;
        }

        $value = (int)$this->settings
            ->contentContainer($space)
            ->get('coverMaxSizeMb', self::DEFAULT_COVER_MAX_SIZE_MB);

        return $value > 0 ? $value : self::DEFAULT_COVER_MAX_SIZE_MB;
    }

    public function getMaxImagesPerGallerySetting(?Space $space = null): int
    {
        if ($space === null) {
            return self::DEFAULT_MAX_IMAGES;
        }

        $value = (int)$this->settings
            ->contentContainer($space)
            ->get('maxImagesPerGallery', self::DEFAULT_MAX_IMAGES);

        return $value > 0 ? $value : self::DEFAULT_MAX_IMAGES;
    }

    public function isGalleryImagesUnlimited(?Space $space = null): bool
    {
        if ($space === null) {
            return false;
        }

        return (bool)$this->settings
            ->contentContainer($space)
            ->get('unlimitedGalleryImages', false);
    }

    /**
     * @return int Maximum number of images per gallery, 0 for unlimited.
     */
    public function getMaxImagesPerGallery(?Space $space = null): int
    {
        return $this->isGalleryImagesUnlimited($space) ? 0 : $this->getMaxImagesPerGallerySetting($space);
    }

    public function getCoverMaxSizeBytes(?Space $space = null): int
    {
        $limit = $this->getCoverMaxSizeMb($space) * 1000 * 1000;

        $uploadLimit = StringHelper::convertIniSizeToBytes((string)ini_get('upload_max_filesize'));
        $postLimit = StringHelper::convertIniSizeToBytes((string)ini_get('post_max_size'));

        if ($uploadLimit > 0) {
            $limit = min($limit, $uploadLimit);
        }

        if ($postLimit > 0) {
            $limit = min($limit, $postLimit);
        }

        return (int)$limit;
    }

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

    public function getContentContainerConfigUrl(ContentContainerActiveRecord $container)
    {
        return $container->createUrl('/gallery_plus/space-config');
    }

    public function isBoardEnabled(ContentContainerActiveRecord $container): bool
    {
        return (bool)$this->settings
            ->contentContainer($container)
            ->get('boardEnabled', false);
    }

    public function enableContentContainer(ContentContainerActiveRecord $container)
    {
        parent::enableContentContainer($container);

        if ($container instanceof Space) {
            GalleryImageTag::seedDefaultGenres($container);
        }
    }

    public function getContainerPermissions($contentContainer = null)
    {
        return [
            new CreateGallery(['contentContainer' => $contentContainer]),
            new ManageAllGalleries(['contentContainer' => $contentContainer]),
        ];
    }
}
