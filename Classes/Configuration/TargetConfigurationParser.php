<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Configuration;

/**
 * Reads and validates the keys `fortletIdNamespace` and `fortletTargets`
 * of a site configuration.
 *
 * Example:
 *
 *     fortletIdNamespace: 3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10
 *     fortletTargets:
 *       - identifier: preview
 *         label: Preview
 *         baseUrl: 'https://preview.example.org'
 *         apiKey: '%env(FORTLET_PREVIEW_KEY)%'
 */
final class TargetConfigurationParser
{
    public const TARGETS_KEY = 'fortletTargets';
    public const NAMESPACE_KEY = 'fortletIdNamespace';
    public const LANGUAGES_KEY = 'fortletLanguages';
    public const LANGUAGES_PER_TARGET = 'perTarget';
    public const LANGUAGES_ALL = 'all';

    private const IDENTIFIER_PATTERN = '/^[a-z0-9_-]+$/';
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    private const UNRESOLVED_ENV_PATTERN = '/%env\([^)]*\)%/';

    /**
     * @param array<array-key, mixed> $siteConfiguration
     */
    public function parse(string $siteIdentifier, array $siteConfiguration): SiteTargets
    {
        $entries = $siteConfiguration[self::TARGETS_KEY] ?? [];
        $namespace = $this->namespace($siteConfiguration[self::NAMESPACE_KEY] ?? null);

        if ($entries === []) {
            return new SiteTargets($siteIdentifier, $namespace, [], []);
        }

        if (!is_array($entries) || !array_is_list($entries)) {
            return new SiteTargets($siteIdentifier, $namespace, [], [
                new TargetConfigurationError($siteIdentifier, null, sprintf('"%s" must be a list of targets', self::TARGETS_KEY)),
            ]);
        }

        $errors = [];
        $mode = $siteConfiguration[self::LANGUAGES_KEY] ?? self::LANGUAGES_PER_TARGET;
        if (!in_array($mode, [self::LANGUAGES_PER_TARGET, self::LANGUAGES_ALL], true)) {
            $errors[] = new TargetConfigurationError(
                $siteIdentifier,
                null,
                sprintf('"%s" is "%s" or "%s"; only the default language is published', self::LANGUAGES_KEY, self::LANGUAGES_PER_TARGET, self::LANGUAGES_ALL),
            );
            $mode = null;
        }
        $siteLanguages = self::siteLanguages($siteConfiguration);
        $candidates = [];
        foreach ($entries as $position => $entry) {
            $result = $this->target($siteIdentifier, $position, $entry, $mode, $siteLanguages, self::baseHasHost($siteConfiguration));
            if ($result instanceof TargetConfigurationError) {
                $errors[] = $result;
            } else {
                $candidates[] = $result;
            }
        }

        $targets = [];
        $counts = array_count_values(array_map(static fn(Target $target): string => $target->identifier, $candidates));
        foreach ($candidates as $target) {
            if ($counts[$target->identifier] > 1) {
                continue;
            }
            $targets[] = $target;
        }
        foreach ($counts as $identifier => $count) {
            if ($count > 1) {
                $errors[] = new TargetConfigurationError($siteIdentifier, (string)$identifier, 'the identifier is used by more than one target');
            }
        }

        if ($namespace === null) {
            $raw = $siteConfiguration[self::NAMESPACE_KEY] ?? null;
            $errors[] = new TargetConfigurationError(
                $siteIdentifier,
                null,
                $raw === null || $raw === ''
                    ? sprintf('"%s" is missing; no target of this site can be used', self::NAMESPACE_KEY)
                    : sprintf('"%s" is not a valid UUID; no target of this site can be used', self::NAMESPACE_KEY),
            );
            $targets = [];
        }

        return new SiteTargets($siteIdentifier, $namespace, $targets, $errors);
    }

    private function namespace(mixed $value): ?string
    {
        if (!is_string($value) || preg_match(self::UUID_PATTERN, $value) !== 1) {
            return null;
        }

        return strtolower($value);
    }

