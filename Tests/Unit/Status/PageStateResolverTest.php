<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Status;

use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\TargetState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageStateResolverTest extends TestCase
{
    private const PUBLISHED_AT = 1797000000;

    #[Test]
    public function changeBeforeALaterConfirmationIsPublished(): void
    {
        $confirmed = self::publication(self::PUBLISHED_AT, confirmedAt: self::PUBLISHED_AT + 20);

        self::assertSame(TargetState::Published, PageStateResolver::state($confirmed, self::PUBLISHED_AT + 10));
        self::assertSame(TargetState::Edited, PageStateResolver::state($confirmed, self::PUBLISHED_AT + 30));
    }

    #[Test]
    public function confirmationWithoutPublicationIsNotPublished(): void
    {
        self::assertSame(TargetState::NotPublished, PageStateResolver::state(self::publication(null, confirmedAt: self::PUBLISHED_AT), 0));
    }

    private static function publication(?int $publishedAt, ?int $failedAt = null, ?int $confirmedAt = null): Publication
    {
        return new Publication(
            new RecordReference('pages', 3),
            'main',
            'preview',
            'id',
            PublicationKind::Page,
            $publishedAt === null ? null : new \DateTimeImmutable('@' . $publishedAt),
            'checksum',
            $failedAt === null ? null : new \DateTimeImmutable('@' . $failedAt),
            $failedAt === null ? null : OutcomeKind::Rejected,
            confirmedAt: $confirmedAt === null ? null : new \DateTimeImmutable('@' . $confirmedAt),
        );
    }

    #[Test]
    public function publishedAndNotSavedSince(): void
    {
        self::assertSame(TargetState::Published, PageStateResolver::state(self::publication(self::PUBLISHED_AT), self::PUBLISHED_AT));
    }

    #[Test]
    public function savedAfterPublication(): void
    {
        self::assertSame(TargetState::Edited, PageStateResolver::state(self::publication(self::PUBLISHED_AT), self::PUBLISHED_AT + 1));
    }

    #[Test]
    public function failedAttemptWins(): void
    {
        self::assertSame(
            TargetState::Failed,
            PageStateResolver::state(self::publication(self::PUBLISHED_AT, self::PUBLISHED_AT + 5), self::PUBLISHED_AT + 10),
        );
        self::assertSame(TargetState::Failed, PageStateResolver::state(self::publication(null, self::PUBLISHED_AT), 0));
    }

    #[Test]
    public function recordWithoutPublicationOrFailure(): void
    {
        self::assertSame(TargetState::NotPublished, PageStateResolver::state(self::publication(null), 0));
    }
}
