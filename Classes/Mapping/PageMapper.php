<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;

/**
 * Turns a TYPO3 page into the page document sent to a Fortlet target.
 *
 * The extension ships a structure-only implementation. An installation
 * replaces it by aliasing this interface to its own service.
 */
interface PageMapper
{
    /**
     * The document for the target it is sent to; file addresses depend on the target. Without
     * a target (for example when checking a mapping), file addresses use the site's base URL.
     *
     * @throws NotPublishable if the page cannot be published
     */
    public function map(int $pageUid, ?Target $target = null): PageDocument;

    /**
     * Whether the page can be offered for publishing: map() would produce a document, or would
     * once the page's own start time is reached (publishing it then waits for that time).
     * Must be cheap enough for a context menu.
     */
    public function isPublishable(int $pageUid): bool;

    /**
     * Why the page cannot be offered for publishing, as isPublishable() decides; null if it can.
     */
    public function refusal(int $pageUid): ?NotPublishable;
}
