<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A value of a FlexForm field, converted by another converter.
 *
 * Option `path`: the name of the FlexForm field, for example `settings.limit`,
 * looked up in every sheet. Option `convert`: the converter for the value
 * (default `text`), by name, or as a property mapping without field such as
 * `{ as: map, values: {...} }`. Sections (repeated elements) are not supported.
 */
final class FlexFormConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'flexform';
    }

    protected function options(): array
    {
        return ['path', 'convert'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $path = $property->option('path');
        if (!is_string($path) || $path === '') {
            $problems[] = 'the option "path" names the FlexForm field';
        }
        $convert = $property->option('convert') ?? 'text';
        if ($convert instanceof PropertyMapping) {
            // parsed and checked at its own location
            $convert = $convert->fixed ? 'text' : $convert->converter;
        }
        if (!is_string($convert) || $convert === $this->name() || !$converters->has($convert)) {
            $problems[] = sprintf('the option "convert" names a converter other than "%s"', $this->name());
        }

        return $problems;
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): mixed
    {
        $path = $property->option('path');
        $convert = $property->option('convert') ?? 'text';
        if (!is_string($value) || $value === '' || !is_string($path) || !(is_string($convert) || $convert instanceof PropertyMapping)) {
            return null;
        }
        $flexForm = GeneralUtility::xml2arrayProcess($value);
        if (!is_array($flexForm) || !is_array($flexForm['data'] ?? null)) {
            return null;
        }
        foreach ($flexForm['data'] as $sheet) {
            $field = is_array($sheet) && is_array($sheet['lDEF'] ?? null) ? ($sheet['lDEF'][$path] ?? null) : null;
            if (is_array($field) && array_key_exists('vDEF', $field)) {
                return $convert instanceof PropertyMapping
                    ? $context->convertBy($convert, $field['vDEF'])
                    : $context->convert($convert, $field['vDEF'], $property);
            }
        }

        return null;
    }
}
