<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Publication;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublicationRepositoryTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    #[Test]
    public function findForSourcesReturnsTheRecordsOfManySourcesOnAllTargets(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $production = new Target('main', 'production', 'Production', 'https://fortlet.example.org', 'k2');
        $at = new \DateTimeImmutable('@1797000000');
        $repository->recordSuccess(new RecordReference('pages', 1), $preview, 'id-1', PublicationKind::Page, 'c1', $at);
        $repository->recordSuccess(new RecordReference('pages', 1), $production, 'id-1', PublicationKind::Page, 'c1', $at);
        $repository->recordSuccess(new RecordReference('pages', 2), $preview, 'id-2', PublicationKind::Page, 'c2', $at);
        $repository->recordSuccess(new RecordReference('pages', 5), $preview, 'id-5', PublicationKind::Page, 'c5', $at);
        $repository->recordSuccess(new RecordReference('tt_content', 2), $preview, 'id-c2', PublicationKind::Item, 'c', $at);

        $found = array_map(
            static fn($publication): string => $publication->source->uid . ':' . $publication->target,
            $repository->findForSources('pages', [1, 2, 3]),
        );

        self::assertSame(['1:preview', '1:production', '2:preview'], $found);
        self::assertSame([], $repository->findForSources('pages', []));
    }

    #[Test]
    public function aWaitIsRecordedAndListedWhenDue(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $repository->recordWait(new RecordReference('pages', 1), $preview, 'id-1', PublicationKind::Page, new \DateTimeImmutable('@1797000000'));
        $repository->recordWait(new RecordReference('pages', 2), $preview, 'id-2', PublicationKind::Page, new \DateTimeImmutable('@1797003600'));

        $waiting = $repository->find(new RecordReference('pages', 1), 'preview');
        self::assertNotNull($waiting);
        self::assertTrue($waiting->isWaiting());
        self::assertFalse($waiting->isPublished());
        self::assertSame(1797000000, $waiting->waitsUntil?->getTimestamp());

        $due = $repository->findDue('main', 'preview', new \DateTimeImmutable('@1797000000'));
        self::assertSame([1], array_map(static fn($publication): int => $publication->source->uid, $due));
        self::assertSame([], $repository->findDue('main', 'production', new \DateTimeImmutable('@1797003600')));
        self::assertSame([], $repository->findDue('other', 'preview', new \DateTimeImmutable('@1797003600')));
    }

    #[Test]
    public function endingAWaitWithoutPublicationDeletesTheRecord(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $repository->recordWait(new RecordReference('pages', 1), $preview, 'id-1', PublicationKind::Page, new \DateTimeImmutable('@1797000000'));

        $repository->endWait(new RecordReference('pages', 1), 'preview');

        self::assertNull($repository->find(new RecordReference('pages', 1), 'preview'));
    }

    #[Test]
    public function endingAWaitKeepsThePublication(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $source = new RecordReference('pages', 1);
        $repository->recordSuccess($source, $preview, 'id-1', PublicationKind::Page, 'c1', new \DateTimeImmutable('@1796000000'));
        $repository->recordWait($source, $preview, 'id-1', PublicationKind::Page, new \DateTimeImmutable('@1797000000'));

        $repository->endWait($source, 'preview');

        $publication = $repository->find($source, 'preview');
        self::assertNotNull($publication);
        self::assertTrue($publication->isPublished());
        self::assertFalse($publication->isWaiting());
        self::assertSame('c1', $publication->checksum);
    }

    #[Test]
    public function aSuccessEndsTheWait(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $source = new RecordReference('pages', 1);
        $repository->recordWait($source, $preview, 'id-1', PublicationKind::Page, new \DateTimeImmutable('@1797000000'));

        $repository->recordSuccess($source, $preview, 'id-1', PublicationKind::Page, 'c1', new \DateTimeImmutable('@1797000060'));

        self::assertFalse($repository->find($source, 'preview')?->isWaiting());
    }

    #[Test]
    public function theFilesOfAPublicationAreReplacedWithEachPublication(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $page = new RecordReference('pages', 1);
        $at = new \DateTimeImmutable('@1797000000');

        $repository->recordSuccess($page, $preview, 'id-1', PublicationKind::Page, 'c1', $at, new FileUsage([3, 7], [['tt_content', 12, 'image']]));
        self::assertEquals(new FileUsage([3, 7], [['tt_content', 12, 'image']]), $repository->usageOf($page, 'preview'));

        $repository->recordSuccess($page, $preview, 'id-1', PublicationKind::Page, 'c2', $at, new FileUsage([7], [['pages', 1, 'media']]));
        self::assertEquals(new FileUsage([7], [['pages', 1, 'media']]), $repository->usageOf($page, 'preview'));

        $repository->recordSuccess($page, $preview, 'id-1', PublicationKind::Page, 'c3', $at);
        self::assertTrue($repository->usageOf($page, 'preview')->isEmpty());
    }

    #[Test]
    public function theFilesOfAPublicationBelongToItsTarget(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $production = new Target('main', 'production', 'Production', 'https://fortlet.example.org', 'k2');
        $page = new RecordReference('pages', 1);
        $at = new \DateTimeImmutable('@1797000000');

        $repository->recordSuccess($page, $preview, 'id-1', PublicationKind::Page, 'c1', $at, new FileUsage([3]));
        $repository->recordSuccess($page, $production, 'id-1', PublicationKind::Page, 'c1', $at, new FileUsage([4]));

        self::assertSame([3], $repository->usageOf($page, 'preview')->files);
        self::assertSame([4], $repository->usageOf($page, 'production')->files);
    }

    #[Test]
    public function aRemovalClearsTheFilesOfThePublication(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $page = new RecordReference('pages', 1);
        $repository->recordSuccess($page, $preview, 'id-1', PublicationKind::Page, 'c1', new \DateTimeImmutable('@1797000000'), new FileUsage([3], [['tt_content', 12, 'image']]));

        $repository->recordRemoval($page, $preview);

        self::assertTrue($repository->usageOf($page, 'preview')->isEmpty());
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable(PublicationRepository::USAGE_TABLE)->count('uid', PublicationRepository::USAGE_TABLE, []));
    }

    #[Test]
    public function aConfirmationKeepsThePublicationTimeAndReplacesTheFiles(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');
        $page = new RecordReference('pages', 1);
        $repository->recordSuccess($page, $preview, 'id-1', PublicationKind::Page, 'c1', new \DateTimeImmutable('@1797000000'), new FileUsage([3]));

        $repository->recordConfirmation($page, $preview, new FileUsage([4]), new \DateTimeImmutable('@1797003600'));

        $publication = $repository->find($page, 'preview');
        self::assertNotNull($publication);
        self::assertSame(1797000000, $publication->publishedAt?->getTimestamp());
        self::assertSame(1797003600, $publication->confirmedAt?->getTimestamp());
        self::assertSame(1797003600, $publication->currentSince()?->getTimestamp());
        self::assertSame([4], $repository->usageOf($page, 'preview')->files);

        $repository->recordSuccess($page, $preview, 'id-1', PublicationKind::Page, 'c2', new \DateTimeImmutable('@1797007200'));
        self::assertNull($repository->find($page, 'preview')?->confirmedAt);
    }

    #[Test]
    public function aConfirmationWithoutPublicationRecordsNothing(): void
    {
        $repository = $this->get(PublicationRepository::class);
        $preview = new Target('main', 'preview', 'Preview', 'https://preview.example.org', 'k1');

        $repository->recordConfirmation(new RecordReference('pages', 1), $preview, new FileUsage([4]), new \DateTimeImmutable('@1797003600'));

        self::assertNull($repository->find(new RecordReference('pages', 1), 'preview'));
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable(PublicationRepository::USAGE_TABLE)->count('uid', PublicationRepository::USAGE_TABLE, []));
    }
}
