<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Module;

use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\RecordVisibility;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Status\PageStatus;
use Dwenzel\FortletPublisher\Status\PageStatuses;
use Dwenzel\FortletPublisher\Usage\RecordUsage;
use Dwenzel\FortletPublisher\Usage\Usage;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * The records of the page or folder selected in the publishing module, one section per table
 * the site's mapping maps under `records`: in the default language, ordered by their label,
 * filtered by the target and states of the module's filter, paged by 50. The depth does not
 * apply. Reads the publication records, the queue and the reference index; no mapping and no
 * requests to targets.
 *
 * @phpstan-type RecordRow array{uid: int, title: string, record: array<string, mixed>, statuses: array<string, ?PageStatus>, refusal: ?NotPublishable}
 */
final readonly class RecordList
{
    public const PER_PAGE = 50;

    public function __construct(
        private SiteFinder $siteFinder,
        private MappingRegistry $mappings,
        private ConnectionPool $connectionPool,
        private PageStatuses $statuses,
        private RecordUsage $usage,
        private RecordVisibility $visibility,
        private PublishList $publishList,
    ) {}

    /**
     * @return list<array{table: string, title: string, followsPages: bool, rows: list<RecordRow>, usage: array<int, Usage>, total: int, page: int, pageCount: int}>
     */
    public function sections(ListQuery $query, BackendUserAuthentication $user, LanguageService $language): array
    {
        $sections = [];
        foreach ($this->listed($query, $user, $language) as $table => [$followsPages, $rows]) {
            $total = count($rows);
            $pageCount = max(1, (int)ceil($total / self::PER_PAGE));
            $page = min(max(1, $query->recordPages[$table] ?? 1), $pageCount);
            $shown = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
            $title = Tca::ctrl($table)['title'] ?? $table;
            $sections[] = [
                'table' => $table,
                'title' => is_string($title) && $title !== '' ? $language->sL($title) : $table,
                'followsPages' => $followsPages,
                'rows' => $shown,
                'usage' => $this->usage->forRecords($table, array_column($shown, 'uid')),
                'total' => $total,
                'page' => $page,
                'pageCount' => $pageCount,
            ];
        }

        return $sections;
    }

    /**
     * The records of `own` entries that the filter lists, of all tables.
     *
     * @return list<array{string, RecordRow}> the table and the row of each record
     */
    public function listedOwn(ListQuery $query, BackendUserAuthentication $user, LanguageService $language): array
    {
        $listed = [];
        foreach ($this->listed($query, $user, $language) as $table => [$followsPages, $rows]) {
            if (!$followsPages) {
                foreach ($rows as $row) {
                    $listed[] = [$table, $row];
                }
            }
        }

        return $listed;
    }

    /**
     * The listed records of each mapped table the user may read, after the filter.
     *
     * @return array<string, array{bool, list<RecordRow>}> whether the table follows its pages, and its rows
     */
    private function listed(ListQuery $query, BackendUserAuthentication $user, LanguageService $language): array
    {
        $page = BackendUtility::readPageAccess($query->page, $user->getPagePermsClause(Permission::PAGE_SHOW));
        if (!is_array($page)) {
            return [];
        }
        try {
            $site = $this->siteFinder->getSiteByPageId($query->page);
            $mapping = $this->mappings->forSite($site);
        } catch (SiteNotFoundException|InvalidMappingFile) {
            return [];
        }
        $targets = array_map(
            static fn(Target $target): string => $target->identifier,
            $this->publishList->targets($query->page, 0, $user),
        );
        $listed = [];
        foreach ($mapping === null ? [] : $mapping->records as $table => $typeMapping) {
            if (!Tca::exists($table) || !$user->check('tables_select', $table)) {
                continue;
            }
            $rows = $this->rows($table, $query->page, $site, $targets, $user, $language);
            $rows = array_values(array_filter($rows, static fn(array $row): bool => self::matches($row, $query)));
            // with a filter, a table without matching records is left out
            if ($rows !== [] || !$query->isFiltered()) {
                $listed[$table] = [$typeMapping->followsPages(), $rows];
            }
        }

        return $listed;
    }

    /**
     * @param array{statuses: array<string, ?PageStatus>} $row
     */
    private static function matches(array $row, ListQuery $query): bool
    {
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
     * The records of the table on the page, in the default language, ordered by their label.
     *
     * @param list<string> $targets
     * @return list<RecordRow>
     */
    private function rows(string $table, int $pid, Site $site, array $targets, BackendUserAuthentication $user, LanguageService $language): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, ParameterType::INTEGER)));
        $languageField = Tca::ctrlField($table, 'languageField');
        if ($languageField !== null && $languageField !== '') {
            $queryBuilder->andWhere($queryBuilder->expr()->in($languageField, [0, -1]));
        }
        if ((Tca::ctrl($table)['versioningWS'] ?? false) === true) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('t3ver_wsid', 0));
        }
        $records = $queryBuilder->executeQuery()->fetchAllAssociative();
        $uids = [];
        foreach ($records as $record) {
            $uids[] = Tca::int($record['uid'] ?? 0);
        }
        $statuses = $this->statuses->forRecords($table, $uids, $site, $user, $language);
        $rows = [];
        foreach ($records as $record) {
            $uid = Tca::int($record['uid'] ?? 0);
            $reason = $this->visibility->leftOutReason($table, $record);
            $rows[] = [
                'uid' => $uid,
                'title' => BackendUtility::getRecordTitle($table, $record),
                'record' => $record,
                'statuses' => array_combine($targets, array_map(static fn(string $target): ?PageStatus => $statuses[$uid][$target] ?? null, $targets)),
                'refusal' => $reason === null ? null : NotPublishable::recordNotVisible($reason),
            ];
        }
        usort($rows, static fn(array $a, array $b): int => [mb_strtolower($a['title']), $a['uid']] <=> [mb_strtolower($b['title']), $b['uid']]);

        return $rows;
    }
}
