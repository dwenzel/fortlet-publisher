<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * The slots of a page with their items, and the content elements left out.
 */
final readonly class ContentTree
{
    /**
     * @param array<string, list<array<string, mixed>>> $slots
     * @param array<string, int> $leftOut number of elements by reason
     */
    public function __construct(
        public array $slots,
        public array $leftOut,
    ) {}
}
