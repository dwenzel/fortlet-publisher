<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Dwenzel\FortletPublisher\Queue\QueueAction;

/**
 * The status of one page on one target as the backend shows it: the state derived from the
 * publication record (if there is one), a queued action (if any) and the text for editors.
 */
final readonly class PageStatus
{
    /** Ranks in their order of importance, most important first */
    public const FAILED = 5;
    public const EDITED = 4;
    public const QUEUED = 3;
    public const WAITING = 2;
    public const PUBLISHED = 1;
    public const NONE = 0;

    public function __construct(
        public string $target,
        public string $targetLabel,
        public ?PageTargetState $detail,
        public ?QueueAction $queued,
        public string $text,
        public int $rank,
    ) {}

    /**
     * The recorded state; "not published" without a record.
     */
    public function state(): TargetState
    {
        return $this->detail->state ?? TargetState::NotPublished;
    }

    public function isWaiting(): bool
    {
        return $this->detail?->publication->isWaiting() ?? false;
    }

    public function publishedAt(): ?\DateTimeImmutable
    {
        return $this->detail !== null && $this->detail->isOnTarget() ? $this->detail->publication->publishedAt : null;
    }
}
