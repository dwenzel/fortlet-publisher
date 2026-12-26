<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\Violation;

/**
 * What is known locally about a record on one target: the last successful
 * publication (if any) and the last failed attempt since then (if any).
 */
final readonly class Publication
{
    /**
     * @param list<Violation> $failureViolations the target's violations of the recorded failure
     */
    public function __construct(
        public RecordReference $source,
        public string $site,
        public string $target,
        public string $fortletId,
        public PublicationKind $kind,
        public ?\DateTimeImmutable $publishedAt,
        public string $checksum,
        public ?\DateTimeImmutable $failedAt = null,
        public ?OutcomeKind $failureKind = null,
        public string $failureMessage = '',
        public ?\DateTimeImmutable $waitsUntil = null,
        public ?\DateTimeImmutable $confirmedAt = null,
        public int $uid = 0,
        public array $failureViolations = [],
    ) {}

    /**
     * Since when the target holds the data as it is now: its last publication, or the
     * later check of a queued job that found the data unchanged.
     */
    public function currentSince(): ?\DateTimeImmutable
    {
        if ($this->publishedAt === null) {
            return null;
        }

        return $this->confirmedAt !== null && $this->confirmedAt > $this->publishedAt ? $this->confirmedAt : $this->publishedAt;
    }

    /**
     * Whether the record waits for its start time to be published on the target.
     */
    public function isWaiting(): bool
    {
        return $this->waitsUntil !== null;
    }

    public function isPublished(): bool
    {
        return $this->publishedAt !== null;
    }

    public function hasFailure(): bool
    {
        return $this->failedAt !== null;
    }
}
