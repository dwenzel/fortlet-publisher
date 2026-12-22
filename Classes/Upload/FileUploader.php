<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Upload;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\FileDigests;
use Dwenzel\FortletPublisher\Mapping\FileUpload;
use Dwenzel\FortletPublisher\Mapping\FileUsage;

/**
 * Uploads the files of one or more documents to a target that receives uploaded files: asks
 * which of them the target lacks and uploads those. Each file is uploaded at most once.
 */
final readonly class FileUploader
{
    public function __construct(
        private TargetClient $client,
        private FileDigests $digests,
    ) {}

    public function upload(Target $target, FileUsage ...$documents): UploadResult
    {
        if (!$target->uploadsFiles()) {
            return new UploadResult();
        }
        $uploads = [];
        foreach ($documents as $files) {
            $uploads += $files->uploads;
        }
        if ($uploads === []) {
            return new UploadResult();
        }

        $failures = [];
        $byDigest = [];
        foreach ($uploads as $key => $upload) {
            if ($upload->digest === null || $upload->file === null) {
                $failures[$key] = [$upload, 'the file could not be read' . ($upload->failure !== '' ? ' (' . $upload->failure . ')' : '')];
            } else {
                $byDigest[$upload->digest] = $upload;
            }
        }
        if ($byDigest === []) {
            return new UploadResult($failures);
        }

        $missing = $this->client->missingFiles($target, array_keys($byDigest));
        if ($missing instanceof Outcome) {
            foreach ($byDigest as $digest => $upload) {
                $failures[$digest] = [$upload, 'the target could not be asked for its files: ' . self::describe($missing)];
            }

            return new UploadResult($failures);
        }

        foreach ($missing as $digest) {
            $upload = $byDigest[$digest] ?? null;
            if ($upload === null) {
                continue;
            }
            $reason = $this->send($target, $upload);
            if ($reason !== null) {
                $failures[$digest] = [$upload, $reason];
            }
        }

        return new UploadResult($failures);
    }

    /**
     * @return string|null the reason the upload failed, or null
     */
    private function send(Target $target, FileUpload $upload): ?string
    {
        if ($upload->file === null || $upload->digest === null) {
            return 'the file could not be read';
        }
        try {
            $path = $this->digests->path($upload->file);
        } catch (\RuntimeException) {
            return 'the file could not be read';
        }
        $outcome = $this->client->uploadFile($target, $upload->digest, $upload->mediaType, $path);
        if ($outcome->isSuccess()) {
            return null;
        }

        return match ($outcome->statusCode) {
            413 => 'refused by the target as too large',
            415 => sprintf('refused by the target as a type it does not allow (%s)', $upload->mediaType),
            400 => 'refused by the target: the content does not match its digest',
            default => self::describe($outcome),
        };
    }

    private static function describe(Outcome $outcome): string
    {
        $text = match ($outcome->kind) {
            OutcomeKind::NotAuthorised => 'not authorised',
            default => 'the request failed',
        };
        $details = trim(($outcome->statusCode !== null ? $outcome->statusCode . ' ' : '') . $outcome->message);

        return $details === '' ? $text : $text . ' (' . $details . ')';
    }
}
