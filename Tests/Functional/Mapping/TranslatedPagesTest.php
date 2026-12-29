<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\ItemDocument;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\RelationResolver;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Page translations: when they are publishable, and their place in the branch of their language.
 */
final class TranslatedPagesTest extends FunctionalTestCase
{
    private const NAMESPACE = '8a6e2f10-4b3c-4d7a-9c21-5e0f7b3a1d42';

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translations.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translated-shortcuts.csv');
    }

    private function target(string $identifier = 'preview'): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('translations')->get($identifier);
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

    private function id(int $uid): string
    {
        return $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'pages', $uid);
    }

    private function refusal(int $uid, ?Target $target = null): string
    {
        try {
            $this->get(PageMapper::class)->map($uid, $target ?? $this->target());
        } catch (NotPublishable $e) {
            return $e->reason;
        }
        self::fail('page ' . $uid . ' was mapped');
    }

    #[Test]
    public function startPageOfALanguageIsBelowTheRootWithTheLanguagesSegmentAndLocale(): void
    {
        $document = $this->document(9001);

        self::assertSame($this->id(9001), $document['id']);
        self::assertSame('en', $document['slug']);
        self::assertSame($this->id(900), $document['parent']);
        self::assertSame('en-US', $document['locale']);
        self::assertArrayNotHasKey('isRoot', $document);
    }

    #[Test]
    public function translationIsBelowTheTranslationOfItsParent(): void
    {
        $document = $this->document(9021);

        self::assertSame('our-team', $document['slug']);
        self::assertSame($this->id(9011), $document['parent']);
        self::assertArrayNotHasKey('locale', $document);
    }

    #[Test]
    public function translationNamesItsDefaultPage(): void
    {
        self::assertSame($this->id(902), $this->document(9021)['translationOf']);
        self::assertSame($this->id(902), $this->document(9022)['translationOf']);
    }

    #[Test]
    public function startPageOfALanguageNamesTheRootPage(): void
    {
        self::assertSame($this->id(900), $this->document(9001)['translationOf']);
    }

    #[Test]
    public function pageInTheDefaultLanguageNamesNoPage(): void
    {
        self::assertArrayNotHasKey('translationOf', $this->document(902));
        self::assertArrayNotHasKey('translationOf', $this->document(900));
    }

    #[Test]
    public function translationMadeFromAnotherTranslationNamesTheDefaultPage(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['l10n_source' => 9021], ['uid' => 9022]);

        self::assertSame($this->id(902), $this->document(9022)['translationOf']);
    }

    #[Test]
    public function translationWhoseParentHasNoTranslationIsBelowTheStartPage(): void
    {
        self::assertSame($this->id(9001), $this->document(9041)['parent'], '"Infocenter" has no English translation');
        self::assertSame($this->id(9041), $this->document(9091)['parent']);
    }

    #[Test]
    public function foldersAreSkippedAsForTheDefaultLanguage(): void
    {
        self::assertSame($this->id(9001), $this->document(9061)['parent']);
    }

    #[Test]
    public function metadataComesFromTheTranslation(): void
    {
        self::assertSame(['title' => 'About', 'description' => 'Who we are'], $this->document(9011)['metadata']);
    }

    #[Test]
    public function sourceCarriesTheLanguage(): void
    {
        $source = $this->get(PageMapper::class)->map(9021, $this->target())->source;

        self::assertEquals(new RecordReference('pages', 9021, 1), $source);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function refusals(): array
    {
        return [
            'hidden default page' => [9071, 'hidden'],
            'hidden translation' => [9081, 'hidden'],
            'language on its own domain' => [9023, 'languageWithoutPath'],
        ];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function notPublishable(int $uid, string $reason): void
    {
        self::assertSame($reason, $this->refusal($uid));
    }

    #[Test]
    public function refusalIsCheckedWithTheSiteOfTheDefaultPage(): void
    {
        self::assertNull($this->get(PageMapper::class)->refusal(9001));
        self::assertSame('hidden', $this->get(PageMapper::class)->refusal(9081)?->reason);
    }

    #[Test]
    public function languageTheTargetDoesNotPublish(): void
    {
        self::assertSame('languageNotPublished', $this->refusal(9021, $this->target('german')));
    }

    #[Test]
    public function startPageOfALanguageMustBeVisible(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['hidden' => 1], ['uid' => 9001]);

        self::assertSame('languageStartPageMissing', $this->refusal(9021));
        self::assertSame('hidden', $this->refusal(9001));
    }

    #[Test]
    public function placeFollowsAnAncestorTranslationThatIsHidden(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['hidden' => 1], ['uid' => 9011]);

        self::assertSame($this->id(9001), $this->document(9021)['parent']);
    }

    #[Test]
    public function startPageOfALanguageIsAHiddenSection(): void
    {
        $navigation = $this->document(9001)['navigation'] ?? null;

        self::assertIsArray($navigation);
        self::assertTrue($navigation['section'] ?? null);
        self::assertTrue($navigation['hidden'] ?? null);
    }

    #[Test]
    public function translationPlacedHigherThanInTypo3IsHiddenFromMenus(): void
    {
        self::assertTrue($this->hidden(9041), 'below the start page, as "Infocenter" has no translation');
        self::assertTrue($this->hidden(9061), 'lifted out of a folder');
        self::assertFalse($this->hidden(9021));
        self::assertFalse($this->hidden(9091));
    }

    private function hidden(int $uid): mixed
    {
        $navigation = $this->document($uid)['navigation'] ?? null;

        return is_array($navigation) ? $navigation['hidden'] ?? null : null;
    }

    #[Test]
    public function dataIsMappedFromTheTranslation(): void
    {
        $document = $this->document(9011);

        self::assertSame('page', $document['type']);
        self::assertSame(['title' => 'About'], $document['data'] ?? null, 'not "Über uns"');
    }

    /**
     * Names of the items in the main slot, with the names of their slots' items.
     *
     * @return list<string|array<string, array<string, list<string>>>>
     */
    private function content(int $uid): array
    {
        $slots = $this->document($uid)['slots'] ?? null;
        self::assertIsArray($slots);
        $main = $slots['main'] ?? null;
        self::assertIsArray($main);
        $names = [];
        foreach ($main as $item) {
            self::assertIsArray($item);
            $name = $item['name'] ?? null;
            self::assertIsString($name);
            $slots = is_array($item['slots'] ?? null) ? $item['slots'] : [];
            unset($slots['people']);
            if ($slots === []) {
                $names[] = $name;
                continue;
            }
            $children = [];
            foreach ($slots as $slot => $slotItems) {
                self::assertIsArray($slotItems);
                $children[(string)$slot] = array_values(array_map(static fn(mixed $child): string => is_array($child) && is_string($child['name'] ?? null) ? $child['name'] : '', $slotItems));
            }
            $names[] = [$name => $children];
        }

        return $names;
    }

    #[Test]
    public function strictLanguageHasTheTranslatedElementsAndItsOwn(): void
    {
        self::assertSame(
            ['Intro EN', 'Contact EN', 'Note EN', ['Box EN' => ['left' => ['Left EN'], 'right' => ['Right EN']]], 'Everywhere'],
            $this->content(9021),
        );
    }

    #[Test]
    public function fallbackLanguageKeepsTheUntranslatedElements(): void
    {
        self::assertSame(
            ['Intro FR', 'Facts', 'Contact', ['Box' => ['left' => ['Left'], 'right' => []]], 'Everywhere'],
            $this->content(9022),
        );
    }

    #[Test]
    public function freeLanguageHasItsOwnElementsInTheirOrder(): void
    {
        self::assertSame(['Intro ES', 'Nota ES', 'Everywhere'], $this->content(9024));
    }

    #[Test]
    public function elementIdsComeFromTheTranslations(): void
    {
        $slots = $this->document(9021)['slots'] ?? null;
        self::assertIsArray($slots);
        $main = $slots['main'] ?? null;
        self::assertIsArray($main);
        self::assertIsArray($main[0]);
        self::assertSame($this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'tt_content', 1011), $main[0]['id']);
    }

    #[Test]
    public function translatedElementHasItsOwnFileReferences(): void
    {
        $resolver = $this->get(RelationResolver::class);
        $uids = static fn(array $related): array => array_map(static fn(array $entry): mixed => $entry['record']['uid'] ?? null, $related);

        $default = BackendUtility::getRecord('tt_content', 1003);
        $translation = BackendUtility::getRecord('tt_content', 1013);
        self::assertIsArray($default);
        self::assertIsArray($translation);
        $default['image'] = 1;
        $translation['image'] = 1;

        self::assertSame([1101], $uids($resolver->related('tt_content', $default, 'image')));
        self::assertSame([1102], $uids($resolver->related('tt_content', $translation, 'image')));
    }

    /**
     * @return list<mixed>
     */
    private function people(int $pageUid, int $elementUid): array
    {
        $slots = $this->document($pageUid)['slots'] ?? null;
        self::assertIsArray($slots);
        $main = $slots['main'] ?? null;
        self::assertIsArray($main);
        $elementId = $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'tt_content', $elementUid);
        foreach ($main as $item) {
            if (is_array($item) && ($item['id'] ?? null) === $elementId) {
                $itemSlots = $item['slots'] ?? null;
                self::assertIsArray($itemSlots);
                $people = $itemSlots['people'] ?? null;
                self::assertIsArray($people);

                return array_values($people);
            }
        }
        self::fail('element ' . $elementUid . ' not found');
    }

    /**
     * The data of an element in the main slot of a page.
     *
     * @return array<array-key, mixed>
     */
    private function elementData(int $pageUid, int $elementUid): array
    {
        $slots = $this->document($pageUid)['slots'] ?? null;
        self::assertIsArray($slots);
        $main = $slots['main'] ?? null;
        self::assertIsArray($main);
        $elementId = $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'tt_content', $elementUid);
        foreach ($main as $item) {
            if (is_array($item) && ($item['id'] ?? null) === $elementId) {
                $data = $item['data'] ?? [];
                self::assertIsArray($data);

                return $data;
            }
        }
        self::fail('element ' . $elementUid . ' not found');
    }

    #[Test]
    public function recordsOfARelationAreUsedInTheLanguage(): void
    {
        self::assertSame([['name' => 'Jane Doe'], ['name' => 'Max Muster']], $this->elementData(902, 1003)['names'] ?? null);
        self::assertSame([['name' => 'Jane Doe (EN)']], $this->elementData(9021, 1013)['names'] ?? null, 'strict: the untranslated contact is left out');
        self::assertSame([['name' => 'Jane Doe'], ['name' => 'Max Muster']], $this->elementData(9022, 1021)['names'] ?? null, 'fallback: the default contacts');
    }

    /**
     * @return array{ref: string}
     */
    private function contactRef(int $uid): array
    {
        return ['ref' => $this->get(FortletIdGenerator::class)->forUid(self::NAMESPACE, 'tx_fortlettest_contact', $uid)];
    }

    #[Test]
    public function strictLanguageRefersToTranslatedRecordsAndLeavesOutTheOthers(): void
    {
        self::assertSame([$this->contactRef(1211)], $this->people(9021, 1013));
        $page = $this->get(PageMapper::class)->map(9021, $this->target());
        self::assertSame(1, $page->leftOut['notTranslated'] ?? null);
    }

    #[Test]
    public function fallbackLanguageRefersToTheDefaultRecordsWithoutTranslation(): void
    {
        self::assertSame([$this->contactRef(1201), $this->contactRef(1202)], $this->people(9022, 1021));
    }

    #[Test]
    public function translatedRecordIsItsOwnItemSentWithThePage(): void
    {
        $page = $this->get(PageMapper::class)->map(9021, $this->target());
        $items = array_values(array_filter(
            array_map(static fn(ItemDocument $item): array => $item->document, $page->items),
            fn(array $document): bool => ($document['id'] ?? null) === $this->contactRef(1211)['ref'],
        ));

        self::assertCount(1, $items);
        $sources = array_map(static fn(ItemDocument $item): RecordReference => $item->source, $page->items);
        self::assertContainsEquals(new RecordReference('tx_fortlettest_contact', 1211, 1), $sources);
        self::assertSame(['name' => 'Jane Doe (EN)', 'email' => 'jane@example.org'], $items[0]['data'] ?? null);
    }

    /**
     * Links of the elements in the main slot, by element name; null for no address.
     *
     * @return array<string, mixed>
     */
    private function links(int $uid): array
    {
        $slots = $this->document($uid)['slots'] ?? null;
        self::assertIsArray($slots);
        $main = $slots['main'] ?? null;
        self::assertIsArray($main);
        $links = [];
        foreach ($main as $item) {
            self::assertIsArray($item);
            $data = is_array($item['data'] ?? null) ? $item['data'] : [];
            $links[is_string($item['name'] ?? null) ? $item['name'] : ''] = $data['link'] ?? null;
        }

        return $links;
    }

    #[Test]
    public function linksInAStrictLanguageLeadToTheTranslationsOnly(): void
    {
        self::assertSame(['Team link' => '/en/about-us/our-team', 'Infocenter link' => null], $this->links(9041));
    }

    #[Test]
    public function linksInAFallbackLanguageFallBackToTheDefaultPage(): void
    {
        self::assertSame(['Infocenter FR' => '/infocenter', 'Team FR' => '/fr/equipe'], $this->links(9042));
    }

    /**
     * @return list<mixed>
     */
    private function footer(int $uid): array
    {
        $navigation = $this->document($uid)['navigation'] ?? null;
        self::assertIsArray($navigation);
        $menus = $navigation['menus'] ?? null;
        self::assertIsArray($menus);
        $footer = $menus['footer'] ?? null;
        self::assertIsArray($footer);

        return array_values($footer);
    }

    #[Test]
    public function menuListsHoldTheVersionsInTheLanguage(): void
    {
        self::assertSame([['page' => $this->id(9111)]], $this->footer(9021), 'strict: "Karriere" has no English version');
        self::assertSame([['page' => $this->id(911)], ['page' => $this->id(912)]], $this->footer(9022), 'fallback to the default language');
    }

    #[Test]
    public function translatedShortcutRedirectsToTheTranslationOfTheSelectedPage(): void
    {
        $document = $this->document(9201);

        self::assertSame(['page' => $this->id(9011)], $document['redirect']);
        self::assertSame($this->id(920), $document['translationOf']);
        self::assertArrayNotHasKey('type', $document, 'a redirect page has no type, also with a mapping file');
        self::assertArrayNotHasKey('slots', $document);
    }

    #[Test]
    public function translatedShortcutWithoutTranslatedTargetIsNotPublishable(): void
    {
        self::assertSame('shortcutTargetNotTranslated', $this->refusal(9202));
    }

    #[Test]
    public function translatedShortcutToTheFirstSubpageKeepsFirstChildAndIsTheParentBelowIt(): void
    {
        self::assertSame(['firstChild' => true], $this->document(9211)['redirect']);
        self::assertSame($this->id(9211), $this->document(9221)['parent']);
        self::assertSame('offer', $this->document(9221)['slug']);
    }
}
