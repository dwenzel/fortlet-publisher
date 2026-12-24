<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A number of bytes as text with a unit, for example "514.45 KB", in the language of the record.
 *
 * The number is given in the largest unit of base 1024 that keeps it at 1 or more, rounded half up
 * to two decimals (bytes without decimals). The separators are those of the record's locale.
 * Values that are not a whole number of zero or more are left out.
 *
 * Options: `decimals` (a whole number of zero or more), `decimalSeparator` and `thousandsSeparator`
 * (texts that replace those of the locale), `units` (six texts in place of B, KB, MB, GB, TB, PB).
 */
final class FileSizeConverter extends OptionsConverter
{
    private const UNITS = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
    private const DECIMALS = 2;

    public function name(): string
    {
        return 'fileSize';
    }

    protected function options(): array
    {
        return ['decimals', 'decimalSeparator', 'thousandsSeparator', 'units'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $decimals = $property->option('decimals');
        if ($decimals !== null && !(is_int($decimals) && $decimals >= 0)) {
            $problems[] = 'the option "decimals" is a whole number of zero or more';
        }
        foreach (['decimalSeparator', 'thousandsSeparator'] as $option) {
            $separator = $property->option($option);
            if ($separator !== null && !is_string($separator)) {
                $problems[] = sprintf('the option "%s" is a text', $option);
            }
        }
        $units = $property->option('units');
        if ($units !== null && !self::validUnits($units)) {
            $problems[] = sprintf('the option "units" is a list of %d texts, in place of %s', count(self::UNITS), implode(', ', self::UNITS));
        }

        return $problems;
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int)$value;
        }
        if (!is_int($value) || $value < 0) {
            return null;
        }
        $units = $property->option('units');
        $units = self::validUnits($units) ? $units : self::UNITS;
        $power = 0;
        $number = (float)$value;
        while ($number >= 1024 && $power < count($units) - 1) {
            $number /= 1024;
            $power++;
        }
        $decimals = $property->option('decimals');
        $decimals = $power === 0 ? 0 : (is_int($decimals) && $decimals >= 0 ? $decimals : self::DECIMALS);

        return $this->number(round($number, $decimals), $decimals, $property, $context) . ' ' . $units[$power];
    }

    /**
     * @phpstan-assert-if-true list<string> $units
     */
    private static function validUnits(mixed $units): bool
    {
        if (!is_array($units) || !array_is_list($units) || count($units) !== count(self::UNITS)) {
            return false;
        }
        foreach ($units as $unit) {
            if (!is_string($unit) || $unit === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * The rounded number with the separators of the record's locale, or those of the options.
     */
    private function number(float $number, int $decimals, PropertyMapping $property, ConversionContext $context): string
    {
        $formatter = new \NumberFormatter(RecordLanguage::locale($context), \NumberFormatter::DECIMAL);
        $decimal = $property->option('decimalSeparator');
        $thousands = $property->option('thousandsSeparator');

        return number_format(
            $number,
            $decimals,
            is_string($decimal) ? $decimal : $formatter->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL),
            is_string($thousands) ? $thousands : $formatter->getSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL),
        );
    }
}
