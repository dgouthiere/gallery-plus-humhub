<?php

namespace humhub\modules\gallery_plus;

use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\modules\content\components\ContentContainerModule;
use humhub\modules\gallery_plus\permissions\ContributeGallery;
use humhub\modules\gallery_plus\permissions\CreateGallery;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;
use Yii;
use yii\helpers\StringHelper;
use yii\helpers\Url;

class Module extends ContentContainerModule
{
    public const DEFAULT_COVER_MAX_SIZE_MB = 10;

    public const DEFAULT_MAX_IMAGES = 50;

    public function getConfigUrl()
    {
        return Url::to(['/gallery_plus/config']);
    }

    public function getCoverMaxSizeMb(): int
    {
        $value = (int)$this->settings->get('coverMaxSizeMb', self::DEFAULT_COVER_MAX_SIZE_MB);

        return $value > 0 ? $value : self::DEFAULT_COVER_MAX_SIZE_MB;
    }

    public function getMaxImagesPerGallerySetting(): int
    {
        $value = (int)$this->settings->get('maxImagesPerGallery', self::DEFAULT_MAX_IMAGES);

        return $value > 0 ? $value : self::DEFAULT_MAX_IMAGES;
    }

    public function isGalleryImagesUnlimited(): bool
    {
        return (bool)$this->settings->get('unlimitedGalleryImages', false);
    }

    /**
     * @return int Maximum number of images per gallery, 0 for unlimited.
     */
    public function getMaxImagesPerGallery(): int
    {
        return $this->isGalleryImagesUnlimited() ? 0 : $this->getMaxImagesPerGallerySetting();
    }

    public function getCoverMaxSizeBytes(): int
    {
        $limit = $this->getCoverMaxSizeMb() * 1000 * 1000;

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

    public function getContainerPermissions($contentContainer = null)
    {
        return [
            new CreateGallery(['contentContainer' => $contentContainer]),
            new ManageAllGalleries(['contentContainer' => $contentContainer]),
            new ContributeGallery(['contentContainer' => $contentContainer]),
        ];
    }
}
