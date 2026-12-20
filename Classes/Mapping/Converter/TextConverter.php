<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The value as a string, as entered.
 */
final class TextConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'text';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        return is_scalar($value) ? (string)$value : null;
    }
}
