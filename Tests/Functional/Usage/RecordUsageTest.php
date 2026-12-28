<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Usage;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Usage\RecordUsage;
use Dwenzel\FortletPublisher\Usage\UsagePage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordUsageTest extends FunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/usage.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('follow')->get('preview');
        self::assertNotNull($target);
        foreach ([651, 652, 654] as $page) {
            $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', $page), $target, 'id-' . $page, PublicationKind::Page, 'sent', new \DateTimeImmutable('-1 day'));
        }
    }

    /**
     * @param list<UsagePage> $pages
     * @return list<string>
     */
    private static function titles(array $pages): array
    {
        return array_map(static fn(UsagePage $page): string => $page->title, $pages);
    }

    #[Test]
    public function pagesAreCountedWithTheirStateOnTheTarget(): void
    {
        $usage = $this->get(RecordUsage::class)->forRecords('tx_fortlettest_contact', [21, 22, 23, 24]);

        // Ada: "Team", "Contact", the hidden page and the translation of "Team"; not the deleted page
        self::assertSame(4, $usage[21]->count());
        self::assertSame(2, $usage[21]->publishedOn('preview'));
        self::assertSame(['Contact', 'Team', 'Hidden', 'Mannschaft'], self::titles($usage[21]->ordered('preview')));
        self::assertSame(0, $usage[21]->publishedOn('production'));
        // Grace: "Team"; the hidden element on "Contact" does not count
        self::assertSame(['Team'], self::titles($usage[22]->pages));
        self::assertSame(1, $usage[22]->publishedOn('preview'));
        // Barbara: "Board", and "Archive", which includes the element of "Board"
        self::assertSame(['Archive', 'Board'], self::titles($usage[23]->ordered('preview')));
        self::assertSame(0, $usage[23]->publishedOn('preview'));
        // no page
        self::assertSame(0, $usage[24]->count());
    }

    #[Test]
    public function oneRecord(): void
    {
        self::assertSame(1, $this->get(RecordUsage::class)->forRecord('tx_fortlettest_contact', 22)->count());
        self::assertSame(0, $this->get(RecordUsage::class)->forRecord('tx_missing', 1)->count());
    }
}
