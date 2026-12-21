<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The entry of the option "values" for the field's value, compared as text; otherwise the
 * option "default", or no value.
 *
 * With the option "list", the value is a comma-separated list (or a list); each part is
 * looked up, and the result is the list of the entries found.
 */
final class MapConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'map';
    }

    protected function options(): array
    {
        return ['values', 'default', 'list'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $values = $property->option('values');
        if (!is_array($values) || $values === []) {
            $problems[] = 'the option "values" maps field values to results';
        } elseif (array_filter($values, static fn(mixed $result): bool => !self::isResult($result)) !== []) {
            $problems[] = 'the results in "values" must be texts, numbers, booleans or lists of them';
        }
        $default = $property->option('default');
        if ($default !== null && !self::isResult($default)) {
            $problems[] = 'the option "default" must be a text, number, boolean or a list of them';
        }
        if (!is_bool($property->option('list') ?? false)) {
            $problems[] = 'the option "list" is true or false';
        }

        return $problems;
    }

    /**
     * A result is a plain value or a list of plain values, for example the parts to hide.
     */
    private static function isResult(mixed $result): bool
    {
        if (is_array($result)) {
            return array_is_list($result) && array_filter($result, static fn(mixed $entry): bool => !is_scalar($entry)) === [];
        }

        return is_scalar($result);
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): mixed
    {
        if ($property->option('list') !== true) {
            return $this->lookUp($value, $property);
        }
        $parts = is_array($value) ? $value : explode(',', is_scalar($value) ? (string)$value : '');
        $results = [];
        foreach ($parts as $part) {
            $part = is_string($part) ? trim($part) : $part;
            if ($part === '' || $part === null) {
                continue;
            }
            $result = $this->lookUp($part, $property);
            foreach (is_array($result) ? $result : [$result] as $entry) {
                if ($entry !== null && $entry !== '') {
                    $results[] = $entry;
                }
            }
        }

        return $results;
    }

    private function lookUp(mixed $value, PropertyMapping $property): mixed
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
