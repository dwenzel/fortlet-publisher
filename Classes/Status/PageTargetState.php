<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Dwenzel\FortletPublisher\Publication\Publication;

/**
 * The state of one page, or the item of one record, on one target, with the publication it is derived from.
 */
final readonly class PageTargetState
{
    public function __construct(
        public Publication $publication,
        public TargetState $state,
    ) {}

    /**
     * Whether the page is on the target: it was published and not removed since,
     * even if a later attempt failed.
     */
    public function isOnTarget(): bool
    {
        return $this->publication->isPublished();
    }

    /**
     * Whether "remove" does something: the page is on the target, or waits there for its start time.
     */
    public function canBeRemoved(): bool
    {
        return $this->isOnTarget() || $this->publication->isWaiting();
    }
}
