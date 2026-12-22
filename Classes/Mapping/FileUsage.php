<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * The files whose addresses a page's data contains, and the file reference fields it was
 * read from (table, uid and field of the record). For a target that receives uploaded files,
 * also the files to upload before the data; those are not stored with the publication.
 */
final readonly class FileUsage
{
    /**
     * @param list<int> $files uids of the files, sorted
     * @param list<array{string, int, string}> $fields table, uid and field name, sorted
     * @param array<string, FileUpload> $uploads by key
     */
    public function __construct(
        public array $files = [],
        public array $fields = [],
        public array $uploads = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->files === [] && $this->fields === [];
    }
}
