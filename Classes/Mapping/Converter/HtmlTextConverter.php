<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * Text as HTML, for templates that print a value unescaped: special characters escaped,
 * entities kept. With `softHyphen: '--'`, that marker becomes a soft hyphen.
 */
final class HtmlTextConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'htmlText';
    }

    protected function options(): array
    {
        return ['softHyphen'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $marker = $property->option('softHyphen');

        return $marker === null || (is_string($marker) && $marker !== '') ? [] : ['the option "softHyphen" is the text that becomes a soft hyphen, such as "--"'];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if (!is_scalar($value) || trim((string)$value) === '') {
            return null;
        }
        $text = (string)$value;
        $marker = $property->option('softHyphen');
        if (is_string($marker) && $marker !== '') {
            $text = str_replace($marker, '&shy;', $text);
        }

        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
    }
}
