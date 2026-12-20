<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\Converter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\ReadsNoField;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Maps the option "data" against the root page of the site, as an installation's converter
 * for a header shared by the pages of a section would.
 */
final readonly class RootPageConverter implements Converter, ReadsNoField
{
    public function name(): string
    {
        return 'rootPage';
    }

    public function validate(PropertyMapping $property, ConverterRegistry $converters): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): array
    {
        $root = BackendUtility::getRecord('pages', $context->site->getRootPageId());
        $data = $property->option('data');
        if (!is_array($root) || !is_array($data)) {
            return [];
        }
        /** @var array<string, PropertyMapping> $data */
        return $context->mapData('pages', $root, $data);
    }
}
