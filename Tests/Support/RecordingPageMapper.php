<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Support;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageDocument;
use Dwenzel\FortletPublisher\Mapping\PageMapper;

/**
 * Maps with another page mapper and records the target each page was mapped for.
 */
final class RecordingPageMapper implements PageMapper
{
    /** @var list<array{int, ?string}> page uid and target identifier of each map() call */
    public array $mapped = [];

    /** files and fields to report for every mapped page instead of the inner mapper's */
    public ?FileUsage $files = null;

    public function __construct(
        private readonly PageMapper $inner,
    ) {}

    public function map(int $pageUid, ?Target $target = null): PageDocument
    {
        $this->mapped[] = [$pageUid, $target?->identifier];

        $document = $this->inner->map($pageUid, $target);

        return $this->files === null ? $document
            : new PageDocument($document->source, $document->siteIdentifier, $document->fortletId, $document->document, $document->leftOut, $this->files);
    }

    public function isPublishable(int $pageUid): bool
    {
        return $this->inner->isPublishable($pageUid);
    }

    public function refusal(int $pageUid): ?NotPublishable
    {
        return $this->inner->refusal($pageUid);
    }
}
