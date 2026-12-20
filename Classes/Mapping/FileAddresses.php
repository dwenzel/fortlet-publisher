<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The absolute address of a file, or of a processed file, in the data sent to a target.
 *
 * - an absolute public URL (for example from a storage on another host): unchanged
 * - a path: completed with the target's base address for files, or else with the scheme
 *   and host of the site's base URL
 * - no public URL (a storage that is not public): null
 */
final readonly class FileAddresses
{
    public function __construct(
        private FileUsageCollector $usage,
    ) {}

    public function url(FileInterface $file, Site $site, ?Target $target): ?string
    {
        $original = $file instanceof ProcessedFile || $file instanceof FileReference ? $file->getOriginalFile() : $file;
        $this->usage->file($original instanceof File ? $original->getUid() : 0);
        try {
            $url = $file->getPublicUrl();
        } catch (\Throwable) {
            return null;
        }
        if ($url === null) {
            return null;
        }
        if (str_contains($url, '://') || str_starts_with($url, '//')) {
            return $url;
        }
        // a path, with or without leading slash, from the root of the file host
        $path = '/' . ltrim($url, '/');
        if ($target?->fileBaseUrl !== null) {
            return $target->fileBaseUrl . $path;
        }
        $base = $site->getBase();

        return $base->getHost() === ''
            ? $path
            : rtrim((string)$base->withPath('')->withQuery('')->withFragment(''), '/') . $path;
    }
}
