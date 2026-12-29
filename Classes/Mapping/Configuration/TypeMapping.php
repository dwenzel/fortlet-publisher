<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Configuration;

/**
 * The Fortlet type, data and slots of a page type or a content type.
 *
 * A content type with an include field has no type of its own: it is
 * replaced by the content elements it refers to. A `records` entry can declare
 * its publishing mode ($publish; null when it does not). A page entry can give its pages a
 * lifetime for browser caches in seconds ($maxAge; null when it does not).
 */
final readonly class TypeMapping
{
    /**
     * @param array<string, PropertyMapping> $data
     * @param array<string, SlotMapping> $slots
     */
    public function __construct(
        public string $location,
        public ?string $type,
        public array $data = [],
        public array $slots = [],
        public ?string $include = null,
        public ?RecordPublishing $publish = null,
        public ?int $maxAge = null,
    ) {}

    /**
     * The publishing mode of a `records` entry; `own` when the entry does not declare one.
     */
    public function publishing(): RecordPublishing
    {
        return $this->publish ?? RecordPublishing::Own;
    }

    public function followsPages(): bool
    {
        return $this->publishing() === RecordPublishing::WithPages;
    }
}
