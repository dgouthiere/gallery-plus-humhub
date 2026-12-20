<?php

namespace humhub\modules\gallery_plus\components;

use RuntimeException;
use Yii;

/**
 * Rotates stored image content by 90, 180 or 270 degrees clockwise.
 *
 * EXIF orientation is applied first so the rotation matches what the browser
 * displays. JPEG metadata is re-attached after re-encoding with its Orientation
 * tag reset to 1.
 */
class ImageRotation
{
    /**
     * @return array{content: string, mimeType: string, width: int, height: int}
     */
    public static function rotateContent(string $content, int $clockwiseAngle): array
    {
        if (!in_array($clockwiseAngle, [90, 180, 270], true)) {
            throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'Rotation invalide.'));
        }

        if (!function_exists('imagecreatefromstring') || !function_exists('imagerotate')) {
            throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'La rotation d’image n’est pas disponible sur ce serveur.'));
        }

        $info = @getimagesizefromstring($content);
        $mimeType = is_array($info) ? strtolower((string)($info['mime'] ?? '')) : '';

        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)
            || ($mimeType === 'image/webp' && !function_exists('imagewebp'))) {
            throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'Ce format d’image ne peut pas être pivoté (JPEG, PNG ou WebP uniquement).'));
        }

        $image = @imagecreatefromstring($content);

        if ($image === false) {
            throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'Impossible de lire cette image.'));
        }

        try {
            $orientation = $mimeType === 'image/jpeg' ? ImageFormat::readJpegOrientation($content) : 1;
            $image = self::applyExifOrientation($image, $orientation);

            $rotated = @imagerotate($image, -$clockwiseAngle, 0);

            if ($rotated === false) {
                throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'Impossible de pivoter cette image.'));
            }

            imagedestroy($image);
            $image = $rotated;

            $width = imagesx($image);
            $height = imagesy($image);
            $output = self::encode($image, $mimeType);
        } finally {
            if ($image instanceof \GdImage || is_resource($image)) {
                imagedestroy($image);
            }
        }

        if ($mimeType === 'image/jpeg') {
            $exifSegment = self::extractExifSegment($content);

            if ($exifSegment !== null) {
                $exifSegment = self::patchExifOrientation($exifSegment, 1);
                $output = self::insertExifSegment($output, $exifSegment);
            }
        }

        return [
            'content' => $output,
            'mimeType' => $mimeType,
            'width' => (int)$width,
            'height' => (int)$height,
        ];
    }

    /**
     * @param resource|\GdImage $image
     * @return resource|\GdImage
     */
    private static function applyExifOrientation($image, int $orientation)
    {
        if ($orientation < 2 || $orientation > 8) {
            return $image;
        }

        if ($orientation === 2) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return $image;
        }

        if ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
            return $image;
        }

        $angle = 0;

        if ($orientation === 3) {
            $angle = 180;
        } elseif ($orientation === 5 || $orientation === 6) {
            $angle = -90;
        } elseif ($orientation === 7 || $orientation === 8) {
            $angle = 90;
        }

        if ($angle === 0) {
            return $image;
        }

        $rotated = @imagerotate($image, $angle, 0);

        if ($rotated === false) {
            throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'Impossible de lire l’orientation de cette image.'));
        }

        imagedestroy($image);
        $image = $rotated;

        if ($orientation === 5 || $orientation === 7) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    /**
     * @param resource|\GdImage $image
     */
    private static function encode($image, string $mimeType): string
    {
        if ($mimeType === 'image/png' || $mimeType === 'image/webp') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();

        try {
            if ($mimeType === 'image/png') {
                $ok = @imagepng($image, null, 6);
            } elseif ($mimeType === 'image/webp') {
                $ok = @imagewebp($image, null, 90);
            } else {
                $ok = @imagejpeg($image, null, 95);
            }
        } catch (\Throwable $e) {
            ob_end_clean();
            throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'Impossible de réenregistrer cette image.'));
        }

        $data = ob_get_clean();

        if (!$ok || $data === false || $data === '') {
            throw new RuntimeException(Yii::t('GalleryPlusModule.base', 'Impossible de réenregistrer cette image.'));
        }

        return $data;
    }

    private static function extractExifSegment(string $jpeg): ?string
    {
        $length = strlen($jpeg);

        if ($length < 4 || substr($jpeg, 0, 2) !== "\xFF\xD8") {
            return null;
        }

        $offset = 2;

        while ($offset + 2 <= $length) {
            if (ord($jpeg[$offset]) !== 0xFF) {
                return null;
            }

            $marker = ord($jpeg[$offset + 1]);

            if ($marker === 0xFF) {
                $offset++;
                continue;
            }

            $segmentStart = $offset;
            $offset += 2;

            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }

            if ($marker === 0xD8 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;
            }

            if ($offset + 2 > $length) {
                break;
            }

            $segmentLength = (ord($jpeg[$offset]) << 8) | ord($jpeg[$offset + 1]);

            if ($segmentLength < 2 || $offset + $segmentLength > $length) {
                break;
            }

            if ($marker === 0xE1) {
                $payload = substr($jpeg, $offset + 2, $segmentLength - 2);

                if (strncmp($payload, "Exif\0\0", 6) === 0) {
                    return substr($jpeg, $segmentStart, $segmentLength + 2);
                }
            }

            $offset += $segmentLength;
        }

        return null;
    }

    private static function patchExifOrientation(string $segment, int $orientation): string
    {
        $length = strlen($segment);

        if ($length < 18
            || substr($segment, 0, 2) !== "\xFF\xE1"
            || substr($segment, 4, 6) !== "Exif\0\0") {
            return $segment;
        }

        $tiff = 10;
        $order = substr($segment, $tiff, 2);

        if ($order === 'II') {
            $littleEndian = true;
        } elseif ($order === 'MM') {
            $littleEndian = false;
        } else {
            return $segment;
        }

        if (self::readUInt16($segment, $tiff + 2, $littleEndian) !== 42) {
            return $segment;
        }

        $ifd = $tiff + self::readUInt32($segment, $tiff + 4, $littleEndian);

        if ($ifd < $tiff + 8 || $ifd + 2 > $length) {
            return $segment;
        }

        $count = self::readUInt16($segment, $ifd, $littleEndian);

        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + ($i * 12);

            if ($entry + 12 > $length) {
                break;
            }

            if (self::readUInt16($segment, $entry, $littleEndian) !== 0x0112) {
                continue;
            }

            if ($littleEndian) {
                $segment[$entry + 8] = chr($orientation & 0xFF);
                $segment[$entry + 9] = chr(($orientation >> 8) & 0xFF);
            } else {
                $segment[$entry + 8] = chr(($orientation >> 8) & 0xFF);
                $segment[$entry + 9] = chr($orientation & 0xFF);
            }

            break;
        }

        return $segment;
    }

    private static function insertExifSegment(string $jpeg, string $segment): string
    {
        $length = strlen($jpeg);

        if ($length < 2 || substr($jpeg, 0, 2) !== "\xFF\xD8") {
            return $jpeg;
        }

        $insertAt = 2;

        if ($length >= 6 && substr($jpeg, 2, 2) === "\xFF\xE0") {
            $app0Length = (ord($jpeg[4]) << 8) | ord($jpeg[5]);

            if ($app0Length >= 2 && 4 + $app0Length <= $length) {
                $insertAt = 4 + $app0Length;
            }
        }

        return substr($jpeg, 0, $insertAt) . $segment . substr($jpeg, $insertAt);
    }

    private static function readUInt16(string $data, int $offset, bool $littleEndian): int
    {
        $first = ord($data[$offset]);
        $second = ord($data[$offset + 1]);

        return $littleEndian
            ? ($second << 8) | $first
            : ($first << 8) | $second;
    }

    private static function readUInt32(string $data, int $offset, bool $littleEndian): int
    {
        $first = ord($data[$offset]);
        $second = ord($data[$offset + 1]);
        $third = ord($data[$offset + 2]);
        $fourth = ord($data[$offset + 3]);

        return $littleEndian
            ? ($fourth << 24) | ($third << 16) | ($second << 8) | $first
            : ($first << 24) | ($second << 16) | ($third << 8) | $fourth;
    }
}
