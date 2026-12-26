<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\Converter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\IntegerConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\TextConverter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConverterRegistryTest extends TestCase
{
    private static function own(string $name): Converter
    {
        return new class ($name) implements Converter {
            public function __construct(private readonly string $name) {}

            public function name(): string
            {
                return $this->name;
            }

            public function validate(PropertyMapping $property, ConverterRegistry $converters): array
            {
                return [];
            }

            public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): mixed
            {
                return 'own';
            }
        };
    }

    #[Test]
    public function converterOfTheInstallationReplacesABuiltInOneWithTheSameName(): void
    {
        $own = self::own('text');

        self::assertSame($own, (new ConverterRegistry([$own, new TextConverter()]))->get('text'), 'registered before the built-in one');
        self::assertSame($own, (new ConverterRegistry([new TextConverter(), $own]))->get('text'), 'registered after the built-in one');
    }

    #[Test]
    public function namesAreListedOnce(): void
    {
        $registry = new ConverterRegistry([self::own('text'), new TextConverter(), new IntegerConverter(), self::own('rating')]);

        self::assertSame(['integer', 'rating', 'text'], $registry->names());
    }
}
