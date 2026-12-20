<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A date as ISO 8601 text, from a timestamp or a native date field.
 *
 * Option `format`: `datetime` (default, for example 2027-03-01T09:30:00+01:00)
 * or `date` (2027-03-01). Empty dates (0 or 0000-00-00) are left out.
 */
final class DateConverter extends OptionsConverter
{
    private const FORMATS = ['datetime' => \DateTimeInterface::ATOM, 'date' => 'Y-m-d'];

    public function name(): string
    {
        return 'date';
    }

    protected function options(): array
    {
        return ['format'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $format = $property->option('format');

        return $format === null || (is_string($format) && isset(self::FORMATS[$format]))
            ? []
            : ['the option "format" is "datetime" or "date"'];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $format = $property->option('format');
        $pattern = self::FORMATS[is_string($format) ? $format : 'datetime'] ?? \DateTimeInterface::ATOM;
        $timezone = new \DateTimeZone(date_default_timezone_get());
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            if ((int)$value === 0) {
                return null;
            }

            return (new \DateTimeImmutable('@' . (int)$value))->setTimezone($timezone)->format($pattern);
        }
        if (!is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, $timezone))->format($pattern);
        } catch (\Exception) {
            return null;
        }
    }
}
