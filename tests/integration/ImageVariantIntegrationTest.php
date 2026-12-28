<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\integration;

use humhub\modules\gallery_plus\components\ImageVariant;

class ImageVariantIntegrationTest extends GalleryIntegrationTestCase
{
    public function testInvalidDimensionsAreRejectedWithMessage(): void
    {
        $error = ImageVariant::validateDimensions(0, 100);
        $this->assertIsString($error);
        $this->assertNotSame('', $error);
    }

    public function testOversizedImageIsRejected(): void
    {
        $error = ImageVariant::validateDimensions(10000, 10000);
        $this->assertIsString($error);
        $this->assertNotSame('', $error);
        $this->assertNull(ImageVariant::validateDimensions(100, 100));
    }

    public function testInvalidSourceContentIsRejected(): void
    {
        $error = ImageVariant::validateSourceContent('not-an-image');
        $this->assertIsString($error);
        $this->assertNotSame('', $error);
    }
}
