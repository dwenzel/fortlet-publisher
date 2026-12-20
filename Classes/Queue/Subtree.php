<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

/**
 * The pages of a subtree a job can cover, and those left out with their reason, each with its
 * level below the subtree's page (0 for the page itself).
 */
final readonly class Subtree
{
    /** Depths offered to editors; 0 stands for all levels */
    public const DEPTHS = [1, 2, 3, 4, 0];

    /**
     * @param array<int, int> $pages level by page uid, in tree order
     * @param list<array{int, string}> $leftOut level and reason of each page left out
     */
    public function __construct(
        public array $pages,
        public array $leftOut = [],
    ) {}

    /**
     * The pages down to a depth.
     *
     * @param int $depth levels below the page; 0 for all levels
     * @return array<int, int> level by page uid
     */
    public function pages(int $depth): array
    {
        return $depth === 0 ? $this->pages : array_filter($this->pages, static fn(int $level): bool => $level <= $depth);
    }

    /**
     * Number of pages left out down to a depth, by reason, most frequent first.
     *
     * @return array<string, int>
     */
    public function leftOut(int $depth): array
    {
        $counts = [];
        foreach ($this->leftOut as [$level, $reason]) {
            if ($depth === 0 || $level <= $depth) {
                $counts[$reason] = ($counts[$reason] ?? 0) + 1;
            }
        }
        arsort($counts);

        return $counts;
    }
}
