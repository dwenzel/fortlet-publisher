<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * Where the entries of a slot come from.
 *
 * - column only: content elements of the page in that column (page slots)
 * - parentField, optionally column: content elements that name the holder as parent
 * - relation: records related to the holder through that field, mapped to itemType
 * - relation with independent: references to the independent items of the related records,
 *   mapped by the records section of the mapping
 */
final readonly class SlotMapping
{
    /**
     * @param array<string, PropertyMapping> $data data of related records (relation slots only)
     * @param array<string, SlotMapping> $slots slots of related records (relation slots only)
     */
    public function __construct(
        public string $location,
        public ?int $column = null,
        public ?string $parentField = null,
        public ?string $relation = null,
        public ?string $itemType = null,
        public array $data = [],
        public array $slots = [],
        public bool $independent = false,
    ) {}
}
