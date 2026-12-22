<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\SlotMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\TypeMapping;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Builds the slots of a page from its content elements: each slot gets the
 * elements of its column in their order, as items with type, name, data and
 * slots of their own. Slots of items are fed from elements that name the
 * item as parent, or from related records.
 *
 * An element of a type with an include field is replaced by the elements
 * it refers to. Their ids, and the ids of everything nested in them, are
 * derived from the including element as well, so the same element can be
 * included on several pages. A cycle of includes is cut at its first
 * repetition.
 *
 * Elements that are hidden, outside their start and end time, restricted
 * to user groups, of a content type without mapping, or in a column no slot
 * is fed from are left out with everything nested in them, and counted by
 * reason.
 *
 * A page translation gets the elements of its page in its language, as TYPO3 selects them for
 * the fallback type of the site language: `strict` overlays the default elements with their
 * translations, drops the untranslated ones and keeps elements of the language without a default
 * one; `fallback` keeps the untranslated default elements as well; `free` takes the elements of
 * the language alone. Elements of all languages appear in every language. Children of
 * containers may name the default container or its translation as parent.
 */
final class ContentTreeBuilder
{
    public const CONTENT_TABLE = 'tt_content';
    public const LEFT_OUT_UNMAPPED = 'unmapped';
    public const LEFT_OUT_NO_SLOT = 'noSlot';
    public const LEFT_OUT_NOT_TRANSLATED = 'notTranslated';

    /** @var array<int, list<array<string, mixed>>> content elements by page uid */
    private array $elements = [];

    /** @var array<string, int> */
    private array $leftOut = [];

    /** @var array<string, array{table: string, record: array<string, mixed>}> referenced records by table and uid */
    private array $referenced = [];

    /** @var list<int> uids of the elements whose includes are being resolved */
    private array $including = [];

    private MappingConfiguration $mapping;
    private Site $site;
    private ?Target $target = null;
    private string $namespace;

