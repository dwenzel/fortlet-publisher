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
     * The page and the pages below it for an action. For a translation these are the
     * translations of the pages below its default page in its language; removing a page of the
     * default language also removes its translations from the target.
     *
     * @param int $depth levels below the page to walk; 0 for all levels
     */
    public function select(int $pageUid, QueueAction $action, string $targetIdentifier, BackendUserAuthentication $user, int $depth = 0): Subtree
    {
        [$defaultUid, $language] = $this->language($pageUid);
        if (!$user->isAdmin() && $user->isInWebMount($defaultUid) === null) {
            return new Subtree([], [[0, self::NO_ACCESS]]);
        }
        $levels = $this->walk($defaultUid, $user, $depth);
        if ($levels === []) {
            return new Subtree([], [[0, self::NO_ACCESS]]);
        }
        if ($language > 0) {
            $levels = $this->inLanguage($levels, $language);
        } elseif ($action === QueueAction::Remove) {
            $levels += $this->inLanguage($levels, null);
        }

        return $action === QueueAction::Publish ? $this->publishable($levels) : $this->onTarget($levels, $targetIdentifier);
    }

    /**
     * Whether the page has subpages: in the default language, or for a translation with a
     * translation in its language.
     */
    public function hasSubpages(int $pageUid): bool
    {
        [$defaultUid, $language] = $this->language($pageUid);
        $children = $this->children([$defaultUid]);

        return $language > 0 ? $this->inLanguage(array_fill_keys($children, 1), $language) !== [] : $children !== [];
    }

    /**
     * The default page and the language of a page.
     *
     * @return array{int, int}
     */
    private function language(int $pageUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('l10n_parent', 'sys_language_uid')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();
        $language = is_array($row) && is_numeric($row['sys_language_uid'] ?? null) ? (int)$row['sys_language_uid'] : 0;
        $parent = is_array($row) && is_numeric($row['l10n_parent'] ?? null) ? (int)$row['l10n_parent'] : 0;

        return $language > 0 && $parent > 0 ? [$parent, $language] : [$pageUid, 0];
    }

    /**
     * The translations of pages, at the levels of their default pages.
     *
     * @param array<int, int> $levels level by default page uid
     * @param int|null $language the language; null for all languages
     * @return array<int, int> level by translation uid
     */
    private function inLanguage(array $levels, ?int $language): array
    {
        $translations = [];
        foreach (array_chunk(array_keys($levels), 500) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $expr = $queryBuilder->expr();
            $queryBuilder
                ->select('uid', 'l10n_parent')
                ->from('pages')
                ->where(
                    $expr->in('l10n_parent', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $expr->eq('t3ver_wsid', 0),
                    $language === null
                        ? $expr->gt('sys_language_uid', 0)
                        : $expr->eq('sys_language_uid', $queryBuilder->createNamedParameter($language, \Doctrine\DBAL\ParameterType::INTEGER)),
                );
            foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $row) {
                $default = is_numeric($row['l10n_parent'] ?? null) ? (int)$row['l10n_parent'] : 0;
                if (isset($levels[$default]) && is_numeric($row['uid'] ?? null)) {
                    $translations[(int)$row['uid']] = $levels[$default];
                }
            }
        }

        return $translations;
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
