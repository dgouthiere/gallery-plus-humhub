<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\assets\DropZoneAsset;
use humhub\modules\gallery_plus\assets\GalleryBaseAsset;
use humhub\modules\gallery_plus\assets\GalleryFiltersAsset;
use humhub\modules\gallery_plus\assets\GalleryFullscreenAsset;
use humhub\modules\gallery_plus\assets\GalleryGridAsset;
use humhub\modules\gallery_plus\assets\GalleryListAsset;
use humhub\modules\gallery_plus\assets\GalleryManageAsset;
use humhub\modules\gallery_plus\assets\GalleryStyleAsset;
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

    public function testStylesheetsAreLoadedByUsage(): void
    {
        $this->assertSame(['css/gallery-heading.css'], (array)(new GalleryStyleAsset())->css);
        $this->assertSame([
            'css/gallery-forms.css',
            'css/gallery-confirm-image.css',
            'css/gallery-manage.css',
        ], (array)(new GalleryBaseAsset())->css);
        $this->assertSame([
            'css/gallery-layout.css',
            'css/gallery-grid.css',
        ], (array)(new GalleryGridAsset())->css);
        $this->assertSame(['css/gallery-list.css'], (array)(new GalleryListAsset())->css);
        $this->assertContains(GalleryFiltersAsset::class, (array)(new GalleryListAsset())->depends);
        $this->assertSame(['css/gallery-dropzone.css'], (array)(new DropZoneAsset())->css);
        $this->assertSame([
            'css/gallery-view.css',
            'css/gallery-viewer.css',
        ], (array)(new GalleryViewAsset())->css);
        $this->assertSame(['css/gallery-fullscreen.css'], (array)(new GalleryFullscreenAsset())->css);
    }
}
