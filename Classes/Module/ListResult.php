<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Status\PageStatus;

/**
 * The rows the publishing module shows, with the counts of the whole list.
 */
final readonly class ListResult
{
    /**
     * @param list<Target> $targets the targets shown
     * @param list<array{uid: int, default: int, level: int, title: string, hidden: bool, statuses: array<string, ?PageStatus>}> $rows the rows of the requested page
     * @param array<string, array<string, int>> $counts number of listed pages by target identifier and state, before the filter
     * @param int $total number of rows after the filter
     */
    public function __construct(
        public array $targets,
        public array $rows,
        public array $counts,
        public int $total,
        public int $rowsPage,
    ) {}

    public function rowsPages(): int
    {
        return max(1, (int)ceil($this->total / ListQuery::ROWS));
    }
}
