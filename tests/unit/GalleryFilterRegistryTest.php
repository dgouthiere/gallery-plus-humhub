<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\components\GalleryFilterEvent;
use humhub\modules\gallery_plus\components\GalleryFilterRegistry;
use PHPUnit\Framework\TestCase;
use yii\base\Event;

class GalleryFilterRegistryTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    public static array $applyCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$applyCalls = [];
    }

    protected function tearDown(): void
    {
        Event::off(GalleryFilterRegistry::class, GalleryFilterRegistry::EVENT_COLLECT);
        parent::tearDown();
    }

    private function registerDefinitions(): void
    {
        Event::on(GalleryFilterRegistry::class, GalleryFilterRegistry::EVENT_COLLECT, static function (GalleryFilterEvent $event): void {
            if ($event->scope === 'gallery') {
                $event->definitions[] = [
                    'id' => 'demo',
                    'scope' => 'gallery',
                    'block_label' => 'Démo',
                    'label' => 'Toutes les démos',
                    'options' => ['all' => 'Toutes', 'only' => 'Seulement'],
                    'default' => 'all',
                    'apply' => static function ($query, $value, $search): void {
                    },
                ];
            }

            if ($event->scope === 'image') {
                $event->definitions[] = [
                    'id' => 'vitrine',
                    'scope' => 'image',
                    'block_label' => 'Vitrine',
                    'label' => 'Photos Vitrine',
                    'options' => ['all' => 'Toutes', 'only' => 'Photos Vitrine'],
                    'default' => 'all',
                    'gallery_only' => true,
                    'apply' => static function ($query, $value, $search): void {
                        self::$applyCalls[] = ['value' => $value, 'search' => $search];
                    },
                ];
                $event->definitions[] = [
                    'id' => 'invalid_default',
                    'scope' => 'image',
                    'options' => ['first' => 'Premier', 'second' => 'Second'],
                    'default' => 'missing',
                ];
            }
        });
    }

    public function testDefinitionsAreScopedAndNormalized(): void
    {
        $this->registerDefinitions();

        $gallery = GalleryFilterRegistry::definitions('gallery');
        $this->assertCount(1, $gallery);
        $this->assertSame('demo', $gallery[0]['id']);
        $this->assertSame('all', $gallery[0]['default']);
        $this->assertSame('Démo', $gallery[0]['block_label']);

        $image = GalleryFilterRegistry::definitions('image');
        $this->assertCount(2, $image);
        $this->assertSame('vitrine', $image[0]['id']);
        $this->assertTrue($image[0]['gallery_only']);
        $this->assertSame('first', $image[1]['default'], 'Un défaut absent des options bascule sur la première option.');
    }

    public function testInvalidDefinitionsAreIgnored(): void
    {
        Event::on(GalleryFilterRegistry::class, GalleryFilterRegistry::EVENT_COLLECT, static function (GalleryFilterEvent $event): void {
            $event->definitions[] = ['scope' => 'gallery', 'options' => []];
            $event->definitions[] = ['id' => '  ', 'scope' => 'gallery'];
            $event->definitions[] = ['id' => 'wrong_scope', 'scope' => 'image'];
            $event->definitions[] = 'not-an-array';
        });

        $this->assertSame([], GalleryFilterRegistry::definitions('gallery'));
    }

    public function testNormalizeValueAndActiveFiltering(): void
    {
        $this->registerDefinitions();

        $definition = GalleryFilterRegistry::definitions('gallery')[0];
        $this->assertSame('all', GalleryFilterRegistry::normalizeValue($definition, null));
        $this->assertSame('all', GalleryFilterRegistry::normalizeValue($definition, 'unknown'));
        $this->assertSame('only', GalleryFilterRegistry::normalizeValue($definition, 'only'));
        $this->assertSame('all', GalleryFilterRegistry::normalizeValue($definition, ['only']));

        $this->assertSame([], GalleryFilterRegistry::active('gallery', []));
        $this->assertSame([], GalleryFilterRegistry::active('gallery', ['demo' => 'all']));
        $this->assertSame(0, GalleryFilterRegistry::countActive('gallery', ['demo' => 'all']));
        $this->assertFalse(GalleryFilterRegistry::hasActive('gallery', ['demo' => 'all']));

        $active = GalleryFilterRegistry::active('gallery', ['demo' => 'only']);
        $this->assertCount(1, $active);
        $this->assertSame('only', $active[0]['value']);
        $this->assertSame(1, GalleryFilterRegistry::countActive('gallery', ['demo' => 'only']));
        $this->assertTrue(GalleryFilterRegistry::hasActive('gallery', ['demo' => 'only']));

        $this->assertFalse(GalleryFilterRegistry::shouldExcludeNonGalleryPhotos(['vitrine' => 'all']));
        $this->assertTrue(GalleryFilterRegistry::shouldExcludeNonGalleryPhotos(['vitrine' => 'only']));
    }

    public function testApplyCallsOnlyActiveDefinitions(): void
    {
        $this->registerDefinitions();
        $search = (object)['keyword' => 'test'];

        GalleryFilterRegistry::apply('image', ['vitrine' => 'all'], new \stdClass(), $search);
        $this->assertSame([], self::$applyCalls);

        GalleryFilterRegistry::apply('image', ['vitrine' => 'only'], new \stdClass(), $search);
        $this->assertCount(1, self::$applyCalls);
        $this->assertSame('only', self::$applyCalls[0]['value']);
        $this->assertSame($search, self::$applyCalls[0]['search']);
    }
}
