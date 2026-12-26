<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Stores one row per source record and target in tx_fortletpublisher_publication.
 *
 * Rows are not removed when the source record is deleted in TYPO3, so that
 * it stays known on which targets the record still has to be removed.
 */
final readonly class PublicationRepository
{
    public const TABLE = 'tx_fortletpublisher_publication';
    public const USAGE_TABLE = 'tx_fortletpublisher_file_usage';
    public const MAX_VIOLATIONS = 20;
    public const MAX_VIOLATION_LENGTH = 500;

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Records a successful publication; replaces the previous one and clears a recorded failure
     * and a wait.
     */
    public function recordSuccess(
        RecordReference $source,
        Target $target,
        string $fortletId,
        PublicationKind $kind,
        string $checksum,
        \DateTimeImmutable $at,
        FileUsage $files = new FileUsage(),
    ): void {
        $this->write($source, $target, [
            'fortlet_id' => $fortletId,
            'kind' => $kind->value,
            'published_at' => $at->getTimestamp(),
            'checksum' => $checksum,
            'failed_at' => 0,
            'failure_kind' => '',
            'failure_message' => '',
            'failure_violations' => '',
            'waits_until' => 0,
            'confirmed_at' => 0,
        ]);
        $this->replaceUsage($this->uidOf($source, $target->identifier), $files);
    }

    /**
     * A queued job found the published data unchanged: the target holds it as it is now.
     */
    public function recordConfirmation(RecordReference $source, Target $target, FileUsage $files, \DateTimeImmutable $at): void
    {
        $uid = $this->uidOf($source, $target->identifier);
        if ($uid === 0) {
            return;
        }
        $this->connection()->update(self::TABLE, ['confirmed_at' => $at->getTimestamp()], ['uid' => $uid]);
        $this->replaceUsage($uid, $files);
    }

    /**
     * The files and file reference fields the recorded publication used.
     */
    public function usageOf(RecordReference $source, string $targetIdentifier): FileUsage
    {
        $uid = $this->uidOf($source, $targetIdentifier);
        $rows = $uid === 0 ? [] : $this->connectionPool->getConnectionForTable(self::USAGE_TABLE)
            ->select(['file', 'ref_table', 'ref_uid', 'ref_field'], self::USAGE_TABLE, ['publication' => $uid])
            ->fetchAllAssociative();
        $files = [];
        $fields = [];
        foreach ($rows as $row) {
            $file = (int)self::scalar($row['file'] ?? 0);
            if ($file > 0) {
                $files[] = $file;
            } else {
                $fields[] = [(string)self::scalar($row['ref_table'] ?? ''), (int)self::scalar($row['ref_uid'] ?? 0), (string)self::scalar($row['ref_field'] ?? '')];
            }
        }
        sort($files);
        sort($fields);

        return new FileUsage($files, $fields);
    }

    private function replaceUsage(int $publication, FileUsage $files): void
    {
        if ($publication === 0) {
            return;
        }
        $connection = $this->connectionPool->getConnectionForTable(self::USAGE_TABLE);
        $connection->delete(self::USAGE_TABLE, ['publication' => $publication]);
        $rows = [];
        foreach ($files->files as $file) {
            $rows[] = [$publication, $file, '', 0, ''];
        }
        foreach ($files->fields as [$table, $uid, $field]) {
            $rows[] = [$publication, 0, $table, $uid, $field];
        }
        if ($rows !== []) {
            $connection->bulkInsert(
                self::USAGE_TABLE,
                $rows,
                ['publication', 'file', 'ref_table', 'ref_uid', 'ref_field'],
                [Connection::PARAM_INT, Connection::PARAM_INT, Connection::PARAM_STR, Connection::PARAM_INT, Connection::PARAM_STR],
            );
        }
    }

    private function uidOf(RecordReference $source, string $targetIdentifier): int
    {
        $uid = $this->connection()->select(['uid'], self::TABLE, [
            'source_table' => $source->table,
            'source_uid' => $source->uid,
            'target' => $targetIdentifier,
        ])->fetchOne();

        return is_numeric($uid) ? (int)$uid : 0;
    }

    /**
     * Records that a record waits for its start time to be published on a target; replaces an
     * earlier wait and clears a recorded failure, keeps the last success.
     */
    public function recordWait(
        RecordReference $source,
        Target $target,
        string $fortletId,
        PublicationKind $kind,
        \DateTimeImmutable $until,
    ): void {
        $this->write($source, $target, [
            'fortlet_id' => $fortletId,
            'kind' => $kind->value,
            'waits_until' => $until->getTimestamp(),
            'failed_at' => 0,
            'failure_kind' => '',
            'failure_message' => '',
            'failure_violations' => '',
        ]);
    }

    /**
     * Ends the wait of a record on a target; a record left without publication and failure is
     * deleted.
     */
    public function endWait(RecordReference $source, string $targetIdentifier): void
    {
        $identity = [
            'source_table' => $source->table,
            'source_uid' => $source->uid,
            'target' => $targetIdentifier,
        ];
        $connection = $this->connection();
        $connection->delete(self::TABLE, $identity + ['published_at' => 0, 'failed_at' => 0]);
        $connection->update(self::TABLE, ['waits_until' => 0], $identity);
    }

    /**
     * The records of a site waiting on a target whose start time is reached.
     *
     * @return list<Publication>
     */
    public function findDue(string $site, string $targetIdentifier, \DateTimeImmutable $now): array
    {
        $queryBuilder = $this->connection()->createQueryBuilder();
        $rows = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('site', $queryBuilder->createNamedParameter($site)),
                $queryBuilder->expr()->eq('target', $queryBuilder->createNamedParameter($targetIdentifier)),
                $queryBuilder->expr()->gt('waits_until', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->lte('waits_until', $queryBuilder->createNamedParameter($now->getTimestamp(), ParameterType::INTEGER)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map($this->map(...), $rows);
    }

    /**
     * Records a failed publication or removal; keeps time and checksum of the last success.
     */
    public function recordFailure(
        RecordReference $source,
        Target $target,
        string $fortletId,
        PublicationKind $kind,
        Outcome $outcome,
        \DateTimeImmutable $at,
    ): void {
        $this->write($source, $target, [
            'fortlet_id' => $fortletId,
            'kind' => $kind->value,
            'failed_at' => $at->getTimestamp(),
            'failure_kind' => $outcome->kind->value,
            'failure_message' => $outcome->message,
            'failure_violations' => self::violationsJson($outcome->violations),
        ]);
    }

    /**
     * Up to MAX_VIOLATIONS violations as JSON, each message cut to MAX_VIOLATION_LENGTH
     * characters; empty without violations.
     *
     * @param list<Violation> $violations
     */
    private static function violationsJson(array $violations): string
    {
        if ($violations === []) {
            return '';
        }

        return json_encode(array_map(
            static fn(Violation $violation): array => [
                'location' => mb_substr($violation->location, 0, self::MAX_VIOLATION_LENGTH),
                'message' => mb_substr($violation->message, 0, self::MAX_VIOLATION_LENGTH),
            ],
            array_slice($violations, 0, self::MAX_VIOLATIONS),
        ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<Violation>
     */
    private static function violations(mixed $json): array
    {
        if (!is_string($json) || $json === '') {
            return [];
        }
        try {
            $entries = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        $violations = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (is_array($entry) && is_string($entry['location'] ?? null) && is_string($entry['message'] ?? null)) {
                $violations[] = new Violation($entry['location'], $entry['message']);
            }
        }

        return $violations;
    }

    /**
     * Forgets the publication of a record on a target after it was removed there.
     */
    public function recordRemoval(RecordReference $source, Target $target): void
    {
        $uid = $this->uidOf($source, $target->identifier);
        if ($uid > 0) {
            $this->connectionPool->getConnectionForTable(self::USAGE_TABLE)->delete(self::USAGE_TABLE, ['publication' => $uid]);
        }
        $this->connection()->delete(self::TABLE, [
            'source_table' => $source->table,
            'source_uid' => $source->uid,
            'target' => $target->identifier,
        ]);
    }

    public function find(RecordReference $source, string $targetIdentifier): ?Publication
    {
        $row = $this->connection()->select(['*'], self::TABLE, [
            'source_table' => $source->table,
            'source_uid' => $source->uid,
            'target' => $targetIdentifier,
        ])->fetchAssociative();

        return is_array($row) ? $this->map($row) : null;
    }

    /**
     * The record published to a target under a Fortlet id.
     */
    public function findByFortletId(string $fortletId, string $targetIdentifier): ?Publication
    {
        $row = $this->connection()->select(['*'], self::TABLE, [
            'fortlet_id' => strtolower($fortletId),
            'target' => $targetIdentifier,
        ])->fetchAssociative();

        return is_array($row) ? $this->map($row) : null;
    }

    /**
     * Every publication of a site on a target, including those of deleted records.
     *
     * @return list<Publication>
     */
    public function findByTarget(string $site, string $targetIdentifier): array
    {
        $rows = $this->connection()->select(['*'], self::TABLE, [
            'site' => $site,
            'target' => $targetIdentifier,
        ], [], ['uid' => 'ASC'])->fetchAllAssociative();

        return array_map($this->map(...), $rows);
    }

    /**
     * The publications of many records of one table on all targets, in one query.
     *
     * @param list<int> $uids
     * @return list<Publication>
     */
    public function findForSources(string $table, array $uids): array
    {
        if ($uids === []) {
            return [];
        }
        $queryBuilder = $this->connection()->createQueryBuilder();
        $rows = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('source_table', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->in(
                    'source_uid',
                    $queryBuilder->createNamedParameter(array_values(array_unique($uids)), ArrayParameterType::INTEGER),
                ),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map($this->map(...), $rows);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function write(RecordReference $source, Target $target, array $values): void
    {
        $connection = $this->connection();
        $identity = [
            'source_table' => $source->table,
            'source_uid' => $source->uid,
            'target' => $target->identifier,
        ];
        $values += ['source_language' => $source->language, 'site' => $target->siteIdentifier];

        $exists = $connection->count('uid', self::TABLE, $identity) > 0;
        if ($exists) {
            $connection->update(self::TABLE, $values, $identity);
            return;
        }
        $connection->insert(
            self::TABLE,
            $identity + $values,
            [
                'source_uid' => ParameterType::INTEGER,
                'source_language' => ParameterType::INTEGER,
            ],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function map(array $row): Publication
    {
        $publishedAt = (int)self::scalar($row['published_at'] ?? 0);
        $failedAt = (int)self::scalar($row['failed_at'] ?? 0);
        $failureKind = (string)self::scalar($row['failure_kind'] ?? '');
        $waitsUntil = (int)self::scalar($row['waits_until'] ?? 0);
        $confirmedAt = (int)self::scalar($row['confirmed_at'] ?? 0);

        return new Publication(
            new RecordReference(
                (string)self::scalar($row['source_table'] ?? ''),
                (int)self::scalar($row['source_uid'] ?? 0),
                (int)self::scalar($row['source_language'] ?? 0),
            ),
            (string)self::scalar($row['site'] ?? ''),
            (string)self::scalar($row['target'] ?? ''),
            (string)self::scalar($row['fortlet_id'] ?? ''),
            PublicationKind::from((string)self::scalar($row['kind'] ?? '')),
            $publishedAt > 0 ? (new \DateTimeImmutable())->setTimestamp($publishedAt) : null,
            (string)self::scalar($row['checksum'] ?? ''),
            $failedAt > 0 ? (new \DateTimeImmutable())->setTimestamp($failedAt) : null,
            $failedAt > 0 ? OutcomeKind::tryFrom($failureKind) : null,
            $failedAt > 0 ? (string)self::scalar($row['failure_message'] ?? '') : '',
            $waitsUntil > 0 ? (new \DateTimeImmutable())->setTimestamp($waitsUntil) : null,
            $confirmedAt > 0 ? (new \DateTimeImmutable())->setTimestamp($confirmedAt) : null,
            (int)self::scalar($row['uid'] ?? 0),
            $failedAt > 0 ? self::violations($row['failure_violations'] ?? null) : [],
        );
    }

    private static function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : '';
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
