<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\PageTree;

use Doctrine\DBAL\ArrayParameterType;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\RecordVisibility;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Status\RecordStateResolver;
use Dwenzel\FortletPublisher\Status\TargetState;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Counts, per page and target, the records of `own` entries on the page that need attention:
 * not published, edited since their publication, or failed in their last attempt. Records of
 * `withPages` entries do not count, nor records that are not published and cannot be, such
 * as hidden ones. Reads the records and the publication records; no requests to targets.
 */
final readonly class RecordAttention
{
    public const STATES = [TargetState::Failed, TargetState::Edited, TargetState::NotPublished];

    public function __construct(
        private SiteFinder $siteFinder,
        private MappingRegistry $mappings,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private ConnectionPool $connectionPool,
        private RecordStateResolver $states,
        private RecordVisibility $visibility,
    ) {}

    /**
     * One query per table that some site maps as `own`, over all pages; the site of a page is
     * looked up only when the page holds such records, so that the number of queries does not
     * grow with the pages of the tree.
     *
     * @param list<int> $pageUids
     * @return array<int, array<string, array{target: Target, counts: array<value-of<TargetState>, int>}>> by page uid and target identifier, only with counts above 0
     */
    public function forPages(array $pageUids, BackendUserAuthentication $user): array
    {
        $ownBySite = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $tables = $this->ownTables($site);
            if ($tables !== []) {
                $ownBySite[$site->getIdentifier()] = $tables;
            }
        }
        $tables = array_values(array_unique(array_merge([], ...array_values($ownBySite))));
        if ($tables === [] || $pageUids === []) {
            return [];
        }
        /** @var array<int, ?array{string, list<Target>}> $pages the site identifier and the targets the user may publish to, by page uid */
        $pages = [];
        $attention = [];
        foreach ($tables as $table) {
            foreach ($this->records($table, array_values(array_unique($pageUids))) as $pid => $records) {
                if (!array_key_exists($pid, $pages)) {
                    $pages[$pid] = $this->site($pid, $user);
                }
                $site = $pages[$pid];
                if ($site === null || !in_array($table, $ownBySite[$site[0]] ?? [], true)) {
                    continue;
                }
                $this->count($table, $pid, $records, $site[1], $attention);
            }
        }

        return $attention;
    }

    /**
     * @return array{string, list<Target>}|null the site's identifier and the targets the user may publish to; null without
     */
    private function site(int $pageUid, BackendUserAuthentication $user): ?array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            return null;
        }
        $targets = array_values(array_filter(
            $this->targetRegistry->forSite($site)->targets,
            fn(Target $target): bool => $this->permission->mayPublish($user, $target),
        ));

        return $targets === [] ? null : [$site->getIdentifier(), $targets];
    }

    /**
     * The tables the site's mapping maps under `records` without `publish: withPages`.
     *
     * @return list<string>
     */
    private function ownTables(Site $site): array
    {
        try {
            $mapping = $this->mappings->forSite($site);
        } catch (InvalidMappingFile) {
            return [];
        }
        $tables = [];
        foreach ($mapping === null ? [] : $mapping->records as $table => $records) {
            if (!$records->followsPages() && Tca::exists($table)) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * The records of the table on the pages, in the default language, by page uid.
     *
     * @param list<int> $pageUids
     * @return array<int, non-empty-list<array<string, mixed>>>
     */
    private function records(string $table, array $pageUids): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($pageUids, ArrayParameterType::INTEGER)));
        $languageField = Tca::ctrlField($table, 'languageField');
        if ($languageField !== null && $languageField !== '') {
            $queryBuilder->andWhere($queryBuilder->expr()->in($languageField, [0, -1]));
        }
        if ((Tca::ctrl($table)['versioningWS'] ?? false) === true) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('t3ver_wsid', 0));
        }
        $byPage = [];
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $record) {
            $byPage[Tca::int($record['pid'] ?? 0)][] = $record;
        }

        return $byPage;
    }

    /**
     * @param non-empty-list<array<string, mixed>> $records
     * @param list<Target> $targets
     * @param array<int, array<string, array{target: Target, counts: array<value-of<TargetState>, int>}>> $attention
     */
    private function count(string $table, int $pid, array $records, array $targets, array &$attention): void
    {
        $states = $this->states->forRecords($table, array_map(static fn(array $record): int => Tca::int($record['uid'] ?? 0), $records));
        foreach ($records as $record) {
            $uid = Tca::int($record['uid'] ?? 0);
            $publishable = $this->visibility->leftOutReason($table, $record) === null;
            $byTarget = [];
            foreach ($states[$uid] ?? [] as $state) {
                $byTarget[$state->publication->target] = $state->state;
            }
            foreach ($targets as $target) {
                $state = $byTarget[$target->identifier] ?? TargetState::NotPublished;
                // a record that cannot be published needs no action while it is not on the target
                if (!in_array($state, self::STATES, true) || ($state === TargetState::NotPublished && !$publishable)) {
                    continue;
                }
                $entry = $attention[$pid][$target->identifier] ?? ['target' => $target, 'counts' => []];
                $entry['counts'][$state->value] = ($entry['counts'][$state->value] ?? 0) + 1;
                $attention[$pid][$target->identifier] = $entry;
            }
        }
    }
}
