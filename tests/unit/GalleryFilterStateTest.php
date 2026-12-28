<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\components\GalleryFilterState;
use PHPUnit\Framework\TestCase;

class GalleryFilterStateTest extends TestCase
{
    public function testPruneParamsKeepsMeaningfulValuesOnly(): void
    {
        $params = [
            'keyword' => '  Bruxelles  ',
            'sort' => 'created_desc', // default -> removed
            'group' => 'none', // default -> removed
            'colorMode' => 'bw',
            'source' => 'all', // default -> removed
            'photoType' => 'all', // default -> removed
            'mine' => '0', // default -> removed
            'hasLikes' => '1',
            'projectId' => '0', // default -> removed
            'statuses' => ['1', '1', '', null, '2'],
            'unknown' => 'ignored',
            'filters' => [
                'vitrine' => 'only',
                'empty' => '',
                'default' => 'all',
                'nested' => ['bad'],
            ],
        ];

        $clean = GalleryFilterState::pruneParams($params);

        $this->assertSame('Bruxelles', $clean['keyword']);
        $this->assertSame('bw', $clean['colorMode']);
        $this->assertSame('1', $clean['hasLikes']);
        $this->assertSame(['1', '2'], $clean['statuses']);
        $this->assertSame(['vitrine' => 'only'], $clean['filters']);
        $this->assertArrayNotHasKey('sort', $clean);
        $this->assertArrayNotHasKey('group', $clean);
        $this->assertArrayNotHasKey('source', $clean);
        $this->assertArrayNotHasKey('photoType', $clean);
        $this->assertArrayNotHasKey('mine', $clean);
        $this->assertArrayNotHasKey('projectId', $clean);
        $this->assertArrayNotHasKey('unknown', $clean);
    }

    public function testPruneParamsHandlesEmptyAndInvalidFilters(): void
    {
        $this->assertSame([], GalleryFilterState::pruneParams([]));
        $this->assertSame([], GalleryFilterState::pruneParams([
            'keyword' => '   ',
            'statuses' => ['', []],
            'filters' => 'not-an-array',
        ]));
        $this->assertSame([], GalleryFilterState::pruneParams([
            'filters' => ['vitrine' => 'all', 'nested' => ['x']],
        ]));
    }

    public function testHashSearchIsStableAndOrderIndependent(): void
    {
        $searchA = (object)[
            'keyword' => '  expo ',
            'statuses' => [2, 1],
            'filters' => ['b' => '2', 'a' => '1'],
            'ignored' => 'value',
        ];
        $searchB = (object)[
            'keyword' => 'expo',
            'statuses' => [1, 2],
            'filters' => ['a' => '1', 'b' => '2'],
            'ignored' => 'other',
        ];
        $searchC = (object)[
            'keyword' => 'expo',
            'statuses' => [1, 3],
            'filters' => ['a' => '1', 'b' => '2'],
        ];

        $hashA = GalleryFilterState::hashSearch($searchA);
        $this->assertNotSame('', $hashA);
        $this->assertSame($hashA, GalleryFilterState::hashSearch($searchB));
        $this->assertNotSame($hashA, GalleryFilterState::hashSearch($searchC));
        $this->assertSame('', GalleryFilterState::hashSearch('not-an-object'));
        $this->assertSame('', GalleryFilterState::hashSearch(null));
    }
}
