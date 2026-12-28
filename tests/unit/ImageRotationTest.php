<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\components\ImageRotation;
use humhub\modules\gallery_plus\tests\support\TestImages;
use PHPUnit\Framework\TestCase;

class ImageRotationTest extends TestCase
{
    public function testRotatePngBy90And180And270(): void
    {
        if (!TestImages::gdAvailable() || !function_exists('imagerotate')) {
            $this->markTestSkipped('GD avec imagerotate est requis pour les tests de rotation.');
        }

        $source = TestImages::png(40, 20);

        $rotated90 = ImageRotation::rotateContent($source, 90);
        $this->assertSame('image/png', $rotated90['mimeType']);
        $this->assertSame(20, $rotated90['width']);
        $this->assertSame(40, $rotated90['height']);
        $size90 = getimagesizefromstring($rotated90['content']);
        $this->assertIsArray($size90);
        $this->assertSame(20, $size90[0]);
        $this->assertSame(40, $size90[1]);

        $rotated180 = ImageRotation::rotateContent($source, 180);
        $this->assertSame(40, $rotated180['width']);
        $this->assertSame(20, $rotated180['height']);
        $this->assertNotSame($source, $rotated180['content']);

        $rotated270 = ImageRotation::rotateContent($source, 270);
        $this->assertSame(20, $rotated270['width']);
        $this->assertSame(40, $rotated270['height']);
    }
}
