<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Selection;

/**
 * The parsed options of the converter `selection`: what the target picks at delivery.
 */
final readonly class SelectionMapping
{
    public const PICK = ['pages', 'items'];

    /**
     * @param 'pages'|'items' $pick
     * @param list<SelectionFilter> $filters
     * @param list<array{property: string, direction?: 'asc'|'desc'}> $order
     */
    public function __construct(
        public string $pick,
        public SelectionPart $types,
        public array $filters = [],
        public array $order = [],
        public ?SelectionPart $limit = null,
        public ?SelectionPart $offset = null,
        public ?SelectionPart $below = null,
    ) {}
}
