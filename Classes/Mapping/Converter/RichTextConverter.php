<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;
use Dwenzel\FortletPublisher\Mapping\LinkResolver;

/**
 * Rich text as markup. The address of every link is resolved for the
 * Fortlet site; a link that cannot be resolved is removed and its text kept.
 */
final class RichTextConverter extends OptionsConverter
{
    public function __construct(
        private readonly LinkResolver $links,
    ) {}

    public function name(): string
    {
        return 'richtext';
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        if (stripos($value, '<a') === false) {
            return $value;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="fortlet-richtext">' . $value . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $document->getElementById('fortlet-richtext') : null;
        if ($root === null) {
            return $value;
        }
        foreach (iterator_to_array($document->getElementsByTagName('a')) as $anchor) {
            if (!$anchor->hasAttribute('href')) {
                continue;
            }
            $href = $this->links->resolve($anchor->getAttribute('href'), $context->site, $context->target, LanguageChain::languageOf($context->table, $context->record));
            if ($href !== null) {
                $anchor->setAttribute('href', $href);
                continue;
            }
            while ($anchor->firstChild !== null) {
                $anchor->parentNode?->insertBefore($anchor->firstChild, $anchor);
            }
            $anchor->parentNode?->removeChild($anchor);
        }
        $markup = '';
        foreach ($root->childNodes as $child) {
            $markup .= (string)$document->saveHTML($child);
        }

        return $markup;
    }
}
