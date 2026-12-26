<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;
use Dwenzel\FortletPublisher\Mapping\LinkResolver;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;

/**
 * The address of a link field, resolved for the Fortlet site like the links
 * in rich text. With `part`, another part of the field: `target` its target,
 * `email` the address of an email link without `mailto:` and parameters,
 * `mailto` that address as a `mailto:` link. Class and title are not published.
 */
final class LinkConverter extends OptionsConverter
{
    private const PARTS = ['url', 'target', 'email', 'mailto'];

    public function __construct(
        private readonly LinkResolver $links,
        private readonly TypoLinkCodecService $codec,
    ) {}

    public function name(): string
    {
        return 'link';
    }

    protected function options(): array
    {
        return ['part'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $part = $property->option('part');

        return $part === null || in_array($part, self::PARTS, true) ? [] : ['the option "part" is one of: ' . implode(', ', self::PARTS)];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $parts = $this->codec->decode($value);

        return match ($property->option('part') ?? 'url') {
            'target' => $parts['target'] === '' || $parts['target'] === '-' ? null : $parts['target'],
            'email' => self::emailAddress($parts['url']),
            'mailto' => ($address = self::emailAddress($parts['url'])) === null ? null : 'mailto:' . $address,
            default => $this->links->resolve($parts['url'], $context->site, $context->target, LanguageChain::languageOf($context->table, $context->record)),
        };
    }

    private static function emailAddress(string $url): ?string
    {
        $address = explode('?', preg_replace('/^mailto:/i', '', trim($url)) ?? '', 2)[0];

        return filter_var($address, FILTER_VALIDATE_EMAIL) === false ? null : $address;
    }
}
