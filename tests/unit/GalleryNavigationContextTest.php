<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\components\GalleryNavigationContext;
use PHPUnit\Framework\TestCase;

class GalleryNavigationContextTest extends TestCase
{
    public function testDefaultContextHasNoParameters(): void
    {
        $context = new GalleryNavigationContext();

        $this->assertFalse($context->isFullscreen());
        $this->assertSame([], $context->contextParams());
        $this->assertSame(['sort' => 'created_desc'], $context->params(['sort' => 'created_desc']));
    }

    public function testFullscreenAndReturnToPhotosParameters(): void
    {
        $fullscreen = new GalleryNavigationContext(true, false);
        $this->assertTrue($fullscreen->isFullscreen());
        $this->assertSame(['gpFullscreen' => 1], $fullscreen->contextParams());
        $this->assertSame(['sort' => 'x', 'gpFullscreen' => 1], $fullscreen->params(['sort' => 'x']));

        $return = new GalleryNavigationContext(false, true);
        $this->assertFalse($return->isFullscreen());
        $this->assertSame(['return' => 'photos'], $return->contextParams());

        $both = new GalleryNavigationContext(true, true);
        $this->assertSame(['return' => 'photos', 'gpFullscreen' => 1], $both->contextParams());
        $this->assertSame(['return' => 'photos', 'gpFullscreen' => 1], $both->params());
    }
}
