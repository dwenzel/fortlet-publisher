<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Dwenzel\FortletPublisher\Client\OutcomeKind;

/**
 * The publishing status of a record on one target, derived from the local
 * publication record only.
 */
final readonly class PublicationStatus
{
    private function __construct(
        public PublicationState $state,
        public ?\DateTimeImmutable $publishedAt,
        public ?\DateTimeImmutable $failedAt,
        public ?OutcomeKind $failureKind,
        public string $failureMessage,
        public ?\DateTimeImmutable $waitsUntil = null,
    ) {}

    /**
     * @param string|null $currentChecksum checksum of the record's current data, null if it cannot be determined
     */
    public static function of(?Publication $publication, ?string $currentChecksum = null): self
    {
        if ($publication === null) {
            return new self(PublicationState::NotPublished, null, null, null, '');
        }

        $state = match (true) {
            !$publication->isPublished() => PublicationState::NotPublished,
            $currentChecksum === null, $currentChecksum === $publication->checksum => PublicationState::Published,
            default => PublicationState::Changed,
        };

        return new self(
            $state,
            $publication->publishedAt,
            $publication->failedAt,
            $publication->failureKind,
            $publication->failureMessage,
            $publication->waitsUntil,
        );
    }

    /**
     * Whether the record waits for its start time to be published on the target.
     */
    public function isWaiting(): bool
    {
        return $this->waitsUntil !== null;
    }

    public function hasFailure(): bool
    {
        return $this->failedAt !== null;
    }
}
