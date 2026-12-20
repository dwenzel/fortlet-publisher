<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping;

use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FileUsageCollectorTest extends TestCase
{
    #[Test]
    public function collectsFilesAndFieldsOnceAndSorted(): void
    {
        $collector = new FileUsageCollector();

        [$result, $usage] = $collector->collect(static function () use ($collector): string {
            $collector->file(7);
            $collector->file(3);
            $collector->file(7);
            $collector->field('tt_content', 12, 'image');
            $collector->field('pages', 1, 'media');
            $collector->field('tt_content', 12, 'image');

            return 'mapped';
        });

        self::assertSame('mapped', $result);
        self::assertEquals(new FileUsage([3, 7], [['pages', 1, 'media'], ['tt_content', 12, 'image']]), $usage);
    }

    #[Test]
    public function nestedCollectionsReportToTheOuterOneToo(): void
    {
        $collector = new FileUsageCollector();

        [[, $inner], $outer] = $collector->collect(static function () use ($collector): array {
            $collector->file(1);

            return $collector->collect(static fn() => $collector->file(2));
        });

        self::assertSame([2], $inner->files);
        self::assertSame([1, 2], $outer->files);
    }

    #[Test]
    public function reportsOutsideACollectionAndInvalidUidsAreIgnored(): void
    {
        $collector = new FileUsageCollector();
        $collector->file(5);

        [, $usage] = $collector->collect(static function () use ($collector): void {
            $collector->file(0);
            $collector->field('pages', 0, 'media');
        });

        self::assertTrue($usage->isEmpty());
    }

    #[Test]
    public function aFailedOperationClosesItsCollection(): void
    {
        $collector = new FileUsageCollector();
        try {
            $collector->collect(static fn() => throw new \RuntimeException('failed'));
        } catch (\RuntimeException) {
        }

        [, $usage] = $collector->collect(static fn() => null);
        $collector->file(4);

        self::assertTrue($usage->isEmpty());
    }
}
