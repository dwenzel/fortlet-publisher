<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;
use Dwenzel\FortletPublisher\Mapping\LinkResolver;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;

/**
 * The address of a link field, resolved for the Fortlet site like the links
 * in rich text. Target, class and title of the field are not published.
 */
final class LinkConverter extends OptionsConverter
{
    public function __construct(
        private readonly LinkResolver $links,
        private readonly TypoLinkCodecService $codec,
    ) {}

    public function name(): string
    {
        return 'link';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        return $this->links->resolve($this->codec->decode($value)['url'], $context->site, $context->target, LanguageChain::languageOf($context->table, $context->record));
    }
}
