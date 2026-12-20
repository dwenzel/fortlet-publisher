<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Image\ImageSize;

/**
 * The height of a size of the image in pixels; none for files that are not images.
 */
final class ImageHeightConverter extends AbstractImageSizeConverter
{
    public function name(): string
    {
        return 'imageHeight';
    }

    protected function value(ImageSize $size, ConversionContext $context): ?int
    {
        return $size->height;
    }
}
