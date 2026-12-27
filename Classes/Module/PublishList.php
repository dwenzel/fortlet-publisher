<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use Dwenzel\FortletPublisher\Status\PageStatus;
use Dwenzel\FortletPublisher\Status\PageStatuses;
use Dwenzel\FortletPublisher\Status\TargetState;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The list of the publishing module: a page and its subpages as a tree, with their status on
 * each target the user may publish to, counts per state and a filter. Reads the publication
 * records and the queue only; no mapping and no requests to targets.
 */
final readonly class PublishList
{
    public function __construct(
        private SubtreeSelector $selector,
        private PageStatuses $statuses,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private SiteFinder $siteFinder,
        private PublicationRepository $publications,
        private PageMapper $pageMapper,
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
            return new ListResult([], [], [], 0, 0);
        }
        $rows = $this->rows($query, $targets, $user, $language);
        $counts = [];
        foreach ($targets as $target) {
            foreach (ListState::cases() as $state) {
                $counts[$target->identifier][$state->value] = 0;
            }
        }
        foreach ($rows as $row) {
            if (!$row['listed']) {
                continue;
            }
            foreach ($targets as $target) {
                foreach (ListState::of($row['statuses'][$target->identifier]) as $state) {
                    $counts[$target->identifier][$state->value] = ($counts[$target->identifier][$state->value] ?? 0) + 1;
                }
            }
        }
        $tree = $this->lines($this->prune($rows, $query));
        $listed = count(array_filter($tree, static fn(array $row): bool => $row['kind'] === RowKind::Page));
        $shown = $this->withActionData(array_slice($tree, 0, ListQuery::LIMIT), $query);

        return new ListResult($targets, $shown, $counts, count($tree), $listed);
    }

    /**
     * The pages the filter lists, with their level below the page.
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
        foreach ($this->rows($query, $targets, $user, $language) as $row) {
            if ($this->matches($row, $query)) {
                $levels[$row['uid']] = $row['level'];
            }
        }

        return $levels;
    }

    /**
     * @param list<Target> $targets
     * @return list<array{uid: int, default: int, level: int, title: string, hidden: bool, listed: bool, record: array<string, mixed>, statuses: array<string, ?PageStatus>}>
     */
    private function rows(ListQuery $query, array $targets, BackendUserAuthentication $user, LanguageService $language): array
    {
        $tree = $this->selector->tree($query->page, $user, $query->depth, $query->language);
        $listed = array_column(array_filter($tree, static fn(array $page): bool => $page['listed']), 'uid');
        $statuses = $this->statuses->forPages($listed, $user, $language);
        $rows = [];
        foreach ($tree as $page) {
            $page['statuses'] = [];
            if ($page['listed']) {
                foreach ($targets as $target) {
                    $page['statuses'][$target->identifier] = $statuses[$page['uid']][$target->identifier] ?? null;
                }
            }
            $rows[] = $page;
        }

        return $rows;
    }

    /**
     * @param array{listed: bool, statuses: array<string, ?PageStatus>} $row
     */
    private function matches(array $row, ListQuery $query): bool
    {
        if (!$row['listed']) {
            return false;
        }
        if (!$query->isFiltered()) {
            return true;
        }

        return array_key_exists($query->target, $row['statuses'])
            && array_filter(
                ListState::of($row['statuses'][$query->target]),
                static fn(ListState $state): bool => in_array($state, $query->states, true),
            ) !== [];
    }

    /**
     * The rows to show: the matching pages and the pages on the way to them from the selected
     * page, as context (listed pages) or structure (other pages).
     *
     * @param list<array{uid: int, default: int, level: int, title: string, hidden: bool, listed: bool, record: array<string, mixed>, statuses: array<string, ?PageStatus>}> $rows in tree order
     * @return list<array{uid: int, default: int, level: int, title: string, record: array<string, mixed>, kind: RowKind, statuses: array<string, ?PageStatus>}>
     */
    private function prune(array $rows, ListQuery $query): array
    {
        $keep = [];
        // index of the row at each level on the way from the selected page to the current row
        $path = [];
        foreach ($rows as $index => $row) {
            $path = array_slice($path, 0, $row['level'], true);
            $path[$row['level']] = $index;
            if ($this->matches($row, $query)) {
                foreach ($path as $ancestor) {
                    $keep[$ancestor] = true;
                }
            }
        }
        $shown = [];
        foreach ($rows as $index => $row) {
            if (!isset($keep[$index])) {
                continue;
            }
            $kind = match (true) {
                $this->matches($row, $query) => RowKind::Page,
                $row['listed'] => RowKind::Context,
                default => RowKind::Structure,
            };
            $shown[] = [
                'uid' => $row['uid'],
                'default' => $row['default'],
                'level' => $row['level'],
                'title' => $row['title'],
                'record' => $row['record'],
                'kind' => $kind,
                'statuses' => $kind === RowKind::Structure ? [] : $row['statuses'],
            ];
        }

        return $shown;
    }

    /**
     * Adds the tree lines: whether a row is the last below its parent, and for each level above
     * it whether a line continues there, as the backend's page tree overview draws them.
     *
     * @param list<array{uid: int, default: int, level: int, title: string, record: array<string, mixed>, kind: RowKind, statuses: array<string, ?PageStatus>}> $rows
     * @return list<array{uid: int, default: int, level: int, title: string, record: array<string, mixed>, kind: RowKind, statuses: array<string, ?PageStatus>, lines: list<bool>, last: bool}>
     */
    private function lines(array $rows): array
    {
        $last = [];
        $following = [];
        for ($index = count($rows) - 1; $index >= 0; $index--) {
            $level = $rows[$index]['level'];
            $last[$index] = !isset($following[$level]);
            $following = array_filter($following, static fn(int $other): bool => $other < $level, ARRAY_FILTER_USE_KEY);
            $following[$level] = true;
        }
        $result = [];
        // whether the row at each level on the current path is the last below its parent
        $lastOnPath = [];
        foreach ($rows as $index => $row) {
            $lastOnPath[$row['level']] = $last[$index];
            $lines = [];
            for ($level = 1; $level < $row['level']; $level++) {
                $lines[] = !($lastOnPath[$level] ?? true);
            }
            $result[] = $row + ['lines' => $lines, 'last' => $last[$index]];
        }

        return $result;
    }

    /**
     * Adds what the actions for the page alone need, on the filter's target: why a page that is
     * not published as it is now cannot be published (null when it can), and whether a page
     * that can be removed has subpages there, as the target refuses to remove such a page.
     *
     * @param list<array{uid: int, default: int, level: int, title: string, record: array<string, mixed>, kind: RowKind, statuses: array<string, ?PageStatus>, lines: list<bool>, last: bool}> $rows
     * @return list<array{uid: int, default: int, level: int, title: string, record: array<string, mixed>, kind: RowKind, statuses: array<string, ?PageStatus>, lines: list<bool>, last: bool, publishedBelow: bool, refusal: ?NotPublishable}>
     */
    private function withActionData(array $rows, ListQuery $query): array
    {
        $removable = [];
        foreach ($rows as $row) {
            if ($row['kind'] === RowKind::Page && ($row['statuses'][$query->target] ?? null)?->detail?->canBeRemoved() === true) {
                $removable[] = $row['default'];
            }
        }
        $subpages = $this->selector->subpagesIn($removable, $query->language);
        $published = [];
        foreach ($this->publications->findForSources('pages', array_merge([], ...array_values($subpages))) as $publication) {
            if ($publication->target === $query->target && $publication->isPublished()) {
                $published[$publication->source->uid] = true;
            }
        }
        $result = [];
        foreach ($rows as $row) {
            $below = array_filter($subpages[$row['default']] ?? [], static fn(int $uid): bool => isset($published[$uid]));
            $status = $row['statuses'][$query->target] ?? null;
            $offersPublish = $row['kind'] === RowKind::Page && $status?->state() !== TargetState::Published;
            $result[] = $row + [
                'publishedBelow' => $below !== [],
                'refusal' => $offersPublish ? $this->pageMapper->refusal($row['uid']) : null,
            ];
        }

        return $result;
    }
}
