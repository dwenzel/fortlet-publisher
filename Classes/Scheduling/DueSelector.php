<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Scheduling;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Mapping\ChainPage;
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

        // a translation depends on its own times and on those of its default page and the pages above
        $defaultUids = $this->defaultUids($published);
        $byPageTimes = [];
        $timed = array_flip($this->pagesWithTimesIn('pages', $from, $to));
        if ($timed !== []) {
            foreach ($published as $publication) {
                $uid = $publication->source->uid;
                $chain = $this->chainReader->read($defaultUids[$uid] ?? $uid, $site->getRootPageId());
                foreach ([$uid, ...array_map(static fn(ChainPage $page): int => $page->uid, $chain->pages ?? [])] as $page) {
                    if (isset($timed[$page])) {
                        $byPageTimes[] = $publication;
                        $seen[$publication->source->uid] = true;
                        break;
                    }
                }
            }
        }

        $byContentTimes = [];
        $withContent = $this->contentWithTimesIn($from, $to);
        foreach ($published as $publication) {
            $uid = $publication->source->uid;
            $languages = $withContent[$defaultUids[$uid] ?? $uid] ?? [];
            $language = $publication->source->language;
            if (!isset($seen[$uid]) && (isset($languages[-1]) || isset($languages[$language]) || ($language === 0 && isset($languages[0])))) {
                $byContentTimes[] = $publication;
            }
        }

        return new DueWork($waiting, $byPageTimes, $byContentTimes);
    }

    /**
     * Pages, translations included, whose own start or end time lies in the window; hidden pages
     * included.
     *
     * @return list<int>
     */
    private function pagesWithTimesIn(string $table, int $from, int $to): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $expr = $queryBuilder->expr();
        $rows = $queryBuilder
            ->select('uid')
            ->from($table)
            ->where(
                $expr->or(self::within($queryBuilder, 'starttime', $from, $to), self::within($queryBuilder, 'endtime', $from, $to)),
                $expr->eq('t3ver_wsid', 0),
            )
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_unique(array_map(static fn(mixed $uid): int => Tca::int($uid), $rows)));
    }

    /**
     * The languages of content elements whose start or end time lies in the window, by page;
     * hidden elements included.
     *
     * @return array<int, array<int, true>>
     */
    private function contentWithTimesIn(int $from, int $to): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $expr = $queryBuilder->expr();
        $rows = $queryBuilder
            ->select('pid', 'sys_language_uid')
            ->from('tt_content')
            ->where(
                $expr->or(self::within($queryBuilder, 'starttime', $from, $to), self::within($queryBuilder, 'endtime', $from, $to)),
                $expr->eq('t3ver_wsid', 0),
            )
            ->executeQuery()
            ->fetchAllAssociative();
        $pages = [];
        foreach ($rows as $row) {
            $pages[Tca::int($row['pid'] ?? null)][Tca::int($row['sys_language_uid'] ?? null)] = true;
        }

        return $pages;
    }

    /**
     * The default pages of the published translations.
     *
     * @param list<Publication> $published
     * @return array<int, int> default page uid by translation uid
     */
    private function defaultUids(array $published): array
    {
        $translations = [];
        foreach ($published as $publication) {
            if ($publication->source->language > 0) {
                $translations[] = $publication->source->uid;
            }
        }
        $defaults = [];
        foreach (array_chunk($translations, 500) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll();
            $rows = $queryBuilder
                ->select('uid', 'l10n_parent')
                ->from('pages')
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)))
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $defaults[Tca::int($row['uid'] ?? null)] = Tca::int($row['l10n_parent'] ?? null);
            }
        }

        return array_filter($defaults, static fn(int $uid): bool => $uid > 0);
    }

    private static function within(QueryBuilder $queryBuilder, string $field, int $from, int $to): string
    {
        return (string)$queryBuilder->expr()->and(
            $queryBuilder->expr()->gt($field, $queryBuilder->createNamedParameter($from, ParameterType::INTEGER)),
            $queryBuilder->expr()->lte($field, $queryBuilder->createNamedParameter($to, ParameterType::INTEGER)),
        );
    }
}
