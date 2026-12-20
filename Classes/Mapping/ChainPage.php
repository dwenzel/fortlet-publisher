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
    ) {}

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
