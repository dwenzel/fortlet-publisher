<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Scheduling;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Mapping\PageChainReader;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Selects what is due on a target because start or end times were reached in a time window.
 */
final readonly class DueSelector
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private PublicationRepository $repository,
        private PageChainReader $chainReader,
    ) {}

    /**
     * @param int $from the window starts after this time
     * @param int $to the window ends with this time
     */
    public function select(Site $site, string $targetIdentifier, int $from, int $to): DueWork
    {
        $waiting = $this->repository->findDue($site->getIdentifier(), $targetIdentifier, (new \DateTimeImmutable())->setTimestamp($to));
        $seen = [];
        foreach ($waiting as $publication) {
            $seen[$publication->source->uid] = true;
        }
        if ($to <= $from) {
            return new DueWork($waiting);
        }

        $published = array_values(array_filter(
            $this->repository->findByTarget($site->getIdentifier(), $targetIdentifier),
            static fn(Publication $publication): bool => $publication->kind === PublicationKind::Page
                && $publication->source->table === 'pages'
                && $publication->isPublished()
                && !isset($seen[$publication->source->uid]),
        ));
        if ($published === []) {
            return new DueWork($waiting);
        }

        $byPageTimes = [];
        $timed = array_flip($this->pagesWithTimesIn('pages', $from, $to));
        if ($timed !== []) {
            foreach ($published as $publication) {
                $chain = $this->chainReader->read($publication->source->uid, $site->getRootPageId());
                foreach ($chain->pages ?? [] as $page) {
                    if (isset($timed[$page->uid])) {
                        $byPageTimes[] = $publication;
                        $seen[$publication->source->uid] = true;
                        break;
                    }
                }
            }
        }

        $byContentTimes = [];
        $withContent = array_flip($this->pagesWithTimesIn('tt_content', $from, $to));
        foreach ($published as $publication) {
            if (isset($withContent[$publication->source->uid]) && !isset($seen[$publication->source->uid])) {
                $byContentTimes[] = $publication;
            }
        }

        return new DueWork($waiting, $byPageTimes, $byContentTimes);
    }

    /**
     * Pages whose own start or end time (table pages), or the pages of content elements whose
     * start or end time (table tt_content), lie in the window; hidden records included.
     *
     * @return list<int>
     */
    private function pagesWithTimesIn(string $table, int $from, int $to): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $expr = $queryBuilder->expr();
        $rows = $queryBuilder
            ->select($table === 'pages' ? 'uid' : 'pid')
            ->from($table)
            ->where(
                $expr->or(self::within($queryBuilder, 'starttime', $from, $to), self::within($queryBuilder, 'endtime', $from, $to)),
                $expr->in('sys_language_uid', $queryBuilder->createNamedParameter([0, -1], ArrayParameterType::INTEGER)),
                $expr->eq('t3ver_wsid', 0),
            )
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_unique(array_map(static fn(mixed $uid): int => Tca::int($uid), $rows)));
    }

    private static function within(QueryBuilder $queryBuilder, string $field, int $from, int $to): string
    {
        return (string)$queryBuilder->expr()->and(
            $queryBuilder->expr()->gt($field, $queryBuilder->createNamedParameter($from, ParameterType::INTEGER)),
            $queryBuilder->expr()->lte($field, $queryBuilder->createNamedParameter($to, ParameterType::INTEGER)),
        );
    }
}
