<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The entry of the option "values" for the field's value, compared as text; otherwise the
 * option "default", or no value.
 */
final class MapConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'map';
    }

    protected function options(): array
    {
        return ['values', 'default'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $values = $property->option('values');
        if (!is_array($values) || $values === []) {
            $problems[] = 'the option "values" maps field values to results';
        } elseif (array_filter($values, static fn(mixed $result): bool => !is_scalar($result)) !== []) {
            $problems[] = 'the results in "values" must be texts, numbers or booleans';
        }
        $default = $property->option('default');
        if ($default !== null && !is_scalar($default)) {
            $problems[] = 'the option "default" must be a text, number or boolean';
        }

        return $problems;
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): mixed
    {
        $values = $property->option('values');
        if (is_scalar($value) && is_array($values)) {
            $key = is_bool($value) ? (string)(int)$value : (string)$value;
            foreach ($values as $candidate => $result) {
                if ((string)$candidate === $key) {
                    return $result;
                }
            }
        }

        return $property->option('default');
    }
}
