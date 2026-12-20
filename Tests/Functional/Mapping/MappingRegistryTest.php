<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class MappingRegistryTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private function mappingOf(string $site): mixed
    {
        return $this->get(MappingRegistry::class)->forSite($this->get(SiteFinder::class)->getSiteByIdentifier($site));
    }

    #[Test]
    public function siteWithoutMappingFileHasNoMapping(): void
    {
        self::assertNull($this->mappingOf('main'));
    }

    #[Test]
    public function readsTheFileNamedByTheSite(): void
    {
        $mapping = $this->mappingOf('content');

        self::assertInstanceOf(\Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration::class, $mapping);
        self::assertSame('article', $mapping->forPageType(1)?->type);
        self::assertSame('EXT:fortlet_publisher/Tests/Functional/Fixtures/mapping/files/content.yaml', $mapping->file);
    }

    #[Test]
    public function invalidFileNamesFileAndLocation(): void
    {
        try {
            $this->mappingOf('broken');
            self::fail('An invalid file is expected to be reported');
        } catch (InvalidMappingFile $e) {
            self::assertSame('EXT:fortlet_publisher/Tests/Functional/Fixtures/mapping/files/broken.yaml', $e->mappingFile);
            self::assertSame('pages.default.type', $e->firstProblem()->location);
            self::assertCount(2, $e->problems);
            self::assertFalse($e->notFound);
        }
    }

    #[Test]
    public function missingFileIsReported(): void
    {
        try {
            $this->mappingOf('missing');
            self::fail('A missing file is expected to be reported');
        } catch (InvalidMappingFile $e) {
            self::assertTrue($e->notFound);
            self::assertStringEndsWith('does-not-exist.yaml', $e->mappingFile);
        }
    }
}