    /** the language the elements are selected in; 0 for the default language */
    private int $language = 0;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly FortletIdGenerator $idGenerator,
        private readonly DataMapper $dataMapper,
        private readonly RecordVisibility $visibility,
        private readonly RelationResolver $relations,
        private readonly LanguageChain $languageChain,
    ) {}

    /**
     * @param array<string, mixed> $page the page record
     */
    public function build(array $page, TypeMapping $pageMapping, MappingConfiguration $mapping, Site $site, string $namespace, ?Target $target = null): ContentTree
    {
        $this->reset($mapping, $site, $namespace, $target);
        $this->language = LanguageChain::languageOf('pages', $page);

        $topLevel = array_values(array_filter(
            $this->elementsOn(LanguageChain::defaultUid('pages', $page)),
            fn(array $element): bool => !$this->hasParent($element),
        ));
        $columns = [];
        $slots = [];
        foreach ($pageMapping->slots as $name => $slot) {
            if ($slot->relation !== null) {
                $slots[$name] = $slot->independent ? $this->references('pages', $page, $slot) : $this->relatedItems('pages', $page, $slot);
                continue;
            }
            $columns[] = $slot->column;
            $slots[$name] = $this->items(array_values(array_filter(
                $topLevel,
                static fn(array $element): bool => Tca::int($element['colPos'] ?? null) === $slot->column,
            )));
        }
        foreach ($topLevel as $element) {
            if (!in_array(Tca::int($element['colPos'] ?? null), $columns, true)
                && $this->visibility->leftOutReason(self::CONTENT_TABLE, $element) === null
            ) {
                $this->count(self::LEFT_OUT_NO_SLOT);
            }
        }

        return new ContentTree($slots, $this->leftOut, array_values($this->referenced));
    }

    /**
     * The independent item of a record, by the same rules as embedded items: type, name, data
     * and the slots of its mapping, with the id derived from its own table and uid.
     *
     * @param array<string, mixed> $record
     * @return array{array<string, mixed>, array<string, int>} the item, and the related records left out by reason
     */
    public function record(string $table, array $record, TypeMapping $typeMapping, MappingConfiguration $mapping, Site $site, string $namespace, ?Target $target = null): array
    {
        $this->reset($mapping, $site, $namespace, $target);
        $this->language = LanguageChain::languageOf($table, $record);
        $item = $this->item($table, $record, (string)$typeMapping->type, $typeMapping->data, $typeMapping->slots);

        return [$item, $this->leftOut];
    }

    private function reset(MappingConfiguration $mapping, Site $site, string $namespace, ?Target $target): void
    {
        $this->target = $target;
        $this->elements = [];
        $this->leftOut = [];
        $this->including = [];
        $this->referenced = [];
        $this->mapping = $mapping;
        $this->site = $site;
        $this->namespace = $namespace;
        $this->language = 0;
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @return list<array<string, mixed>>
     */
    private function items(array $elements): array
    {
        $items = [];
        foreach ($elements as $element) {
            array_push($items, ...$this->itemsOf($element));
        }

        return $items;
    }

    /**
     * The item of an element, or the items of the elements it includes.
     *
     * @param array<string, mixed> $element
     * @return list<array<string, mixed>>
     */
    private function itemsOf(array $element): array
    {
        $reason = $this->visibility->leftOutReason(self::CONTENT_TABLE, $element);
        if ($reason !== null) {
            $this->count($reason);

            return [];
        }
        $contentType = $element['CType'] ?? '';
        $typeMapping = $this->mapping->forContentType(is_string($contentType) ? $contentType : '');
        if ($typeMapping === null) {
            $this->count(self::LEFT_OUT_UNMAPPED);

            return [];
        }
        if ($typeMapping->include !== null) {
            return $this->included($element, $typeMapping->include);
        }

        return [$this->item(self::CONTENT_TABLE, $element, (string)$typeMapping->type, $typeMapping->data, $typeMapping->slots)];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, \Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping> $data
     * @param array<string, SlotMapping> $slots
     * @return array<string, mixed>
     */
    private function item(string $table, array $record, string $type, array $data, array $slots): array
    {
        $item = ['id' => $this->id($table, Tca::int($record['uid'] ?? null)), 'type' => $type];
        $nameField = $table === self::CONTENT_TABLE ? 'header' : Tca::ctrlField($table, 'label');
        $name = $nameField !== null ? ($record[$nameField] ?? '') : '';
        if (is_scalar($name) && trim((string)$name) !== '') {
            $item['name'] = trim((string)$name);
        }
        $values = $this->dataMapper->map($table, $record, $data, $this->site, $this->target);
        if ($values !== []) {
            $item['data'] = $values;
        }
        $children = [];
        foreach ($slots as $name => $slot) {
            $children[$name] = match (true) {
                $slot->independent => $this->references($table, $record, $slot),
                $slot->relation !== null => $this->relatedItems($table, $record, $slot),
                default => $this->nested($record, $slot),
            };
        }
        if ($children !== []) {
            $item['slots'] = $children;
        }

        return $item;
    }

    /**
     * Content elements that name the holder as parent, optionally in one column.
     *
     * @param array<string, mixed> $holder
     * @return list<array<string, mixed>>
     */
    private function nested(array $holder, SlotMapping $slot): array
    {
        if ($slot->parentField === null) {
            return [];
        }
        // children of a translated holder may name its default version
        $uids = array_unique([Tca::int($holder['uid'] ?? null), LanguageChain::defaultUid(self::CONTENT_TABLE, $holder)]);

        return $this->items(array_values(array_filter(
            $this->elementsOn(Tca::int($holder['pid'] ?? null)),
            static fn(array $element): bool => in_array(Tca::int($element[$slot->parentField] ?? null), $uids, true)
                && ($slot->column === null || Tca::int($element['colPos'] ?? null) === $slot->column),
        )));
    }

    /**
     * Records related to the holder, each as an item of the slot's type.
     *
     * @param array<string, mixed> $holder
     * @return list<array<string, mixed>>
     */
    private function relatedItems(string $table, array $holder, SlotMapping $slot): array
    {
        $items = [];
        foreach ($this->relations->related($table, $holder, (string)$slot->relation) as $related) {
            $reason = $this->visibility->leftOutReason($related['table'], $related['record']);
            if ($reason !== null) {
                $this->count($reason);
                continue;
            }
            $related = $this->inLanguage($related);
            if ($related === null) {
                continue;
            }
            $items[] = $this->item($related['table'], $related['record'], (string)$slot->itemType, $slot->data, $slot->slots);
        }

        return $items;
    }

    /**
     * References to the independent items of the related records. Records of tables the mapping
     * has no records entry for are left out as unmapped. The ids are derived from the records
     * alone, also inside included elements: an independent item is the same wherever it appears.
     *
     * @param array<string, mixed> $holder
     * @return list<array{ref: string}>
     */
    private function references(string $table, array $holder, SlotMapping $slot): array
    {
        $references = [];
        foreach ($this->relations->related($table, $holder, (string)$slot->relation) as $related) {
            $reason = $this->visibility->leftOutReason($related['table'], $related['record']);
            if ($reason !== null) {
                $this->count($reason);
                continue;
            }
            if ($this->mapping->forTable($related['table']) === null) {
                $this->count(self::LEFT_OUT_UNMAPPED);
                continue;
            }
            $related = $this->inLanguage($related);
            if ($related === null) {
                continue;
            }
            $uid = Tca::int($related['record']['uid'] ?? null);
            $references[] = ['ref' => $this->idGenerator->forUid($this->namespace, $related['table'], $uid)];
            $this->referenced[$related['table'] . ':' . $uid] ??= $related;
        }

        return $references;
    }

    /**
     * The version of a related record in the language of the tree, following the fallbacks of
     * the site language; null, counted as not translated, if there is none. A translation is
     * its own record, with its own id.
     *
     * @param array{table: string, record: array<string, mixed>} $related
     * @return array{table: string, record: array<string, mixed>}|null
     */
    private function inLanguage(array $related): ?array
    {
        if ($this->language === 0 || LanguageChain::languageOf($related['table'], $related['record']) !== 0
            || Tca::ctrlField($related['table'], 'transOrigPointerField') === null
        ) {
            return $related;
        }
        $version = $this->languageChain->version($related['table'], $related['record'], $this->languageChain->of($this->site, $this->language));
        if ($version === null) {
            $this->count(self::LEFT_OUT_NOT_TRANSLATED);

            return null;
        }

        return ['table' => $related['table'], 'record' => $version];
    }

    /**
     * @param array<string, mixed> $element
     * @return list<array<string, mixed>>
     */
    private function included(array $element, string $field): array
    {
        $uid = Tca::int($element['uid'] ?? null);
        if (in_array($uid, $this->including, true)) {
            return [];
        }
        $this->including[] = $uid;
        $items = [];
        foreach ($this->relations->related(self::CONTENT_TABLE, $element, $field) as $related) {
            if ($related['table'] !== self::CONTENT_TABLE) {
                $this->count(self::LEFT_OUT_UNMAPPED);
                continue;
            }
            if (!in_array(Tca::int($related['record']['uid'] ?? null), $this->including, true)) {
                array_push($items, ...$this->itemsOf($related['record']));
            }
        }
        array_pop($this->including);

        return $items;
    }

    /**
     * The id of a record; inside included elements derived from the chain of including elements.
     */
    private function id(string $table, int $uid): string
    {
        if ($this->including === []) {
            return $this->idGenerator->forUid($this->namespace, $table, $uid);
        }
        $chain = array_map(static fn(int $including): string => self::CONTENT_TABLE . ':' . $including, $this->including);

        return $this->idGenerator->uuid5($this->namespace, implode('/', $chain) . '/' . $table . ':' . $uid);
    }

    /**
     * @param array<string, mixed> $element
     */
    private function hasParent(array $element): bool
    {
        foreach ($this->mapping->parentFields() as $field) {
            if (Tca::int($element[$field] ?? null) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Live content elements of a page in the language of the tree, in their order.
     *
     * @return list<array<string, mixed>>
     */
    private function elementsOn(int $pageUid): array
    {
        if (isset($this->elements[$pageUid])) {
            return $this->elements[$pageUid];
        }
        if ($this->language === 0) {
            return $this->elements[$pageUid] = $this->rowsOn($pageUid, [0, -1]);
        }
        $fallbackType = $this->fallbackType();
        if ($fallbackType === 'free') {
            return $this->elements[$pageUid] = $this->rowsOn($pageUid, [$this->language, -1]);
        }
        $translations = [];
        $elements = [];
        foreach ($this->rowsOn($pageUid, [0, -1, $this->language]) as $row) {
            $origin = Tca::int($row['l18n_parent'] ?? null);
            if (Tca::int($row['sys_language_uid'] ?? null) === $this->language && $origin > 0) {
                $translations[$origin] ??= $row;
                continue;
            }
            $elements[] = $row;
        }
        $selected = [];
        foreach ($elements as $row) {
            if (Tca::int($row['sys_language_uid'] ?? null) !== 0) {
                // elements of all languages, and elements of the language without a default one
                $selected[] = $row;
                continue;
            }
            $translation = $translations[Tca::int($row['uid'] ?? null)] ?? null;
            if ($translation !== null) {
                $selected[] = Tca::withExcludedFields(self::CONTENT_TABLE, $translation, $row);
            } elseif ($fallbackType !== 'strict') {
                $selected[] = $row;
            }
        }

        return $this->elements[$pageUid] = $selected;
    }

    /**
     * @param list<int> $languages
     * @return list<array<string, mixed>>
     */
    private function rowsOn(int $pageUid, array $languages): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::CONTENT_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();

        return $queryBuilder
            ->select('*')
            ->from(self::CONTENT_TABLE)
            ->where(
                $expr->eq('pid', $queryBuilder->createNamedParameter($pageUid, ParameterType::INTEGER)),
                $expr->eq('deleted', 0),
                $expr->eq('t3ver_wsid', 0),
                $expr->in('sys_language_uid', $queryBuilder->createNamedParameter($languages, ArrayParameterType::INTEGER)),
            )
            ->orderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * The fallback type of the tree's language: strict, fallback or free.
     */
    private function fallbackType(): string
    {
        try {
            return $this->site->getLanguageById($this->language)->getFallbackType();
        } catch (\InvalidArgumentException) {
            return 'strict';
        }
    }

    private function count(string $reason): void
    {
        $this->leftOut[$reason] = ($this->leftOut[$reason] ?? 0) + 1;
    }
}
