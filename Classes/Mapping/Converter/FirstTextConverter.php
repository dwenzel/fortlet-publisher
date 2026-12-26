<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The text of the first of several fields that is not empty, as TypoScript's `field = a // b`
 * reads it: `{ as: firstText, fields: [nav_title, title] }`. No value when all are empty.
 */
final class FirstTextConverter extends OptionsConverter implements ReadsNoField
{
    public function name(): string
    {
        return 'firstText';
    }

    protected function options(): array
    {
        return ['fields'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $fields = $property->option('fields');
        $valid = is_array($fields) && array_is_list($fields) && count($fields) >= 2
            && array_filter($fields, static fn(mixed $field): bool => !is_string($field) || $field === '') === [];

        return $valid ? [] : ['the option "fields" lists at least two field names'];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $fields = $property->option('fields');
        foreach (is_array($fields) ? $fields : [] as $field) {
            $text = is_string($field) ? ($context->record[$field] ?? null) : null;
            if (is_scalar($text) && trim((string)$text) !== '') {
                return (string)$text;
            }
        }

        return null;
    }
}
