<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Scheduling;

/**
 * Orders the entries of a run and cuts them into batches, so that dependencies across batches
 * hold: independent items are published before all pages, which may refer to them; pages above
 * are published before the pages below them, removed pages below are removed before the pages
 * above them; independent items are removed after all pages, which no longer refer to them.
 *
 * @template T
 */
final class BatchPlan
{
    /** @var list<T> */
    private array $items = [];

    /** @var list<array{int, T}> */
    private array $publications = [];

    /** @var list<T> */
    private array $itemRemovals = [];

    /**
     * @param T $entry the publication of an independent item
     */
    public function item(mixed $entry): void
    {
        $this->items[] = $entry;
    }

    /**
     * @param T $entry the removal of an independent item
     */
    public function removeItem(mixed $entry): void
    {
        $this->itemRemovals[] = $entry;
    }

    /** @var list<array{int, T}> */
    private array $removals = [];

    /**
     * @param int $depth number of pages from the root page to the page
     * @param T $entry
     */
    public function publish(int $depth, mixed $entry): void
    {
        $this->publications[] = [$depth, $entry];
    }

    /**
     * @param int $depth number of pages from the root page to the page
     * @param T $entry
     */
    public function remove(int $depth, mixed $entry): void
    {
        $this->removals[] = [$depth, $entry];
    }

    /**
     * @param positive-int $size
     * @return list<list<T>>
     */
    public function batches(int $size): array
    {
        $publications = $this->publications;
        $removals = $this->removals;
        usort($publications, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        usort($removals, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
        $entries = [...$this->items, ...array_map(static fn(array $planned): mixed => $planned[1], [...$publications, ...$removals]), ...$this->itemRemovals];

        return array_chunk($entries, $size);
    }
}
