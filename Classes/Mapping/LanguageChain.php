<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The languages a record in a site language is looked up in, and the version of a record in
 * them, as TYPO3 does for the fallback type of the site language: in a `strict` language only
 * the language itself, otherwise the language and then its fallbacks. The default language is 0.
 */
final readonly class LanguageChain
{
    public function __construct(
        private RelationResolver $relations,
        private RecordVisibility $visibility,
    ) {}

    /**
     * @return list<int>
     */
    public function of(Site $site, int $language): array
    {
        if ($language <= 0) {
            return [0];
        }
        try {
            $siteLanguage = $site->getLanguageById($language);
        } catch (\InvalidArgumentException) {
            return [$language];
        }
        if ($siteLanguage->getFallbackType() === 'strict') {
            return [$language];
        }

        return array_values(array_unique([$language, ...array_map('intval', $siteLanguage->getFallbackLanguageIds())]));
    }

    /**
     * The language of a record; 0 for tables without languages and for records in all languages.
     *
     * @param array<string, mixed> $record
     */
    public static function languageOf(string $table, array $record): int
    {
        $field = Tca::ctrlField($table, 'languageField');

        return $field !== null ? max(0, Tca::int($record[$field] ?? null)) : 0;
    }

    /**
     * The uid of the record in the default language: the record itself, or the one a
     * translation points to.
     *
     * @param array<string, mixed> $record
     */
    public static function defaultUid(string $table, array $record): int
    {
        $parentField = Tca::ctrlField($table, 'transOrigPointerField');
        $parent = $parentField !== null ? Tca::int($record[$parentField] ?? null) : 0;

        return $parent > 0 ? $parent : Tca::int($record['uid'] ?? null);
    }

    /**
     * The uid of the first version of a record in the given languages that would be published:
     * the default record itself for the default language, which the caller has checked.
     *
     * @param list<int> $languages
     */
    public function uidIn(string $table, int $defaultUid, array $languages): ?int
    {
        foreach ($languages as $language) {
            if ($language <= 0) {
                return $defaultUid;
            }
            $translation = $this->relations->translation($table, $defaultUid, $language);
            if ($translation !== null && $this->visibility->leftOutReason($table, $translation) === null) {
                return Tca::int($translation['uid'] ?? null);
            }
        }

        return null;
    }

    /**
     * The first version of a default-language record in the given languages that would be
     * published, with the fields TYPO3 does not translate taken from the default record; null if
     * there is none.
     *
     * @param array<string, mixed> $default
     * @param list<int> $languages
     * @return array<string, mixed>|null
     */
    public function version(string $table, array $default, array $languages): ?array
    {
        foreach ($languages as $language) {
            if ($language <= 0) {
                return $this->visibility->leftOutReason($table, $default) === null ? $default : null;
            }
            $translation = $this->relations->translation($table, Tca::int($default['uid'] ?? null), $language);
            if ($translation !== null && $this->visibility->leftOutReason($table, $translation) === null) {
                return Tca::withExcludedFields($table, $translation, $default);
            }
        }

        return null;
    }
}
