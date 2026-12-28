<?php

declare(strict_types=1);

namespace humhub\modules\gallery_plus\tests\unit;

use humhub\modules\gallery_plus\models\GallerySearch;
use PHPUnit\Framework\TestCase;

class GalleryMemberSortTest extends TestCase
{
    public function testMemberOptionsAreSortedByDisplayedNameWithAccentsAndCase(): void
    {
        $options = [
            5 => 'émile zola',
            4 => 'Élodie Martin',
            3 => 'Sys Admin',
            2 => 'Annie Ditrardot',
            1 => 'Benoit Leclair',
            6 => 'Anne-Marie Deville',
            7 => 'zoé dupont',
        ];

        $sorted = GallerySearch::sortMemberOptions($options);

        $this->assertSame([
            6 => 'Anne-Marie Deville',
            2 => 'Annie Ditrardot',
            1 => 'Benoit Leclair',
            4 => 'Élodie Martin',
            5 => 'émile zola',
            3 => 'Sys Admin',
            7 => 'zoé dupont',
        ], $sorted);
    }

    public function testSameDisplayNameUsesMemberIdAsStableTieBreaker(): void
    {
        $options = [
            10 => 'Jean Dupont',
            2 => 'Jean Dupont',
            7 => 'Ana',
        ];

        $this->assertSame([
            7 => 'Ana',
            2 => 'Jean Dupont',
            10 => 'Jean Dupont',
        ], GallerySearch::sortMemberOptions($options));
    }

    public function testEmptyOrSingleOptionIsUnchanged(): void
    {
        $this->assertSame([], GallerySearch::sortMemberOptions([]));
        $this->assertSame([4 => 'Seul Membre'], GallerySearch::sortMemberOptions([4 => 'Seul Membre']));
    }
}
