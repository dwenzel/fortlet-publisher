<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * An object for the first published file reference of a field, as `image`, for files that are not shown as images, such as documents; see AbstractImageConverter.
 */
final class FileConverter extends AbstractImageConverter
{
    public function name(): string
    {
        return 'file';
    }

    /**
     * @return array<string, mixed> empty if there is no published reference, which leaves the property out
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        return $this->images($property, $context, 1)[0] ?? [];
    }
}
