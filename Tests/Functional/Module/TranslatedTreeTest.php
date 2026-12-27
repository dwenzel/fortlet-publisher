<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Module;

use Dwenzel\FortletPublisher\Module\ListQuery;
use Dwenzel\FortletPublisher\Module\PublishList;
use Dwenzel\FortletPublisher\Module\RowKind;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The module's tree in a language other than the default.
 */
final class TranslatedTreeTest extends FunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/translations.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
    }

    #[Test]
    public function untranslatedPagesAreStructureWhereTranslatedPagesLieBelowThem(): void
    {
        $result = $this->get(PublishList::class)->list(
            new ListQuery(900, 0, 1, 'preview'),
            $this->setUpBackendUser(1),
            $this->get(LanguageServiceFactory::class)->create('en'),
        );

        $rows = array_column($result->rows, null, 'uid');
        self::assertSame(RowKind::Page, $rows[9001]['kind']);
        self::assertSame('Home', $rows[9001]['title']);
        self::assertSame(9001, $rows[9001]['record']['uid'] ?? null, 'the icon of the translated record');
        self::assertSame(RowKind::Structure, $rows[903]['kind'], 'Infocenter has no English translation, its subpage has');
        self::assertSame('Infocenter', $rows[903]['title']);
        self::assertSame(RowKind::Page, $rows[9041]['kind']);
        self::assertSame(RowKind::Structure, $rows[910]['kind'], 'the footer folder, untranslated, above "Imprint"');
        self::assertSame(RowKind::Page, $rows[9111]['kind']);
        self::assertArrayNotHasKey(912, $rows, 'no translation and nothing translated below it');
        self::assertSame(RowKind::Structure, $rows[9051]['kind'], 'a folder, translated');
        self::assertNotContains(903, array_keys(array_filter($result->counts['preview'])), 'structure rows are not counted');
        self::assertSame($result->listed, array_sum([$result->counts['preview']['notPublished'], $result->counts['preview']['published'], $result->counts['preview']['edited'], $result->counts['preview']['failed']]));
    }
}
