<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class MappingTargetTest extends FunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/targets.csv');
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('targets')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    /**
     * @return array{mixed, mixed, mixed}
     */
    private function targets(?Target $target): array
    {
        $document = $this->get(PageMapper::class)->map(270, $target)->document;
        $data = $document['data'] ?? [];
        self::assertIsArray($data);
        $nested = $data['nested'] ?? [];
        $slots = $document['slots'] ?? [];
        self::assertIsArray($slots);
        $items = $slots['main'] ?? [];
        self::assertIsArray($items);
        self::assertIsArray($items[0] ?? null);
        $item = $items[0]['data'] ?? [];

        return [$data['target'] ?? null, is_array($nested) ? $nested['target'] ?? null : null, is_array($item) ? $item['target'] ?? null : null];
    }

    #[Test]
    public function pageDataNestedDataAndContentAreMappedForTheTarget(): void
    {
        self::assertSame(['preview', 'preview', 'preview'], $this->targets($this->target('preview')));
        self::assertSame(['live', 'live', 'live'], $this->targets($this->target('live')));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function rich(?Target $target): array
    {
        $slots = $this->get(PageMapper::class)->map(270, $target)->document['slots'] ?? [];
        self::assertIsArray($slots);
        $items = $slots['main'] ?? [];
        self::assertIsArray($items);
        self::assertIsArray($items[1] ?? null);
        $data = $items[1]['data'] ?? null;
        self::assertIsArray($data);

        return $data;
    }

    #[Test]
    public function fileLinksUseTheBaseAddressForFilesOfTheTarget(): void
    {
        self::assertSame(
            ['body' => '<p>See <a href="https://cms.example.org/fileadmin/report.pdf">the report</a>.</p>', 'more' => 'https://cms.example.org/fileadmin/report.pdf'],
            $this->rich($this->target('preview')),
        );
        self::assertSame(
            ['body' => '<p>See <a href="https://files.example.org/fileadmin/report.pdf">the report</a>.</p>', 'more' => 'https://files.example.org/fileadmin/report.pdf'],
            $this->rich($this->target('live')),
        );
    }

    #[Test]
    public function fileLinksUseTheSiteHostWithoutABaseAddressForFiles(): void
    {
        self::assertSame(
            ['body' => '<p>See <a href="https://targets.example.org/fileadmin/report.pdf">the report</a>.</p>', 'more' => 'https://targets.example.org/fileadmin/report.pdf'],
            $this->rich($this->target('plain')),
        );
        self::assertSame('https://targets.example.org/fileadmin/report.pdf', $this->rich(null)['more'] ?? null, 'without a target');
    }

    #[Test]
    public function withoutTargetNoConverterSeesOne(): void
    {
        self::assertSame([null, null, null], $this->targets(null));
    }
}
