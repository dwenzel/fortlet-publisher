<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ConfiguredPageMapperTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/content-pages.csv');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    private function reasonFor(int $uid): string
    {
        try {
            $this->get(PageMapper::class)->map($uid);
        } catch (NotPublishable $e) {
            self::assertFalse($this->get(PageMapper::class)->isPublishable($uid));

            return $e->reason;
        }
        self::fail('Page ' . $uid . ' is expected not to be publishable');
    }

    #[Test]
    public function configuredPageTypeAndData(): void
    {
        $document = $this->get(PageMapper::class)->map(40)->document;

        self::assertSame('article', $document['type'] ?? null);
        self::assertSame(['teaser' => 'Welcome', 'updated' => '2027-03-01', 'kind' => 'standard'], $document['data'] ?? null);
        self::assertSame('', $document['slug'] ?? null, 'the structure is kept');
        self::assertTrue($document['isRoot'] ?? false);
    }

    #[Test]
    public function emptyPropertiesAreLeftOut(): void
    {
        self::assertSame(['teaser' => 'Latest news', 'kind' => 'standard'], $this->get(PageMapper::class)->map(41)->document['data'] ?? null);
    }

    #[Test]
    public function pageTypeWithoutOwnMappingUsesTheDefault(): void
    {
        $document = $this->get(PageMapper::class)->map(42)->document;

        self::assertSame('page', $document['type'] ?? null);
        self::assertSame(['teaser' => 'An event'], $document['data'] ?? null);
    }

    #[Test]
    public function siteWithoutMappingFileKeepsTheStructureOnly(): void
    {
        $document = $this->get(PageMapper::class)->map(3)->document;

        self::assertArrayNotHasKey('type', $document);
        self::assertArrayNotHasKey('data', $document);
        self::assertArrayNotHasKey('slots', $document);
    }

    #[Test]
    public function pagesOfSitesWithUnusableMappingsAreNotPublishable(): void
    {
        self::assertSame('mappingInvalid', $this->reasonFor(50));
        self::assertSame('mappingNotFound', $this->reasonFor(60));
        self::assertSame('pageTypeNotMapped', $this->reasonFor(71));
        self::assertTrue($this->get(PageMapper::class)->isPublishable(70));
    }

    #[Test]
    public function invalidMappingNamesFileAndLocation(): void
    {
        try {
            $this->get(PageMapper::class)->map(50);
            self::fail('An invalid mapping file is expected to be reported');
        } catch (NotPublishable $e) {
            self::assertSame(
                ['EXT:fortlet_publisher/Tests/Functional/Fixtures/mapping/files/broken.yaml', 'pages.default.type'],
                array_slice($e->arguments, 0, 2),
            );
        }
    }
}
