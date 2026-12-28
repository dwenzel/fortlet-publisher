<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Status;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The status of pages per target, for the targets a user may publish to, from the publication
 * records and the queue: no mapping and no requests to targets. Shared by the page tree and the
 * publishing module, so that both show the same.
 */
final readonly class PageStatuses
{
    public function __construct(
        private PageStateResolver $resolver,
        private StateLabels $labels,
        private PublishPermission $permission,
        private QueueRepository $queue,
        private TargetRegistry $targetRegistry,
        private SiteFinder $siteFinder,
        private RecordStateResolver $recordStates,
    ) {}

    /**
     * Statuses by page uid and target identifier, only for pages and targets with a publication
     * record or a queued entry.
     *
     * @param list<int> $uids
     * @return array<int, array<string, PageStatus>>
     */
    public function forPages(array $uids, BackendUserAuthentication $user, LanguageService $language): array
    {
        $states = $this->resolver->forPages($uids);
        $pending = $this->queue->pendingFor($uids);
        $statuses = [];
        foreach (array_unique([...array_keys($states), ...array_keys($pending)]) as $uid) {
            $forPage = $this->forPage(fn(): Site => $this->siteFinder->getSiteByPageId($uid), $states[$uid] ?? [], $pending[$uid] ?? [], $user, $language);
            if ($forPage !== []) {
                $statuses[$uid] = $forPage;
            }
        }

        return $statuses;
    }

    /**
     * Statuses of the items of records of one table of a site, by record uid and target
     * identifier, only for records and targets with a publication record or a queued entry.
     *
     * @param list<int> $uids
     * @return array<int, array<string, PageStatus>>
     */
    public function forRecords(string $table, array $uids, Site $site, BackendUserAuthentication $user, LanguageService $language): array
    {
        $states = $this->recordStates->forRecords($table, $uids);
        $pending = $this->queue->pendingForRecords($table, $uids);
        $statuses = [];
        foreach (array_unique([...array_keys($states), ...array_keys($pending)]) as $uid) {
            $forRecord = $this->forPage(static fn(): Site => $site, $states[$uid] ?? [], $pending[$uid] ?? [], $user, $language);
            if ($forRecord !== []) {
                $statuses[$uid] = $forRecord;
            }
        }

        return $statuses;
    }

    /**
     * @param \Closure(): Site $site the site of the page or record, read only when needed
     * @param list<PageTargetState> $states
     * @param array<string, QueueAction> $pending
     * @return array<string, PageStatus>
     */
    private function forPage(\Closure $site, array $states, array $pending, BackendUserAuthentication $user, LanguageService $language): array
    {
        $statuses = [];
        foreach ($states as $state) {
            if (!$this->permission->mayPublish($user, $state->publication->target)) {
                continue;
            }
            $statuses[$state->publication->target] = new PageStatus(
                $state->publication->target,
                $this->labels->targetLabel($state),
                $state,
                null,
                $this->labels->state($language, $state->state, $state),
                match ($state->state) {
                    TargetState::Failed => PageStatus::FAILED,
                    TargetState::Edited => PageStatus::EDITED,
                    TargetState::Published => PageStatus::PUBLISHED,
                    default => PageStatus::WAITING,
                },
            );
        }
        if ($pending === []) {
            return $statuses;
        }
        try {
            $siteTargets = $this->targetRegistry->forSite($site());
        } catch (SiteNotFoundException) {
            return $statuses;
        }
        foreach ($pending as $identifier => $action) {
            $target = $siteTargets->get($identifier);
            if ($target === null || !$this->permission->mayPublish($user, $target)) {
                continue;
            }
            $queued = $language->sL(StateLabels::LANGUAGE_FILE . ':state.queued.' . $action->value);
            $status = $statuses[$identifier] ?? null;
            $statuses[$identifier] = new PageStatus(
                $identifier,
                $target->label,
                $status?->detail,
                $action,
                $status === null ? $queued : $status->text . ', ' . $queued,
                max($status->rank ?? PageStatus::NONE, PageStatus::QUEUED),
            );
        }

        return $statuses;
    }
}
