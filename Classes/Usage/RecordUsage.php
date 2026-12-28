<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Usage;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Which pages use records, from TYPO3's reference index: a page uses a record when one of its
 * content elements relates to the record or one of its translations, directly or through an
 * element the page includes (one level, as the shortcut element does). Deleted and hidden
 * elements and deleted pages do not count. A translated element counts for the page record of
 * its language. Whether a page is published comes from the publication records; no request
 * goes to a target.
 *
 * The counts follow the current state in TYPO3, not what the targets hold, and depend on an
 * up-to-date reference index.
 */
final readonly class RecordUsage
{
    private const CHUNK = 500;
    private const CONTENT = 'tt_content';

    public function __construct(
        private ConnectionPool $connectionPool,
        private PublicationRepository $publications,
    ) {}

    /**
     * @param list<int> $uids records in the default language
     * @return array<int, Usage> by record uid; records no page uses get an empty usage
     */
    public function forRecords(string $table, array $uids): array
    {
        $uids = array_values(array_unique(array_filter($uids, static fn(int $uid): bool => $uid > 0)));
        $result = array_fill_keys($uids, new Usage());
        if ($uids === [] || !Tca::exists($table)) {
            return $result;
        }
        $owner = $this->withTranslations($table, $uids);
        // content elements relating to the records, and the records each relates to
        $direct = $this->relations($table, array_keys($owner));
        $byElement = [];
        foreach ($direct as [$element, $uid]) {
            $byElement[$element][$owner[$uid]] = true;
        }
        foreach ($this->relations(self::CONTENT, array_keys($byElement)) as [$including, $element]) {
            foreach (array_keys($byElement[$element] ?? []) as $record) {
                $byElement[$including][$record] = true;
            }
        }
        $places = $this->places(array_keys($byElement));
        $pages = $this->pages(array_values($places));
        $published = $this->published(array_values(array_map(static fn(array $page): int => $page['uid'], $pages)));

        $byRecord = [];
        foreach ($byElement as $element => $records) {
            $page = isset($places[$element]) ? ($pages[$this->placeKey($places[$element])] ?? null) : null;
            if ($page === null) {
                continue;
            }
            foreach (array_keys($records) as $record) {
                $byRecord[$record][$page['uid']] = $page;
            }
        }
        foreach ($byRecord as $record => $usedOn) {
            $result[$record] = new Usage(array_values(array_map(
                static fn(array $page): UsagePage => new UsagePage($page['uid'], $page['title'], $page['language'], $page['hidden'], $published[$page['uid']] ?? [], $page['parent']),
                $usedOn,
            )));
        }

        return $result;
    }

    public function forRecord(string $table, int $uid): Usage
    {
        return $this->forRecords($table, [$uid])[$uid] ?? new Usage();
    }

    /**
     * The records and their translations, each mapped to the record in the default language.
     *
     * @param list<int> $uids
     * @return array<int, int>
     */
    private function withTranslations(string $table, array $uids): array
    {
        $owner = array_combine($uids, $uids);
        $pointer = Tca::ctrlField($table, 'transOrigPointerField');
        if ($pointer === null || $pointer === '') {
            return $owner;
        }
        foreach (array_chunk($uids, self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll();
            $rows = $queryBuilder
                ->select('uid', $pointer)
                ->from($table)
                ->where($queryBuilder->expr()->in($pointer, $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)))
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $owner[Tca::int($row['uid'] ?? 0)] = Tca::int($row[$pointer] ?? 0);
            }
        }

        return $owner;
    }

    /**
     * The content elements that relate to records of the table, in the live workspace.
     *
     * @param list<int> $uids
     * @return list<array{int, int}> element uid and record uid
     */
    private function relations(string $table, array $uids): array
    {
        $relations = [];
        foreach (array_chunk($uids, self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_refindex');
            $expr = $queryBuilder->expr();
            $rows = $queryBuilder
                ->select('recuid', 'ref_uid')
                ->from('sys_refindex')
                ->where(
                    $expr->eq('tablename', $queryBuilder->createNamedParameter(self::CONTENT)),
                    $expr->eq('ref_table', $queryBuilder->createNamedParameter($table)),
                    $expr->in('ref_uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $expr->eq('workspace', 0),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $element = Tca::int($row['recuid'] ?? 0);
                $uid = Tca::int($row['ref_uid'] ?? 0);
                if ($element > 0 && $uid > 0 && !($table === self::CONTENT && $element === $uid)) {
                    $relations[] = [$element, $uid];
                }
            }
        }

        return $relations;
    }

    /**
     * Page and language of the content elements that are neither deleted nor hidden.
     *
     * @param list<int> $elements
     * @return array<int, array{int, int}> page uid and language, by element uid
     */
    private function places(array $elements): array
    {
        $places = [];
        foreach (array_chunk($elements, self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::CONTENT);
            $queryBuilder->getRestrictions()->removeAll();
            $expr = $queryBuilder->expr();
            $rows = $queryBuilder
                ->select('uid', 'pid', 'sys_language_uid')
                ->from(self::CONTENT)
                ->where(
                    $expr->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $expr->eq('deleted', 0),
                    $expr->eq('hidden', 0),
                    $expr->eq('t3ver_wsid', 0),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $places[Tca::int($row['uid'] ?? 0)] = [Tca::int($row['pid'] ?? 0), max(0, Tca::int($row['sys_language_uid'] ?? 0))];
            }
        }

        return $places;
    }

    /**
     * @param array{int, int} $place
     */
    private function placeKey(array $place): string
    {
        return $place[0] . ':' . $place[1];
    }

    /**
     * The page records of the places that are not deleted: the page itself in the default
     * language, its translation otherwise.
     *
     * @param list<array{int, int}> $places
     * @return array<string, array{uid: int, title: string, language: int, hidden: bool, parent: int}> by place key
     */
    private function pages(array $places): array
    {
        $parents = array_values(array_unique(array_map(static fn(array $place): int => $place[0], $places)));
        $pages = [];
        foreach (array_chunk($parents, self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll();
            $expr = $queryBuilder->expr();
            $ids = $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER);
            $rows = $queryBuilder
                ->select('uid', 'l10n_parent', 'sys_language_uid', 'title', 'hidden')
                ->from('pages')
                ->where(
                    $expr->or($expr->in('uid', $ids), $expr->in('l10n_parent', $ids)),
                    $expr->eq('deleted', 0),
                    $expr->eq('t3ver_wsid', 0),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $language = max(0, Tca::int($row['sys_language_uid'] ?? 0));
                $parent = $language === 0 ? Tca::int($row['uid'] ?? 0) : Tca::int($row['l10n_parent'] ?? 0);
                $pages[$parent . ':' . $language] = [
                    'uid' => Tca::int($row['uid'] ?? 0),
                    'title' => is_scalar($row['title'] ?? null) ? (string)$row['title'] : '',
                    'language' => $language,
                    'hidden' => Tca::int($row['hidden'] ?? 0) !== 0,
                    'parent' => $parent,
                ];
            }
        }
        $wanted = array_flip(array_map($this->placeKey(...), $places));

        return array_intersect_key($pages, $wanted);
    }

    /**
     * @param list<int> $pageUids
     * @return array<int, array<string, bool>> whether published, by target identifier, by page uid
     */
    private function published(array $pageUids): array
    {
        $published = [];
        foreach (array_chunk($pageUids, self::CHUNK) as $chunk) {
            foreach ($this->publications->findForSources('pages', $chunk) as $publication) {
                $published[$publication->source->uid][$publication->target] = $publication->isPublished();
            }
        }

        return $published;
    }
}
