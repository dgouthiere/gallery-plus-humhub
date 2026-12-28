<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\support;

final class TestImages
{
    public static function gdAvailable(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagepng');
    }

    /**
     * Build a PNG in memory.
     *
     * @param string $mode gray|color
     */
    public static function png(int $width, int $height, string $mode = 'gray'): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new \RuntimeException('Impossible de créer l’image GD de test.');
        }

        try {
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    if ($mode === 'color') {
                        $color = imagecolorallocate($image, ($x * 7) % 256, ($y * 11) % 256, (($x + $y) * 13) % 256);
                    } else {
                        $level = ($x + $y) % 256;
                        $color = imagecolorallocate($image, $level, $level, $level);
                    }
                    imagesetpixel($image, $x, $y, $color);
                }
            }

            ob_start();
            imagepng($image);
            $content = ob_get_clean();
        } finally {
            imagedestroy($image);
        }

        if (!is_string($content) || $content === '') {
            throw new \RuntimeException('Impossible d’encoder l’image PNG de test.');
        }

        return $content;
    }
}
