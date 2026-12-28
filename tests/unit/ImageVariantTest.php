<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\components\ImageVariant;
use PHPUnit\Framework\TestCase;

class ImageVariantTest extends TestCase
{
    public function testNormalizeWidthRoundsUpToCanonicalWidths(): void
    {
        $this->assertSame(200, ImageVariant::normalizeWidth(0));
        $this->assertSame(200, ImageVariant::normalizeWidth(-50));
        $this->assertSame(200, ImageVariant::normalizeWidth(200));
        $this->assertSame(240, ImageVariant::normalizeWidth(201));
        $this->assertSame(240, ImageVariant::normalizeWidth(240));
        $this->assertSame(600, ImageVariant::normalizeWidth(241));
        $this->assertSame(600, ImageVariant::normalizeWidth(600));
        $this->assertSame(800, ImageVariant::normalizeWidth(601));
        $this->assertSame(1200, ImageVariant::normalizeWidth(801));
        $this->assertSame(1600, ImageVariant::normalizeWidth(1201));
        $this->assertSame(1600, ImageVariant::normalizeWidth(5000));
    }

    public function testCanonicalWidthsAreOrderedAndBounded(): void
    {
        $widths = ImageVariant::WIDTHS;
        $sorted = $widths;
        sort($sorted);

        $this->assertSame($sorted, $widths);
        $this->assertSame(ImageVariant::WIDTH_THUMB, $widths[0]);
        $this->assertSame(ImageVariant::WIDTH_VIEWER, $widths[count($widths) - 1]);
        $this->assertSame(ImageVariant::MIN_WIDTH, min($widths));
        $this->assertSame(ImageVariant::MAX_WIDTH, max($widths));
    }

    public function testValidDimensionsReturnNoError(): void
    {
        $this->assertNull(ImageVariant::validateDimensions(100, 100));
        $this->assertNull(ImageVariant::validateDimensions(4000, 3000));
    }
}
