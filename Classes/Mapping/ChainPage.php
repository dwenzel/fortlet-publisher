<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * One page of a PageChain.
 */
final readonly class ChainPage
{
    public function __construct(
        public int $uid,
        public int $pid,
        public int $doktype,
        public bool $hidden,
        public string $title,
        public string $slug,
        public int $starttime = 0,
        public int $endtime = 0,
    ) {}

    /**
     * Whether the page is outside its start and end time at the given time, compared as for
     * content elements: it starts later, or its end time is set and reached.
     */
    public function isOutsideWindow(int $now): bool
    {
        return $this->starttime > $now || ($this->endtime > 0 && $this->endtime <= $now);
    }

    public function isSkipped(): bool
    {
        return in_array($this->doktype, PageChain::SKIPPED_TYPES, true);
    }

    /**
     * The last segment of the slug.
     */
    public function slugSegment(): string
    {
        $segments = explode('/', trim($this->slug, '/'));

        return (string)end($segments);
    }
}
