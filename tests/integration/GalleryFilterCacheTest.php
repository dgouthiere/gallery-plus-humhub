<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\integration;

use humhub\modules\gallery_plus\components\GalleryFilterCache;
use humhub\modules\gallery_plus\Events;
use humhub\modules\gallery_plus\models\Gallery;
use humhub\modules\gallery_plus\models\GalleryImage;
use humhub\modules\space\models\Membership;
use humhub\modules\space\models\Space;
use Yii;
use yii\db\AfterSaveEvent;

class GalleryFilterCacheTest extends GalleryIntegrationTestCase
{
    public function testVersionIsStableAndInvalidated(): void
    {
        $space = $this->firstSpace();
        $containerId = GalleryFilterCache::scopeId($space);
        $this->assertGreaterThan(0, $containerId);

        $v1 = GalleryFilterCache::version($containerId);
        $this->assertNotSame('', $v1);
        $this->assertNotSame('0', $v1);
        $this->assertSame($v1, GalleryFilterCache::version($containerId));

        GalleryFilterCache::invalidateContainer($containerId);
        $v2 = GalleryFilterCache::version($containerId);
        $this->assertNotSame($v1, $v2);

        GalleryFilterCache::invalidateSpace($space);
        $v3 = GalleryFilterCache::version($containerId);
        $this->assertNotSame($v2, $v3);

        $this->assertSame('0', GalleryFilterCache::version(0));
        GalleryFilterCache::invalidateContainer(0);
        $this->assertSame('0', GalleryFilterCache::version(0));
    }

    public function testRememberCachesResultPerSearchUntilInvalidation(): void
    {
        $space = $this->firstSpace();
        $containerId = GalleryFilterCache::scopeId($space);
        $calls = 0;
        $producer = static function () use (&$calls): array {
            $calls++;
            return ['call' => $calls, 'items' => [1, 2]];
        };

        $searchA = (object)['keyword' => 'expo', 'sort' => 'created_desc'];
        $searchB = (object)['keyword' => 'portrait', 'sort' => 'created_desc'];

        $first = GalleryFilterCache::remember($space, 'gallery', $searchA, $producer);
        $second = GalleryFilterCache::remember($space, 'gallery', $searchA, $producer);
        $this->assertSame(1, $calls);
        $this->assertSame($first, $second);
        $this->assertSame(['call' => 1, 'items' => [1, 2]], $first);

        $other = GalleryFilterCache::remember($space, 'gallery', $searchB, $producer);
        $this->assertSame(2, $calls);
        $this->assertSame(['call' => 2, 'items' => [1, 2]], $other);

        GalleryFilterCache::invalidateContainer($containerId);
        $third = GalleryFilterCache::remember($space, 'gallery', $searchA, $producer);
        $this->assertSame(3, $calls);
        $this->assertSame(['call' => 3, 'items' => [1, 2]], $third);
    }

    public function testEventInvalidatesCacheForSender(): void
    {
        $space = $this->firstSpace();
        $containerId = GalleryFilterCache::scopeId($space);
        $before = GalleryFilterCache::version($containerId);

        $gallery = Gallery::find()->one();
        if ($gallery === null) {
            $this->markTestSkipped('Aucune galerie dans la base de test.');
        }

        Events::onGalleryFilterDataChanged(new AfterSaveEvent(['sender' => $gallery]));
        $this->assertNotSame($before, GalleryFilterCache::version($containerId));

        $image = GalleryImage::find()->one();
        if ($image === null) {
            $this->markTestSkipped('Aucune image de galerie dans la base de test.');
        }

        $before = GalleryFilterCache::version($containerId);
        Events::onGalleryFilterDataChanged(new AfterSaveEvent(['sender' => $image]));
        $this->assertNotSame($before, GalleryFilterCache::version($containerId));
    }

    public function testMembershipLastVisitDoesNotInvalidateCache(): void
    {
        $space = $this->firstSpace();
        $containerId = GalleryFilterCache::scopeId($space);
        $before = GalleryFilterCache::version($containerId);

        Events::onGalleryFilterMembershipChanged(new AfterSaveEvent([
            'sender' => $space,
            'changedAttributes' => ['last_visit' => '2026-12-27 10:00:00', 'updated_at' => '2026-12-27 10:00:00'],
        ]));
        $this->assertSame($before, GalleryFilterCache::version($containerId));

        Events::onGalleryFilterMembershipChanged(new AfterSaveEvent([
            'sender' => $space,
            'changedAttributes' => ['status' => '1'],
        ]));
        $this->assertNotSame($before, GalleryFilterCache::version($containerId));
    }
}
