<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\PageTree;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use TYPO3\CMS\Backend\Dto\Tree\Status\StatusInformation;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Adds the publication status per target to page tree items.
 *
 * Uses only the local publication records and the pages' modification
 * time: no mapping and no requests to targets.
 */
final readonly class PageTreeStatus
{
    private const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';

    public function __construct(
        private PublicationRepository $repository,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private ConnectionPool $connectionPool,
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
        foreach ($this->repository->findForSources('pages', $uids) as $publication) {
            if ($this->permission->mayPublish($user, $publication->target)) {
                $byPage[$publication->source->uid][] = $publication;
            }
        }
        if ($byPage === []) {
            return $items;
        }
        $modified = $this->modificationTimes(array_keys($byPage));
        $language = $this->languageServiceFactory->createFromUserPreferences($user);

        foreach ($items as $key => $item) {
            $uid = self::pageUid($item);
            if (!is_array($item) || !isset($byPage[$uid])) {
                continue;
            }
            $status = $item['statusInformation'] ?? [];
            $status = is_array($status) ? $status : [];
            $status[] = $this->status($byPage[$uid], $modified[$uid] ?? 0, $language);
            $item['statusInformation'] = $status;
            $items[$key] = $item;
        }

        return $items;
    }

    /**
     * @param list<Publication> $publications
     */
    private function status(array $publications, int $modified, LanguageService $language): StatusInformation
    {
        $severity = ContextualFeedbackSeverity::INFO;
        $parts = [];
        foreach ($publications as $publication) {
            $label = $this->targetLabel($publication);
            if ($publication->hasFailure()) {
                $severity = ContextualFeedbackSeverity::ERROR;
                $parts[] = sprintf($this->label($language, 'status.failed'), $label, $publication->failureKind->value ?? '');
            } elseif ($publication->publishedAt !== null && $modified > $publication->publishedAt->getTimestamp()) {
                if ($severity !== ContextualFeedbackSeverity::ERROR) {
                    $severity = ContextualFeedbackSeverity::WARNING;
                }
                $parts[] = sprintf($this->label($language, 'status.edited'), $label);
            } else {
                $parts[] = sprintf($this->label($language, 'status.published'), $label);
            }
        }

        return new StatusInformation(
            label: $this->label($language, 'status.prefix') . ': ' . implode('; ', $parts),
            severity: $severity,
            priority: 0,
            icon: 'actions-upload',
        );
    }

    private function targetLabel(Publication $publication): string
    {
        return $this->targetRegistry->forSiteIdentifier($publication->site)->get($publication->target)->label
            ?? $publication->target;
    }

    /**
     * @param list<int> $uids
     * @return array<int, int>
     */
    private function modificationTimes(array $uids): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', 'tstamp')
            ->from('pages')
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, ArrayParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAllAssociative();
        $times = [];
        foreach ($rows as $row) {
            $times[(int)self::scalar($row['uid'] ?? 0)] = (int)self::scalar($row['tstamp'] ?? 0);
        }

        return $times;
    }

    private static function pageUid(mixed $item): int
    {
        if (!is_array($item) || !is_array($item['_page'] ?? null)) {
            return 0;
        }
        $page = $item['_page'];
        $original = (int)self::scalar($page['t3ver_oid'] ?? 0);

        return $original > 0 ? $original : (int)self::scalar($page['uid'] ?? 0);
    }

    private static function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 0;
    }

    private function label(LanguageService $language, string $key): string
    {
        return $language->sL(self::LANGUAGE_FILE . ':' . $key);
    }
}
