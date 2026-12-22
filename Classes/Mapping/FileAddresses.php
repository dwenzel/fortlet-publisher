<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The absolute address of a file, or of a processed file, in the data sent to a target.
 *
 * - an absolute public URL (for example from a storage on another host): unchanged
 * - a path: completed with the target's base address for files, or else with the scheme
 *   and host of the site's base URL
 * - no public URL (a storage that is not public): null
 *
 * For a target that receives uploaded files, every file with a public URL is named by its
 * managed address, /files/<sha256 of the content>/<name>, and reported to the collector for
 * the upload. Without a target (checks), addresses are made as for external files.
 */
final readonly class FileAddresses
{
    public function __construct(
        private FileUsageCollector $usage,
        private FileDigests $digests,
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
        if ($target?->uploadsFiles() === true && !self::isOnlineMedia($file)) {
            return $this->managed($file);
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

    /**
     * Online media (for example a video on a video platform) are no content to upload; they
     * keep the address of the platform.
     */
    private static function isOnlineMedia(FileInterface $file): bool
    {
        return GeneralUtility::makeInstance(OnlineMediaHelperRegistry::class)->hasOnlineMediaHelper($file->getExtension());
    }

    private function managed(FileInterface $file): string
    {
        $content = $file instanceof FileReference ? $file->getOriginalFile() : $file;
        $name = self::name($content);
        try {
            $upload = FileUpload::of($content, $name, $this->digests->digest($content), $content->getMimeType(), (int)$content->getSize());
        } catch (\RuntimeException $exception) {
            $this->usage->upload(FileUpload::unreadable($name, $exception->getMessage()));

            return '/files/unreadable/' . $name;
        }
        $this->usage->upload($upload);

        return $upload->address();
    }

    /**
     * The name in a managed address: the original's name with the extension of the content
     * sent, reduced to characters that need no encoding in a path.
     */
    public static function name(FileInterface $content): string
    {
        $original = $content instanceof ProcessedFile ? $content->getOriginalFile() : $content;
        $base = pathinfo($original->getName(), PATHINFO_FILENAME);
        $extension = strtolower($content->getExtension());
        $base = trim((string)preg_replace('/[^A-Za-z0-9._-]+/', '-', $base), '-.');
        $base = $base === '' ? 'file' : $base;

        return $extension === '' ? $base : $base . '.' . preg_replace('/[^a-z0-9]+/', '', $extension);
    }
}
