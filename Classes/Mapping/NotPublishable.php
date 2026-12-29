<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * A page that cannot be published, with a reason editors can understand.
 *
 * The reason is a key in EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf;
 * the exception message is the English text for logs.
 */
final class NotPublishable extends \RuntimeException
{
    public const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';

    /**
     * @param list<string> $arguments
     * @param int $time the start or end time a reason names, as a timestamp; 0 for other reasons
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $arguments = [],
        public readonly int $time = 0,
    ) {
        parent::__construct($message, 1797763001);
    }

    public function labelKey(): string
    {
        return self::LANGUAGE_FILE . ':notPublishable.' . $this->reason;
    }

    public static function pageNotFound(int $uid): self
    {
        return new self('pageNotFound', sprintf('Page %d does not exist', $uid));
    }

    public static function pageType(): self
    {
        return new self('pageType', 'Links, mount points, backend sections, spacers, folders and recycler pages are not published');
    }

    public static function shortcutTargetMissing(): self
    {
        return new self('shortcutTargetMissing', 'The page the shortcut leads to does not exist');
    }

    public static function shortcutToOtherSite(): self
    {
        return new self('shortcutToOtherSite', 'The shortcut leads to a page of another site');
    }

    public static function shortcutTargetNotTranslated(string $language): self
    {
        return new self('shortcutTargetNotTranslated', sprintf('The page the shortcut leads to has no translation in %s', $language), [$language]);
    }

    public static function hiddenAncestor(string $title): self
    {
        return new self('hiddenAncestor', sprintf('The page is below the hidden page "%s"', $title), [$title]);
    }

    public static function ancestorType(string $title): self
    {
        return new self('ancestorType', sprintf('The page is below "%s", whose page type is not published', $title), [$title]);
    }

    public static function startsLater(int $at): self
    {
        return new self('startsLater', sprintf('The page starts on %s', self::time($at)), [self::time($at)], $at);
    }

    public static function ended(int $at): self
    {
        return new self('ended', sprintf('The page ended on %s', self::time($at)), [self::time($at)], $at);
    }

    public static function ancestorStartsLater(string $title, int $at): self
    {
        return new self(
            'ancestorStartsLater',
            sprintf('The page is below "%s", which starts on %s', $title, self::time($at)),
            [$title, self::time($at)],
            $at,
        );
    }

    public static function ancestorEnded(string $title, int $at): self
    {
        return new self(
            'ancestorEnded',
            sprintf('The page is below "%s", which ended on %s', $title, self::time($at)),
            [$title, self::time($at)],
            $at,
        );
    }

    /**
     * A start or end time in the date and time format of the backend.
     */
    private static function time(int $timestamp): string
    {
        return BackendUtility::datetime($timestamp);
    }

    public static function hidden(): self
    {
        return new self('hidden', 'Hidden pages are not published');
    }

    public static function notLive(): self
    {
        return new self('notLive', 'Only the live version in the default language is published');
    }

    public static function languageNotPublished(string $language, string $target): self
    {
        return new self('languageNotPublished', sprintf('The target "%s" does not publish the language "%s"', $target, $language), [$target, $language]);
    }

    public static function languageWithoutPath(string $language): self
    {
        return new self(
            'languageWithoutPath',
            sprintf('The language "%s" has no path of its own on the target: its base needs one path segment on the domain of the site', $language),
            [$language],
        );
    }

    public static function languageStartPageMissing(string $language): self
    {
        return new self(
            'languageStartPageMissing',
            sprintf('The start page of the language "%s" is missing: the root page has no visible translation in it', $language),
            [$language],
        );
    }

    public static function noSite(): self
    {
        return new self('noSite', 'The page belongs to no site');
    }

    public static function noNamespace(string $site): self
    {
        return new self('noNamespace', sprintf('Site "%s" has no valid id namespace', $site), [$site]);
    }

    public static function slug(string $slug): self
    {
        return new self(
            'slug',
            sprintf('The URL path "%s" cannot be published: its last segment may contain only lowercase letters, digits, "-" and "_"', $slug),
            [$slug],
        );
    }

    public static function mappingInvalid(string $file, string $location, string $problem): self
    {
        return new self(
            'mappingInvalid',
            sprintf('The mapping file "%s" is invalid at "%s": %s', $file, $location, $problem),
            [$file, $location, $problem],
        );
    }

    public static function mappingNotFound(string $file): self
    {
        return new self('mappingNotFound', sprintf('The mapping file "%s" was not found', $file), [$file]);
    }

    public static function recordNotFound(string $table, int $uid): self
    {
        return new self('recordNotFound', sprintf('Record %d of "%s" does not exist', $uid, $table), [(string)$uid, $table]);
    }

    /**
     * @param string $file the site's mapping file; empty for a site without one
     */
    public static function recordNotMapped(string $table, string $file): self
    {
        if ($file === '') {
            return new self('recordWithoutMapping', sprintf('The site has no mapping file for the records of "%s"', $table), [$table]);
        }

        return new self(
            'recordNotMapped',
            sprintf('The mapping file "%s" does not map the records of "%s"', $file, $table),
            [$file, $table],
        );
    }

    /**
     * @param string $reason a reason of RecordVisibility
     */
    public static function recordNotVisible(string $reason): self
    {
        return new self('record.' . $reason, sprintf('The record is not published: %s', $reason));
    }

    public static function pageTypeNotMapped(string $file): self
    {
        return new self(
            'pageTypeNotMapped',
            sprintf('The mapping file "%s" has neither a mapping for this page type nor a default', $file),
            [$file],
        );
    }

    public static function navigationValue(string $property, string $expected, string $got): self
    {
        return new self(
            'navigationValue',
            sprintf('The navigation value "%s" must be %s, but the mapping gives %s', $property, $expected, $got),
            [$property, $expected, $got],
        );
    }

    public static function menuEntry(string $list, int $index, string $problem): self
    {
        return new self(
            'menuEntry',
            sprintf('Entry %d of the menu list "%s" cannot be sent: %s', $index + 1, $list, $problem),
            [(string)($index + 1), $list, $problem],
        );
    }
}
