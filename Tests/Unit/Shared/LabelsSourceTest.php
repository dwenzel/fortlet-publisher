<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Shared;

use Dwenzel\FortletPublisher\Shared\LabelsSource;
use Dwenzel\FortletPublisher\Shared\SharedDocumentProblem;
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
    public function aLabelThatStartsALongerIdIsAConflict(): void
    {
        $this->expectException(SharedDocumentProblem::class);
        $this->expectExceptionMessage('The label "label.menu" is also the start of the label "label.menu.open"');

        LabelsSource::nest(['label.menu.open' => 'Open', 'label.menu' => 'Menu']);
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
