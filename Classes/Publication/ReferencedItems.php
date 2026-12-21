<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\ItemDocument;
use Dwenzel\FortletPublisher\Mapping\PageDocument;

/**
 * Decides which of the independent items a page refers to are sent with it: those without a
 * successful publication on the target, with a recorded failure, or whose data differs from
 * their last publication there.
 */
final readonly class ReferencedItems
{
    public function __construct(
        private PublicationRepository $publications,
        private CanonicalJson $json,
    ) {}

    /**
     * @param array<string, bool> $planned items already planned for the target, by id, with whether
     *        they were missing there; they are not planned again, but a missing one still makes the
     *        page count as referring to a missing item
     */
    public function due(Target $target, PageDocument $page, array $planned = []): DueItems
    {
        $entries = [];
        $missing = false;
        $missingIds = [];
        foreach ($page->items as $item) {
            if (isset($planned[$item->fortletId])) {
                $missing = $missing || $planned[$item->fortletId];
                continue;
            }
            $publication = $this->publications->find($item->source, $target->identifier);
            $absent = $publication === null || !$publication->isPublished();
            if (!$absent && !$publication->hasFailure() && $publication->checksum === $this->json->checksum($item->document)) {
                continue;
            }
            $missing = $missing || $absent;
            $entries[] = self::entry($item);
            $missingIds[$item->fortletId] = $absent;
        }

        return new DueItems($entries, $missing, $missingIds);
    }

    public static function entry(ItemDocument $item): SourcedEntry
    {
        return new SourcedEntry($item->source, BatchEntry::publishItem($item->fortletId, $item->document), $item->files);
    }
}
