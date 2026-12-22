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
 *
 * With `translated: true`, a record mapped in another language gets the ids of the related
 * records in that language: their translations, or, following the fallbacks of the site
 * language, their versions in a fallback language; in a strict language, records without a
 * translation are left out.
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
        return ['table', 'translated'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $table = $property->option('table');
        $problems = [];
        if ($table !== null && (!is_string($table) || preg_match(self::TABLE_NAME, $table) !== 1)) {
            $problems[] = 'the option "table" names the table of the uids';
        }
        $translated = $property->option('translated');
        if ($translated !== null && !is_bool($translated)) {
            $problems[] = 'the option "translated" is true or false';
        }

        return $problems;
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
        $languages = $property->option('translated') === true ? $this->languages($context) : [0];
        $ids = [];
        foreach ($this->records($value, $property, $context) as ['table' => $table, 'record' => $record]) {
            if ($this->visibility->leftOutReason($table, $record) !== null) {
                continue;
            }
            $uid = $this->uidIn($table, self::defaultLanguageUid($table, $record), $languages);
            if ($uid === null) {
                continue;
            }
            $id = $this->idGenerator->forUid($namespace, $table, $uid);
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
     * The languages to look for a related record in, in order: the language of the mapped record
     * and, unless its site language is strict, its fallbacks. The default language is 0.
     *
     * @return list<int>
     */
    private function languages(ConversionContext $context): array
    {
        $field = Tca::ctrlField($context->table, 'languageField');
        $language = $field !== null ? Tca::int($context->record[$field] ?? null) : 0;
        if ($language <= 0) {
            return [0];
        }
        try {
            $siteLanguage = $context->site->getLanguageById($language);
        } catch (\InvalidArgumentException) {
            return [$language];
        }
        if ($siteLanguage->getFallbackType() === 'strict') {
            return [$language];
        }

        return array_values(array_unique([$language, ...array_map('intval', $siteLanguage->getFallbackLanguageIds())]));
    }

    /**
     * The uid of the first version of a record in the given languages that would be published.
     *
     * @param list<int> $languages
     */
    private function uidIn(string $table, int $defaultUid, array $languages): ?int
    {
        foreach ($languages as $language) {
            if ($language <= 0) {
                return $defaultUid;
            }
            $translation = $this->relations->translation($table, $defaultUid, $language);
            if ($translation !== null && $this->visibility->leftOutReason($table, $translation) === null) {
                return Tca::int($translation['uid'] ?? null);
            }
        }

        return null;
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
