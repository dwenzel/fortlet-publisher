<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Publication\RecordReference;

/**
 * A record mapped to an independent item: the document for the target and what it was made from.
 */
final readonly class ItemDocument
{
    /**
     * @param array<string, mixed> $document
     * @param array<string, int> $leftOut number of related records not published, by reason
     * @param FileUsage $files the files and file reference fields the document was mapped from
     * @param list<array{'page'|'item', string}> $selectionTypes the kinds and names of the types its selections pick
     */
    public function __construct(
        public RecordReference $source,
        public string $siteIdentifier,
        public string $fortletId,
        public array $document,
        public array $leftOut = [],
        public FileUsage $files = new FileUsage(),
        public array $selectionTypes = [],
    ) {}
}
