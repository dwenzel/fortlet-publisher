<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * A file the data names by its managed address, to be uploaded to a target before the data.
 * A file that could not be read has no digest and carries the reason.
 */
final readonly class FileUpload
{
    private function __construct(
        public string $name,
        public ?string $digest,
        public string $mediaType,
        public int $size,
        public ?FileInterface $file,
        public string $failure = '',
    ) {}

    public static function of(FileInterface $file, string $name, string $digest, string $mediaType, int $size): self
    {
        return new self($name, $digest, $mediaType, $size, $file);
    }

    public static function unreadable(string $name, string $reason): self
    {
        return new self($name, null, '', 0, null, $reason);
    }

    /**
     * The key of the upload within a document: the digest, or the name of an unreadable file.
     */
    public function key(): string
    {
        return $this->digest ?? 'unreadable:' . $this->name;
    }

    /**
     * The address the data names the file by.
     */
    public function address(): string
    {
        return '/files/' . $this->digest . '/' . $this->name;
    }
}
