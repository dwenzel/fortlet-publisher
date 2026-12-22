<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Derives the state of pages per target from the publication records and
 * the pages' modification time: no mapping and no requests to targets.
 *
 * A page is "edited" when it or one of its content elements was saved after
 * its last successful publication, and "failed" when the last attempt on the
 * target failed.
 */
final readonly class PageStateResolver
{
    public function __construct(
        private PublicationRepository $repository,
        private ConnectionPool $connectionPool,
        private FileChanges $fileChanges,
        private QueueRepository $queue,
    ) {}

    /**
     * @param list<int> $uids
     * @return array<int, list<PageTargetState>> states per page uid, only for pages with records
     */
    public function forPages(array $uids): array
    {
        $byPage = [];
        $publicationUids = [];
        foreach ($this->repository->findForSources('pages', $uids) as $publication) {
            $byPage[$publication->source->uid][] = $publication;
            $publicationUids[] = $publication->uid;
        }
        if ($byPage === []) {
            return [];
        }
        $modified = $this->modificationTimes(array_keys($byPage));
        $fileChanges = $this->fileChanges->times($publicationUids);
        $moved = $this->queue->movedSince(array_keys($byPage));
        $states = [];
        foreach ($byPage as $uid => $publications) {
            foreach ($publications as $publication) {
                $changed = max($modified[$uid] ?? 0, $fileChanges[$publication->uid] ?? 0, $moved[$uid][$publication->target] ?? 0);
                $states[$uid][] = new PageTargetState($publication, self::state($publication, $changed));
            }
        }

        return $states;
    }

    public static function state(Publication $publication, int $modified): TargetState
    {
        if ($publication->hasFailure()) {
            return TargetState::Failed;
        }
        $since = $publication->currentSince();
        if ($since === null) {
            return TargetState::NotPublished;
        }

        return $modified > $since->getTimestamp() ? TargetState::Edited : TargetState::Published;
    }

    /**
     * Latest change per page: the page itself or any of its content elements in its language,
     * including deleted and nested ones. For a translation also its default page, and the
     * elements of its language and of all languages on the default page.
     *
     * @param list<int> $uids
     * @return array<int, int>
     */
    private function modificationTimes(array $uids): array
    {
        $pages = $this->pageRows($uids);
        $defaults = [];
        foreach ($pages as $uid => [, $defaultUid, $language]) {
            if ($language > 0 && $defaultUid > 0) {
                $defaults[$uid] = $defaultUid;
            }
        }
        $defaultRows = $this->pageRows(array_values(array_diff(array_unique(array_values($defaults)), array_keys($pages))));
        $content = $this->contentTimes(array_values(array_unique([...array_keys($pages), ...array_values($defaults)])));

        $times = [];
        foreach ($pages as $uid => [$tstamp, , $language]) {
            if (isset($defaults[$uid])) {
                $default = $defaults[$uid];
                $times[$uid] = max(
                    $tstamp,
                    $pages[$default][0] ?? $defaultRows[$default][0] ?? 0,
                    $content[$default][$language] ?? 0,
                    $content[$default][-1] ?? 0,
                );
                continue;
            }
            $times[$uid] = max($tstamp, $content[$uid][0] ?? 0, $content[$uid][-1] ?? 0);
        }

        return $times;
    }

    /**
     * @param list<int> $uids
     * @return array<int, array{int, int, int}> tstamp, default page and language, by uid
     */
    private function pageRows(array $uids): array
    {
        if ($uids === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', 'tstamp', 'l10n_parent', 'sys_language_uid')
            ->from('pages')
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, ArrayParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAllAssociative();
        $pages = [];
        foreach ($rows as $row) {
            $pages[(int)self::scalar($row['uid'] ?? 0)] = [
                (int)self::scalar($row['tstamp'] ?? 0),
                (int)self::scalar($row['l10n_parent'] ?? 0),
                (int)self::scalar($row['sys_language_uid'] ?? 0),
            ];
        }

        return $pages;
    }

    /**
     * Latest change of content elements per page and language.
     *
     * @param list<int> $uids
     * @return array<int, array<int, int>>
     */
    private function contentTimes(array $uids): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();
        $rows = $queryBuilder
            ->select('pid', 'sys_language_uid')
            ->addSelectLiteral($expr->max('tstamp', 'latest'))
            ->from('tt_content')
            ->where(
                $expr->in('pid', $queryBuilder->createNamedParameter($uids, ArrayParameterType::INTEGER)),
                $expr->eq('t3ver_wsid', 0),
            )
            ->groupBy('pid', 'sys_language_uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $times = [];
        foreach ($rows as $row) {
            $times[(int)self::scalar($row['pid'] ?? 0)][(int)self::scalar($row['sys_language_uid'] ?? 0)] = (int)self::scalar($row['latest'] ?? 0);
        }

        return $times;
    }

    private static function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 0;
    }
}
