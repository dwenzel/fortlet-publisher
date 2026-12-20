<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A number with or without fraction; values that are not numbers are left out.
 */
final class NumberConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'number';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): int|float|null
    {
        if (!is_numeric($value)) {
            return null;
        }

        return $value + 0;
    }
}
