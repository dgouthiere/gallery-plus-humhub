<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\file\models\File;
use Yii;

/**
 * Generates and caches resized JPEG variants of gallery images.
 */
class ImageVariant
{
    /**
     * @return array{0: string, 1: string} Binary content and mime type
     */
    public static function get(File $file, int $width, string $cacheDirName = 'images'): array
    {
        $original = $file->getStore()->getContent();
        $fallbackMime = $file->mime_type ?: 'application/octet-stream';

        if (!function_exists('imagecreatefromstring')) {
            return [$original, $fallbackMime];
        }

        $cacheDir = Yii::getAlias('@runtime') . '/gallery_plus/' . $cacheDirName;

        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0775, true) && !is_dir($cacheDir)) {
            return [$original, $fallbackMime];
        }

        $hash = $file->getHash(8) ?: md5($original);
        $cacheFile = $cacheDir . '/' . $file->id . '_' . $width . '_' . $hash . '.jpg';

        if (is_file($cacheFile) && filesize($cacheFile) > 0) {
            $cached = @file_get_contents($cacheFile);

            if ($cached !== false) {
                return [$cached, 'image/jpeg'];
            }
        }

        $image = @imagecreatefromstring($original);

        if ($image === false) {
            return [$original, $fallbackMime];
        }

        $scaled = @imagescale($image, $width, -1, IMG_BILINEAR_FIXED);

        if ($scaled === false) {
            imagedestroy($image);

            return [$original, $fallbackMime];
        }

        ob_start();
        imagejpeg($scaled, null, 85);
        $thumbnail = ob_get_clean();

        imagedestroy($scaled);
        imagedestroy($image);

        if ($thumbnail === false || $thumbnail === '') {
            return [$original, $fallbackMime];
        }

        @file_put_contents($cacheFile, $thumbnail);

        return [$thumbnail, 'image/jpeg'];
    }
}
