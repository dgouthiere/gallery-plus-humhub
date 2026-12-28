<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\integration;

use humhub\modules\gallery_plus\components\GalleryTagService;
use humhub\modules\gallery_plus\models\GalleryImageTag;

class GalleryTagServiceTest extends GalleryIntegrationTestCase
{
    public function testResolveKeywordsCreatesNormalizedDeduplicatedTagsInSpace(): void
    {
        $space = $this->firstSpace();
        $name = 'TestTag' . random_int(10000, 99999);

        $tags = GalleryTagService::resolveKeywords([
            '  ' . $name . '  ',
            strtolower($name),
            $name . ',invalide',
            str_repeat('a', 51),
            '',
        ], $space);

        $this->assertCount(1, $tags);
        $this->assertSame($name, $tags[0]->name);
        $this->assertSame('keyword', $tags[0]->getCategoryValue());
        $this->assertSame((int)$space->contentcontainer_id, (int)$tags[0]->contentcontainer_id);

        $again = GalleryTagService::resolveKeywords([$name], $space);
        $this->assertCount(1, $again);
        $this->assertSame((int)$tags[0]->id, (int)$again[0]->id, 'Un mot-clé existant est réutilisé.');

        $found = GalleryImageTag::findByNameInSpace($name, $space);
        $this->assertNotNull($found);
        $this->assertSame((int)$tags[0]->id, (int)$found->id);
    }

    public function testResolveKeywordsLimitsToThirtyTags(): void
    {
        $space = $this->firstSpace();
        $prefix = 'Limite' . random_int(10000, 99999) . '-';
        $names = [];
        for ($i = 1; $i <= 35; $i++) {
            $names[] = $prefix . $i;
        }

        $tags = GalleryTagService::resolveKeywords($names, $space);
        $this->assertCount(30, $tags);
    }

    public function testSuggestionsReturnsTagWithZeroCountForUnusedKeyword(): void
    {
        $space = $this->firstSpace();
        $name = 'Suggest' . random_int(10000, 99999);
        GalleryTagService::resolveKeywords([$name], $space);

        $suggestions = GalleryTagService::suggestions($space, 'keyword', $name);
        $this->assertNotEmpty($suggestions);
        $this->assertSame($name, $suggestions[0]['name']);
        $this->assertSame(0, $suggestions[0]['count']);
        $this->assertGreaterThan(0, $suggestions[0]['id']);

        // Unknown category falls back to keyword and does not fail.
        $fallback = GalleryTagService::suggestions($space, 'unknown', $name);
        $this->assertNotEmpty($fallback);
    }

    public function testResolveGenreTagsFiltersByCategory(): void
    {
        $space = $this->firstSpace();
        $genre = GalleryImageTag::findByCategory('genre', $space)->one();
        if ($genre === null) {
            $this->markTestSkipped('Aucun genre par défaut dans la base de test.');
        }

        $found = GalleryTagService::resolveGenreTags([(int)$genre->id], $space);
        $this->assertCount(1, $found);
        $this->assertSame((int)$genre->id, (int)$found[0]->id);

        $this->assertSame([], GalleryTagService::resolveGenreTags([], $space));
    }
}
