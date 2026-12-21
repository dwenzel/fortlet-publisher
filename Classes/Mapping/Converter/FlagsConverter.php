<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The entries of the fields of the same record that hold a value, as one list.
 *
 * Option `values`: field names, each with an entry (a text, number, boolean or a list of them),
 * for example `{ no_image: [picture, eventDate], no_text: text }`. A field holds a value as for
 * `present`. The entries follow the order of `values`, without repeats; without any, the
 * property is left out. Reads no field itself.
 */
final class FlagsConverter extends OptionsConverter implements ReadsNoField
{
    public function name(): string
    {
        return 'flags';
    }

    protected function options(): array
    {
        return ['values'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $values = $property->option('values');
        if (!is_array($values) || $values === [] || array_is_list($values)) {
            return ['the option "values" maps field names to entries'];
        }
        foreach ($values as $field => $entry) {
            if (!is_string($field) || trim($field) === '' || !self::isEntry($entry)) {
                return ['the option "values" maps field names to texts, numbers, booleans or lists of them'];
            }
        }

        return [];
    }

    /**
     * @return list<scalar> empty if no field holds a value, which leaves the property out
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        $values = $property->option('values');
        if (!is_array($values)) {
            return [];
        }
        $fields = [];
        foreach (array_keys($values) as $index => $field) {
            $fields['f' . $index] = new PropertyMapping($property->location . '.values.' . $field, (string)$field, 'present');
        }
        $set = $context->mapNested($fields);

        $entries = [];
        foreach (array_values($values) as $index => $entry) {
            if (($set['f' . $index] ?? false) !== true) {
                continue;
            }
            foreach (is_array($entry) ? $entry : [$entry] as $part) {
                if (is_scalar($part) && !in_array($part, $entries, true)) {
                    $entries[] = $part;
                }
            }
        }

        return $entries;
    }

    private static function isEntry(mixed $entry): bool
    {
        if (is_array($entry)) {
            return array_is_list($entry) && array_filter($entry, static fn(mixed $part): bool => !is_scalar($part)) === [];
        }

        return is_scalar($entry);
    }
}
