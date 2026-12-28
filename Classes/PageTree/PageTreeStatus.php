<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\PageTree;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Status\PageStatus;
use Dwenzel\FortletPublisher\Status\PageStatuses;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Status\TargetState;
use TYPO3\CMS\Backend\Dto\Tree\Status\StatusInformation;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Adds the publication status per target to page tree items: a thin bar at the right edge
 * of the row, coloured by the most important state, whose text lists every target. The
 * records of `own` entries that the page holds and that need attention are counted in the
 * same bar, after the page's own state; failed records count as failed, records not
 * published or edited since as edited.
 */
final readonly class PageTreeStatus
{
    public const ICON = 'fortlet-status-bar';

    public function __construct(
        private PageStatuses $statuses,
        private LanguageServiceFactory $languageServiceFactory,
        private RecordAttention $records,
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
        if ($uids === []) {
            return $items;
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);
        $statuses = $this->statuses->forPages($uids, $user, $language);
        $records = $this->records->forPages($uids, $user);
        if ($statuses === [] && $records === []) {
            return $items;
        }

        foreach ($items as $key => $item) {
            $uid = self::pageUid($item);
            if (!is_array($item) || $uid <= 0) {
                continue;
            }
            $entries = $statuses[$uid] ?? [];
            $attention = $records[$uid] ?? [];
            if ($entries === [] && $attention === []) {
                continue;
            }
            $status = $item['statusInformation'] ?? [];
            $status = is_array($status) ? $status : [];
            $status[] = $this->status($entries, $attention, $language);
            $item['statusInformation'] = $status;
            $items[$key] = $item;
        }

        return $items;
    }

    /**
     * @param array<string, PageStatus> $entries the page's status by target
     * @param array<string, array{target: Target, counts: array<value-of<TargetState>, int>}> $attention records that need attention, by target
     */
    private function status(array $entries, array $attention, LanguageService $language): StatusInformation
    {
        $parts = [];
        $ranks = [PageStatus::NONE];
        foreach ($entries as $identifier => $entry) {
            $parts[$identifier] = [$entry->targetLabel, [$entry->text]];
            $ranks[] = $entry->rank;
        }
        foreach ($attention as $identifier => ['target' => $target, 'counts' => $counts]) {
            $parts[$identifier] ??= [$target->label, []];
            foreach (RecordAttention::STATES as $state) {
                $number = $counts[$state->value] ?? 0;
                if ($number > 0) {
                    $parts[$identifier][1][] = sprintf($language->sL(StateLabels::LANGUAGE_FILE . ':status.records.' . $state->value), $number);
                    $ranks[] = $state === TargetState::Failed ? PageStatus::FAILED : PageStatus::EDITED;
                }
            }
        }
        $texts = array_map(static fn(array $part): string => $part[0] . ': ' . implode(', ', $part[1]), $parts);

        return new StatusInformation(
            label: $language->sL(StateLabels::LANGUAGE_FILE . ':status.prefix') . ': ' . implode('; ', $texts),
            severity: match (max($ranks)) {
                PageStatus::FAILED => ContextualFeedbackSeverity::ERROR,
                PageStatus::EDITED => ContextualFeedbackSeverity::WARNING,
                PageStatus::QUEUED => ContextualFeedbackSeverity::NOTICE,
                PageStatus::WAITING => ContextualFeedbackSeverity::INFO,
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
