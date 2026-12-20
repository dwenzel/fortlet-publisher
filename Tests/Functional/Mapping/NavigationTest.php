<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class NavigationTest extends FunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/navigation.csv');
    }

    /**
     * @return array<mixed>|null
     */
    private function navigation(int $uid): ?array
    {
        $navigation = $this->get(PageMapper::class)->map($uid)->document['navigation'] ?? null;
        self::assertTrue($navigation === null || is_array($navigation));

        return $navigation;
    }

    #[Test]
    public function menuTitleHidingOrderAndSection(): void
    {
        self::assertSame(
            ['title' => 'Our products', 'hidden' => false, 'position' => 512, 'section' => false],
            $this->navigation(81),
        );
    }

    #[Test]
    public function emptyMenuTitleIsLeftOut(): void
    {
        self::assertSame(['hidden' => true, 'position' => 768, 'section' => false], $this->navigation(82));
    }

    #[Test]
    public function pageInAFolderIsHiddenFromMenus(): void
    {
        $navigation = $this->navigation(84);

        self::assertTrue($navigation['hidden'] ?? null);
    }

    #[Test]
    public function converterOfTheInstallationMarksSections(): void
    {
        self::assertTrue($this->navigation(85)['section'] ?? null);
        self::assertFalse($this->navigation(80)['section'] ?? null);
    }

    #[Test]
    public function noNavigationWithoutConfiguration(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/content-pages.csv');

        self::assertArrayNotHasKey('navigation', $this->get(PageMapper::class)->map(40)->document);
    }

    #[Test]
    public function valueOfAnotherKindRefusesThePage(): void
    {
        try {
            $this->get(PageMapper::class)->map(91);
        } catch (NotPublishable $e) {
            self::assertSame('navigationValue', $e->reason);
            self::assertSame(['position', 'integer', 'text'], $e->arguments);

            return;
        }
        self::fail('Page 91 is expected not to be publishable');
    }
}
