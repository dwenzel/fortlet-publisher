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
     * Publishes and removes several pages and items in one request. Returns one outcome per
     * entry, in the order given: as the single request's outcome would be, or, if the request
     * as a whole failed, that failure for every entry.
     *
     * @param list<BatchEntry> $entries
     * @return list<Outcome>
     */
    public function batch(Target $target, array $entries): array;
}
