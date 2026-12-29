<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageLifetimesTest extends FunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/lifetimes.csv');
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('lifetimes')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    /**
     * @return array<string, mixed>
     */
    private function document(int $uid, string $target = 'production'): array
    {
        return $this->get(PageMapper::class)->map($uid, $this->target($target))->document;
    }

    /**
     * @return array<string, array{int, ?int}>
     */
    public static function lifetimes(): array
    {
        return [
            'pages.default' => [1300, 3600],
            'type entry without a lifetime takes pages.default' => [1301, 3600],
            'single page that must change at once' => [1302, 0],
            'own cache lifetime of the page' => [1303, 600],
            'own cache lifetime capped at one year' => [1304, 31536000],
            'shortcut with its own lifetime' => [1305, 120],
            'shortcut without: the mapping file does not apply' => [1306, null],
            'translation without its own: that of the default page' => [1307, 600],
            'translation with its own' => [1308, 60],
        ];
    }

    #[Test]
    #[DataProvider('lifetimes')]
    public function pageIsSentWithItsLifetime(int $uid, ?int $maxAge): void
    {
        $document = $this->document($uid);

        if ($maxAge === null) {
            self::assertArrayNotHasKey('cache', $document);
        } else {
            self::assertSame(['maxAge' => $maxAge], $document['cache'] ?? null);
        }
    }

    #[Test]
    public function targetWithoutLifetimesGetsNone(): void
    {
        foreach ([1300, 1302, 1303, 1305, 1307] as $uid) {
            self::assertArrayNotHasKey('cache', $this->document($uid, 'preview'), 'page ' . $uid);
        }
    }

    #[Test]
    public function withoutTargetTheLifetimeIsShown(): void
    {
        self::assertSame(['maxAge' => 600], $this->get(PageMapper::class)->map(1303)->document['cache'] ?? null);
    }
}
