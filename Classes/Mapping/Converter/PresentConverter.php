<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * Whether the field holds a value: false for null, empty or blank text, 0 and an empty list.
 */
final class PresentConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'present';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): bool
    {
        return match (true) {
            $value === null => false,
            is_bool($value) => $value,
            is_int($value), is_float($value) => $value != 0,
            is_string($value) => trim($value) !== '' && trim($value) !== '0',
            is_array($value) => $value !== [],
            default => true,
        };
    }
}
