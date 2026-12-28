<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\integration;

use humhub\modules\gallery_plus\components\GalleryPhotoDraftService;
use humhub\modules\gallery_plus\models\Gallery;

class GalleryPhotoDraftServiceTest extends GalleryIntegrationTestCase
{
    public function testPendingDraftEntriesAreDetected(): void
    {
        $gallery = Gallery::find()->orderBy(['id' => SORT_ASC])->one();
        if ($gallery === null) {
            $this->markTestSkipped('Aucune galerie dans la base de test.');
        }

        $gallery->imageUploads = [];
        $gallery->removeImages = [];
        $gallery->imageOrder = [];
        $gallery->coverToken = null;

        $this->assertFalse(GalleryPhotoDraftService::hasPendingChanges($gallery, null));
        $this->assertFalse(GalleryPhotoDraftService::hasPendingChanges($gallery, ''));
        $this->assertFalse(GalleryPhotoDraftService::hasPendingChanges($gallery, '{}'));
        $this->assertFalse(GalleryPhotoDraftService::hasPendingChanges($gallery, 'not-json'));

        $this->assertTrue(GalleryPhotoDraftService::hasPendingChanges(
            $gallery,
            json_encode(['imageEdits' => ['1' => ['title' => 'Modifié']]])
        ));
        $this->assertTrue(GalleryPhotoDraftService::hasPendingChanges(
            $gallery,
            json_encode(['bulkTags' => ['1' => ['tagIds' => [1]]]])
        ));

        $gallery->imageUploads = [new \stdClass()];
        $this->assertTrue(GalleryPhotoDraftService::hasPendingChanges($gallery, null));

        $gallery->imageUploads = [];
        $gallery->removeImages = [1];
        $this->assertTrue(GalleryPhotoDraftService::hasPendingChanges($gallery, null));
    }
}
