<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Scheduling;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageChainReader;
use Dwenzel\FortletPublisher\Mapping\PageDocument;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\SourcedEntry;
use Dwenzel\FortletPublisher\Publication\TranslationPlaces;
use Dwenzel\FortletPublisher\Publication\UnusedItems;
use Dwenzel\FortletPublisher\Queue\QueueSender;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Acts on the start and end times reached on one target since the previous run, then sends the
 * queued entries of that target. For the reached times it publishes
 * waiting pages, removes pages that ended (deepest first), republishes pages whose content
 * changed with time, in batches. Last, it removes the items of `withPages` records that no page
 * published there refers to any more, which jobs could not remove. The time of the previous run is kept per site and target and
 * is not advanced when a batch request failed as a whole, so that the next run tries again.
 */
final readonly class ScheduledRun
{
    public const REGISTRY_NAMESPACE = 'fortlet_publisher';
    public const DEFAULT_BATCH_SIZE = 50;

    /** Reasons for which a published page is removed: its time window, or one above it */
    private const TIME_REASONS = ['startsLater', 'ended', 'ancestorStartsLater', 'ancestorEnded'];

    public function __construct(
        private DueSelector $selector,
        private PageMapper $mapper,
        private Publisher $publisher,
        private PublicationRepository $repository,
        private PageChainReader $chainReader,
        private CanonicalJson $json,
        private Registry $registry,
        private LockFactory $lockFactory,
        private ExtensionConfiguration $extensionConfiguration,
        private Context $context,
        private QueueSender $queueSender,
        private ReferencedItems $referencedItems,
        private GoneItems $goneItems,
        private TranslationPlaces $translationPlaces,
        private UnusedItems $unusedItems,
    ) {}

    public function run(Site $site, Target $target): RunReport
    {
        $report = new RunReport($target);
        $key = 'scheduled:' . $site->getIdentifier() . ':' . $target->identifier;
        $locker = $this->lockFactory->createLocker(
            'fortlet_publisher_' . sha1($key),
            LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK,
        );
        try {
            if (!$locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK)) {
                $report->skipped = true;

                return $report;
            }
        } catch (LockAcquireWouldBlockException) {
            $report->skipped = true;

            return $report;
        }
        try {
            $now = $this->now();
            $previous = $this->registry->get(self::REGISTRY_NAMESPACE, $key);
            $from = is_int($previous) ? $previous : $now;
            $work = $this->selector->select($site, $target->identifier, $from, $now);
            $places = $this->translationPlaces($work, $from);
            $this->act($site, $target, $work, $report);
            // translations published or removed at their times move the published ones below them
            foreach ($places as $defaultUid => $before) {
                $this->translationPlaces->queueMoved($defaultUid, $before, 0);
            }
            if (!$report->requestFailed) {
                $this->queueSender->send($target, $report, $this->batchSize());
            }
            if (!$report->requestFailed) {
                $this->removeUnusedItems($site, $target, $report);
            }
            if (!$report->requestFailed) {
                $this->registry->set(self::REGISTRY_NAMESPACE, $key, $now);
            }
        } finally {
            $locker->release();
        }

        return $report;
    }

    private function act(Site $site, Target $target, DueWork $work, RunReport $report): void
    {
        /** @var BatchPlan<array{SourcedEntry, RunReport::*|null}> $plan entries with what the report counts; items count nothing */
        $plan = new BatchPlan();
        $waiting = [];
        $planned = [];
        $withItems = function (PageDocument $document) use ($plan, $target, &$planned): void {
            $due = $this->referencedItems->due($target, $document, $planned);
            $planned = [...$planned, ...$due->planned];
            foreach ($due->entries as $entry) {
                $plan->item([$entry, null]);
            }
        };

        foreach ($work->waiting as $publication) {
            $uid = $publication->source->uid;
            try {
                $document = $this->mapper->map($uid, $target);
            } catch (NotPublishable $e) {
                if ($e->reason === 'startsLater') {
                    // the start time was moved: wait for the new one
                    $this->repository->recordWait($publication->source, $target, $publication->fortletId, PublicationKind::Page, (new \DateTimeImmutable())->setTimestamp($e->time));
                    continue;
                }
                $this->repository->recordFailure($publication->source, $target, $publication->fortletId, PublicationKind::Page, Outcome::failed(null, $e->getMessage()), $this->nowAsDate());
                $this->repository->endWait($publication->source, $target->identifier);
                $report->fail($this->title($uid), $e->getMessage());
                continue;
            }
            $waiting[$uid] = true;
            $withItems($document);
            $plan->publish($this->depth($site, $uid), [new SourcedEntry($document->source, BatchEntry::publishPage($document->fortletId, $document->document), $document->files, $document->itemSources()), RunReport::PUBLISHED]);
        }

        foreach ([...$work->byPageTimes, ...$work->byContentTimes] as $publication) {
            $uid = $publication->source->uid;
            try {
                $document = $this->mapper->map($uid, $target);
            } catch (NotPublishable $e) {
                if (in_array($e->reason, self::TIME_REASONS, true)) {
                    $plan->remove($this->depth($site, $uid), [new SourcedEntry($publication->source, BatchEntry::removePage($publication->fortletId)), RunReport::REMOVED]);
                }
                // other reasons come from edits, which are the editor's to publish
                continue;
            }
            if ($this->json->checksum($document->document) !== $publication->checksum) {
                $withItems($document);
                $plan->publish($this->depth($site, $uid), [new SourcedEntry($document->source, BatchEntry::publishPage($document->fortletId, $document->document), $document->files, $document->itemSources()), RunReport::REPUBLISHED]);
            }
        }

        foreach ($this->goneItems->select($site, $target->identifier) as $publication) {
            $plan->removeItem([new SourcedEntry($publication->source, BatchEntry::removeItem($publication->fortletId)), RunReport::REMOVED_ITEMS]);
        }

        foreach ($plan->batches($this->batchSize()) as $chunk) {
            $result = $this->publisher->batch($target, array_map(static fn(array $planned): SourcedEntry => $planned[0], $chunk));
            if ($result->requestFailure !== null) {
                $report->requestFailed = true;
            }
            foreach ($chunk as $index => [$sourced, $counter]) {
                $outcome = $result->outcomes[$index] ?? $result->requestFailure;
                $uid = $sourced->source->uid;
                if ($outcome !== null && $outcome->isSuccess()) {
                    if ($counter !== null) {
                        $report->count($counter);
                    }
                    continue;
                }
                $report->fail($counter === null || $counter === RunReport::REMOVED_ITEMS ? 'item ' . $sourced->entry->id : $this->title($uid), $outcome !== null ? $outcome->reason() : 'no result');
                if ($result->requestFailure === null && isset($waiting[$uid])) {
                    // rejected by the target: the editor has to act; a failed request is tried again
                    $this->repository->endWait($sourced->source, $target->identifier);
                }
            }
        }
    }

    /**
     * Removes the items of `withPages` records that no page published on the target refers to;
     * reports when the references of the target are not all recorded.
     */
    private function removeUnusedItems(Site $site, Target $target, RunReport $report): void
    {
        if ($this->unusedItems->followingTables($site) === []) {
            return;
        }
        if (!$this->unusedItems->canSelect($site->getIdentifier(), $target->identifier)) {
            $report->itemsNotRecorded = true;

            return;
        }
        $entries = array_map(
            static fn(Publication $publication): SourcedEntry => new SourcedEntry($publication->source, BatchEntry::removeItem($publication->fortletId)),
            $this->unusedItems->select($site->getIdentifier(), $target->identifier),
        );
        foreach (array_chunk($entries, $this->batchSize()) as $chunk) {
            $result = $this->publisher->batch($target, $chunk);
            foreach ($chunk as $index => $sourced) {
                $outcome = $result->outcomes[$index] ?? $result->requestFailure;
                if ($outcome !== null && $outcome->isSuccess()) {
                    $report->count(RunReport::REMOVED_ITEMS);
                } else {
                    $report->fail('item ' . $sourced->entry->id, $outcome !== null ? $outcome->reason() : 'no result');
                }
            }
            if ($result->requestFailure !== null) {
                $report->requestFailed = true;

                return;
            }
        }
    }

    /**
     * The places of the published translations below the translations the run acts on, at the
     * time of the previous run.
     *
     * @return array<int, array<int, ?int>> places by default page uid
     */
    private function translationPlaces(DueWork $work, int $from): array
    {
        $places = [];
        foreach ([...$work->waiting, ...$work->byPageTimes] as $publication) {
            if ($publication->source->table !== 'pages' || $publication->source->language <= 0) {
                continue;
            }
            $row = BackendUtility::getRecord('pages', $publication->source->uid, 'l10n_parent', '', false);
            $defaultUid = is_array($row) ? Tca::int($row['l10n_parent'] ?? null) : 0;
            if ($defaultUid > 0 && !isset($places[$defaultUid])) {
                $places[$defaultUid] = $this->translationPlaces->snapshot($defaultUid, $from);
            }
        }

        return $places;
    }

    /**
     * Number of pages from the root page to the page, for ordering.
     */
    private function depth(Site $site, int $uid): int
    {
        return count($this->chainReader->read($uid, $site->getRootPageId())->pages ?? []);
    }

    private function title(int $uid): string
    {
        $page = BackendUtility::getRecord('pages', $uid, 'title', '', false);
        $title = is_array($page) && is_scalar($page['title'] ?? null) ? (string)$page['title'] : '';

        return sprintf('"%s" (%d)', $title, $uid);
    }

    /**
     * @return positive-int
     */
    private function batchSize(): int
    {
        try {
            $size = $this->extensionConfiguration->get('fortlet_publisher', 'batchSize');
        } catch (\Throwable) {
            $size = null;
        }

        $size = is_numeric($size) ? (int)$size : 0;

        return $size > 0 ? $size : self::DEFAULT_BATCH_SIZE;
    }

    private function now(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'timestamp');

        return is_int($now) ? $now : time();
    }

    private function nowAsDate(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable())->setTimestamp($this->now());
    }
}
