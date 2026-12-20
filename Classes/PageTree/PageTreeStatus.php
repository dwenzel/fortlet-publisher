<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\PageTree;

use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\PageTargetState;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Status\TargetState;
use TYPO3\CMS\Backend\Dto\Tree\Status\StatusInformation;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Adds the publication status per target to page tree items.
 */
final readonly class PageTreeStatus
{
    public function __construct(
        private PageStateResolver $resolver,
        private StateLabels $labels,
        private PublishPermission $permission,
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
        $byPage = [];
        foreach ($this->resolver->forPages($uids) as $uid => $states) {
            $permitted = array_values(array_filter(
                $states,
                fn(PageTargetState $state): bool => $this->permission->mayPublish($user, $state->publication->target),
            ));
            if ($permitted !== []) {
                $byPage[$uid] = $permitted;
            }
        }
        if ($byPage === []) {
            return $items;
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);

        foreach ($items as $key => $item) {
            $uid = self::pageUid($item);
            if (!is_array($item) || !isset($byPage[$uid])) {
                continue;
            }
            $status = $item['statusInformation'] ?? [];
            $status = is_array($status) ? $status : [];
            $status[] = $this->status($byPage[$uid], $language);
            $item['statusInformation'] = $status;
            $items[$key] = $item;
        }

        return $items;
    }

    /**
     * @param list<PageTargetState> $states
     */
    private function status(array $states, LanguageService $language): StatusInformation
    {
        $severity = ContextualFeedbackSeverity::INFO;
        $parts = [];
        foreach ($states as $state) {
            if ($state->state === TargetState::Failed) {
                $severity = ContextualFeedbackSeverity::ERROR;
            } elseif ($state->state === TargetState::Edited && $severity !== ContextualFeedbackSeverity::ERROR) {
                $severity = ContextualFeedbackSeverity::WARNING;
            }
            $parts[] = $this->labels->targetLabel($state) . ': ' . $this->labels->state($language, $state->state, $state);
        }

        return new StatusInformation(
            label: $language->sL(StateLabels::LANGUAGE_FILE . ':status.prefix') . ': ' . implode('; ', $parts),
            severity: $severity,
            priority: 0,
            icon: 'actions-upload',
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
