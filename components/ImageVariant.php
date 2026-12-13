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
        $fallbackMime = $file->mime_type ?: 'application/octet-stream';

        if (!function_exists('imagecreatefromstring')) {
            return [$file->getStore()->getContent(), $fallbackMime];
        }

        $cacheDir = self::cacheDir($cacheDirName);

        if ($cacheDir === null) {
            return [$file->getStore()->getContent(), $fallbackMime];
        }

        // Resolve the cache name from the stored checksum first. A cache hit
        // must not read the original file, which is the expensive part for
        // galleries with many thumbnails.
        $hash = $file->getHash(8);
        $cacheFile = $hash !== '' ? self::cacheFile($cacheDir, $file, $width, $hash) : null;

        if ($cacheFile !== null && is_file($cacheFile) && filesize($cacheFile) > 0) {
            $cached = @file_get_contents($cacheFile);

            if ($cached !== false) {
                return [$cached, 'image/jpeg'];
            }
        }

        $original = $file->getStore()->getContent();

        if ($cacheFile === null) {
            $cacheFile = self::cacheFile($cacheDir, $file, $width, md5($original));

            if (is_file($cacheFile) && filesize($cacheFile) > 0) {
                $cached = @file_get_contents($cacheFile);

                if ($cached !== false) {
                    return [$cached, 'image/jpeg'];
                }
            }
        }

        return self::generate($original, $cacheFile, $fallbackMime, $width);
    }

    /**
     * Generate a variant from already loaded image content. Used at upload time
     * to create several sizes without reading the original file repeatedly.
     *
     * @return array{0: string, 1: string} Binary content and mime type
     */
    public static function getFromContent(
        File $file,
        string $content,
        int $width,
        string $cacheDirName = 'images',
    ): array {
        if (!function_exists('imagecreatefromstring')) {
            return [$content, 'image/jpeg'];
        }

        $cacheDir = self::cacheDir($cacheDirName);

        if ($cacheDir === null) {
            return [$content, 'image/jpeg'];
        }

        $hash = $file->getHash(8) ?: md5($content);
        $cacheFile = self::cacheFile($cacheDir, $file, $width, $hash);

        if (is_file($cacheFile) && filesize($cacheFile) > 0) {
            $cached = @file_get_contents($cacheFile);

            if ($cached !== false) {
                return [$cached, 'image/jpeg'];
            }
        }

        return self::generate($content, $cacheFile, 'image/jpeg', $width);
    }

    private static function cacheDir(string $cacheDirName): ?string
    {
        $cacheDir = Yii::getAlias('@runtime') . '/gallery_plus/' . $cacheDirName;

        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0775, true) && !is_dir($cacheDir)) {
            return null;
        }

        return $cacheDir;
    }

    private static function cacheFile(string $cacheDir, File $file, int $width, string $hash): string
    {
        return $cacheDir . '/' . $file->id . '_' . $width . '_' . $hash . '.jpg';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function generate(string $source, string $cacheFile, string $fallbackMime, int $width): array
    {
        $image = @imagecreatefromstring($source);

        if ($image === false) {
            return [$source, $fallbackMime];
        }

        $scaled = @imagescale($image, $width, -1, IMG_BILINEAR_FIXED);

        if ($scaled === false) {
            imagedestroy($image);

            return [$source, $fallbackMime];
        }

        ob_start();
        imagejpeg($scaled, null, 85);
        $thumbnail = ob_get_clean();

        imagedestroy($scaled);
        imagedestroy($image);

        if ($thumbnail === false || $thumbnail === '') {
            return [$source, $fallbackMime];
        }

        @file_put_contents($cacheFile, $thumbnail);

        return [$thumbnail, 'image/jpeg'];
    }
}
