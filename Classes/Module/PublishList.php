<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use Dwenzel\FortletPublisher\Status\PageStatus;
use Dwenzel\FortletPublisher\Status\PageStatuses;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The list of the publishing module: a page and its subpages with their status on each target
 * the user may publish to, counts per state, a filter and paging. Reads the publication records
 * and the queue only; no mapping and no requests to targets.
 */
final readonly class PublishList
{
    public function __construct(
        private SubtreeSelector $selector,
        private PageStatuses $statuses,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private SiteFinder $siteFinder,
    ) {}

    /**
     * The usable targets of the page's site that publish the language and that the user may publish to.
     *
     * @return list<Target>
     */
    public function targets(int $pageUid, int $language, BackendUserAuthentication $user): array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            return [];
        }

        return array_values(array_filter(
            $this->targetRegistry->forSite($site)->targets,
            fn(Target $target): bool => $target->publishesLanguage($language) && $this->permission->mayPublish($user, $target),
        ));
    }

    public function list(ListQuery $query, BackendUserAuthentication $user, LanguageService $language): ListResult
    {
        $targets = $this->targets($query->page, $query->language, $user);
        if ($targets === []) {
            return new ListResult([], [], [], 0, 1);
        }
        $rows = $this->rows($query, $targets, $user, $language);
        $counts = [];
        foreach ($targets as $target) {
            foreach (ListState::cases() as $state) {
                $counts[$target->identifier][$state->value] = 0;
            }
        }
        foreach ($rows as $row) {
            foreach ($targets as $target) {
                foreach (ListState::of($row['statuses'][$target->identifier]) as $state) {
                    $counts[$target->identifier][$state->value] = ($counts[$target->identifier][$state->value] ?? 0) + 1;
                }
            }
        }
        $filtered = $this->filter($rows, $query);
        $rowsPage = min($query->rowsPage, max(1, (int)ceil(count($filtered) / ListQuery::ROWS)));

        return new ListResult(
            $targets,
            array_slice($filtered, ($rowsPage - 1) * ListQuery::ROWS, ListQuery::ROWS),
            $counts,
            count($filtered),
            $rowsPage,
        );
    }

    /**
     * The pages the filter lists on all rows, with their level below the page.
     *
     * @return array<int, int> level by page uid, in tree order
     */
    public function listed(ListQuery $query, BackendUserAuthentication $user, LanguageService $language): array
    {
        $targets = array_values(array_filter(
            $this->targets($query->page, $query->language, $user),
            static fn(Target $target): bool => $target->identifier === $query->target,
        ));
        if ($targets === [] || !$query->isFiltered()) {
            return [];
        }
        $levels = [];
        foreach ($this->filter($this->rows($query, $targets, $user, $language), $query) as $row) {
            $levels[$row['uid']] = $row['level'];
        }

        return $levels;
    }

    /**
     * @param list<Target> $targets
     * @return list<array{uid: int, default: int, level: int, title: string, hidden: bool, statuses: array<string, ?PageStatus>}>
     */
    private function rows(ListQuery $query, array $targets, BackendUserAuthentication $user, LanguageService $language): array
    {
        $tree = $this->selector->tree($query->page, $user, $query->depth, $query->language);
        $statuses = $this->statuses->forPages(array_column($tree, 'uid'), $user, $language);
        $rows = [];
        foreach ($tree as $page) {
            $page['statuses'] = [];
            foreach ($targets as $target) {
                $page['statuses'][$target->identifier] = $statuses[$page['uid']][$target->identifier] ?? null;
            }
            $rows[] = $page;
        }

        return $rows;
    }

    /**
     * @param list<array{uid: int, default: int, level: int, title: string, hidden: bool, statuses: array<string, ?PageStatus>}> $rows
     * @return list<array{uid: int, default: int, level: int, title: string, hidden: bool, statuses: array<string, ?PageStatus>}>
     */
    private function filter(array $rows, ListQuery $query): array
    {
        if (!$query->isFiltered()) {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn(array $row): bool => array_key_exists($query->target, $row['statuses'])
                && array_filter(
                    ListState::of($row['statuses'][$query->target]),
                    static fn(ListState $state): bool => in_array($state, $query->states, true),
                ) !== [],
        ));
    }
}
