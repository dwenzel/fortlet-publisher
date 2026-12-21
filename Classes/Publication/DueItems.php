<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

/**
 * The independent items a page refers to that have to be sent to a target with it.
 */
final readonly class DueItems
{
    /**
     * @param list<SourcedEntry> $entries items the target does not hold as they are now
     * @param bool $missing whether one of them is not on the target at all; a page that refers to it
     *             has to be sent again, as the target dropped the reference with the item
     * @param array<string, bool> $planned the ids of the entries with whether each was missing, for planning
     */
    public function __construct(
        public array $entries = [],
        public bool $missing = false,
        public array $planned = [],
    ) {}
}
