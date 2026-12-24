<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A date as ISO 8601 text, from a timestamp or a native date field.
 *
 * Option `format`: `datetime` (default, for example 2027-03-01T09:30:00+01:00)
 * or `date` (2027-03-01). Empty dates (0 or 0000-00-00) are left out.
 *
 * Option `fallback`: a field of the same record, read when the own field holds no date.
 * Option `time`: a field of the same record with the time of day in seconds since midnight,
 * set on the date in the installation's time zone; a time of 0, an empty time or one of a day
 * or more counts as not set and leaves the property out. Only with the format `datetime`.
 *
 * Option `pattern`: an ICU date pattern (for example `dd.MM.yy`, `EEEE` or `HH:mm 'Uhr'`); the date
 * is formatted by it in the locale of the record's language instead of ISO 8601. One pattern for
 * all languages, or a map from language codes to patterns with `*` for the other languages; a
 * language without a pattern leaves the property out. Not together with `format`.
 */
final class DateConverter extends OptionsConverter
{
    private const FORMATS = ['datetime' => \DateTimeInterface::ATOM, 'date' => 'Y-m-d'];
    private const DAY = 86400;

    public function name(): string
    {
        return 'date';
    }

    protected function options(): array
    {
        return ['format', 'time', 'fallback', 'pattern'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $format = $property->option('format');
        if (!($format === null || (is_string($format) && isset(self::FORMATS[$format])))) {
            $problems[] = 'the option "format" is "datetime" or "date"';
        }
        foreach (['time', 'fallback'] as $option) {
            $field = $property->option($option);
            if ($field !== null && (!is_string($field) || trim($field) === '')) {
                $problems[] = sprintf('the option "%s" names a field', $option);
            }
        }
        if ($property->option('time') !== null && $format === 'date') {
            $problems[] = 'the option "time" needs the format "datetime"';
        }
        $pattern = $property->option('pattern');
        if ($pattern !== null) {
            if ($format !== null) {
                $problems[] = 'the options "pattern" and "format" exclude each other';
            }
            if (!self::validPattern($pattern)) {
                $problems[] = 'the option "pattern" is a date pattern or maps language codes (or "*") to date patterns';
            }
        }

        return $problems;
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $format = $property->option('format');
        $pattern = self::FORMATS[is_string($format) ? $format : 'datetime'] ?? \DateTimeInterface::ATOM;
        $fallback = $property->option('fallback');
        $time = $property->option('time');

        $date = $this->date($value);
        if ($date === null && is_string($fallback)) {
            $date = $this->date($this->field($fallback, $context));
        }
        if ($date === null) {
            return null;
        }
        if (is_string($time)) {
            $seconds = $this->field($time, $context);
            $seconds = is_int($seconds) || (is_string($seconds) && ctype_digit($seconds)) ? (int)$seconds : 0;
            if ($seconds <= 0 || $seconds >= self::DAY) {
                return null;
            }
            $date = $date->setTime(intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
        }

        $own = $property->option('pattern');
        if ($own !== null) {
            return $this->formatted($date, $own, $context);
        }

        return $date->format($pattern);
    }

    private static function validPattern(mixed $pattern): bool
    {
        if (is_string($pattern)) {
            return trim($pattern) !== '';
        }
        if (!is_array($pattern) || $pattern === [] || array_is_list($pattern)) {
            return false;
        }
        foreach ($pattern as $value) {
            if (!is_string($value) || trim($value) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * The date by the pattern of the record's language, in its locale; null if the language has no pattern.
     */
    private function formatted(\DateTimeImmutable $date, mixed $pattern, ConversionContext $context): ?string
    {
        if (is_array($pattern)) {
            $pattern = $pattern[RecordLanguage::code($context)] ?? $pattern['*'] ?? null;
        }
        if (!is_string($pattern) || $pattern === '') {
            return null;
        }
        $formatter = new \IntlDateFormatter(
            RecordLanguage::locale($context),
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            $date->getTimezone(),
            \IntlDateFormatter::GREGORIAN,
            $pattern,
        );
        $text = $formatter->format($date);

        return is_string($text) ? $text : null;
    }

    /**
     * The date of a timestamp or a native date field in the installation's time zone.
     */
    private function date(mixed $value): ?\DateTimeImmutable
    {
        $timezone = new \DateTimeZone(date_default_timezone_get());
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (int)$value === 0 ? null : (new \DateTimeImmutable('@' . (int)$value))->setTimezone($timezone);
        }
        if (!is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value, $timezone);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * The raw value of another field of the same record.
     */
    private function field(string $field, ConversionContext $context): mixed
    {
        return $context->record[$field] ?? null;
    }
}
