<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * True for a set checkbox (any value other than 0, "0", "" or null), otherwise false.
 */
final class BooleanConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'boolean';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): bool
    {
        return is_scalar($value) && (bool)$value;
    }
}
