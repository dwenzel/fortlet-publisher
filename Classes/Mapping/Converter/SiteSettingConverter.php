<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\LanguageChain;

/**
 * A value from the site settings, by a dotted path: `{ as: siteSetting, setting: footer.folder }`.
 * A site setting applies to the whole site, so the value is computed for the site's root
 * page only; every other record has no value.
 */
final class SiteSettingConverter extends OptionsConverter implements ReadsNoField
{
    public function name(): string
    {
        return 'siteSetting';
    }

    protected function options(): array
    {
        return ['setting'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $setting = $property->option('setting');

        return is_string($setting) && $setting !== '' ? [] : ['the option "setting" names a site setting, such as footer.folder'];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): mixed
    {
        $setting = $property->option('setting');
        // the root page in any language: a translation names its default page in l10n_parent
        if ($context->table !== 'pages' || !is_string($setting) || LanguageChain::defaultUid('pages', $context->record) !== $context->site->getRootPageId()) {
            return null;
        }

        return $context->site->getSettings()->get($setting);
    }
}
