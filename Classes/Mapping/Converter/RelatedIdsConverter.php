<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;
use Dwenzel\FortletPublisher\Mapping\PageChain;
use Dwenzel\FortletPublisher\Mapping\PageChainReader;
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
 *
 * A folder or spacer gives the id of the nearest page above it that is not a folder or spacer,
 * the page its subpages belong to on the Fortlet site, as for the parent of lifted pages.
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
        private readonly LanguageChain $languageChain,
        private readonly PageChainReader $chainReader,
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
        $languages = $property->option('translated') === true
            ? $this->languageChain->of($context->site, LanguageChain::languageOf($context->table, $context->record))
            : [0];
        $ids = [];
        foreach ($this->records($value, $property, $context) as ['table' => $table, 'record' => $record]) {
            if ($table === 'pages' && in_array(Tca::int($record['doktype'] ?? null), PageChain::SKIPPED_TYPES, true)) {
                $record = $this->pageAbove(self::defaultLanguageUid($table, $record), $context);
                if ($record === null) {
                    continue;
                }
            }
            if ($this->visibility->leftOutReason($table, $record) !== null) {
                continue;
            }
            $uid = $this->languageChain->uidIn($table, self::defaultLanguageUid($table, $record), $languages);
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
     * The record of the nearest page above a folder or spacer that is not one; null when there
     * is none in the site.
     *
     * @return array<string, mixed>|null
     */
    private function pageAbove(int $uid, ConversionContext $context): ?array
    {
        $parent = $this->chainReader->read($uid, $context->site->getRootPageId())?->parent();

        return $parent === null ? null : ($this->relations->records('pages', [$parent->uid])[0] ?? null);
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
