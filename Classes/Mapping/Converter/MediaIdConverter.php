<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The id of the video on its platform, in the data of onlineMedia.
 */
final class MediaIdConverter extends AbstractOnlineMediaPropertyConverter
{
    public function name(): string
    {
        return 'mediaId';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $file = $this->file($context);

        return $file === null ? null : $this->mediaId($file);
    }
}
