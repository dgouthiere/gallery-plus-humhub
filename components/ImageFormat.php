<?php

namespace humhub\modules\gallery_plus\components;

use Yii;

/**
 * Classifies images by visual format from their effective pixel dimensions.
 *
 * Orientation values 5-8 swap the displayed width and height for JPEG files.
 */
class ImageFormat
{
    public const ALL = 'all';
    public const PANORAMA = 'panorama';
    public const LANDSCAPE = 'landscape';
    public const PORTRAIT = 'portrait';
    public const SQUARE = 'square';

    /**
     * @return string[]
     */
    public static function values(): array
    {
        return [
            self::ALL,
            self::PANORAMA,
            self::LANDSCAPE,
            self::PORTRAIT,
            self::SQUARE,
        ];
    }

    /**
     * @return string[]
     */
    public static function concreteValues(): array
    {
        return [
            self::PANORAMA,
            self::LANDSCAPE,
            self::PORTRAIT,
            self::SQUARE,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::ALL => Yii::t('GalleryPlusModule.base', 'Tous les formats'),
            self::PANORAMA => Yii::t('GalleryPlusModule.base', 'Panoramique'),
            self::LANDSCAPE => Yii::t('GalleryPlusModule.base', 'Paysage'),
            self::PORTRAIT => Yii::t('GalleryPlusModule.base', 'Portrait'),
            self::SQUARE => Yii::t('GalleryPlusModule.base', 'Carré'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function filterOptions(): array
    {
        $options = self::options();
        unset($options[self::ALL]);

        return $options;
    }

    /**
     * @param mixed $value
     */
    public static function normalize($value): string
    {
        return is_string($value) && in_array($value, self::values(), true)
            ? $value
            : self::ALL;
    }

    /**
     * Returns one of the four concrete formats, or null when dimensions are invalid.
     *
     * - Panoramique: at least 2:1 in either orientation.
     * - Carré: ratio within 0.95..1.05 (±5%).
     * - Paysage / Portrait: remaining images by orientation.
     */
    public static function classify(?int $width, ?int $height): ?string
    {
        $width = (int)$width;
        $height = (int)$height;

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        if ($width >= $height * 2 || $height >= $width * 2) {
            return self::PANORAMA;
        }

        if ($width * 100 >= $height * 95 && $width * 100 <= $height * 105) {
            return self::SQUARE;
        }

        return $width > $height ? self::LANDSCAPE : self::PORTRAIT;
    }

    /**
     * Reads image dimensions and EXIF orientation from the stored content once.
     *
     * @return array{width: int|null, height: int|null, format: string|null}
     */
    public static function detectFromContent(string $content): array
    {
        $size = @getimagesizefromstring($content);

        if (!is_array($size) || empty($size[0]) || empty($size[1])) {
            return ['width' => null, 'height' => null, 'format' => null];
        }

        $width = (int)$size[0];
        $height = (int)$size[1];
        $mimeType = strtolower((string)($size['mime'] ?? $size['mime_type'] ?? ''));

        if ($mimeType === 'image/jpeg') {
            $orientation = self::readJpegOrientation($content);

            if ($orientation >= 5 && $orientation <= 8) {
                [$width, $height] = [$height, $width];
            }
        }

        return [
            'width' => $width,
            'height' => $height,
            'format' => self::classify($width, $height),
        ];
    }

    private static function readJpegOrientation(string $content): int
    {
        if (!function_exists('exif_read_data')) {
            return 1;
        }

        $temp = @tempnam(Yii::getAlias('@runtime'), 'gp-format-');

        if ($temp === false) {
            return 1;
        }

        try {
            if (@file_put_contents($temp, $content) === false) {
                return 1;
            }

            $exif = @exif_read_data($temp, null, true);

            if (!is_array($exif)) {
                return 1;
            }

            $orientation = $exif['IFD0']['Orientation'] ?? $exif['Orientation'] ?? 1;

            if (is_array($orientation)) {
                $orientation = reset($orientation);
            }

            return (int)$orientation;
        } catch (\Throwable $e) {
            return 1;
        } finally {
            @unlink($temp);
        }
    }
}
