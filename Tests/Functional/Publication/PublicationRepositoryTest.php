<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Publication;

use Dwenzel\FortletPublisher\Configuration\Target;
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
}
