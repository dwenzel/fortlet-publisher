<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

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
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $arguments = [],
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
        return new self('pageType', 'Links, shortcuts, mount points, backend sections, spacers, folders and recycler pages are not published');
    }

    public static function hiddenAncestor(string $title): self
    {
        return new self('hiddenAncestor', sprintf('The page is below the hidden page "%s"', $title), [$title]);
    }

    public static function ancestorType(string $title): self
    {
        return new self('ancestorType', sprintf('The page is below "%s", whose page type is not published', $title), [$title]);
    }

    public static function hidden(): self
    {
        return new self('hidden', 'Hidden pages are not published');
    }

    public static function notLive(): self
    {
        return new self('notLive', 'Only the live version in the default language is published');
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
