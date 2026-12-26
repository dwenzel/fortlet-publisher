<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Tca;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DefaultRestrictionContainer;

/**
 * The links of a section menu to the content elements of its page, as TYPO3's section menu
 * selects them: the elements of the page shown in section menus that are not section menus
 * themselves, in their order, each as `{url: '#c123', label}`. A translation lists the elements
 * translated into its language, with their titles, and the elements of all languages.
 *
 * - `titleFields`: the fields whose first filled value is the label; `[header]` by default
 * - `excludeField`: a field that is not 0 for elements to leave out, such as the parent field
 *   of a container extension
 */
final class SectionMenuConverter extends OptionsConverter implements ReadsNoField
{
    private const DEFAULT_TITLE_FIELDS = ['header'];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function name(): string
    {
        return 'sectionMenu';
    }

    protected function options(): array
    {
        return ['titleFields', 'excludeField'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $titleFields = $property->option('titleFields');
        if ($titleFields !== null && (!is_array($titleFields) || !array_is_list($titleFields) || $titleFields === []
            || array_filter($titleFields, static fn(mixed $field): bool => !is_string($field) || $field === '') !== [])) {
            $problems[] = 'the option "titleFields" lists field names';
        }
        $excludeField = $property->option('excludeField');
        if ($excludeField !== null && (!is_string($excludeField) || $excludeField === '')) {
            $problems[] = 'the option "excludeField" names a field';
        }
        // the fields are part of a query: they must be fields of the table, where its TCA is known
        if ($problems === [] && Tca::exists('tt_content')) {
            $columns = Tca::columns('tt_content');
            foreach ([...self::titleFields($property), ...(is_string($excludeField) ? [$excludeField] : [])] as $field) {
                if (!isset($columns[$field])) {
                    $problems[] = sprintf('the table tt_content has no field "%s"', $field);
                }
            }
        }

        return $problems;
    }

    /**
     * @return list<array{url: string, label: string}>|null
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?array
    {
        $page = Tca::int($context->record['pid'] ?? null);
        if ($context->table !== 'tt_content' || $page <= 0) {
            return null;
        }
        $titleFields = self::titleFields($property);
        $excludeField = $property->option('excludeField');
        $elements = $this->elements($page, $titleFields, is_string($excludeField) ? $excludeField : null);
        $language = Tca::int($context->record['sys_language_uid'] ?? null);
        if ($language > 0) {
            $elements = $this->translated($elements, $language, $titleFields);
        }
        $links = [];
        foreach ($elements as $uid => $row) {
            if (Tca::int($row['sectionIndex'] ?? null) !== 1) {
                continue;
            }
            $links[] = ['url' => '#c' . $uid, 'label' => self::title($row, $titleFields)];
        }

        return $links === [] ? null : $links;
    }

    /**
     * @return list<string>
     */
    private static function titleFields(PropertyMapping $property): array
    {
        $fields = $property->option('titleFields');

        return is_array($fields) ? array_values(array_filter($fields, 'is_string')) : self::DEFAULT_TITLE_FIELDS;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $titleFields
     */
    private static function title(array $row, array $titleFields): string
    {
        foreach ($titleFields as $field) {
            $title = $row[$field] ?? null;
            if (is_scalar($title) && trim((string)$title) !== '') {
                return (string)$title;
            }
        }

        return '';
    }

    /**
     * The page's elements in the default language and for all languages, by uid, in order.
     *
     * @param list<string> $titleFields
     * @return array<int, array<string, mixed>>
     */
    private function elements(int $page, array $titleFields, ?string $excludeField): array
    {
        $queryBuilder = $this->queryBuilder();
        $queryBuilder
            ->select('uid', 'sys_language_uid', 'sectionIndex', ...$titleFields)
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($page, ParameterType::INTEGER)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter([0, -1], ArrayParameterType::INTEGER)),
                $queryBuilder->expr()->neq('CType', $queryBuilder->createNamedParameter('menu_section')),
            )
            ->orderBy('sorting');
        if ($excludeField !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($excludeField, $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)));
        }
        $elements = [];
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $row) {
            $elements[Tca::int($row['uid'] ?? null)] = $row;
        }

        return $elements;
    }

    /**
     * The elements with a translation in the language, with its values; elements for all
     * languages stay as they are.
     *
     * @param array<int, array<string, mixed>> $elements
     * @param list<string> $titleFields
     * @return array<int, array<string, mixed>>
     */
    private function translated(array $elements, int $language, array $titleFields): array
    {
        if ($elements === []) {
            return [];
        }
        $queryBuilder = $this->queryBuilder();
        $rows = $queryBuilder
            ->select('l18n_parent', 'sectionIndex', ...$titleFields)
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->in('l18n_parent', $queryBuilder->createNamedParameter(array_keys($elements), ArrayParameterType::INTEGER)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($language, ParameterType::INTEGER)),
            )
            ->executeQuery()
            ->fetchAllAssociative();
        $translations = [];
        foreach ($rows as $row) {
            $translations[Tca::int($row['l18n_parent'] ?? null)] = $row;
        }
        $result = [];
        foreach ($elements as $uid => $row) {
            if (Tca::int($row['sys_language_uid'] ?? null) === -1) {
                $result[$uid] = $row;
            } elseif (isset($translations[$uid])) {
                $result[$uid] = $translations[$uid] + $row;
            }
        }

        return $result;
    }

    private function queryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->setRestrictions(new DefaultRestrictionContainer());

        return $queryBuilder;
    }
}
