<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\SlotMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\TypeMapping;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Builds the slots of a page from its content elements: each slot gets the
 * elements of its column in their order, as items with type, name, data and
 * slots of their own.
 *
 * Elements that are hidden, outside their start and end time, restricted
 * to user groups, of a content type without mapping, or in a column no slot
 * is fed from are left out with everything nested in them, and counted by
 * reason.
 */
final class ContentTreeBuilder
{
    public const CONTENT_TABLE = 'tt_content';
    public const LEFT_OUT_HIDDEN = 'hidden';
    public const LEFT_OUT_SCHEDULED = 'scheduled';
    public const LEFT_OUT_RESTRICTED = 'restricted';
    public const LEFT_OUT_UNMAPPED = 'unmapped';
    public const LEFT_OUT_NO_SLOT = 'noSlot';

    /** @var array<int, list<array<string, mixed>>> content elements by page uid */
    private array $elements = [];

    /** @var array<string, int> */
    private array $leftOut = [];

    private MappingConfiguration $mapping;
    private Site $site;
    private string $namespace;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly FortletIdGenerator $idGenerator,
        private readonly DataMapper $dataMapper,
        private readonly Context $context,
    ) {}

    public function build(int $pageUid, TypeMapping $pageMapping, MappingConfiguration $mapping, Site $site, string $namespace): ContentTree
    {
        $this->elements = [];
        $this->leftOut = [];
        $this->mapping = $mapping;
        $this->site = $site;
        $this->namespace = $namespace;

        $topLevel = array_values(array_filter(
            $this->elementsOn($pageUid),
            fn(array $element): bool => !$this->hasParent($element),
        ));
        $columns = [];
        $slots = [];
        foreach ($pageMapping->slots as $name => $slot) {
            if ($slot->column === null) {
                continue;
            }
            $columns[] = $slot->column;
            $slots[$name] = $this->items(array_values(array_filter(
                $topLevel,
                static fn(array $element): bool => self::int($element['colPos'] ?? null) === $slot->column,
            )));
        }
        foreach ($topLevel as $element) {
            if (!in_array(self::int($element['colPos'] ?? null), $columns, true) && $this->leftOutReason(self::CONTENT_TABLE, $element) === null) {
                $this->count(self::LEFT_OUT_NO_SLOT);
            }
        }

        return new ContentTree($slots, $this->leftOut);
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @return list<array<string, mixed>>
     */
    private function items(array $elements): array
    {
        $items = [];
        foreach ($elements as $element) {
            $item = $this->item($element);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $element
     * @return array<string, mixed>|null
     */
    private function item(array $element): ?array
    {
        $reason = $this->leftOutReason(self::CONTENT_TABLE, $element);
        if ($reason !== null) {
            $this->count($reason);

            return null;
        }
        $contentType = $element['CType'] ?? '';
        $typeMapping = $this->mapping->forContentType(is_string($contentType) ? $contentType : '');
        if ($typeMapping === null || $typeMapping->type === null) {
            $this->count(self::LEFT_OUT_UNMAPPED);

            return null;
        }
        $uid = self::int($element['uid'] ?? null);
        $item = [
            'id' => $this->idGenerator->forUid($this->namespace, self::CONTENT_TABLE, $uid),
            'type' => $typeMapping->type,
        ];
        $name = $element['header'] ?? '';
        if (is_string($name) && trim($name) !== '') {
            $item['name'] = trim($name);
        }
        $data = $this->dataMapper->map(self::CONTENT_TABLE, $element, $typeMapping->data, $this->site);
        if ($data !== []) {
            $item['data'] = $data;
        }
        $slots = [];
        foreach ($typeMapping->slots as $name => $slot) {
            $slots[$name] = $this->nested($element, $slot);
        }
        if ($slots !== []) {
            $item['slots'] = $slots;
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
        $uid = self::int($holder['uid'] ?? null);

        return $this->items(array_values(array_filter(
            $this->elementsOn(self::int($holder['pid'] ?? null)),
            static fn(array $element): bool => self::int($element[$slot->parentField] ?? null) === $uid
                && ($slot->column === null || self::int($element['colPos'] ?? null) === $slot->column),
        )));
    }

    /**
     * @param array<string, mixed> $element
     */
    private function hasParent(array $element): bool
    {
        foreach ($this->mapping->parentFields() as $field) {
            if (self::int($element[$field] ?? null) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why a record is not published, by the enable fields its table defines.
     *
     * @param array<string, mixed> $record
     */
    public function leftOutReason(string $table, array $record): ?string
    {
        $enableColumns = self::enableColumns($table);
        $field = static fn(string $key): ?string => is_string($enableColumns[$key] ?? null) ? $enableColumns[$key] : null;

        $disabled = $field('disabled');
        if ($disabled !== null && self::int($record[$disabled] ?? null) !== 0) {
            return self::LEFT_OUT_HIDDEN;
        }
        $now = self::int($this->context->getPropertyFromAspect('date', 'timestamp'));
        $start = $field('starttime');
        if ($start !== null && self::int($record[$start] ?? null) > $now) {
            return self::LEFT_OUT_SCHEDULED;
        }
        $end = $field('endtime');
        $endTime = $end !== null ? self::int($record[$end] ?? null) : 0;
        if ($endTime > 0 && $endTime <= $now) {
            return self::LEFT_OUT_SCHEDULED;
        }
        $groups = $field('fe_group');
        if ($groups !== null) {
            $value = $record[$groups] ?? '';
            $list = array_filter(
                array_map('trim', explode(',', is_scalar($value) ? (string)$value : '')),
                // 0: no restriction; -1: shown to visitors who are not logged in
                static fn(string $group): bool => $group !== '' && $group !== '0' && $group !== '-1',
            );
            if ($list !== []) {
                return self::LEFT_OUT_RESTRICTED;
            }
        }

        return null;
    }

    /**
     * Live content elements of a page in the default language or all languages, in their order.
     *
     * @return list<array<string, mixed>>
     */
    private function elementsOn(int $pageUid): array
    {
        if (isset($this->elements[$pageUid])) {
            return $this->elements[$pageUid];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::CONTENT_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();
        $rows = $queryBuilder
            ->select('*')
            ->from(self::CONTENT_TABLE)
            ->where(
                $expr->eq('pid', $queryBuilder->createNamedParameter($pageUid, ParameterType::INTEGER)),
                $expr->eq('deleted', 0),
                $expr->eq('t3ver_wsid', 0),
                $expr->in('sys_language_uid', $queryBuilder->createNamedParameter([0, -1], ArrayParameterType::INTEGER)),
            )
            ->orderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return $this->elements[$pageUid] = $rows;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function enableColumns(string $table): array
    {
        $tca = $GLOBALS['TCA'] ?? null;
        $ctrl = is_array($tca) && is_array($tca[$table] ?? null) ? ($tca[$table]['ctrl'] ?? null) : null;
        $enableColumns = is_array($ctrl) ? ($ctrl['enablecolumns'] ?? null) : null;

        return is_array($enableColumns) ? $enableColumns : [];
    }

    private function count(string $reason): void
    {
        $this->leftOut[$reason] = ($this->leftOut[$reason] ?? 0) + 1;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }
}
