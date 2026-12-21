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
     * Canonical widths used by the gallery UI. Other requested widths are
     * rounded up so repeated arbitrary widths cannot multiply cache files.
     */
    public const WIDTHS = [200, 240, 600, 800, 1200, 1600];

    public static function normalizeWidth(int $width): int
    {
        foreach (self::WIDTHS as $allowed) {
            if ($width <= $allowed) {
                return $allowed;
            }
        }

        return self::WIDTHS[count(self::WIDTHS) - 1];
    }

    /**
     * @return array{0: string, 1: string} Binary content and mime type
     */
    public static function get(File $file, int $width, string $cacheDirName = 'images'): array
    {
        $width = self::normalizeWidth($width);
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

        if ($cacheFile !== null) {
            $cached = self::readCached($cacheFile);

            if ($cached !== null) {
                return [$cached, 'image/jpeg'];
            }
        }

        $original = $file->getStore()->getContent();

        if ($cacheFile === null) {
            $cacheFile = self::cacheFile($cacheDir, $file, $width, md5($original));
            $cached = self::readCached($cacheFile);

            if ($cached !== null) {
                return [$cached, 'image/jpeg'];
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
        $width = self::normalizeWidth($width);

        if (!function_exists('imagecreatefromstring')) {
            return [$content, 'image/jpeg'];
        }

        $cacheDir = self::cacheDir($cacheDirName);

        if ($cacheDir === null) {
            return [$content, 'image/jpeg'];
        }

        $hash = $file->getHash(8) ?: md5($content);
        $cacheFile = self::cacheFile($cacheDir, $file, $width, $hash);
        $cached = self::readCached($cacheFile);

        if ($cached !== null) {
            return [$cached, 'image/jpeg'];
        }

        return self::generate($content, $cacheFile, 'image/jpeg', $width);
    }

    /**
     * Remove all cached variants (and temporary lock files) of a stored file.
     * Called when an image is deleted or its stored content is replaced.
     */
    public static function purgeFile(int $fileId, string $cacheDirName = 'images'): void
    {
        if ($fileId <= 0) {
            return;
        }

        $cacheDir = self::cacheDir($cacheDirName);

        if ($cacheDir === null) {
            return;
        }

        $files = glob($cacheDir . '/' . $fileId . '_*');

        if (!is_array($files)) {
            return;
        }

        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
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

    private static function readCached(string $cacheFile): ?string
    {
        if (!is_file($cacheFile) || filesize($cacheFile) <= 0) {
            return null;
        }

        $cached = @file_get_contents($cacheFile);

        return $cached !== false && $cached !== '' ? $cached : null;
    }

    private static function writeCache(string $cacheFile, string $content): void
    {
        $temporary = $cacheFile . '.' . getmypid() . '.tmp';

        if (@file_put_contents($temporary, $content) === false) {
            @unlink($temporary);

            return;
        }

        if (!@rename($temporary, $cacheFile)) {
            @unlink($temporary);
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function generate(string $source, string $cacheFile, string $fallbackMime, int $width): array
    {
        $lock = @fopen($cacheFile . '.lock', 'c');

        if ($lock !== false) {
            @flock($lock, LOCK_EX);
        }

        try {
            // Another request may have generated the variant while we waited.
            $cached = self::readCached($cacheFile);

            if ($cached !== null) {
                return [$cached, 'image/jpeg'];
            }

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

            if (!is_string($thumbnail) || $thumbnail === '') {
                return [$source, $fallbackMime];
            }

            self::writeCache($cacheFile, $thumbnail);

            return [$thumbnail, 'image/jpeg'];
        } finally {
            if ($lock !== false) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
                @unlink($cacheFile . '.lock');
            }
        }
    }
}
