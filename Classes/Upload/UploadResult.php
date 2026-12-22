<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Upload;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Mapping\FileUpload;
use Dwenzel\FortletPublisher\Mapping\FileUsage;

/**
 * The files that could not be uploaded to a target, with the reason for each.
 */
final readonly class UploadResult
{
    /**
     * @param array<string, array{FileUpload, string}> $failures by key of the upload: the file and the reason
     */
    public function __construct(
        public array $failures = [],
    ) {}

    /**
     * The outcome to record for a document with these files, or null if all of them are held.
     */
    public function outcomeFor(FileUsage $files): ?Outcome
    {
        $failed = [];
        foreach ($files->uploads as $key => $upload) {
            if (isset($this->failures[$key])) {
                [$file, $reason] = $this->failures[$key];
                $failed[] = sprintf(
                    '%s%s: %s',
                    $file->name,
                    $file->digest !== null ? ' (' . substr($file->digest, 0, 12) . ')' : '',
                    $reason,
                );
            }
        }
        if ($failed === []) {
            return null;
        }

        return Outcome::failed(null, (count($failed) === 1 ? 'A file could not be uploaded: ' : 'Files could not be uploaded: ') . implode('; ', $failed));
    }
}
