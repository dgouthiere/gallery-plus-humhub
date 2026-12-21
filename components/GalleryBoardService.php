<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\space\models\Space;
use Yii;

/**
 * Builds the serializable data consumed by the drawing board views.
 */
class GalleryBoardService
{
    /**
     * @return array<string, mixed>
     */
    public static function viewData(Gallery $gallery, Space $space): array
    {
        $imageData = [];

        foreach ($gallery->getImages()->with(['file'])->all() as $image) {
            if ($image->file === null) {
                continue;
            }

            $imageData[] = self::imageData($image);
        }

        $boardLayout = null;

        if (!empty($gallery->board_layout)) {
            $decoded = json_decode($gallery->board_layout, true);

            if (is_array($decoded)) {
                $boardLayout = $decoded;
            }
        }

        return [
            'gallery' => $gallery,
            'space' => $space,
            'imageData' => $imageData,
            'boardLayout' => $boardLayout,
            'saveUrl' => $space->createUrl(
                '/gallery_plus/gallery/save-board',
                ['id' => $gallery->id],
            ),
            'exportUrl' => $space->createUrl(
                '/gallery_plus/gallery/export-board',
                ['id' => $gallery->id],
            ),
            'resetUrl' => $space->createUrl(
                '/gallery_plus/gallery/reset-board',
                ['id' => $gallery->id],
            ),
            'galleryUrl' => $space->createUrl(
                '/gallery_plus/gallery/view',
                ['id' => $gallery->id],
            ),
            'csrf' => Yii::$app->request->csrfToken,
            'csrfParam' => Yii::$app->request->csrfParam,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function imageData(GalleryImage $image): array
    {
        $ratio = $image->getRatio();
        $originalWidth = (int)$image->width;
        $originalHeight = (int)$image->height;
        $previewWidth = $originalWidth > 0
            ? min(ImageVariant::MAX_WIDTH, $originalWidth)
            : ImageVariant::MAX_WIDTH;
        $previewHeight = $ratio > 0 ? (int)round($previewWidth / $ratio) : $previewWidth;
        $sources = [];

        foreach ([
            ImageVariant::WIDTH_STRIP,
            ImageVariant::WIDTH_CARD,
            ImageVariant::WIDTH_VIEWER,
        ] as $sourceWidth) {
            if ($originalWidth > 0 && $sourceWidth >= $originalWidth) {
                continue;
            }

            $sources[] = [
                'width' => $sourceWidth,
                'url' => $image->getThumbUrl($sourceWidth),
            ];
        }

        $sources[] = [
            'width' => $originalWidth > 0 ? $originalWidth : $previewWidth,
            'url' => $image->getFullUrl(),
            'full' => true,
        ];

        return [
            'id' => (int)$image->id,
            'title' => $image->getDisplayName(),
            'thumb' => $image->getThumbUrl(ImageVariant::WIDTH_STRIP),
            'preview' => $originalWidth > 0 && $originalWidth <= ImageVariant::MAX_WIDTH
                ? $image->getFullUrl()
                : $image->getThumbUrl($previewWidth),
            'url' => $image->getFullUrl(),
            'ratio' => $ratio,
            'width' => $originalWidth,
            'height' => $originalHeight,
            'previewWidth' => $previewWidth,
            'previewHeight' => $previewHeight,
            'sources' => $sources,
        ];
    }
}
