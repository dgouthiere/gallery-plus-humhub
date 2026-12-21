<?php

namespace humhub\modules\gallery_plus\components;

/**
 * Heuristic black-and-white detector for uploaded gallery images.
 *
 * Black-and-white photographs usually have R, G and B channels that stay very
 * close to each other. JPEG compression adds some chroma noise, so a small
 * ratio of slightly coloured pixels is tolerated.
 */
class ImageBlackWhiteDetector
{
    private const SAMPLE_SIZE = 64;
    private const COLOR_DIFFERENCE_THRESHOLD = 18;
    private const COLORED_PIXEL_RATIO_LIMIT = 0.02;

    public static function isBlackAndWhite(string $binary): bool
    {
        if ($binary === '' || !function_exists('imagecreatefromstring')) {
            return false;
        }

        $image = @imagecreatefromstring($binary);

        if ($image === false) {
            return false;
        }

        try {
            return self::isBlackAndWhiteImage($image);
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * Detect black and white on an already decoded GD image so callers that
     * already decoded the picture (for example image uploads) do not decode
     * it a second time.
     *
     * @param \GdImage|resource $image
     */
    public static function isBlackAndWhiteImage($image): bool
    {
        $sample = @imagescale($image, self::SAMPLE_SIZE, self::SAMPLE_SIZE, IMG_BILINEAR_FIXED);

        if ($sample === false) {
            return false;
        }

        try {
            $width = imagesx($sample);
            $height = imagesy($sample);
            $colored = 0;
            $total = 0;

            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    $index = imagecolorat($sample, $x, $y);

                    if ($index === false) {
                        continue;
                    }

                    $rgba = imagecolorsforindex($sample, $index);
                    $alpha = (int)($rgba['alpha'] ?? 0);

                    // Ignore fully transparent pixels, whose RGB values are meaningless.
                    if ($alpha >= 120) {
                        continue;
                    }

                    $red = (int)($rgba['red'] ?? 0);
                    $green = (int)($rgba['green'] ?? 0);
                    $blue = (int)($rgba['blue'] ?? 0);

                    $difference = max($red, $green, $blue) - min($red, $green, $blue);

                    if ($difference >= self::COLOR_DIFFERENCE_THRESHOLD) {
                        $colored++;
                    }

                    $total++;
                }
            }
        } finally {
            imagedestroy($sample);
        }

        if ($total === 0) {
            return false;
        }

        return ($colored / $total) <= self::COLORED_PIXEL_RATIO_LIMIT;
    }
}
