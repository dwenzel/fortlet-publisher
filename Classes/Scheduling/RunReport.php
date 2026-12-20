<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Scheduling;

use Dwenzel\FortletPublisher\Configuration\Target;

/**
 * What a scheduled run did on one target.
 */
final class RunReport
{
    public const PUBLISHED = 'published';
    public const REMOVED = 'removed';
    public const REPUBLISHED = 'republished';

    public int $published = 0;
    public int $removed = 0;
    public int $republished = 0;

    /** Queued entries handled by the run, failed ones included */
    public int $queueSent = 0;

    /** Queued entries that failed */
    public int $queueFailed = 0;

    /** @var list<array{string, string}> page and reason */
    public array $failures = [];

    /** Whether a batch request failed as a whole; the run then acts on the same window again. */
    public bool $requestFailed = false;

    /** Whether another run held the lock of this site and target. */
    public bool $skipped = false;

    public function __construct(
        public readonly Target $target,
    ) {}

    /**
     * @param self::PUBLISHED|self::REMOVED|self::REPUBLISHED $what
     */
    public function count(string $what): void
    {
        match ($what) {
            self::PUBLISHED => $this->published++,
            self::REMOVED => $this->removed++,
            self::REPUBLISHED => $this->republished++,
        };
    }

    public function fail(string $page, string $reason): void
    {
        $this->failures[] = [$page, $reason];
    }

    public function hasFailures(): bool
    {
        return $this->failures !== [] || $this->requestFailed;
    }
}
