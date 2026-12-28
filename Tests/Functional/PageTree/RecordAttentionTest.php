<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\PageTree;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\PageTree\PageTreeStatus;
use Dwenzel\FortletPublisher\PageTree\RecordAttention;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Tests\Support\CountingDriverMiddleware;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Dto\Tree\Status\StatusInformation;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The page tree indicator for records of `own` entries that need attention.
 */
final class RecordAttentionTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const CONTACTS = 'tx_fortlettest_contact';
    /** the records of the fixture were last changed then */
    private const CHANGED = 1700000000;

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected array $configurationToUseInTestInstance = [
        'DB' => [
            'globalDriverMiddlewares' => [
                'fortlet-test/counting' => [
                    'target' => CountingDriverMiddleware::class,
                    'after' => ['typo3/core/custom-platform-driver-middleware', 'typo3/core/custom-pdo-driver-result-middleware'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/listing.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
    }

    private function target(string $site = 'listing'): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier($site)->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    private function published(string $table, int $uid, int $at = self::CHANGED + 3600, string $site = 'listing'): void
    {
        $this->get(PublicationRepository::class)->recordSuccess(
            new RecordReference($table, $uid),
            $this->target($site),
            'id-' . $table . '-' . $uid,
            $table === 'pages' ? PublicationKind::Page : PublicationKind::Item,
            'sent',
            new \DateTimeImmutable('@' . $at),
        );
    }

    /**
     * @return array<int, list<StatusInformation>>
     */
    private function statusFor(int ...$uids): array
    {
        $items = array_map(static fn(int $uid): array => ['identifier' => (string)$uid, '_page' => ['uid' => $uid]], $uids);
        $status = [];
        foreach ($this->get(PageTreeStatus::class)->addTo($items, $this->setUpBackendUser(self::ADMIN)) as $item) {
            self::assertIsArray($item);
            self::assertIsArray($item['_page']);
            self::assertIsInt($item['_page']['uid']);
            $information = $item['statusInformation'] ?? [];
            self::assertIsArray($information);
            $status[$item['_page']['uid']] = array_values(array_filter($information, static fn(mixed $entry): bool => $entry instanceof StatusInformation));
        }

        return $status;
    }

    #[Test]
    public function aFolderWithNewAndEditedRecordsShowsAWarning(): void
    {
        foreach (range(1003, 1118) as $uid) {
            $this->published(self::CONTACTS, $uid);
        }
        $this->published(self::CONTACTS, 1002, self::CHANGED - 3600);

        $status = $this->statusFor(679)[679];

        self::assertCount(1, $status);
        // 1000 and 1001 are new; the hidden 1120th contact is not counted, nor the panels that follow their pages
        self::assertSame('Fortlet: Preview: 1 record(s) edited since publication, 2 record(s) not published', $status[0]->label);
        self::assertSame(ContextualFeedbackSeverity::WARNING, $status[0]->severity);
    }

    #[Test]
    public function aFolderOfRecordsThatFollowTheirPagesShowsNothing(): void
    {
        self::assertSame([], $this->statusFor(659)[659]);
    }

    #[Test]
    public function aFailedRecordOutweighsThePublishedPageInOneBar(): void
    {
        $this->published('pages', 671);
        $this->published(self::CONTACTS, 32);
        $this->published(self::CONTACTS, 33);
        $this->get(PublicationRepository::class)->recordFailure(
            new RecordReference(self::CONTACTS, 31),
            $this->target(),
            'id-31',
            PublicationKind::Item,
            Outcome::rejected(400, 'Invalid item'),
            new \DateTimeImmutable('@' . (self::CHANGED + 3600)),
        );

        $status = $this->statusFor(671)[671];

        self::assertCount(1, $status);
        self::assertSame('Fortlet: Preview: published, 1 record(s) failed', $status[0]->label);
        self::assertSame(ContextualFeedbackSeverity::ERROR, $status[0]->severity);
    }

    /**
     * One query per mapped table; the site of a page is looked up only when it holds records.
     */
    #[Test]
    public function pagesWithoutRecordsCostNoQueries(): void
    {
        $attention = $this->get(RecordAttention::class);
        $user = $this->setUpBackendUser(self::ADMIN);
        $attention->forPages([673], $user);

        CountingDriverMiddleware::$statements = 0;
        $attention->forPages([673], $user);
        $forOne = CountingDriverMiddleware::$statements;
        CountingDriverMiddleware::$statements = 0;
        $attention->forPages([673, 670, 650], $user);

        self::assertSame($forOne, CountingDriverMiddleware::$statements);
    }
}
