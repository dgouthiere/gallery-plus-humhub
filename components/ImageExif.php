<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\file\models\File;
use humhub\modules\gallery_plus\models\GalleryImage;
use Yii;

/**
 * Reads and formats the safe EXIF fields exposed in the image details modal.
 * GPS and raw maker notes are deliberately excluded.
 */
class ImageExif
{
    /**
     * @return array<int, array{label: string, fields: array<int, array{label: string, value: string}>}>
     */
    public static function getGroups(GalleryImage $image): array
    {
        return self::getGroupsForFile($image->file);
    }

    /**
     * @return array<int, array{label: string, fields: array<int, array{label: string, value: string}>}>
     */
    public static function getGroupsForFile(?File $file): array
    {
        $fileData = self::readFile($file);
        $exif = $fileData['exif'];
        $width = $fileData['width'];
        $height = $fileData['height'];
        $ifd0 = is_array($exif['IFD0'] ?? null) ? $exif['IFD0'] : [];
        $exifData = is_array($exif['EXIF'] ?? null) ? $exif['EXIF'] : [];

        $device = [];
        self::add($device, Yii::t('GalleryPlusModule.base', 'Marque'), self::stringValue($ifd0['Make'] ?? null));
        self::add($device, Yii::t('GalleryPlusModule.base', 'Modèle'), self::stringValue($ifd0['Model'] ?? null));
        self::add(
            $device,
            Yii::t('GalleryPlusModule.base', 'Objectif'),
            self::stringValue($exifData['LensModel'] ?? $exifData['Lens'] ?? null),
        );

        $shooting = [];
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'Date de prise de vue'),
            self::dateValue($exifData['DateTimeOriginal'] ?? null),
        );
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'Temps d’exposition'),
            self::exposureValue($exifData['ExposureTime'] ?? null),
        );
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'Ouverture'),
            self::apertureValue($exifData['FNumber'] ?? null),
        );
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'ISO'),
            self::stringValue($exifData['ISOSpeedRatings'] ?? null),
        );
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'Focale'),
            self::focalValue($exifData['FocalLength'] ?? null),
        );
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'Focale équivalente 24×36'),
            self::focalValue($exifData['FocalLengthIn35mmFilm'] ?? null),
        );
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'Correction d’exposition'),
            self::exposureBiasValue($exifData['ExposureBiasValue'] ?? null),
        );
        self::add(
            $shooting,
            Yii::t('GalleryPlusModule.base', 'Flash'),
            self::flashValue($exifData['Flash'] ?? null),
        );

        $imageData = [];
        if ($width > 0 && $height > 0) {
            self::add(
                $imageData,
                Yii::t('GalleryPlusModule.base', 'Dimensions'),
                $width . ' × ' . $height . ' px',
            );
        }
        self::add(
            $imageData,
            Yii::t('GalleryPlusModule.base', 'Orientation'),
            self::orientationValue($ifd0['Orientation'] ?? null),
        );
        self::add(
            $imageData,
            Yii::t('GalleryPlusModule.base', 'Espace colorimétrique'),
            self::colorSpaceValue($exifData['ColorSpace'] ?? null),
        );
        self::add(
            $imageData,
            Yii::t('GalleryPlusModule.base', 'Logiciel'),
            self::stringValue($ifd0['Software'] ?? null),
        );

        $rights = [];
        self::add($rights, Yii::t('GalleryPlusModule.base', 'Artiste'), self::stringValue($ifd0['Artist'] ?? null));
        self::add($rights, Yii::t('GalleryPlusModule.base', 'Copyright'), self::stringValue($ifd0['Copyright'] ?? null));

        $groups = [];

        foreach ([
            Yii::t('GalleryPlusModule.base', 'Appareil') => $device,
            Yii::t('GalleryPlusModule.base', 'Prise de vue') => $shooting,
            Yii::t('GalleryPlusModule.base', 'Image') => $imageData,
            Yii::t('GalleryPlusModule.base', 'Auteur / droits') => $rights,
        ] as $label => $fields) {
            if (!empty($fields)) {
                $groups[] = ['label' => $label, 'fields' => $fields];
            }
        }

        return $groups;
    }

    /**
     * @return array{exif: array<string, mixed>, width: int, height: int}
     */
    private static function readFile(?File $file): array
    {
        $data = ['exif' => [], 'width' => 0, 'height' => 0];

        if ($file === null) {
            return $data;
        }

        try {
            $content = $file->getStore()->getContent();
        } catch (\Throwable $e) {
            return $data;
        }

        if ($content === null || $content === '') {
            return $data;
        }

        $size = @getimagesizefromstring($content);
        if (is_array($size)) {
            $data['width'] = (int)($size[0] ?? 0);
            $data['height'] = (int)($size[1] ?? 0);
        }

        if (!function_exists('exif_read_data')) {
            return $data;
        }

        $temp = @tempnam(Yii::getAlias('@runtime'), 'gp-exif-');

        if ($temp === false) {
            return $data;
        }

        try {
            if (@file_put_contents($temp, $content) === false) {
                return $data;
            }

            $exif = @exif_read_data($temp, null, true);

            if (is_array($exif)) {
                $data['exif'] = $exif;
            }

            return $data;
        } finally {
            @unlink($temp);
        }
    }

    /**
     * @param array<int, array{label: string, value: string}> $fields
     */
    private static function add(array &$fields, string $label, string $value): void
    {
        $value = trim($value);

        if ($value !== '') {
            $fields[] = ['label' => $label, 'value' => $value];
        }
    }

    private static function stringValue($value): string
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        if (!is_scalar($value)) {
            return '';
        }

        return trim(str_replace("\0", '', (string)$value));
    }

    private static function numberValue($value): ?float
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string)$value);

        if ($value === '') {
            return null;
        }

        if (strpos($value, '/') !== false) {
            [$numerator, $denominator] = array_map('floatval', explode('/', $value, 2));

            return $denominator != 0.0 ? $numerator / $denominator : null;
        }

        return is_numeric($value) ? (float)$value : null;
    }

    private static function dateValue($value): string
    {
        $value = self::stringValue($value);

        if (preg_match('/^(\d{4}):(\d{2}):(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/', $value, $matches)) {
            return $matches[3] . '/' . $matches[2] . '/' . $matches[1]
                . ' ' . $matches[4] . ':' . $matches[5];
        }

        return $value;
    }

    private static function exposureValue($value): string
    {
        $raw = self::stringValue($value);

        if ($raw === '') {
            return '';
        }

        $number = self::numberValue($value);

        if ($number !== null && $number > 0 && $number < 1) {
            $denominator = (int)round(1 / $number);

            if ($denominator > 0 && abs(1 / $denominator - $number) < 0.000001) {
                return '1/' . $denominator . ' s';
            }
        }

        return $number !== null ? self::decimal($number, 3) . ' s' : $raw;
    }

    private static function apertureValue($value): string
    {
        $number = self::numberValue($value);

        return $number !== null ? 'f/' . self::decimal($number, 1) : self::stringValue($value);
    }

    private static function focalValue($value): string
    {
        $number = self::numberValue($value);

        return $number !== null ? self::decimal($number) . ' mm' : self::stringValue($value);
    }

    private static function exposureBiasValue($value): string
    {
        $number = self::numberValue($value);

        if ($number === null) {
            return '';
        }

        if (abs($number) < 0.001) {
            return '0 IL';
        }

        return ($number > 0 ? '+' : '') . self::decimal($number, 1) . ' IL';
    }

    private static function flashValue($value): string
    {
        if (!is_scalar($value) || $value === '') {
            return '';
        }

        return ((int)$value & 1) === 1
            ? Yii::t('GalleryPlusModule.base', 'Déclenché')
            : Yii::t('GalleryPlusModule.base', 'Non déclenché');
    }

    private static function orientationValue($value): string
    {
        $map = [
            1 => Yii::t('GalleryPlusModule.base', 'Normale'),
            2 => Yii::t('GalleryPlusModule.base', 'Miroir horizontal'),
            3 => Yii::t('GalleryPlusModule.base', 'Rotée 180°'),
            4 => Yii::t('GalleryPlusModule.base', 'Miroir vertical'),
            5 => Yii::t('GalleryPlusModule.base', 'Miroir horizontal, rotée 90°'),
            6 => Yii::t('GalleryPlusModule.base', 'Rotée 90°'),
            7 => Yii::t('GalleryPlusModule.base', 'Miroir horizontal, rotée 270°'),
            8 => Yii::t('GalleryPlusModule.base', 'Rotée 270°'),
        ];

        return $map[(int)self::stringValue($value)] ?? '';
    }

    private static function colorSpaceValue($value): string
    {
        $value = (int)self::stringValue($value);

        return match ($value) {
            1 => 'sRGB',
            65535 => Yii::t('GalleryPlusModule.base', 'Non calibré'),
            default => '',
        };
    }

    private static function decimal(float $number, int $decimals = 0): string
    {
        return Yii::$app->formatter->asDecimal($number, $decimals);
    }
}
