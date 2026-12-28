<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Mapping\FileUsage;

/**
 * A batch entry with the record it publishes or removes, so that its result can be recorded.
 * A page's entry carries the independent items its data refers to.
 */
final readonly class SourcedEntry
{
    /**
     * @param ?list<RecordReference> $items the items a published page refers to; null when not known
     */
    public function __construct(
        public RecordReference $source,
        public BatchEntry $entry,
        public FileUsage $files = new FileUsage(),
        public ?array $items = null,
    ) {}

    public function kind(): PublicationKind
    {
        return $this->entry->kind === BatchEntry::PAGE ? PublicationKind::Page : PublicationKind::Item;
    }
}
