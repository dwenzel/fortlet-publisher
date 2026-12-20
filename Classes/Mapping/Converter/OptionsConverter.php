<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * Base for converters: reports keys of a property the converter does not know.
 */
abstract class OptionsConverter implements Converter
{
    /**
     * @return list<string> keys besides field and as
     */
    protected function options(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        return [];
    }

    public function validate(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        foreach (array_keys($property->options) as $key) {
            if (!in_array($key, $this->options(), true)) {
                $problems[] = sprintf(
                    'the converter "%s" has no option "%s"%s',
                    $this->name(),
                    $key,
                    $this->options() === [] ? '' : '; options: ' . implode(', ', $this->options()),
                );
            }
        }

        return [...$problems, ...$this->validateOptions($property, $converters)];
    }
}
