<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Tca;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The site language of the record a value is converted for, for values formatted in its language.
 *
 * The language comes from the language field of the record's table. Records of all languages (-1),
 * of the default language, of a table without a language field or of a language the site does not
 * have use the site's default language.
 */
final class RecordLanguage
{
    public static function of(ConversionContext $context): SiteLanguage
    {
        $field = Tca::ctrlField($context->table, 'languageField');
        $id = $field !== null ? Tca::int($context->record[$field] ?? null) : 0;
        if ($id > 0) {
            foreach ($context->site->getAllLanguages() as $language) {
                if ($language->getLanguageId() === $id) {
                    return $language;
                }
            }
        }

        return $context->site->getDefaultLanguage();
    }

    /**
     * The ICU locale of the record's language, for example `de_DE`.
     */
    public static function locale(ConversionContext $context): string
    {
        $locale = self::of($context)->getLocale();
        $country = $locale->getCountryCode();

        return $locale->getLanguageCode() . ($country !== null && $country !== '' ? '_' . strtoupper($country) : '');
    }

    /**
     * The language code of the record's language, for example `de`.
     */
    public static function code(ConversionContext $context): string
    {
        return self::of($context)->getLocale()->getLanguageCode();
    }
}
