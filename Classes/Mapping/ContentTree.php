<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * The slots of a page with their items, the content elements left out, and the records
 * whose independent items the slots refer to.
 */
final readonly class ContentTree
{
    /**
     * @param array<string, list<array<string, mixed>>> $slots
     * @param array<string, int> $leftOut number of elements by reason
     * @param list<array{table: string, record: array<string, mixed>}> $referenced the records whose
     *        independent items the slots refer to, each once, in the order of their first reference
     */
    public function __construct(
        public array $slots,
        public array $leftOut,
        public array $referenced = [],
    ) {}
}
