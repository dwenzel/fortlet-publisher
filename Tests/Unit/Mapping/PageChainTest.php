<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping;

use Dwenzel\FortletPublisher\Mapping\ChainPage;
use Dwenzel\FortletPublisher\Mapping\PageChain;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageChainTest extends TestCase
{
    private const NOW = 1_800_000_000;

    #[Test]
    public function pageAboveBeforeItsStartBlocks(): void
    {
        $above = self::page(2, starttime: self::NOW + 60);

        self::assertSame($above, self::chain($above)->blocking(self::NOW));
    }

    #[Test]
    public function pageAboveAfterItsEndBlocks(): void
    {
        $above = self::page(2, endtime: self::NOW);

        self::assertSame($above, self::chain($above)->blocking(self::NOW));
    }

    #[Test]
    public function pageAboveWithinItsWindowDoesNotBlock(): void
    {
        $above = self::page(2, starttime: self::NOW - 60, endtime: self::NOW + 60);

        self::assertNull(self::chain($above)->blocking(self::NOW));
    }

    #[Test]
    public function endedFolderIsSkipped(): void
    {
        self::assertNull(self::chain(self::page(2, doktype: 254, endtime: self::NOW - 60))->blocking(self::NOW));
    }

    #[Test]
    public function hiddenPageAboveStillBlocks(): void
    {
        $above = self::page(2, hidden: true);

        self::assertSame($above, self::chain($above)->blocking(self::NOW));
    }

    #[Test]
    public function thePageItselfIsNotChecked(): void
    {
        $chain = new PageChain([self::page(3, endtime: self::NOW - 60), self::page(1)]);

        self::assertNull($chain->blocking(self::NOW));
    }

    private static function chain(ChainPage $above): PageChain
    {
        return new PageChain([self::page(3), $above, self::page(1)]);
    }

    private static function page(int $uid, int $doktype = 1, bool $hidden = false, int $starttime = 0, int $endtime = 0): ChainPage
    {
        return new ChainPage($uid, $uid - 1, $doktype, $hidden, 'Page ' . $uid, '/page-' . $uid, $starttime, $endtime);
    }
}
