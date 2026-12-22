<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

use Dwenzel\FortletPublisher\Configuration\Target;

/**
 * Writes pages, independent items and shared documents to a Fortlet target and removes pages and items.
 *
 * The data is sent as given; a page carries its embedded items in its
 * slots. Implementations do not throw for answers of the target or for
 * transport errors: every request ends in an Outcome.
 *
 * The current implementation sends one request per page or item. A batch
 * implementation can replace it without changing callers.
 */
interface TargetClient
{
    /**
     * Creates the page or replaces it.
     *
     * @param array<string, mixed>|\stdClass|\JsonSerializable $page
     */
    public function publishPage(Target $target, string $id, array|\stdClass|\JsonSerializable $page): Outcome;

    /**
     * Creates the independent item or replaces it.
     *
     * @param array<string, mixed>|\stdClass|\JsonSerializable $item
     */
    public function publishItem(Target $target, string $id, array|\stdClass|\JsonSerializable $item): Outcome;

    /**
     * Removing a page the target does not store counts as success.
     */
    public function removePage(Target $target, string $id): Outcome;

    /**
     * Removing an item the target does not store counts as success.
     */
    public function removeItem(Target $target, string $id): Outcome;

    /**
     * Creates or replaces a shared document, for one locale or, without locale, for every locale.
     *
     * @param array<string, mixed> $document sent as a JSON object, also when empty
     */
    public function publishShared(Target $target, string $name, ?string $locale, array $document): Outcome;

    /**
     * The page and item types the target defines, or the outcome of a failed request.
     */
    public function types(Target $target): TypeList|Outcome;

    /**
     * Publishes and removes several pages and items in one request. Each entry's outcome is
     * the one the single request would have; if the request as a whole failed, every entry has
     * that failure.
     *
     * @param list<BatchEntry> $entries
     */
    public function batch(Target $target, array $entries): BatchResult;

    /**
     * The digests of the files the target does not hold, or the outcome of a failed request.
     *
     * @param list<string> $digests SHA-256 digests, 64 lowercase hexadecimal digits
     * @return list<string>|Outcome
     */
    public function missingFiles(Target $target, array $digests): array|Outcome;

    /**
     * Uploads the content of a file under its digest. Success also when the target already
     * holds it; 400 (content does not match), 413 (too large) and 415 (type not allowed) keep
     * their status code.
     *
     * @param string $path local path of the content
     */
    public function uploadFile(Target $target, string $digest, string $mediaType, string $path): Outcome;
}
