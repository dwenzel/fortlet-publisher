<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Entries of `pages.single`: a page named by a site setting or its id gets the type, data and
 * slots of the entry, before the entry of its page type and the default.
 */
final class SinglePagesTest extends FunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/single.csv');
    }

    private function target(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('single')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    /**
     * @return array<string, mixed>
     */
    private function document(int $uid): array
    {
        return $this->get(PageMapper::class)->map($uid, $this->target())->document;
    }

    #[Test]
    public function pageNamedByASiteSettingGetsTheEntry(): void
    {
        $document = $this->document(951);

        self::assertSame('search-results', $document['type']);
        self::assertSame(['heading' => 'Suche'], $document['data']);
        self::assertSame(['results' => []], $document['slots']);
    }

    #[Test]
    public function translationOfTheNamedPageGetsTheEntry(): void
    {
        $document = $this->document(9511);

        self::assertSame('search-results', $document['type']);
        self::assertSame(['heading' => 'Search'], $document['data']);
    }

    #[Test]
    public function otherPagesOfTheSamePageTypeKeepTheirEntry(): void
    {
        $document = $this->document(952);

        self::assertSame('page', $document['type']);
        self::assertSame(['title' => 'Kontakt'], $document['data']);
    }

    #[Test]
    public function entryWhoseSettingIsNotSetAppliesToNoPage(): void
    {
        // the entry "contact" names its page by a setting the site does not have
        self::assertSame('page', $this->document(950)['type']);
        self::assertSame('page', $this->document(952)['type']);
    }
}
