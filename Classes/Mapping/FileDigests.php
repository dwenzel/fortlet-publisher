<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;

/**
 * SHA-256 digests of the content of files and processed files. A digest is computed again
 * only when the content may have changed: the cache key holds the storage, the identifier,
 * the size and the content hash TYPO3 keeps for the original file.
 */
final readonly class FileDigests
{
    public function __construct(
        private FrontendInterface $cache,
    ) {}

    /**
     * @throws \RuntimeException if the content cannot be read
     */
    public function digest(FileInterface $file): string
    {
        $file = $file instanceof FileReference ? $file->getOriginalFile() : $file;
        $key = $this->key($file);
        $digest = $this->cache->get($key);
        if (is_string($digest) && preg_match('/^[0-9a-f]{64}$/', $digest) === 1) {
            return $digest;
        }
        $digest = hash_file('sha256', $this->path($file));
        if ($digest === false) {
            throw new \RuntimeException('The file could not be read', 1798040101);
        }
        $this->cache->set($key, $digest);

        return $digest;
    }

    /**
     * A local path of the content, a temporary copy for storages that are not local.
     *
     * @throws \RuntimeException if the content cannot be read
     */
    public function path(FileInterface $file): string
    {
        $file = $file instanceof FileReference ? $file->getOriginalFile() : $file;
        try {
            $path = $file->getForLocalProcessing(false);
        } catch (\Throwable $exception) {
            throw new \RuntimeException('The file could not be read', 1798040102, $exception);
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException('The file could not be read', 1798040103);
        }

        return $path;
    }

    private function key(FileInterface $file): string
    {
        $original = $file instanceof ProcessedFile ? $file->getOriginalFile() : $file;
        $parts = [
            $file instanceof ProcessedFile ? 'processed' : 'file',
            $file->getStorage()->getUid(),
            $file->getIdentifier(),
            $file->getSize(),
            (string)$original->getSha1(),
        ];

        return sha1(implode('|', array_map(strval(...), $parts)));
    }
}
