<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * A label of a language file in the site language of the record:
 *
 * - `{ field: kind, as: label, key: 'LLL:EXT:site/Resources/Private/Language/locallang.xlf:kind.%s' }`:
 *   the label whose key holds the field's value
 * - `{ field: link_label, as: label, default: 'LLL:EXT:site/Resources/Private/Language/locallang.xlf:more' }`:
 *   the field's text, or the label `default` when the field is empty
 *
 * No value for a missing label.
 */
final class LabelConverter extends OptionsConverter
{
    public function __construct(
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function name(): string
    {
        return 'label';
    }

    protected function options(): array
    {
        return ['key', 'default'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $key = $property->option('key');
        $default = $property->option('default');
        $problems = [];
        if ($key === null && $default === null) {
            $problems[] = 'the converter "label" needs the option "key" or "default"';
        }
        if ($key !== null && (!is_string($key) || !str_starts_with($key, 'LLL:') || !str_contains($key, '%s'))) {
            $problems[] = 'the option "key" is an LLL: reference with %s for the value of the field';
        }
        if ($default !== null && (!is_string($default) || !str_starts_with($default, 'LLL:'))) {
            $problems[] = 'the option "default" is an LLL: reference';
        }

        return $problems;
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $text = is_scalar($value) ? trim((string)$value) : '';
        $key = $property->option('key');
        if ($text === '') {
            $reference = $property->option('default');
        } elseif (is_string($key)) {
            $reference = sprintf($key, $text);
        } else {
            return $text;
        }
        if (!is_string($reference)) {
            return null;
        }
        $label = $this->languageServiceFactory->createFromSiteLanguage(RecordLanguage::of($context))->sL($reference);

        return $label === '' ? null : $label;
    }
}
