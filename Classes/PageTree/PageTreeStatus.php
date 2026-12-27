<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\PageTree;

use Dwenzel\FortletPublisher\Status\PageStatus;
use Dwenzel\FortletPublisher\Status\PageStatuses;
use Dwenzel\FortletPublisher\Status\StateLabels;
use TYPO3\CMS\Backend\Dto\Tree\Status\StatusInformation;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Adds the publication status per target to page tree items: a thin bar at the right edge
 * of the row, coloured by the most important state, whose text lists every target.
 */
final readonly class PageTreeStatus
{
    public const ICON = 'fortlet-status-bar';

    public function __construct(
        private PageStatuses $statuses,
        private LanguageServiceFactory $languageServiceFactory,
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
        if ($statuses === []) {
            return $items;
        }

        foreach ($items as $key => $item) {
            $uid = self::pageUid($item);
            if (!is_array($item) || $uid <= 0) {
                continue;
            }
            $entries = $statuses[$uid] ?? [];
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
     * @param non-empty-array<string, PageStatus> $entries
     */
    private function status(array $entries, LanguageService $language): StatusInformation
    {
        $parts = array_map(static fn(PageStatus $entry): string => $entry->targetLabel . ': ' . $entry->text, $entries);

        return new StatusInformation(
            label: $language->sL(StateLabels::LANGUAGE_FILE . ':status.prefix') . ': ' . implode('; ', $parts),
            severity: match (max(array_map(static fn(PageStatus $entry): int => $entry->rank, $entries))) {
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
