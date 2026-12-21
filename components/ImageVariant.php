<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\file\models\File;
use Yii;

/**
 * Generates and caches resized JPEG variants of gallery images.
 */
class ImageVariant
{
    /** Smallest canonical width, used for small thumbnails. */
    public const WIDTH_THUMB = 200;

    /** Cover/header strip width. */
    public const WIDTH_STRIP = 240;

    /** Gallery grid card width. */
    public const WIDTH_GRID = 600;

    /** Standard card and management thumbnail width. */
    public const WIDTH_CARD = 800;

    /** Wall/activity entry width. */
    public const WIDTH_WALL = 1200;

    /** Viewer width and largest generated variant. */
    public const WIDTH_VIEWER = 1600;

    public const MIN_WIDTH = self::WIDTH_THUMB;
    public const MAX_WIDTH = self::WIDTH_VIEWER;

    /**
     * Canonical widths used by the gallery UI. Other requested widths are
     * rounded up so repeated arbitrary widths cannot multiply cache files.
     */
    public const WIDTHS = [
        self::WIDTH_THUMB,
        self::WIDTH_STRIP,
        self::WIDTH_GRID,
        self::WIDTH_CARD,
        self::WIDTH_WALL,
        self::WIDTH_VIEWER,
    ];

    public static function normalizeWidth(int $width): int
    {
        foreach (self::WIDTHS as $allowed) {
            if ($width <= $allowed) {
                return $allowed;
            }
        }

        return self::MAX_WIDTH;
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
     * Prepare several upload variants from a single image decode and report
     * the black-and-white status from that same decoded image.
     *
     * @param int[] $widths
     * @return array{contents: array<int, string>, is_black_white: bool}
     */
    public static function prepareFromContent(
        File $file,
        string $content,
        array $widths,
        string $cacheDirName = 'images',
    ): array {
        $normalizedWidths = [];

        foreach ($widths as $width) {
            $normalizedWidths[] = self::normalizeWidth((int)$width);
        }

        $normalizedWidths = array_values(array_unique($normalizedWidths));
        $contents = [];

        if (!function_exists('imagecreatefromstring')
            || !function_exists('imagescale')
            || !function_exists('imagejpeg')) {
            foreach ($normalizedWidths as $width) {
                $contents[$width] = $content;
            }

            return ['contents' => $contents, 'is_black_white' => false];
        }

        $cacheDir = self::cacheDir($cacheDirName);

        if ($cacheDir === null) {
            foreach ($normalizedWidths as $width) {
                $contents[$width] = $content;
            }

            return ['contents' => $contents, 'is_black_white' => false];
        }

        $hash = $file->getHash(8) ?: md5($content);
        $cacheFiles = [];
        $missingWidths = [];

        foreach ($normalizedWidths as $width) {
            $cacheFile = self::cacheFile($cacheDir, $file, $width, $hash);
            $cacheFiles[$width] = $cacheFile;
            $cached = self::readCached($cacheFile);

            if ($cached !== null) {
                $contents[$width] = $cached;
            } else {
                $missingWidths[] = $width;
            }
        }

        $image = @imagecreatefromstring($content);

        if ($image === false) {
            foreach ($missingWidths as $width) {
                $contents[$width] = $content;
            }

            return ['contents' => $contents, 'is_black_white' => false];
        }

        $isBlackWhite = false;

        try {
            $isBlackWhite = ImageBlackWhiteDetector::isBlackAndWhiteImage($image);

            foreach ($missingWidths as $width) {
                $cacheFile = $cacheFiles[$width];
                $variant = self::renderLocked(
                    $cacheFile,
                    static function () use ($image, $width): ?string {
                        return self::resizeJpeg($image, $width);
                    },
                );
                $contents[$width] = $variant ?? $content;
            }
        } finally {
            imagedestroy($image);
        }

        return ['contents' => $contents, 'is_black_white' => $isBlackWhite];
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
        $thumbnail = self::renderLocked(
            $cacheFile,
            static function () use ($source, $width): ?string {
                $image = @imagecreatefromstring($source);

                if ($image === false) {
                    return null;
                }

                try {
                    return self::resizeJpeg($image, $width);
                } finally {
                    imagedestroy($image);
                }
            },
        );

        return $thumbnail !== null ? [$thumbnail, 'image/jpeg'] : [$source, $fallbackMime];
    }

    /**
     * Run a variant renderer under the cache file lock, re-check the cache
     * after acquiring the lock and write the generated JPEG atomically.
     */
    private static function renderLocked(string $cacheFile, callable $render): ?string
    {
        $lock = @fopen($cacheFile . '.lock', 'c');

        if ($lock !== false) {
            @flock($lock, LOCK_EX);
        }

        try {
            // Another request may have generated the variant while we waited.
            $cached = self::readCached($cacheFile);

            if ($cached !== null) {
                return $cached;
            }

            $thumbnail = $render();

            if (!is_string($thumbnail) || $thumbnail === '') {
                return null;
            }

            self::writeCache($cacheFile, $thumbnail);

            return $thumbnail;
        } finally {
            if ($lock !== false) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
                @unlink($cacheFile . '.lock');
            }
        }
    }

    /**
     * Scale and encode an already decoded image without destroying the source
     * resource, so the same decode can feed several widths.
     *
     * @param \GdImage|resource $image
     */
    private static function resizeJpeg($image, int $width): ?string
    {
        $scaled = @imagescale($image, $width, -1, IMG_BILINEAR_FIXED);

        if ($scaled === false) {
            return null;
        }

        ob_start();
        $encoded = @imagejpeg($scaled, null, 85);
        $thumbnail = ob_get_clean();
        imagedestroy($scaled);

        return $encoded && is_string($thumbnail) && $thumbnail !== '' ? $thumbnail : null;
    }
}
