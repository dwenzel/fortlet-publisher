<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryHelper;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Selects the pages of a subtree a job covers, without mapping them: for publishing the pages
 * that can be offered for publishing, for removing those published on or waiting on the target.
 * Only pages the user may show are considered; a page the user may not show is left out with
 * the pages below it.
 */
final readonly class SubtreeSelector
{
    public const NO_ACCESS = 'noAccess';

    public function __construct(
        private ConnectionPool $connectionPool,
        private PageMapper $pageMapper,
        private PublicationRepository $publications,
    ) {}

    /**
     * @param int $depth levels below the page to walk; 0 for all levels
     */
    public function select(int $pageUid, QueueAction $action, string $targetIdentifier, BackendUserAuthentication $user, int $depth = 0): Subtree
    {
        if (!$user->isAdmin() && $user->isInWebMount($pageUid) === null) {
            return new Subtree([], [[0, self::NO_ACCESS]]);
        }
        $levels = $this->walk($pageUid, $user, $depth);
        if ($levels === []) {
            return new Subtree([], [[0, self::NO_ACCESS]]);
        }

        return $action === QueueAction::Publish ? $this->publishable($levels) : $this->onTarget($levels, $targetIdentifier);
    }

    /**
     * Whether the page has subpages in the default language.
     */
    public function hasSubpages(int $pageUid): bool
    {
        return $this->children([$pageUid]) !== [];
    }

    /**
     * @param array<int, int> $levels
     */
    private function publishable(array $levels): Subtree
    {
        $pages = [];
        $leftOut = [];
        foreach ($levels as $uid => $level) {
            $refusal = $this->pageMapper->refusal($uid);
            if ($refusal === null) {
                $pages[$uid] = $level;
            } else {
                $leftOut[] = [$level, $refusal->reason];
            }
        }

        return new Subtree($pages, $leftOut);
    }

    /**
     * @param array<int, int> $levels
     */
    private function onTarget(array $levels, string $targetIdentifier): Subtree
    {
        $recorded = [];
        foreach ($this->publications->findForSources('pages', array_keys($levels)) as $publication) {
            if ($publication->target === $targetIdentifier && ($publication->isPublished() || $publication->isWaiting())) {
                $recorded[$publication->source->uid] = true;
            }
        }

        return new Subtree(array_filter($levels, static fn(int $uid): bool => isset($recorded[$uid]), ARRAY_FILTER_USE_KEY));
    }

    /**
     * The page and the pages below it the user may show, level by level.
     *
     * @return array<int, int> level by page uid
     */
    private function walk(int $pageUid, BackendUserAuthentication $user, int $depth): array
    {
        if ($this->visible([$pageUid], $user) === []) {
            return [];
        }
        $levels = [$pageUid => 0];
        $current = [$pageUid];
        for ($level = 1; $current !== [] && ($depth === 0 || $level <= $depth); $level++) {
            $current = $this->visible($this->children($current), $user);
            foreach ($current as $uid) {
                $levels[$uid] = $level;
            }
        }

        return $levels;
    }

    /**
     * Subpages of pages in the default language, live and not deleted, in tree order.
     *
     * @param list<int> $parents
     * @return list<int>
     */
    private function children(array $parents): array
    {
        $children = [];
        foreach (array_chunk($parents, 500) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $expr = $queryBuilder->expr();
            $rows = $queryBuilder
                ->select('uid')
                ->from('pages')
                ->where(
                    $expr->in('pid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $expr->eq('sys_language_uid', 0),
                    $expr->eq('t3ver_wsid', 0),
                )
                ->orderBy('pid')
                ->addOrderBy('sorting')
                ->executeQuery()
                ->fetchFirstColumn();
            foreach ($rows as $uid) {
                $children[] = is_numeric($uid) ? (int)$uid : 0;
            }
        }

        return $children;
    }

    /**
     * The pages the user may show.
     *
     * @param list<int> $uids
     * @return list<int>
     */
    private function visible(array $uids, BackendUserAuthentication $user): array
    {
        if ($uids === [] || $user->isAdmin()) {
            return $uids;
        }
        $visible = [];
        foreach (array_chunk($uids, 500) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $rows = $queryBuilder
                ->select('uid')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    QueryHelper::stripLogicalOperatorPrefix($user->getPagePermsClause(Permission::PAGE_SHOW)),
                )
                ->executeQuery()
                ->fetchFirstColumn();
            $allowed = array_flip(array_map(static fn(mixed $uid): int => is_numeric($uid) ? (int)$uid : 0, $rows));
            foreach ($chunk as $uid) {
                if (isset($allowed[$uid])) {
                    $visible[] = $uid;
                }
            }
        }

        return $visible;
    }
}
