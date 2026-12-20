<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A whole number; values that are not numbers are left out.
 */
final class IntegerConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'integer';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?int
    {
        return is_numeric($value) ? (int)$value : null;
    }
}
