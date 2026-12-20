<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Image;

use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * A size of an image: the file to publish for it, and its dimensions if it is an image.
 */
final readonly class ImageSize
{
    public function __construct(
        public FileInterface $file,
        public ?int $width,
        public ?int $height,
    ) {}
}
