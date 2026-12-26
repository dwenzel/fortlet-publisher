<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;
use Dwenzel\FortletPublisher\Mapping\LinkResolver;

/**
 * The address of a page on the Fortlet site, in the language of the record, as links are
 * resolved:
 *
 * - `{ as: pagePath }`: the mapped page, or the page the record is on
 * - `{ as: pagePath, page: siteRoot }`: the site's root page
 * - `{ as: pagePath, setting: search.pageId }`: the page whose uid the site setting holds
 *
 * No value when the setting is not set or names no page.
 */
final class PagePathConverter extends OptionsConverter implements ReadsNoField
{
    public function __construct(
        private readonly LinkResolver $links,
    ) {}

    public function name(): string
    {
        return 'pagePath';
    }

    protected function options(): array
    {
        return ['page', 'setting'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $page = $property->option('page');
        $setting = $property->option('setting');
        if ($page !== null && $setting !== null) {
            return ['the converter "pagePath" has either the option "page" or "setting"'];
        }
        if ($page !== null && $page !== 'siteRoot') {
            return ['the option "page" is "siteRoot"'];
        }
        if ($setting !== null && (!is_string($setting) || $setting === '')) {
            return ['the option "setting" names a site setting that holds a page uid, such as search.pageId'];
        }

        return [];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $setting = $property->option('setting');
        $uid = match (true) {
            is_string($setting) => self::uid($context->site->getSettings()->get($setting)),
            $property->option('page') === 'siteRoot' => $context->site->getRootPageId(),
            $context->table === 'pages' => LanguageChain::defaultUid('pages', $context->record),
            default => self::uid($context->record['pid'] ?? null),
        };

        return $uid > 0
            ? $this->links->resolve('t3://page?uid=' . $uid, $context->site, $context->target, LanguageChain::languageOf($context->table, $context->record))
            : null;
    }

    private static function uid(mixed $value): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int)$value : 0;
    }
}
