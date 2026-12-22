<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;
use Dwenzel\FortletPublisher\Mapping\RecordVisibility;
use Dwenzel\FortletPublisher\Mapping\RelationResolver;
use Dwenzel\FortletPublisher\Mapping\Tca;

/**
 * The records a relation field refers to, as a list of objects in the order
 * of the relation. Option `data`: the properties of each object, in the same
 * form as the data of a type. Records that are not visible are left out.
 * For a holder in another language, each record is used in that language, following the
 * fallbacks of the site language; a record without a version in the language is left out.
 */
final class RecordsConverter extends OptionsConverter
{
    public function __construct(
        private readonly RelationResolver $relations,
        private readonly RecordVisibility $visibility,
        private readonly LanguageChain $languageChain,
    ) {}

    public function name(): string
    {
        return 'records';
    }

    protected function options(): array
    {
        return ['data'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $data = $property->option('data');

        return is_array($data) && $data !== [] ? [] : ['the option "data" lists the properties of each related record'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        $properties = array_filter(
            is_array($property->option('data')) ? $property->option('data') : [],
            static fn(mixed $mapping): bool => $mapping instanceof PropertyMapping,
        );
        if ($property->field === null || $properties === []) {
            return [];
        }
        /** @var array<string, PropertyMapping> $properties */
        $objects = [];
        $language = LanguageChain::languageOf($context->table, $context->record);
        foreach ($this->relations->related($context->table, $context->record, $property->field) as $related) {
            if ($this->visibility->leftOutReason($related['table'], $related['record']) !== null) {
                continue;
            }
            if ($language > 0 && LanguageChain::languageOf($related['table'], $related['record']) === 0
                && Tca::ctrlField($related['table'], 'transOrigPointerField') !== null
            ) {
                $version = $this->languageChain->version($related['table'], $related['record'], $this->languageChain->of($context->site, $language));
                if ($version === null) {
                    continue;
                }
                $related['record'] = $version;
            }
            $data = $context->mapData($related['table'], $related['record'], $properties);
            if ($data !== []) {
                $objects[] = $data;
            }
        }

        return $objects;
    }
}
