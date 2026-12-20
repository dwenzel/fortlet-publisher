<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\TypeMapping;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The page structure, and for sites with a mapping file the page's type,
 * data and slots.
 */
final readonly class ConfiguredPageMapper implements PageMapper
{
    public function __construct(
        private StructurePageMapper $structure,
        private MappingRegistry $mappings,
        private SiteFinder $siteFinder,
        private DataMapper $dataMapper,
        private ContentTreeBuilder $contentTreeBuilder,
        private TargetRegistry $targetRegistry,
        private ConnectionPool $connectionPool,
    ) {}

    public function isPublishable(int $pageUid): bool
    {
        if (!$this->structure->isPublishable($pageUid)) {
            return false;
        }
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
            $mapping = $this->mapping($site);
            if ($mapping !== null) {
                $this->typeMapping($mapping, $this->page($pageUid));
            }
        } catch (NotPublishable) {
            return false;
        }

        return true;
    }

    public function map(int $pageUid): PageDocument
    {
        $structure = $this->structure->map($pageUid);
        $site = $this->siteFinder->getSiteByIdentifier($structure->siteIdentifier);
        $mapping = $this->mapping($site);
        if ($mapping === null) {
            return $structure;
        }
        $page = $this->page($pageUid);
        $typeMapping = $this->typeMapping($mapping, $page);

        $document = $structure->document;
        $document['type'] = (string)$typeMapping->type;
        $data = $this->dataMapper->map('pages', $page, $typeMapping->data, $site);
        if ($data !== []) {
            $document['data'] = $data;
        }
        $leftOut = [];
        if ($typeMapping->slots !== []) {
            $tree = $this->contentTreeBuilder->build(
                $pageUid,
                $typeMapping,
                $mapping,
                $site,
                (string)$this->targetRegistry->forSite($site)->idNamespace,
            );
            $document['slots'] = $tree->slots;
            $leftOut = $tree->leftOut;
        }

        return new PageDocument($structure->source, $structure->siteIdentifier, $structure->fortletId, $document, $leftOut);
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
     * @param array<string, mixed> $page
     * @throws NotPublishable
     */
    private function typeMapping(MappingConfiguration $mapping, array $page): TypeMapping
    {
        $pageType = $page['doktype'] ?? '';

        return $mapping->forPageType(is_int($pageType) || is_string($pageType) ? $pageType : '')
            ?? throw NotPublishable::pageTypeNotMapped($mapping->file);
    }

    /**
     * @return array<string, mixed>
     */
    private function page(int $uid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('*')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();
        if (!is_array($row)) {
            throw NotPublishable::pageNotFound($uid);
        }

        return $row;
    }
}
