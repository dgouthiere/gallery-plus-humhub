<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\assets\GalleryManageAsset;
use humhub\modules\gallery_plus\assets\GalleryViewAsset;
use PHPUnit\Framework\TestCase;

class AssetSplitTest extends TestCase
{
    public function testViewAssetDoesNotForceManageScriptsOnEveryViewer(): void
    {
        $view = new GalleryViewAsset();
        $manage = new GalleryManageAsset();

        $this->assertNotContains(GalleryManageAsset::class, (array)$view->depends);
        $this->assertContains('js/gallery-manage.js', (array)$manage->js);
        $this->assertContains('js/gallery-autosave.js', (array)$manage->js);
    }
}
