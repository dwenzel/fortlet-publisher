<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Status\PageStatus;

/**
 * The rows the publishing module shows as a tree, with the counts of the whole list.
 *
 * @phpstan-type TreeRow array{uid: int, default: int, level: int, title: string, record: array<string, mixed>, kind: RowKind, statuses: array<string, ?PageStatus>, lines: list<bool>, last: bool, publishedBelow: bool, refusal: ?NotPublishable}
 */
final readonly class ListResult
{
    /**
     * @param list<Target> $targets the targets shown
     * @param list<TreeRow> $rows the rows shown, in tree order, at most ListQuery::LIMIT; `lines`
     *        says for each level above the row's, from level 1, whether a tree line continues there
     * @param array<string, array<string, int>> $counts number of listed pages by target identifier and state, before the filter
     * @param int $total number of rows of the tree before the limit
     * @param int $listed number of pages that match the filter, or of all listed pages without one
     */
    public function __construct(
        public array $targets,
        public array $rows,
        public array $counts,
        public int $total,
        public int $listed,
    ) {}

    public function isCut(): bool
    {
        return $this->total > count($this->rows);
    }
}
