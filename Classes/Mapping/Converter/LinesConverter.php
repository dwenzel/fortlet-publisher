<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * A list of the non-empty lines of a text, each trimmed.
 */
final class LinesConverter extends OptionsConverter
{
    public function name(): string
    {
        return 'lines';
    }

    /**
     * @return list<string>
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        if (!is_scalar($value)) {
            return [];
        }
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', (string)$value) ?: []);

        return array_values(array_filter($lines, static fn(string $line): bool => $line !== ''));
    }
}
