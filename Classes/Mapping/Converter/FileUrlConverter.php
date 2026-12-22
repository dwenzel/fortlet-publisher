<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\FileAddresses;

/**
 * The absolute address of the original file of the image or file whose data is mapped, on the
 * file host of the target, for files of every type and without a size. Reads no field.
 */
final class FileUrlConverter extends OptionsConverter implements ReadsNoField
{
    public function __construct(
        private readonly FileAddresses $addresses,
    ) {}

    public function name(): string
    {
        return 'fileUrl';
    }

    /**
     * Problems of the property in the data of an image or file, or outside such data (null).
     *
     * @param ?list<string> $sizes
     * @return list<string>
     */
    public function validateInImage(PropertyMapping $property, ?array $sizes): array
    {
        return $sizes === null ? ['the converter "fileUrl" is only used in the data of an image or file'] : [];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if ($context->image === null) {
            return null;
        }

        return $this->addresses->url($context->image->reference->getOriginalFile(), $context->site, $context->target);
    }
}
