<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Reads a page and the pages above it up to a root page, hidden ones included.
 */
final readonly class PageChainReader
{
    private const MAX_DEPTH = 100;

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Null if the page or a page above it does not exist, or the root page is not reached.
     */
    public function read(int $uid, int $rootPageId): ?PageChain
    {
        $pages = [];
        $current = $uid;
        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            $page = $this->page($current);
            if ($page === null) {
                return null;
            }
            $pages[] = $page;
            if ($current === $rootPageId) {
                return new PageChain($pages);
            }
            if ($page->pid <= 0) {
                return null;
            }
            $current = $page->pid;
        }

        return null;
    }

    private function page(int $uid): ?ChainPage
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('uid', 'pid', 'doktype', 'hidden', 'title', 'slug', 'starttime', 'endtime')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();
        if (!is_array($row)) {
            return null;
        }

        return new ChainPage(
            $uid,
            Tca::int($row['pid'] ?? null),
            Tca::int($row['doktype'] ?? null),
            Tca::int($row['hidden'] ?? null) !== 0,
            is_scalar($row['title'] ?? null) ? (string)$row['title'] : '',
            is_string($row['slug'] ?? null) ? $row['slug'] : '',
            Tca::int($row['starttime'] ?? null),
            Tca::int($row['endtime'] ?? null),
        );
    }
}
