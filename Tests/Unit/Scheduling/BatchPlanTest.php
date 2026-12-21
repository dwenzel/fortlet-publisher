<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Scheduling;

use Dwenzel\FortletPublisher\Scheduling\BatchPlan;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BatchPlanTest extends TestCase
{
    #[Test]
    public function pagesAboveArePublishedFirstAndPagesBelowRemovedFirst(): void
    {
        /** @var BatchPlan<string> $plan */
        $plan = new BatchPlan();
        $plan->remove(2, 'remove offer');
        $plan->publish(3, 'publish detail');
        $plan->remove(3, 'remove conditions');
        $plan->publish(2, 'publish teaser');

        self::assertSame(
            [['publish teaser', 'publish detail', 'remove conditions', 'remove offer']],
            $plan->batches(50),
        );
    }

    #[Test]
    public function entriesAreCutIntoBatchesOfTheGivenSize(): void
    {
        /** @var BatchPlan<int> $plan */
        $plan = new BatchPlan();
        foreach (range(1, 120) as $entry) {
            $plan->remove(2, $entry);
        }

        $batches = $plan->batches(50);

        self::assertSame([50, 50, 20], array_map('count', $batches));
    }

    #[Test]
    public function emptyPlanHasNoBatches(): void
    {
        self::assertSame([], (new BatchPlan())->batches(50));
    }

    #[Test]
    public function itemsComeBeforeAllPages(): void
    {
        /** @var BatchPlan<string> $plan */
        $plan = new BatchPlan();
        $plan->publish(1, 'publish root');
        $plan->item('publish contact');
        $plan->remove(2, 'remove offer');
        $plan->item('publish second contact');

        self::assertSame(
            [['publish contact', 'publish second contact'], ['publish root', 'remove offer']],
            $plan->batches(2),
        );
    }

    #[Test]
    public function itemRemovalsComeAfterAllPages(): void
    {
        /** @var BatchPlan<string> $plan */
        $plan = new BatchPlan();
        $plan->removeItem('remove contact');
        $plan->remove(2, 'remove offer');
        $plan->publish(1, 'publish root');
        $plan->item('publish contact');

        self::assertSame(
            [['publish contact', 'publish root', 'remove offer', 'remove contact']],
            $plan->batches(50),
        );
    }
}
