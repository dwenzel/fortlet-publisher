<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;

/**
 * The lifetime for browser caches a page is sent with (`cache: { maxAge }`): the page's own
 * cache lifetime (`cache_timeout`) when set, else that of its mapping entry. A target with
 * `pageLifetimes: false` gets none.
 */
final class PageLifetime
{
    /** the longest lifetime a Fortlet server accepts: one year */
    public const MAX = 31536000;

    /**
     * The lifetime from a page's cache_timeout; null for 0, which means "default" in TYPO3.
     */
    public static function fromTimeout(int $timeout): ?int
    {
        return $timeout > 0 ? min($timeout, self::MAX) : null;
    }

    public static function sentTo(?Target $target): bool
    {
        return $target === null || $target->pageLifetimes;
    }

    /**
     * @return array{maxAge: int}
     */
    public static function property(int $maxAge): array
    {
        return ['maxAge' => $maxAge];
    }
}
