<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Scheduling;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Scheduling\GoneItems;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class GoneItemsTest extends FunctionalTestCase
{
    private const CONTACT = 'tx_fortlettest_contact';

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/items.csv');
    }

    private function target(string $site = 'items'): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier($site)->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function published(string $table, int $uid, string $site = 'items'): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference($table, $uid),
            $this->target($site),
            'id-' . $table . '-' . $uid,
            PublicationKind::Item,
            'sent',
            new \DateTimeImmutable('-1 hour'),
        );
    }

    /**
     * @param array<string, int|string> $values
     */
    private function update(string $table, int $uid, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $values, ['uid' => $uid]);
    }

    /**
     * @return list<string> table:uid of the gone items
     */
    private function gone(string $site = 'items'): array
    {
        return array_map(
            static fn(Publication $publication): string => $publication->source->table . ':' . $publication->source->uid,
            $this->get(GoneItems::class)->select($this->get(SiteFinder::class)->getSiteByIdentifier($site), 'preview'),
        );
    }

    #[Test]
    public function visibleRecordsAreNotGoneEvenWithoutReferences(): void
    {
        $this->published(self::CONTACT, 11);
        $this->update('tt_content', 6020, ['tx_test_contacts' => '']);

        self::assertSame([], $this->gone());
    }

    #[Test]
    public function deletedAndMissingRecordsAreGone(): void
    {
        $this->published(self::CONTACT, 11);
        $this->published(self::CONTACT, 12);
        $this->published(self::CONTACT, 99);
        $this->update(self::CONTACT, 11, ['deleted' => 1]);

        self::assertSame([self::CONTACT . ':11', self::CONTACT . ':99'], $this->gone());
    }

    #[Test]
    public function hiddenRecordsAreGone(): void
    {
        $this->published(self::CONTACT, 12);
        $this->update(self::CONTACT, 12, ['hidden' => 1]);

        self::assertSame([self::CONTACT . ':12'], $this->gone());
    }

    #[Test]
    public function endedRecordsAreGoneAndRecordsWaitingForTheirStartAreNot(): void
    {
        $this->published(self::CONTACT, 11);
        $this->published(self::CONTACT, 12);
        $this->update(self::CONTACT, 11, ['endtime' => time() - 60]);
        $this->update(self::CONTACT, 12, ['starttime' => time() + 3600, 'endtime' => time() + 7200]);

        self::assertSame([self::CONTACT . ':11'], $this->gone());
    }

    #[Test]
    public function itemsOfTablesWithoutRecordsEntryAreGone(): void
    {
        $this->published('tx_fortlettest_panel', 61);

        self::assertSame(['tx_fortlettest_panel:61'], $this->gone());
    }

    #[Test]
    public function pagesAndUnpublishedItemsAreNotSelected(): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', 601), $this->target(), 'page', PublicationKind::Page, 'sent', new \DateTimeImmutable('-1 hour'));
        $this->update('pages', 601, ['deleted' => 1]);
        $this->get(PublicationRepository::class)->recordWait(new RecordReference(self::CONTACT, 13), $this->target(), 'waiting', PublicationKind::Item, new \DateTimeImmutable('+1 hour'));

        self::assertSame([], $this->gone());
    }

    #[Test]
    public function sitesWithAMissingOrInvalidMappingFileHaveNoGoneItems(): void
    {
        foreach (['broken', 'main'] as $site) {
            $this->get(PublicationRepository::class)->recordSuccess(
                new RecordReference('tx_fortlettest_panel', 61),
                new Target($site, 'preview', 'Preview', 'https://preview.example.org', 'key'),
                'id',
                PublicationKind::Item,
                'sent',
                new \DateTimeImmutable('-1 hour'),
            );

            self::assertSame([], $this->gone($site), $site);
        }
    }
}
