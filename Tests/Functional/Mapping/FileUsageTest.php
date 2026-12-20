<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\StructurePageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileUsageTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Files/images/' => 'fileadmin/images/',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');
    }

    private function usage(int $page): FileUsage
    {
        $mapper = $this->get(PageMapper::class);

        return $this->get(FileUsageCollector::class)->collect(static fn() => $mapper->map($page))[1];
    }

    #[Test]
    public function imageFieldsAndTheirPublishedFilesAreReported(): void
    {
        $usage = $this->usage(280);

        self::assertContains(['tt_content', 2801, 'image'], $usage->fields);
        self::assertContains(['tt_content', 2806, 'assets'], $usage->fields);
        self::assertContains(['tt_content', 2804, 'image'], $usage->fields, 'a field without references is read too');
        self::assertContains(1, $usage->files, 'team.jpg');
        self::assertContains(4, $usage->files, 'logo.svg');
    }

    #[Test]
    public function imagesOfRelatedRecordsAreReported(): void
    {
        $usage = $this->usage(280);

        self::assertContains(['tx_fortlettest_contact', 1, 'photo'], $usage->fields);
        self::assertContains(3, $usage->files, 'hall.jpg of the contact');
    }

    #[Test]
    public function filesLinkedInTextsAreReported(): void
    {
        self::assertContains(5, $this->usage(280)->files, 'report.pdf');
    }

    #[Test]
    public function filesLeftOutByFileTypesAreNotReported(): void
    {
        $usage = $this->usage(280);

        self::assertContains(['tt_content', 2812, 'assets'], $usage->fields);
        self::assertContains(2, $usage->files, 'crew.jpg');
        self::assertNotContains(7, $usage->files, 'film.vimeo');
    }

    #[Test]
    public function dataMappedFromTheRootPageIsReported(): void
    {
        $usage = $this->usage(281);

        self::assertSame([['pages', 280, 'media']], $usage->fields);
        self::assertSame([3], $usage->files);
    }

    #[Test]
    public function theMappedDocumentCarriesItsFiles(): void
    {
        $document = $this->get(PageMapper::class)->map(281);

        self::assertEquals(new FileUsage([3], [['pages', 280, 'media']]), $document->files);
    }

    #[Test]
    public function theStructureOnlyMapperUsesNoFiles(): void
    {
        self::assertTrue($this->get(StructurePageMapper::class)->map(281)->files->isEmpty());
    }
}
