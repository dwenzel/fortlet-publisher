<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\Converter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\ReadsNoField;

/**
 * The identifier of the target the data is mapped for, to show that the target reaches converters.
 */
final readonly class TargetNameConverter implements Converter, ReadsNoField
{
    public function name(): string
    {
        return 'targetName';
    }

    public function validate(PropertyMapping $property, ConverterRegistry $converters): array
    {
        return [];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        return $context->target?->identifier;
    }
}
