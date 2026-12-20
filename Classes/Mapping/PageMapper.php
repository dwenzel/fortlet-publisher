<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping;

/**
 * Turns a TYPO3 page into the page document sent to a Fortlet target.
 *
 * The extension ships a structure-only implementation. An installation
 * replaces it by aliasing this interface to its own service.
 */
interface PageMapper
{
    /**
     * @throws NotPublishable if the page cannot be published
     */
    public function map(int $pageUid): PageDocument;

    /**
     * Whether map() would produce a document; must be cheap enough for a context menu.
     */
    public function isPublishable(int $pageUid): bool;
}
