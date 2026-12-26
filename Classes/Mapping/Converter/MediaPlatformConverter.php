<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The name of the video's platform (youtube, vimeo, ...), in the data of onlineMedia.
 */
final class MediaPlatformConverter extends AbstractOnlineMediaPropertyConverter
{
    public function name(): string
    {
        return 'mediaPlatform';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $file = $this->file($context);

        return $file === null ? null : strtolower($file->getExtension());
    }
}
