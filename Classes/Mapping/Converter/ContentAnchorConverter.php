<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;

/**
 * The anchor of a content element as TYPO3's content rendering names it: `c` and the uid of
 * the element in the default language, so that a translation keeps the anchor that links to
 * it use. No value for records of other tables.
 */
final class ContentAnchorConverter extends OptionsConverter implements ReadsNoField
{
    public function name(): string
    {
        return 'contentAnchor';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if ($context->table !== 'tt_content') {
            return null;
        }
        $uid = LanguageChain::defaultUid('tt_content', $context->record);

        return $uid > 0 ? 'c' . $uid : null;
    }
}
