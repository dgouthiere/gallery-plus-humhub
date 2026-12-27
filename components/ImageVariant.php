<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\file\models\File;
use Yii;
use yii\helpers\StringHelper;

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

    /** Absolute pixel ceiling protecting the server from oversized uploads. */
    public const MAX_SOURCE_PIXELS = 80000000;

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
     * Validate source image dimensions against the pixel ceiling and the
     * available PHP memory before decoding it with GD.
     */
    public static function validateDimensions(?int $width, ?int $height): ?string
    {
        $width = (int)$width;
        $height = (int)$height;

        if ($width <= 0 || $height <= 0) {
            return Yii::t('GalleryPlusModule.base', 'Le fichier image est illisible ou corrompu.');
        }

        $pixels = $width * $height;

        if ($pixels > self::MAX_SOURCE_PIXELS) {
            return Yii::t(
                'GalleryPlusModule.base',
                'Cette image est trop grande pour être traitée ({width} × {height} px).',
                ['width' => $width, 'height' => $height],
            );
        }

        $memoryLimit = self::memoryLimitBytes();

        if ($memoryLimit > 0) {
            // GD stores truecolor pixels on four bytes; reserve additional room
            // for the scaled copy, JPEG encoding buffer and application memory.
            $estimated = (int)ceil($pixels * 4.2) + 8 * 1024 * 1024;
            $available = $memoryLimit - memory_get_usage(true);

            if ($estimated > $available) {
                return Yii::t(
                    'GalleryPlusModule.base',
                    'Mémoire insuffisante pour traiter cette image ({width} × {height} px). Utilisez une image plus petite.',
                    ['width' => $width, 'height' => $height],
                );
            }
        }

        return null;
    }

    /**
     * Validate raw image content before any stored record is created.
     */
    public static function validateSourceContent(string $content): ?string
    {
        if (!function_exists('getimagesizefromstring')) {
            return null;
        }

        $info = @getimagesizefromstring($content);

        if (!is_array($info) || empty($info[0]) || empty($info[1])) {
            return Yii::t('GalleryPlusModule.base', 'Le fichier image est illisible ou corrompu.');
        }

        return self::validateDimensions((int)$info[0], (int)$info[1]);
    }

    private static function memoryLimitBytes(): int
    {
        $raw = trim((string)ini_get('memory_limit'));

        if ($raw === '' || $raw === '-1') {
            return 0;
        }

        $bytes = (int)StringHelper::convertIniSizeToBytes($raw);

        return $bytes > 0 ? $bytes : 0;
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
     * @return array{contents: array<int, string>, is_black_white: bool, error: string|null}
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
        $validationError = self::validateSourceContent($content);

        if ($validationError !== null) {
            Yii::error('ImageVariant rejected upload: ' . $validationError, 'gallery_plus');

            foreach ($normalizedWidths as $width) {
                $contents[$width] = $content;
            }

            return [
                'contents' => $contents,
                'is_black_white' => false,
                'error' => $validationError,
            ];
        }

        if (!function_exists('imagecreatefromstring')
            || !function_exists('imagescale')
            || !function_exists('imagejpeg')) {
            foreach ($normalizedWidths as $width) {
                $contents[$width] = $content;
            }

            return ['contents' => $contents, 'is_black_white' => false, 'error' => null];
        }

        $cacheDir = self::cacheDir($cacheDirName);

        if ($cacheDir === null) {
            foreach ($normalizedWidths as $width) {
                $contents[$width] = $content;
            }

            return ['contents' => $contents, 'is_black_white' => false, 'error' => null];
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
            Yii::error('ImageVariant could not decode the uploaded image content.', 'gallery_plus');

            foreach ($missingWidths as $width) {
                $contents[$width] = $content;
            }

            return ['contents' => $contents, 'is_black_white' => false, 'error' => null];
        }

        $image = self::normalizeOrientation($image, $content);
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

        return ['contents' => $contents, 'is_black_white' => $isBlackWhite, 'error' => null];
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
        $validationError = self::validateSourceContent($source);

        if ($validationError !== null) {
            Yii::error('ImageVariant skipped variant generation: ' . $validationError, 'gallery_plus');

            return [$source, $fallbackMime];
        }

        $thumbnail = self::renderLocked(
            $cacheFile,
            static function () use ($source, $width): ?string {
                $image = @imagecreatefromstring($source);

                if ($image === false) {
                    return null;
                }

                try {
                    $image = self::normalizeOrientation($image, $source);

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
     * GD ignores EXIF orientation when decoding JPEG files, whereas browsers
     * display the original with its orientation applied. Normalize the decoded
     * resource so generated variants match the full-size image.
     *
     * @param \GdImage|resource $image
     * @return \GdImage|resource
     */
    private static function normalizeOrientation($image, string $content)
    {
        if (substr($content, 0, 2) !== "\xFF\xD8") {
            return $image;
        }

        $orientation = ImageFormat::readJpegOrientation($content);

        if ($orientation < 2 || $orientation > 8) {
            return $image;
        }

        try {
            return ImageRotation::applyExifOrientation($image, $orientation);
        } catch (\Throwable $e) {
            Yii::warning('ImageVariant could not apply EXIF orientation: ' . $e->getMessage(), 'gallery_plus');

            return $image;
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
