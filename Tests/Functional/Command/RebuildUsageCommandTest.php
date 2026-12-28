<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Command;

use Dwenzel\FortletPublisher\Command\RebuildUsageCommand;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RebuildUsageCommandTest extends FunctionalTestCase
{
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
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->insert('pages', [
            'uid' => 603, 'pid' => 600, 'title' => 'Hidden', 'slug' => '/hidden', 'doktype' => 1, 'hidden' => 1, 'perms_everybody' => 1,
        ]);
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('items')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    /**
     * Pages published before their items were recorded.
     */
    private function publishWithoutItems(int ...$uids): void
    {
        foreach ($uids as $uid) {
            $this->get(PublicationRepository::class)->recordSuccess(
                new RecordReference('pages', $uid),
                $this->target(),
                sprintf('b0000000-0000-5000-8000-%012d', $uid),
                PublicationKind::Page,
                'checksum',
                new \DateTimeImmutable('2026-12-20 12:00:00'),
            );
        }
    }

    /**
     * @param array<string, string> $arguments
     * @return array{int, string}
     */
    private function rebuild(array $arguments): array
    {
        $tester = new CommandTester(new RebuildUsageCommand(
            $this->get(SiteFinder::class),
            $this->get(TargetRegistry::class),
            $this->get(PageMapper::class),
            $this->get(PublicationRepository::class),
        ));
        $status = $tester->execute($arguments);

        return [$status, (string)preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    /**
     * @return list<string> "page:table:uid"
     */
    private function usage(): array
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable(PublicationRepository::ITEM_USAGE_TABLE);
        $rows = $queryBuilder
            ->select('p.source_uid', 'u.item_table', 'u.item_uid')
            ->from(PublicationRepository::ITEM_USAGE_TABLE, 'u')
            ->join('u', PublicationRepository::TABLE, 'p', 'p.uid = u.page_publication')
            ->executeQuery()
            ->fetchAllAssociative();
        $usage = array_map(static fn(array $row): string => implode(':', array_map(static fn(mixed $value): string => is_scalar($value) ? (string)$value : '', [$row['source_uid'], $row['item_table'], $row['item_uid']])), $rows);
        sort($usage);

        return $usage;
    }

    #[Test]
    public function referencesOfPublishedPagesAreRecordedWithoutSending(): void
    {
        $this->publishWithoutItems(601, 602, 603);
        self::assertFalse($this->get(PublicationRepository::class)->itemsRecorded('items', 'preview'));

        [$status, $output] = $this->rebuild(['site' => 'items', 'target' => 'preview']);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('items Preview 3 4', $output);
        self::assertStringContainsString('page 603:', $output);
        self::assertSame([
            '601:tx_fortlettest_contact:11',
            '601:tx_fortlettest_contact:12',
            '602:tx_fortlettest_contact:11',
            '602:tx_fortlettest_contact:12',
        ], $this->usage());
        self::assertTrue($this->get(PublicationRepository::class)->itemsRecorded('items', 'preview'));
    }

    #[Test]
    public function allSitesWithoutArguments(): void
    {
        $this->publishWithoutItems(601);

        [$status, $output] = $this->rebuild([]);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('items Preview 1 2', $output);
        self::assertTrue($this->get(PublicationRepository::class)->itemsRecorded('items', 'preview'));
    }

    #[Test]
    public function unknownSiteOrTarget(): void
    {
        self::assertSame(Command::FAILURE, $this->rebuild(['site' => 'nowhere'])[0]);
        [$status, $output] = $this->rebuild(['site' => 'items', 'target' => 'nowhere']);
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('has no usable target "nowhere"', $output);
    }
}
