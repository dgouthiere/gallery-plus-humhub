<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\components\ImageBlackWhiteDetector;
use humhub\modules\gallery_plus\tests\support\TestImages;
use PHPUnit\Framework\TestCase;

class ImageBlackWhiteDetectorTest extends TestCase
{
    public function testInvalidBinaryIsNotBlackAndWhite(): void
    {
        $this->assertFalse(ImageBlackWhiteDetector::isBlackAndWhite(''));
        $this->assertFalse(ImageBlackWhiteDetector::isBlackAndWhite('not-an-image'));
    }

    public function testGrayImageIsBlackAndWhiteAndColoredImageIsNot(): void
    {
        if (!TestImages::gdAvailable()) {
            $this->markTestSkipped('GD est requis pour générer les images de test.');
        }

        $this->assertTrue(ImageBlackWhiteDetector::isBlackAndWhite(TestImages::png(64, 64, 'gray')));
        $this->assertFalse(ImageBlackWhiteDetector::isBlackAndWhite(TestImages::png(64, 64, 'color')));
    }
}
