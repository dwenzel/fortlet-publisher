<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Command;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Command\CheckMappingCommand;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\SinglePages;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use Dwenzel\FortletPublisher\Tests\Support\FakeTargetClient;
use Dwenzel\FortletPublisher\Menu\MenuLists;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class CheckMappingCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private FakeTargetClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = new FakeTargetClient();
    }

    /**
     * @param array<string, string> $arguments
     * @return array{int, string}
     */
    private function check(array $arguments): array
    {
        $tester = new CommandTester(new CheckMappingCommand(
            $this->get(SiteFinder::class),
            $this->get(MappingRegistry::class),
            $this->get(TargetRegistry::class),
            $this->client,
            new TypeCheck(),
            $this->get(SharedSourceRegistry::class),
            $this->get(MenuLists::class),
            new SinglePages(),
        ));
        $status = $tester->execute($arguments);

        return [$status, (string)preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    /**
     * The types the example mapping uses; without the slot "aside" of "article" if incomplete.
     */
    private static function types(bool $complete): TypeList
    {
        $slots = static fn(string ...$names): array => array_fill_keys($names, []);

        return TypeList::fromSummaries([
            ['kind' => 'page', 'name' => 'page', 'slots' => $slots('main', 'aside')],
            ['kind' => 'page', 'name' => 'article', 'slots' => $complete ? $slots('main', 'aside') : $slots('main')],
            ['kind' => 'item', 'name' => 'text', 'slots' => []],
            ['kind' => 'item', 'name' => 'columns', 'slots' => $slots('left', 'right')],
            ['kind' => 'item', 'name' => 'accordion', 'slots' => $slots('panels')],
            ['kind' => 'item', 'name' => 'panel', 'slots' => []],
            ['kind' => 'item', 'name' => 'contact', 'slots' => []],
            ['kind' => 'item', 'name' => 'shaped', 'slots' => []],
            ...($complete ? [['kind' => 'item', 'name' => 'rich', 'slots' => []]] : []),
        ]);
    }

    #[Test]
    public function validMappingWithoutTarget(): void
    {
        [$status, $output] = $this->check(['site' => 'content']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('is valid', $output);
        self::assertSame(0, $this->client->typeRequests);
    }

    #[Test]
    public function invalidMappingListsEveryProblem(): void
    {
        [$status, $output] = $this->check(['site' => 'broken']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('has 3 problem(s)', $output);
        self::assertStringContainsString('pages.default.type:', $output);
        self::assertStringContainsString('records.tx_person.publish: withPages or own is expected', $output);
        self::assertStringContainsString('content.types.text.data.intro.as:', $output);
    }

    #[Test]
    public function mappingThatFitsTheTarget(): void
    {
        $this->client->types = self::types(true);

        [$status, $output] = $this->check(['site' => 'content', 'target' => 'preview']);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Preview defines all its types and slots', $output);
    }

    #[Test]
    public function typesAndSlotsMissingOnTheTarget(): void
    {
        $this->client->types = self::types(false);

        [$status, $output] = $this->check(['site' => 'content', 'target' => 'preview']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('pages.types.1.slots.aside: the page type "article" has no slot "aside"', $output);
        self::assertStringContainsString('content.types.fortlet_rich.type: the target defines no item type "rich"', $output);
    }

    #[Test]
    public function typeASelectionCanPickMissingOnTheTarget(): void
    {
        $this->client->types = TypeList::fromSummaries([
            ['kind' => 'page', 'name' => 'page', 'slots' => ['main' => []]],
            ['kind' => 'page', 'name' => 'news', 'slots' => []],
            ['kind' => 'item', 'name' => 'teaser-list', 'slots' => []],
        ]);

        [$status, $output] = $this->check(['site' => 'lists', 'target' => 'preview']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('content.types.fortlet_teasers.data.entries: the target defines no page type "event"', $output);
    }

    #[Test]
    public function unreachableTarget(): void
    {
        $this->client->types = Outcome::failed(null, 'Connection refused');

        [$status, $output] = $this->check(['site' => 'content', 'target' => 'preview']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('could not be read: Connection refused', $output);
    }

    #[Test]
    public function unknownSiteTargetAndSiteWithoutMapping(): void
    {
        self::assertSame(Command::FAILURE, $this->check(['site' => 'nowhere'])[0]);
        self::assertSame(Command::FAILURE, $this->check(['site' => 'content', 'target' => 'production'])[0]);
        [$status, $output] = $this->check(['site' => 'main']);
        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('has no mapping file', $output);
    }

    #[Test]
    public function sharedDocumentsAreComputedOnce(): void
    {
        [$status, $display] = $this->check(['site' => 'shared']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('shared.missing: The translation file "EXT:fortlet_test/Resources/Private/Language/missing.xlf" was not found', $display);
        self::assertStringNotContainsString('shared.lang', $display);
        self::assertStringContainsString('[WARNING] shared.settings: The label "brand" is also the start', $display);
    }

    #[Test]
    public function menuListsOfTheRootPageAreComputed(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/menus.csv');

        self::assertSame(Command::SUCCESS, $this->check(['site' => 'menus'])[0]);
        [$status, $display] = $this->check(['site' => 'menus-broken']);
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('pages.navigation.menus: Entry 1 of the menu list "partners" cannot be sent: a link needs a title', $display);
    }

    #[Test]
    public function recordsAreCheckedAgainstTheTarget(): void
    {
        $slots = static fn(string ...$names): array => array_fill_keys($names, []);
        $types = [
            ['kind' => 'page', 'name' => 'page', 'slots' => $slots('main')],
            ['kind' => 'item', 'name' => 'text', 'slots' => []],
            ['kind' => 'item', 'name' => 'contact-list', 'slots' => $slots('people')],
            ['kind' => 'item', 'name' => 'mixed', 'slots' => $slots('entries')],
            ['kind' => 'item', 'name' => 'block', 'slots' => $slots('panels')],
            ['kind' => 'item', 'name' => 'panel', 'slots' => []],
        ];
        $this->client->types = TypeList::fromSummaries([...$types, ['kind' => 'item', 'name' => 'person', 'slots' => []]]);

        [$status, $output] = $this->check(['site' => 'items', 'target' => 'preview']);
        self::assertSame(Command::SUCCESS, $status, $output);

        $this->client->types = TypeList::fromSummaries($types);
        [$status, $output] = $this->check(['site' => 'items', 'target' => 'preview']);
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('records.tx_fortlettest_contact.type: the target defines no item type "person"', $output);
    }

    #[Test]
    public function recordsEntriesWithoutPublishingModeAreNamedWithoutFailing(): void
    {
        [$status, $output] = $this->check(['site' => 'items']);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('records.tt_content: no publish mode is chosen', $output);
        self::assertStringContainsString('mode "own" by default', $output);
        self::assertStringNotContainsString('records.tx_fortlettest_contact: no publish mode', $output);
    }

    #[Test]
    public function recordsOfAMissingTable(): void
    {
        [$status, $output] = $this->check(['site' => 'items-broken']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('records.tx_missing: there is no table "tx_missing"', $output);
    }

    #[Test]
    public function singlePagesThatAreNotFoundAreReportedWithoutFailing(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/single.csv');

        [$status, $output] = $this->check(['site' => 'single']);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('pages.single.contact: the entry "contact" names no page of the site', $output);
        self::assertStringContainsString('pages.single.results: the entry "results" names the same page as "search" and does not apply', $output);
        self::assertStringNotContainsString('pages.single.search:', $output);
    }

    #[Test]
    public function typeOfASinglePageMissingOnTheTarget(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/single.csv');
        $slots = static fn(string ...$names): array => array_fill_keys($names, []);
        $types = [
            ['kind' => 'page', 'name' => 'page', 'slots' => $slots('main')],
            ['kind' => 'page', 'name' => 'contact', 'slots' => []],
        ];
        $this->client->types = TypeList::fromSummaries([...$types, ['kind' => 'page', 'name' => 'search-results', 'slots' => $slots('results')]]);

        [$status, $output] = $this->check(['site' => 'single', 'target' => 'preview']);
        self::assertSame(Command::SUCCESS, $status, $output);

        $this->client->types = TypeList::fromSummaries($types);
        [$status, $output] = $this->check(['site' => 'single', 'target' => 'preview']);
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('pages.single.search.type: the target defines no page type "search-results"', $output);
    }
}
