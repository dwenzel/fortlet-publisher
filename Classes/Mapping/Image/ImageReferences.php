<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Image;

use Dwenzel\FortletPublisher\Mapping\FileUsageCollector;
use Dwenzel\FortletPublisher\Mapping\RecordVisibility;
use Dwenzel\FortletPublisher\Mapping\RelationResolver;
use Dwenzel\FortletPublisher\Mapping\Tca;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * The file references of a field that are published, in their order: not hidden,
 * not deleted, inside their time window, with a file that exists (whatever the backend
 * user may read).
 */
final readonly class ImageReferences
{
    private const TABLE = 'sys_file_reference';

    public function __construct(
        private RelationResolver $relations,
        private RecordVisibility $visibility,
        private ResourceFactory $resourceFactory,
        private FileUsageCollector $usage,
    ) {}

    /**
     * @param array<string, mixed> $record
     * @return list<FileReference>
     */
    public function published(string $table, array $record, string $field): array
    {
        $this->usage->field($table, Tca::int($record['uid'] ?? null), $field);
        $references = [];
        foreach ($this->relations->related($table, $record, $field) as $related) {
            if ($related['table'] !== self::TABLE || $this->visibility->leftOutReason(self::TABLE, $related['record']) !== null) {
                continue;
            }
            $reference = $this->reference($related['record']);
            if ($reference !== null) {
                $references[] = $reference;
            }
        }

        return $references;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function reference(array $row): ?FileReference
    {
        try {
            $reference = $this->resourceFactory->getFileReferenceObject(Tca::int($row['uid'] ?? null), $row);
            $file = $reference->getOriginalFile();
            if ($file->isMissing() || $file->isDeleted() || !Unrestricted::run($file->getStorage(), $file->exists(...))) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return $reference;
    }
}
