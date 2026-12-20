<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

/**
 * Reads the publishing status of records per target from the local record,
 * without requests to the targets.
 */
final readonly class PublicationStatusService
{
    public function __construct(
        private PublicationRepository $repository,
    ) {}

    /**
     * @param string|null $currentChecksum checksum of the record's current data, null if it cannot be determined
     */
    public function statusOf(RecordReference $source, string $targetIdentifier, ?string $currentChecksum = null): PublicationStatus
    {
        return PublicationStatus::of($this->repository->find($source, $targetIdentifier), $currentChecksum);
    }
}
