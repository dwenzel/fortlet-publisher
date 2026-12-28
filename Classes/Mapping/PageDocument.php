<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Publication\RecordReference;

/**
 * A mapped page: the document for the target and what it was made from.
 */
final readonly class PageDocument
{
    /**
     * @param array<string, mixed> $document
     * @param array<string, int> $leftOut number of content elements not published, by reason
     * @param FileUsage $files the files and file reference fields the document was mapped from
     * @param list<ItemDocument> $items the independent items the document refers to
     * @param list<array{'page'|'item', string}> $selectionTypes the kinds and names of the types its selections pick
     */
    public function __construct(
        public RecordReference $source,
        public string $siteIdentifier,
        public string $fortletId,
        public array $document,
        public array $leftOut = [],
        public FileUsage $files = new FileUsage(),
        public array $items = [],
        public array $selectionTypes = [],
    ) {}

    /**
     * The records of the independent items the document refers to.
     *
     * @return list<RecordReference>
     */
    public function itemSources(): array
    {
        return array_map(static fn(ItemDocument $item): RecordReference => $item->source, $this->items);
    }
}
