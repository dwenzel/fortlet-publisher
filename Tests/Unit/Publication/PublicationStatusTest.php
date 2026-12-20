<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Publication;

use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationState;
use Dwenzel\FortletPublisher\Publication\PublicationStatus;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PublicationStatusTest extends UnitTestCase
{
    private static function publication(
        ?\DateTimeImmutable $publishedAt,
        string $checksum = 'A',
        ?\DateTimeImmutable $failedAt = null,
        ?\DateTimeImmutable $waitsUntil = null,
    ): Publication {
        return new Publication(
            new RecordReference('pages', 42),
            'main',
            'preview',
            '86f7183b-4975-5ded-a6a6-b48ea842aa2a',
            PublicationKind::Page,
            $publishedAt,
            $checksum,
            $failedAt,
            $failedAt !== null ? OutcomeKind::Rejected : null,
            $failedAt !== null ? 'Invalid page' : '',
            $waitsUntil,
        );
    }

    #[Test]
    public function neverPublishedIsNotPublished(): void
    {
        $status = PublicationStatus::of(null, 'A');

        self::assertSame(PublicationState::NotPublished, $status->state);
        self::assertNull($status->publishedAt);
        self::assertFalse($status->hasFailure());
    }

    #[Test]
    public function unchangedDataIsPublishedWithTheTimeOfPublication(): void
    {
        $at = new \DateTimeImmutable('2026-12-20 12:00:00');

        $status = PublicationStatus::of(self::publication($at, 'A'), 'A');

        self::assertSame(PublicationState::Published, $status->state);
        self::assertEquals($at, $status->publishedAt);
    }

    #[Test]
    public function changedDataIsChanged(): void
    {
        $status = PublicationStatus::of(self::publication(new \DateTimeImmutable(), 'A'), 'B');

        self::assertSame(PublicationState::Changed, $status->state);
    }

    #[Test]
    public function unknownCurrentDataIsPublished(): void
    {
        $status = PublicationStatus::of(self::publication(new \DateTimeImmutable(), 'A'));

        self::assertSame(PublicationState::Published, $status->state);
    }

    #[Test]
    public function failureIsReportedAlongsideTheStatus(): void
    {
        $failedAt = new \DateTimeImmutable('2026-12-20 13:00:00');

        $status = PublicationStatus::of(self::publication(new \DateTimeImmutable('2026-12-20 12:00:00'), 'A', $failedAt), 'A');

        self::assertSame(PublicationState::Published, $status->state);
        self::assertTrue($status->hasFailure());
        self::assertEquals($failedAt, $status->failedAt);
        self::assertSame(OutcomeKind::Rejected, $status->failureKind);
        self::assertSame('Invalid page', $status->failureMessage);
    }

    #[Test]
    public function onlyFailedAttemptsAreNotPublished(): void
    {
        $status = PublicationStatus::of(self::publication(null, '', new \DateTimeImmutable()), 'A');

        self::assertSame(PublicationState::NotPublished, $status->state);
        self::assertTrue($status->hasFailure());
    }

    #[Test]
    public function waitIsReportedAlongsideTheStatus(): void
    {
        $until = new \DateTimeImmutable('2027-03-01 08:00:00');

        $waiting = PublicationStatus::of(self::publication(null, '', null, $until), 'A');
        $publishedAndWaiting = PublicationStatus::of(self::publication(new \DateTimeImmutable('2026-12-20 12:00:00'), 'A', null, $until), 'A');

        self::assertSame(PublicationState::NotPublished, $waiting->state);
        self::assertTrue($waiting->isWaiting());
        self::assertEquals($until, $waiting->waitsUntil);
        self::assertSame(PublicationState::Published, $publishedAndWaiting->state);
        self::assertTrue($publishedAndWaiting->isWaiting());
        self::assertFalse(PublicationStatus::of(self::publication(null))->isWaiting());
    }
}
