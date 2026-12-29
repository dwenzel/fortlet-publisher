<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Menu\MenuLists;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingRegistry;
use Dwenzel\FortletPublisher\Mapping\Configuration\TypeMapping;
use TYPO3\CMS\Core\Context\Context;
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
        private PageChainReader $chainReader,
        private MenuLists $menuLists,
        private FileUsageCollector $usage,
        private ItemMapper $itemMapper,
        private SelectionTypeCollector $selections,
        private Context $context,
        private SinglePages $singlePages,
    ) {}

    public function isPublishable(int $pageUid): bool
    {
        return $this->refusal($pageUid) === null;
    }

    public function refusal(int $pageUid): ?NotPublishable
    {
        $refusal = $this->structure->refusal($pageUid);
        if ($refusal !== null) {
            return $refusal;
        }
        try {
            $page = $this->page($pageUid);
            $defaultUid = Tca::int($page['l10n_parent'] ?? null);
            $site = $this->siteFinder->getSiteByPageId($defaultUid > 0 ? $defaultUid : $pageUid);
            $mapping = $this->mapping($site);
            // a shortcut is sent as a redirect page and needs no mapping for its page type
            if ($mapping !== null && !$this->isShortcut($page, $defaultUid)) {
                $this->typeMapping($mapping, $page, $site);
            }
        } catch (NotPublishable $e) {
            return $e;
        }

        return null;
    }

    public function map(int $pageUid, ?Target $target = null): PageDocument
    {
        [[[$document, $referencedRecords], $files], $selectionTypes] = $this->selections->collect(
            fn(): array => $this->usage->collect(fn(): array => $this->document($pageUid, $target)),
        );
        // mapped after the page's collection, so the files of the items are not the page's
        $items = [];
        if ($referencedRecords !== []) {
            $site = $this->siteFinder->getSiteByIdentifier($document->siteIdentifier);
            foreach ($referencedRecords as $referenced) {
                $items[] = $this->itemMapper->mapRecord($referenced['table'], $referenced['record'], $site, $target);
            }
        }

        return new PageDocument($document->source, $document->siteIdentifier, $document->fortletId, $document->document, $document->leftOut, $files, $items, $selectionTypes);
    }

    /**
     * @return array{PageDocument, list<array{table: string, record: array<string, mixed>}>} the document,
     *         and the records whose independent items it refers to
     */
    private function document(int $pageUid, ?Target $target): array
    {
        $structure = $this->structure->map($pageUid, $target);
        $site = $this->siteFinder->getSiteByIdentifier($structure->siteIdentifier);
        $mapping = $this->mapping($site);
        if ($mapping === null) {
            return [$structure, []];
        }
        $page = $this->page($pageUid);
        $document = $structure->document;
        // a shortcut is a redirect page: its navigation, no type, data or slots, and none of its content
        if (isset($document['redirect'])) {
            $navigation = $this->navigation($mapping, $page, $pageUid, $site, $target);
            if ($navigation !== []) {
                $document['navigation'] = $navigation;
            }

            return [new PageDocument($structure->source, $structure->siteIdentifier, $structure->fortletId, $document), []];
        }
        $typeMapping = $this->typeMapping($mapping, $page, $site);

        $document['type'] = (string)$typeMapping->type;
        // the page's own lifetime is set by the structure; else that of its entry or of pages.default
        $maxAge = $typeMapping->maxAge ?? $mapping->defaultPage?->maxAge;
        if (!isset($document['cache']) && $maxAge !== null && PageLifetime::sentTo($target)) {
            $document['cache'] = PageLifetime::property($maxAge);
        }
        $data = $this->dataMapper->map('pages', $page, $typeMapping->data, $site, $target);
        if ($data !== []) {
            $document['data'] = $data;
        }
        $navigation = $this->navigation($mapping, $page, $pageUid, $site, $target);
        if ($navigation !== []) {
            $document['navigation'] = $navigation;
        }
        $leftOut = [];
        $referenced = [];
        if ($typeMapping->slots !== []) {
            $tree = $this->contentTreeBuilder->build(
                $page,
                $typeMapping,
                $mapping,
                $site,
                (string)$this->targetRegistry->forSite($site)->idNamespace,
                $target,
            );
            $document['slots'] = $tree->slots;
            $leftOut = $tree->leftOut;
            $referenced = $tree->referenced;
        }

        return [new PageDocument($structure->source, $structure->siteIdentifier, $structure->fortletId, $document, $leftOut), $referenced];
    }

    /**
     * The page's navigation as configured, with its values checked. A page lifted out of
     * folders or spacers is hidden from menus, as TYPO3's menus of the page above do not reach it.
     *
     * @param array<string, mixed> $page
     * @return array<string, string|int|bool|array<string, list<array<string, mixed>>>>
     * @throws NotPublishable
     */
    private function navigation(MappingConfiguration $mapping, array $page, int $pageUid, Site $site, ?Target $target): array
    {
        if ($mapping->navigation === null) {
            return [];
        }
        $navigation = [];
        foreach ($this->dataMapper->map('pages', $page, $mapping->navigation, $site, $target) as $name => $value) {
            if ($name === 'position' ? is_int($value) : ($name === 'title' ? is_string($value) : is_bool($value))) {
                /** @var string|int|bool $value */
                $navigation[$name] = $value;
                continue;
            }
            throw NotPublishable::navigationValue(
                $name,
                $name === 'position' ? 'integer' : ($name === 'title' ? 'text' : 'boolean'),
                self::kind($value),
            );
        }
        $language = Tca::int($page['sys_language_uid'] ?? null);
        $defaultUid = Tca::int($page['l10n_parent'] ?? null);
        if ($language > 0 && $defaultUid === $site->getRootPageId()) {
            // the start page of a language: menus of the language begin there, others leave it out
            $navigation['section'] = true;
            $navigation['hidden'] = true;
        } elseif ($language > 0) {
            if ($this->chainReader->readTranslated($defaultUid, $site->getRootPageId(), $language)?->isLifted($this->now()) === true) {
                $navigation['hidden'] = true;
            }
        } elseif ($this->chainReader->read($pageUid, $site->getRootPageId())?->isLifted() === true) {
            $navigation['hidden'] = true;
        }
        $menus = $this->menuLists->forPage($mapping, $page, $pageUid, $site, (string)$this->targetRegistry->forSite($site)->idNamespace);
        if ($menus !== []) {
            $navigation['menus'] = $menus;
        }

        return $navigation;
    }

    private static function kind(mixed $value): string
    {
        return match (true) {
            is_string($value) => 'text',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_bool($value) => 'boolean',
            is_array($value) => array_is_list($value) ? 'list' : 'object',
            default => get_debug_type($value),
        };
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
     * Whether the page, or for a translation its default page, is a shortcut.
     *
     * @param array<string, mixed> $page
     */
    private function isShortcut(array $page, int $defaultUid): bool
    {
        $source = $defaultUid > 0 ? $this->page($defaultUid) : $page;

        return Tca::int($source['doktype'] ?? null) === PageChain::SHORTCUT;
    }

    /**
     * The entry of `pages.single` that names the page or its default page, else the entry of its page type.
     *
     * @param array<string, mixed> $page
     * @throws NotPublishable
     */
    private function typeMapping(MappingConfiguration $mapping, array $page, Site $site): TypeMapping
    {
        $single = $this->singlePages->forPage($mapping, LanguageChain::defaultUid('pages', $page), $site);
        if ($single !== null) {
            return $single->mapping;
        }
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
        $defaultUid = Tca::int($row['l10n_parent'] ?? null);
        if (Tca::int($row['sys_language_uid'] ?? null) > 0 && $defaultUid > 0) {
            $row = Tca::withExcludedFields('pages', $row, $this->page($defaultUid));
        }

        return $row;
    }

    private function now(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'timestamp');

        return is_int($now) ? $now : time();
    }
}
