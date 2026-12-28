<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

/**
 * Publishing or removing a page with its subpages on one target, publishing pages chosen
 * below a page, or publishing chosen records of a page or folder, with the counts of its entries.
 */
final readonly class Job
{
    /**
     * @param int $depth levels below the page; 0 for all levels
     * @param array<value-of<EntryState>, int> $counts number of entries per state
     * @param bool $selection whether the job covers chosen pages below the page instead of the page with its subpages
     * @param bool $records whether the job covers chosen records of the page or folder instead of pages
     */
    public function __construct(
        public int $uid,
        public string $site,
        public string $target,
        public int $page,
        public int $depth,
        public QueueAction $action,
        public int $user,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $finishedAt,
        public ?\DateTimeImmutable $cancelledAt,
        public int $total,
        public array $counts = [],
        public bool $selection = false,
        public bool $records = false,
    ) {}

    public function count(EntryState $state): int
    {
        return $this->counts[$state->value] ?? 0;
    }

    public function isFinished(): bool
    {
        return $this->finishedAt !== null;
    }
}
