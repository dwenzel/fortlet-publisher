<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

/**
 * One page of a job.
 */
final readonly class JobEntry
{
    /**
     * @param int $level levels below the job's page; 0 for the page itself, negative for pages above it that the job includes
     */
    public function __construct(
        public int $uid,
        public int $job,
        public string $site,
        public string $target,
        public int $page,
        public int $level,
        public QueueAction $action,
        public EntryState $state,
        public string $reason,
        public ?\DateTimeImmutable $changedAt,
    ) {}
}
