<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Shared;

use Dwenzel\FortletPublisher\Shared\LabelsSource;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LabelsSourceTest extends TestCase
{
    #[Test]
    public function labelsAreNestedByTheirIds(): void
    {
        self::assertSame(
            ['aria' => ['label' => ['breadcrumb' => 'Breadcrumb']], 'label' => ['menu' => ['close' => 'Close menu', 'open' => 'Menü öffnen'], 'search' => 'Suche']],
            LabelsSource::nest([
                'label.menu.open' => 'Menü öffnen',
                'label.search' => 'Suche',
                'aria.label.breadcrumb' => 'Breadcrumb',
                'label.menu.close' => 'Close menu',
            ]),
        );
    }

    #[Test]
    public function theLaterOfTwoConflictingIdsWinsAsInTypo3(): void
    {
        $warnings = [];
        self::assertSame(
            ['label' => ['menu' => ['open' => 'Open']], 'search' => 'Search'],
            LabelsSource::nest(['label.menu' => 'Menu', 'search' => 'Search', 'label.menu.open' => 'Open'], $warnings),
        );
        self::assertSame(
            ['The label "label.menu" is also the start of the label "label.menu.open", or the other way round; "label.menu.open" is used, as in TYPO3'],
            $warnings,
        );

        $warnings = [];
        self::assertSame(
            ['label' => ['menu' => 'Menu']],
            LabelsSource::nest(['label.menu.open' => 'Open', 'label.menu.close' => 'Close', 'label.menu' => 'Menu'], $warnings),
        );
        self::assertSame(
            ['The label "label.menu" is also the start of the label "label.menu.open", or the other way round; "label.menu" is used, as in TYPO3'],
            $warnings,
        );
    }

    #[Test]
    public function nestingMatchesTypo3Unflatten(): void
    {
        $labels = ['menu' => 'Menu', 'menu.title' => 'Title', 'a.b.c' => 'x', 'a.b' => 'y', 'a.d' => 'z', 'top' => 't'];
        $expected = \TYPO3\CMS\Core\Utility\ArrayUtility::unflatten($labels);
        $sort = static function (array $tree) use (&$sort): array {
            ksort($tree, SORT_STRING);
            return array_map(static fn(mixed $value): mixed => is_array($value) ? $sort($value) : $value, $tree);
        };

        self::assertSame($sort($expected), LabelsSource::nest($labels));
    }

    #[Test]
    public function registryFindsSourcesByName(): void
    {
        $source = new LabelsSource((new \ReflectionClass(\Dwenzel\FortletPublisher\Shared\LabelReader::class))->newInstanceWithoutConstructor());
        $registry = new SharedSourceRegistry([$source]);

        self::assertTrue($registry->has('labels'));
        self::assertSame($source, $registry->get('labels'));
        self::assertSame(['labels'], $registry->names());
        self::assertFalse($registry->has('footer'));
    }
}
