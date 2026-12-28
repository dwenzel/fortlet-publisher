<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Maps a record of a table in the `records` section of a site's mapping file to its
 * independent item. The site is the one the record's folder belongs to, unless the caller
 * names it; the files the item uses are collected for the item alone.
 */
final readonly class ItemMapper
{
    public function __construct(
        private MappingRegistry $mappings,
        private SiteFinder $siteFinder,
        private ContentTreeBuilder $contentTreeBuilder,
        private TargetRegistry $targetRegistry,
        private RecordVisibility $visibility,
        private FileUsageCollector $usage,
        private ConnectionPool $connectionPool,
        private SelectionTypeCollector $selections,
    ) {}

    /**
     * @throws NotPublishable
     */
    public function map(string $table, int $uid, ?Target $target = null): ItemDocument
    {
        $record = $this->record($table, $uid);

        return $this->mapRecord($table, $record, $this->site($record), $target);
    }

    /**
     * The site a record belongs to through its folder.
     *
     * @throws NotPublishable
     */
    public function siteOf(string $table, int $uid): Site
    {
        return $this->site($this->record($table, $uid));
    }

    /**
     * Whether the site's mapping file maps the records of the table with `publish: withPages`.
     */
    public function followsPages(Site $site, string $table): bool
    {
        try {
            return $this->mappings->forSite($site)?->forTable($table)?->followsPages() ?? false;
        } catch (InvalidMappingFile) {
            return false;
        }
    }

    /**
     * Whether the site's mapping file maps the records of the table; false for sites without
     * or with an invalid mapping file.
     */
    public function maps(Site $site, string $table): bool
    {
        try {
            return $this->mappings->forSite($site)?->forTable($table) !== null;
        } catch (InvalidMappingFile) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $record a live record in the default language
     * @throws NotPublishable
     */
    public function mapRecord(string $table, array $record, Site $site, ?Target $target = null): ItemDocument
    {
        $mapping = $this->mapping($site);
        $typeMapping = $mapping?->forTable($table) ?? throw NotPublishable::recordNotMapped($table, $mapping->file ?? '');
        $reason = $this->visibility->leftOutReason($table, $record);
        if ($reason !== null) {
            throw NotPublishable::recordNotVisible($reason);
        }
        $namespace = $this->targetRegistry->forSite($site)->idNamespace;
        if ($namespace === null) {
            throw NotPublishable::noNamespace($site->getIdentifier());
        }
        [[[$item, $leftOut], $files], $selectionTypes] = $this->selections->collect(fn(): array => $this->usage->collect(
            fn(): array => $this->contentTreeBuilder->record($table, $record, $typeMapping, $mapping, $site, (string)$namespace, $target),
        ));
        $id = $item['id'] ?? null;

        return new ItemDocument(
            new RecordReference($table, Tca::int($record['uid'] ?? null), LanguageChain::languageOf($table, $record)),
            $site->getIdentifier(),
            is_string($id) ? $id : '',
            $item,
            $leftOut,
            $files,
            $selectionTypes,
        );
    }

    /**
     * @throws NotPublishable
     */
    private function mapping(Site $site): ?MappingConfiguration
    {
        try {
            return $this->mappings->forSite($site);
        } catch (InvalidMappingFile $e) {
            if ($e->notFound) {
                throw NotPublishable::mappingNotFound($e->mappingFile);
            }
            $problem = $e->firstProblem();
            throw NotPublishable::mappingInvalid($e->mappingFile, $problem->location, $problem->message);
        }
    }

    /**
     * @param array<string, mixed> $record
     * @throws NotPublishable
     */
    private function site(array $record): Site
    {
        try {
            return $this->siteFinder->getSiteByPageId(Tca::int($record['pid'] ?? null));
        } catch (SiteNotFoundException) {
            throw NotPublishable::noSite();
        }
    }

    /**
     * @return array<string, mixed>
     * @throws NotPublishable
     */
    private function record(string $table, int $uid): array
    {
        if (!Tca::exists($table) || $uid <= 0) {
            throw NotPublishable::recordNotFound($table, $uid);
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();
        if (!is_array($row)) {
            throw NotPublishable::recordNotFound($table, $uid);
        }
        $language = Tca::ctrlField($table, 'languageField');
        if (Tca::int($row['t3ver_wsid'] ?? null) !== 0 || ($language !== null && Tca::int($row[$language] ?? null) > 0)) {
            throw NotPublishable::notLive();
        }

        /** @var array<string, mixed> $row */
        return $row;
    }
}