    /**
     * Ids of the enabled languages of the site, the default language first.
     *
     * @param array<array-key, mixed> $siteConfiguration
     * @return list<int>
     */
    private static function siteLanguages(array $siteConfiguration): array
    {
        $ids = [0];
        foreach (is_array($siteConfiguration['languages'] ?? null) ? $siteConfiguration['languages'] : [] as $language) {
            if (!is_array($language) || !is_numeric($language['languageId'] ?? null) || ($language['enabled'] ?? true) === false) {
                continue;
            }
            $ids[] = (int)$language['languageId'];
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param list<int> $siteLanguages
     * @return list<int>|TargetConfigurationError
     */
    private function languages(string $siteIdentifier, string $identifier, mixed $listed, ?string $mode, array $siteLanguages): array|TargetConfigurationError
    {
        if ($mode === self::LANGUAGES_ALL) {
            return $listed === null
                ? $siteLanguages
                : new TargetConfigurationError($siteIdentifier, $identifier, sprintf('"languages" is not used with "%s: %s"', self::LANGUAGES_KEY, self::LANGUAGES_ALL));
        }
        if ($listed === null || $mode === null) {
            return [0];
        }
        if (!is_array($listed) || !array_is_list($listed) || array_filter($listed, 'is_int') !== $listed) {
            return new TargetConfigurationError($siteIdentifier, $identifier, '"languages" lists ids of site languages');
        }
        $unknown = array_diff($listed, $siteLanguages);
        if ($unknown !== []) {
            return new TargetConfigurationError($siteIdentifier, $identifier, sprintf('the site has no language %s', implode(', ', $unknown)));
        }

        return array_values(array_intersect($siteLanguages, [0, ...$listed]));
    }

    /**
     * @param list<int> $siteLanguages
     */
    private function target(string $siteIdentifier, int $position, mixed $entry, ?string $mode, array $siteLanguages, bool $baseHasHost): Target|TargetConfigurationError
    {
        if (!is_array($entry)) {
            return new TargetConfigurationError($siteIdentifier, null, sprintf('entry %d is not a target definition', $position + 1));
        }

        $identifier = $entry['identifier'] ?? null;
        if (!is_string($identifier) || $identifier === '') {
            return new TargetConfigurationError($siteIdentifier, null, sprintf('entry %d has no identifier', $position + 1));
        }
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            return new TargetConfigurationError(
                $siteIdentifier,
                $identifier,
                'the identifier may only contain lowercase letters, digits, "-" and "_"',
            );
        }

        $baseUrl = $entry['baseUrl'] ?? null;
        if (!is_string($baseUrl) || !$this->isAbsoluteHttpUrl($baseUrl)) {
            return new TargetConfigurationError($siteIdentifier, $identifier, 'the base URL is not an absolute http or https URL');
        }

        $apiKey = $entry['apiKey'] ?? null;
        if (!is_string($apiKey) || trim($apiKey) === '' || preg_match(self::UNRESOLVED_ENV_PATTERN, $apiKey) === 1) {
            return new TargetConfigurationError($siteIdentifier, $identifier, 'the API key is empty');
        }

        $fileBaseUrl = $entry['fileBaseUrl'] ?? null;
        if ($fileBaseUrl !== null && (!is_string($fileBaseUrl) || !$this->isAbsoluteHttpUrl($fileBaseUrl))) {
            return new TargetConfigurationError(
                $siteIdentifier,
                $identifier,
                is_string($fileBaseUrl)
                    ? sprintf('the base address for files "%s" is not an absolute http or https URL', $fileBaseUrl)
                    : 'the base address for files is not an absolute http or https URL',
            );
        }

        $files = FileDelivery::tryFrom(is_string($entry['files'] ?? null) ? $entry['files'] : '');
        if (array_key_exists('files', $entry) && $files === null) {
            return new TargetConfigurationError(
                $siteIdentifier,
                $identifier,
                sprintf('"files" is "%s" or "%s"', FileDelivery::External->value, FileDelivery::Upload->value),
            );
        }
        $files ??= FileDelivery::External;
        if ($files === FileDelivery::External && $fileBaseUrl === null && !$baseHasHost) {
            return new TargetConfigurationError(
                $siteIdentifier,
                $identifier,
                'file addresses cannot be absolute: the site\'s base has no host and the target sets no base address for files',
            );
        }

        $pageLifetimes = $entry['pageLifetimes'] ?? true;
        if (!is_bool($pageLifetimes)) {
            return new TargetConfigurationError($siteIdentifier, $identifier, '"pageLifetimes" is true or false');
        }

        $label = $entry['label'] ?? null;
        if (!is_string($label) || trim($label) === '') {
            $label = $identifier;
        }

        $languages = $this->languages($siteIdentifier, $identifier, $entry['languages'] ?? null, $mode, $siteLanguages);
        if ($languages instanceof TargetConfigurationError) {
            return $languages;
        }

        return new Target(
            $siteIdentifier,
            $identifier,
            $label,
            rtrim($baseUrl, '/'),
            $apiKey,
            $fileBaseUrl === null ? null : rtrim($fileBaseUrl, '/'),
            $languages,
            $files,
            $pageLifetimes,
        );
    }

    /**
     * Whether file addresses can be completed with the site's base: its base has a host, or
     * base variants may give one.
     *
     * @param array<array-key, mixed> $siteConfiguration
     */
    private static function baseHasHost(array $siteConfiguration): bool
    {
        if (($siteConfiguration['baseVariants'] ?? []) !== []) {
            return true;
        }
        $base = $siteConfiguration['base'] ?? '';
        if (!is_string($base)) {
            return false;
        }
        $base = str_starts_with($base, '//') ? 'https:' . $base : $base;

        return (parse_url($base, PHP_URL_HOST) ?? '') !== '';
    }

    private function isAbsoluteHttpUrl(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }
        $scheme = strtolower($parts['scheme'] ?? '');

        return in_array($scheme, ['http', 'https'], true) && ($parts['host'] ?? '') !== '';
    }
}
