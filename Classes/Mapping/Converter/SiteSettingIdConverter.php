<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\Exception\MissingArrayPathException;

/**
 * The Fortlet id of the record whose uid a site setting holds, for every record of the site,
 * for example the folder a list takes its pages from:
 * `{ as: siteSettingId, setting: events.storagePages, table: pages }`.
 *
 * A setting that holds a list gives its first entry. No value when the setting is not set or
 * the record would not be published; the rules of `id` apply.
 */
final class SiteSettingIdConverter extends RelatedIdsConverter implements ReadsNoField
{
    public function name(): string
    {
        return 'siteSettingId';
    }

    protected function options(): array
    {
        return [...parent::options(), 'setting'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = parent::validateOptions($property, $converters);
        $setting = $property->option('setting');
        if (!is_string($setting) || $setting === '') {
            $problems[] = 'the option "setting" names a site setting that holds a uid, such as events.storagePages';
        }
        if ($property->option('table') === null) {
            $problems[] = 'the option "table" names the table of the uid';
        }

        return $problems;
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $name = $property->option('setting');
        $setting = is_string($name) ? self::setting($context, $name) : null;
        if (is_array($setting)) {
            // the settings may hold the entries of a list out of their order
            ksort($setting);
            $setting = $setting === [] ? null : $setting[array_key_first($setting)];
        }
        if (!is_scalar($setting) || (string)$setting === '') {
            return null;
        }

        return $this->ids((string)$setting, $property, $context)[0] ?? null;
    }

    /**
     * The value of a setting; a list, which settings without a definition only hold flattened
     * by its entries, from the tree of all settings.
     */
    private static function setting(ConversionContext $context, string $name): mixed
    {
        $settings = $context->site->getSettings();
        $value = $settings->get($name);
        if ($value !== null) {
            return $value;
        }
        try {
            return ArrayUtility::getValueByPath($settings->getAll(), $name, '.');
        } catch (MissingArrayPathException) {
            return null;
        }
    }
}
