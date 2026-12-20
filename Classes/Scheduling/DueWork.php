<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Scheduling;

use Dwenzel\FortletPublisher\Publication\Publication;

/**
 * What a scheduled run has to look at on one target; each page appears once.
 */
final readonly class DueWork
{
    /**
     * @param list<Publication> $waiting pages waiting for a start time that is reached
     * @param list<Publication> $byPageTimes published pages at or below a page whose start or end time was reached
     * @param list<Publication> $byContentTimes published pages with a content element whose start or end time was reached
     */
    public function __construct(
        public array $waiting = [],
        public array $byPageTimes = [],
        public array $byContentTimes = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->waiting === [] && $this->byPageTimes === [] && $this->byContentTimes === [];
    }
}
