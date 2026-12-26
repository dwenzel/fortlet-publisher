<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\Converter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;

/**
 * An installation's own converter with the name of a built-in one, which it replaces.
 */
final readonly class OwnHtmlTextConverter implements Converter
{
    public function name(): string
    {
        return 'htmlText';
    }

    public function validate(PropertyMapping $property, ConverterRegistry $converters): array
    {
        return [];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): string
    {
        return 'own: ' . (is_scalar($value) ? (string)$value : '');
    }
}
