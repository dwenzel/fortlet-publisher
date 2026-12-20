<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Support;

use Dwenzel\FortletPublisher\Configuration\Target;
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

    public function __construct(
        private readonly PageMapper $inner,
    ) {}

    public function map(int $pageUid, ?Target $target = null): PageDocument
    {
        $this->mapped[] = [$pageUid, $target?->identifier];

        return $this->inner->map($pageUid, $target);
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
