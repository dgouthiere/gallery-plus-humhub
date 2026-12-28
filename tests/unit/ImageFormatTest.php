<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\components\ImageFormat;
use humhub\modules\gallery_plus\tests\support\TestImages;
use PHPUnit\Framework\TestCase;

class ImageFormatTest extends TestCase
{
    public function testValuesAndNormalization(): void
    {
        $this->assertSame(['all', 'panorama', 'landscape', 'portrait', 'square'], ImageFormat::values());
        $this->assertSame(['panorama', 'landscape', 'portrait', 'square'], ImageFormat::concreteValues());

        $this->assertSame('all', ImageFormat::normalize(null));
        $this->assertSame('all', ImageFormat::normalize('unknown'));
        $this->assertSame('all', ImageFormat::normalize(['panorama']));
        foreach (ImageFormat::concreteValues() as $format) {
            $this->assertSame($format, ImageFormat::normalize($format));
        }
    }

    public function testClassify(): void
    {
        $this->assertNull(ImageFormat::classify(0, 100));
        $this->assertNull(ImageFormat::classify(100, 0));
        $this->assertNull(ImageFormat::classify(null, null));
        $this->assertNull(ImageFormat::classify(-10, 20));

        $this->assertSame(ImageFormat::PANORAMA, ImageFormat::classify(2000, 1000));
        $this->assertSame(ImageFormat::PANORAMA, ImageFormat::classify(1000, 2000));
        $this->assertSame(ImageFormat::PANORAMA, ImageFormat::classify(2001, 1000));

        $this->assertSame(ImageFormat::SQUARE, ImageFormat::classify(1000, 1000));
        $this->assertSame(ImageFormat::SQUARE, ImageFormat::classify(950, 1000));
        $this->assertSame(ImageFormat::SQUARE, ImageFormat::classify(1050, 1000));
        $this->assertSame(ImageFormat::LANDSCAPE, ImageFormat::classify(1060, 1000));
        $this->assertSame(ImageFormat::PORTRAIT, ImageFormat::classify(940, 1000));

        $this->assertSame(ImageFormat::LANDSCAPE, ImageFormat::classify(1600, 1000));
        $this->assertSame(ImageFormat::PORTRAIT, ImageFormat::classify(1000, 1600));
    }

    public function testDetectFromPngContent(): void
    {
        if (!TestImages::gdAvailable()) {
            $this->markTestSkipped('GD est requis pour générer les images de test.');
        }

        $landscape = ImageFormat::detectFromContent(TestImages::png(100, 60));
        $this->assertSame(['width' => 100, 'height' => 60, 'format' => ImageFormat::LANDSCAPE], $landscape);

        $portrait = ImageFormat::detectFromContent(TestImages::png(40, 70));
        $this->assertSame(['width' => 40, 'height' => 70, 'format' => ImageFormat::PORTRAIT], $portrait);

        $panorama = ImageFormat::detectFromContent(TestImages::png(200, 50));
        $this->assertSame(ImageFormat::PANORAMA, $panorama['format']);

        $invalid = ImageFormat::detectFromContent('not-an-image');
        $this->assertSame(['width' => null, 'height' => null, 'format' => null], $invalid);
    }

    public function testReadJpegOrientationDefaultsToOneOnPng(): void
    {
        if (!TestImages::gdAvailable()) {
            $this->markTestSkipped('GD est requis pour générer les images de test.');
        }

        $this->assertSame(1, ImageFormat::readJpegOrientation(TestImages::png(20, 20)));
    }
}
