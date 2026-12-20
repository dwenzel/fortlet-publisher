<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\PageTree;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\PageTargetState;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Status\TargetState;
use TYPO3\CMS\Backend\Dto\Tree\Status\StatusInformation;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Adds the publication status per target to page tree items: a thin bar at the right edge
 * of the row, coloured by the most important state, whose text lists every target.
 */
final readonly class PageTreeStatus
{
    public const ICON = 'fortlet-status-bar';

    /** The states in their order of importance, most important first, with their severity. */
    private const FAILED = 5;
    private const EDITED = 4;
    private const QUEUED = 3;
    private const WAITING = 2;
    private const PUBLISHED = 1;

    public function __construct(
        private PageStateResolver $resolver,
        private StateLabels $labels,
        private PublishPermission $permission,
        private LanguageServiceFactory $languageServiceFactory,
        private QueueRepository $queue,
        private TargetRegistry $targetRegistry,
        private SiteFinder $siteFinder,
    ) {}

    /**
     * @param array<array-key, mixed> $items page tree items, each with the page row in "_page"
     * @return array<array-key, mixed>
     */
    public function addTo(array $items, BackendUserAuthentication $user): array
    {
        $uids = [];
        foreach ($items as $item) {
            $uid = self::pageUid($item);
            if ($uid > 0) {
                $uids[] = $uid;
            }
        }
        $states = $this->resolver->forPages($uids);
        $pending = $this->queue->pendingFor($uids);
        if ($states === [] && $pending === []) {
            return $items;
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);

        foreach ($items as $key => $item) {
            $uid = self::pageUid($item);
            if (!is_array($item) || $uid <= 0) {
                continue;
            }
            $entries = $this->entries($uid, $states[$uid] ?? [], $pending[$uid] ?? [], $user, $language);
            if ($entries === []) {
                continue;
            }
            $status = $item['statusInformation'] ?? [];
            $status = is_array($status) ? $status : [];
            $status[] = $this->status($entries, $language);
            $item['statusInformation'] = $status;
            $items[$key] = $item;
        }

        return $items;
    }

    /**
     * One entry per target the user may publish to: its label, the page's state there and the rank.
     *
     * @param list<PageTargetState> $states
     * @param array<string, QueueAction> $pending
     * @return array<string, array{target: string, text: string, rank: int}>
     */
    private function entries(int $uid, array $states, array $pending, BackendUserAuthentication $user, LanguageService $language): array
    {
        $entries = [];
        foreach ($states as $state) {
            if (!$this->permission->mayPublish($user, $state->publication->target)) {
                continue;
            }
            $entries[$state->publication->target] = [
                'target' => $this->labels->targetLabel($state),
                'text' => $this->labels->state($language, $state->state, $state),
                'rank' => match (true) {
                    $state->state === TargetState::Failed => self::FAILED,
                    $state->state === TargetState::Edited => self::EDITED,
                    $state->state === TargetState::Published => self::PUBLISHED,
                    default => self::WAITING,
                },
            ];
        }
        if ($pending === []) {
            return $entries;
        }
        try {
            $siteTargets = $this->targetRegistry->forSite($this->siteFinder->getSiteByPageId($uid));
        } catch (SiteNotFoundException) {
            return $entries;
        }
        foreach ($pending as $identifier => $action) {
            $target = $siteTargets->get($identifier);
            if ($target === null || !$this->permission->mayPublish($user, $target)) {
                continue;
            }
            $queued = $language->sL(StateLabels::LANGUAGE_FILE . ':state.queued.' . $action->value);
            $entry = $entries[$identifier] ?? null;
            $entries[$identifier] = [
                'target' => $target->label,
                'text' => $entry === null ? $queued : $entry['text'] . ', ' . $queued,
                'rank' => max($entry['rank'] ?? 0, self::QUEUED),
            ];
        }

        return $entries;
    }

    /**
     * @param non-empty-array<string, array{target: string, text: string, rank: int}> $entries
     */
    private function status(array $entries, LanguageService $language): StatusInformation
    {
        $parts = array_map(static fn(array $entry): string => $entry['target'] . ': ' . $entry['text'], $entries);

        return new StatusInformation(
            label: $language->sL(StateLabels::LANGUAGE_FILE . ':status.prefix') . ': ' . implode('; ', $parts),
            severity: match (max(array_column($entries, 'rank'))) {
                self::FAILED => ContextualFeedbackSeverity::ERROR,
                self::EDITED => ContextualFeedbackSeverity::WARNING,
                self::QUEUED => ContextualFeedbackSeverity::NOTICE,
                self::WAITING => ContextualFeedbackSeverity::INFO,
                default => ContextualFeedbackSeverity::OK,
            },
            priority: 0,
            icon: self::ICON,
        );
    }

    private static function pageUid(mixed $item): int
    {
        if (!is_array($item) || !is_array($item['_page'] ?? null)) {
            return 0;
        }
        $page = $item['_page'];
        $original = is_numeric($page['t3ver_oid'] ?? null) ? (int)$page['t3ver_oid'] : 0;

        return $original > 0 ? $original : (is_numeric($page['uid'] ?? null) ? (int)$page['uid'] : 0);
    }
}
