<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Computes the value of a data property from the value of a field.
 *
 * Implementations are found by their name, which the mapping file uses as
 * `as`. An installation adds a converter by implementing this interface in a
 * service with autoconfiguration. A converter with the name of a built-in one
 * replaces it.
 */
#[AutoconfigureTag(self::TAG)]
interface Converter
{
    public const TAG = 'fortlet.converter';

    public function name(): string;

    /**
     * Problems with the further keys of the property, each as a sentence.
     *
     * @return list<string>
     */
    public function validate(PropertyMapping $property, ConverterRegistry $converters): array;

    /**
     * Null, an empty string and an empty array mean "no value": the property is left out.
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): mixed;
}
