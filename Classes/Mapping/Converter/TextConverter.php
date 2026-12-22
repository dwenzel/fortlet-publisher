<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The value as a string, as entered. With `stripTags: true`, plain text: markup removed,
 * entities decoded, white space collapsed and trimmed.
 */
final class TextConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'text';
    }

    protected function options(): array
    {
        return ['stripTags'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $stripTags = $property->option('stripTags');

        return $stripTags !== null && !is_bool($stripTags) ? ['the option "stripTags" is true or false'] : [];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = (string)$value;
        if ($property->option('stripTags') === true) {
            $text = self::plain($text);
        }

        return $text;
    }

    private static function plain(string $markup): string
    {
        // block ends separate words that touch in the markup
        $markup = (string)preg_replace('#<br\s*/?>|</(p|li|div|h[1-6]|td|th|tr|blockquote)>#i', ' ', $markup);
        $text = html_entity_decode(strip_tags($markup), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string)preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
