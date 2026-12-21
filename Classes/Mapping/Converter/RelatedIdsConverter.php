<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\RecordVisibility;
use Dwenzel\FortletPublisher\Mapping\RelationResolver;
use Dwenzel\FortletPublisher\Mapping\Tca;

/**
 * Base of `ids` and `id`: the Fortlet ids of the records a relation field refers to, in the
 * order of the relation. With the option `table`, the value is a comma-separated list of uids
 * of that table, as a FlexForm stores it. Records that would not be published are left out;
 * a translation gives the id of its record in the default language; each id appears once.
 */
abstract class RelatedIdsConverter extends OptionsConverter
{
    private const TABLE_NAME = '/^[A-Za-z0-9_]+$/';

    /** @var array<string, ?string> id namespaces by site identifier */
    private array $namespaces = [];

    public function __construct(
        private readonly RelationResolver $relations,
        private readonly RecordVisibility $visibility,
        private readonly FortletIdGenerator $idGenerator,
        private readonly TargetRegistry $targetRegistry,
    ) {}

    protected function options(): array
    {
        return ['table'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $table = $property->option('table');
        if ($table !== null && (!is_string($table) || preg_match(self::TABLE_NAME, $table) !== 1)) {
            return ['the option "table" names the table of the uids'];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    protected function ids(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        $namespace = $this->namespace($context);
        if ($namespace === null) {
            return [];
        }
        $ids = [];
        foreach ($this->records($value, $property, $context) as ['table' => $table, 'record' => $record]) {
            if ($this->visibility->leftOutReason($table, $record) !== null) {
                continue;
            }
            $id = $this->idGenerator->forUid($namespace, $table, self::defaultLanguageUid($table, $record));
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    /**
     * @return list<array{table: string, record: array<string, mixed>}>
     */
    private function records(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        $table = $property->option('table');
        if (is_string($table)) {
            $uids = [];
            foreach (is_array($value) ? $value : explode(',', is_scalar($value) ? (string)$value : '') as $part) {
                // multi-table group fields store "table_uid"
                $part = trim(is_scalar($part) ? (string)$part : '');
                if (str_starts_with($part, $table . '_')) {
                    $part = substr($part, strlen($table) + 1);
                }
                if (ctype_digit($part)) {
                    $uids[] = (int)$part;
                }
            }

            return array_map(
                static fn(array $record): array => ['table' => $table, 'record' => $record],
                $this->relations->records($table, $uids),
            );
        }
        if ($property->field === null) {
            return [];
        }

        return $this->relations->related($context->table, $context->record, $property->field, true);
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function defaultLanguageUid(string $table, array $record): int
    {
        $versionOf = Tca::int($record['t3ver_oid'] ?? null);
        $uid = $versionOf > 0 ? $versionOf : Tca::int($record['uid'] ?? null);
        $language = Tca::ctrlField($table, 'languageField');
        $parent = Tca::ctrlField($table, 'transOrigPointerField');
        if ($language !== null && $parent !== null && Tca::int($record[$language] ?? null) > 0 && Tca::int($record[$parent] ?? null) > 0) {
            return Tca::int($record[$parent]);
        }

        return $uid;
    }

    private function namespace(ConversionContext $context): ?string
    {
        $site = $context->site->getIdentifier();
        if (!array_key_exists($site, $this->namespaces)) {
            $this->namespaces[$site] = $this->targetRegistry->forSite($context->site)->idNamespace;
        }

        return $this->namespaces[$site];
    }
}
