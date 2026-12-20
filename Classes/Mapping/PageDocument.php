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
     */
    public function __construct(
        public RecordReference $source,
        public string $siteIdentifier,
        public string $fortletId,
        public array $document,
    ) {}
}
