<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\Publication;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\SourcedEntry;
use Dwenzel\FortletPublisher\Publication\UnusedItems;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;

/**
 * Sends the queued entries of a site and target, job by job: a publication job with the pages
 * above first, a removal job with the pages below first. Pages are mapped when they are sent,
 * batch by batch. A batch request that fails as a whole leaves its entries and all later ones
 * queued for the next run.
 *
 * After the pages of a job, the job removes the items of `withPages` records that its pages
 * referred to before and that no page published on the target refers to any more. They are
 * added to the job as entries of their records and sent after its pages.
 */
final readonly class QueueSender
{
    /** Finished jobs are deleted after this many seconds */
    public const KEEP_FINISHED = 30 * 86400;

    public function __construct(
        private QueueRepository $queue,
        private PageMapper $mapper,
        private Publisher $publisher,
        private PublicationRepository $publications,
        private TargetRegistry $targetRegistry,
        private FortletIdGenerator $idGenerator,
        private CanonicalJson $json,
        private Context $context,
        private ReferencedItems $referencedItems,
        private UnusedItems $unusedItems,
        private ItemMapper $itemMapper,
    ) {}

    /**
     * @param positive-int $batchSize
     */
    public function send(Target $target, RunReport $report, int $batchSize): void
    {
        $byJob = [];
        foreach ($this->queue->queued($target->siteIdentifier, $target->identifier) as $entry) {
            $byJob[$entry->job][] = $entry;
        }
        // independent items planned in this run, with whether the target did not hold them
        $planned = [];
        foreach ($byJob as $job => $entries) {
            $pages = array_values(array_filter($entries, static fn(JobEntry $entry): bool => !$entry->isRecord()));
            $records = array_values(array_filter($entries, static fn(JobEntry $entry): bool => $entry->isRecord()));
            if ($pages !== [] && $pages[0]->action === QueueAction::Remove) {
                // pages below before the pages above them
                usort($pages, static fn(JobEntry $a, JobEntry $b): int => $b->level <=> $a->level);
            }
            if (!$this->sendJob($target, $job, $pages, $records, $report, $batchSize, $planned)) {
                break;
            }
        }
        $this->queue->finish($target->siteIdentifier, $target->identifier, $this->now());
        $this->queue->deleteFinishedBefore($this->now()->modify('-' . self::KEEP_FINISHED . ' seconds'));
    }

    /**
     * Sends the job's pages, then its records, with the removals of items its pages no longer use.
     *
     * @param list<JobEntry> $pages page entries in the order to send
     * @param list<JobEntry> $records record entries
     * @param positive-int $batchSize
     * @param array<string, bool> $planned
     * @return bool false if a batch request failed as a whole
     */
    private function sendJob(Target $target, int $job, array $pages, array $records, RunReport $report, int $batchSize, array &$planned): bool
    {
        // items the job's pages referred to before they were sent, by "table:uid"
        $referred = [];
        if (!$this->sendEntries($target, $pages, $report, $batchSize, $planned, $referred)) {
            return false;
        }
        if ($referred !== []) {
            $unused = array_map(
                static fn(Publication $publication): RecordReference => $publication->source,
                $this->unusedItems->select($target->siteIdentifier, $target->identifier, array_values($referred)),
            );
            $records = [...$records, ...$this->queue->appendRecords($job, $target->siteIdentifier, $target->identifier, QueueAction::Remove, $unused, $this->now())];
        }

        return $this->sendEntries($target, $records, $report, $batchSize, $planned, $referred);
    }

    /**
     * A page with the items it refers to stays in one batch request; the batch size counts both.
     *
     * @param list<JobEntry> $entries in the order to send
     * @param positive-int $batchSize
     * @param array<string, bool> $planned
     * @param array<string, RecordReference> $referred collects the items the pages referred to before
     * @return bool false if a batch request failed as a whole
     */
    private function sendEntries(Target $target, array $entries, RunReport $report, int $batchSize, array &$planned, array &$referred): bool
    {
        /** @var list<array{JobEntry, non-empty-list<SourcedEntry>, bool}> $batch */
        $batch = [];
        $size = 0;
        foreach ($entries as $entry) {
            if ($entry->isRecord()) {
                $unit = $this->recordUnit($target, $entry, $report);
            } else {
                $this->collectReferred($target, $entry, $referred);
                $unit = $entry->action === QueueAction::Publish
                    ? $this->publication($target, $entry, $report, $planned)
                    : $this->removal($target, $entry, $report);
            }
            if ($unit === null) {
                continue;
            }
            if ($batch !== [] && $size + count($unit[1]) > $batchSize) {
                if (!$this->sendBatch($target, $batch, $report, $planned)) {
                    return false;
                }
                $batch = [];
                $size = 0;
            }
            $batch[] = $unit;
            $size += count($unit[1]);
            if ($size >= $batchSize) {
                if (!$this->sendBatch($target, $batch, $report, $planned)) {
                    return false;
                }
                $batch = [];
                $size = 0;
            }
        }

        return $batch === [] || $this->sendBatch($target, $batch, $report, $planned);
    }

    /**
     * What to send for the entry: the due items the page refers to, followed by the page unless
     * it is unchanged on the target; null if the entry is settled without a request.
     *
     * @param array<string, bool> $planned
     * @return array{JobEntry, non-empty-list<SourcedEntry>, bool}|null the entry, what to send, and whether the page is part of it
     */
    private function publication(Target $target, JobEntry $entry, RunReport $report, array &$planned): ?array
    {
        $source = new RecordReference('pages', $entry->page);
        try {
            $document = $this->mapper->map($entry->page, $target);
        } catch (NotPublishable $e) {
            if ($e->reason === 'startsLater' && $this->mapper->isPublishable($entry->page)) {
                $this->wait($target, $source, $e->time);
                $this->settle($entry, EntryState::Sent, $report);
            } else {
                $this->settle($entry, EntryState::Failed, $report, $e->getMessage());
            }

            return null;
        }
        $due = $this->referencedItems->due($target, $document, $planned);
        $planned = [...$planned, ...$due->planned];
        $recorded = $this->publications->find($source, $target->identifier);
        if (!$due->missing && $recorded !== null && $recorded->isPublished() && !$recorded->hasFailure()
            && $recorded->checksum === $this->json->checksum($document->document)) {
            $this->publisher->confirmPage($target, $document->source, $document->files, $document->itemSources());
            if ($due->entries === []) {
                $this->settle($entry, EntryState::Sent, $report);

                return null;
            }

            return [$entry, $due->entries, false];
        }

        return [$entry, [...$due->entries, new SourcedEntry($document->source, BatchEntry::publishPage($document->fortletId, $document->document), $document->files, $document->itemSources())], true];
    }

    /**
     * The batch entry removing the page, or null if the entry is settled without a request.
     *
     * @return array{JobEntry, non-empty-list<SourcedEntry>, bool}|null
     */
    private function removal(Target $target, JobEntry $entry, RunReport $report): ?array
    {
        $source = new RecordReference('pages', $entry->page);
        $recorded = $this->publications->find($source, $target->identifier);
        if ($recorded === null || !$recorded->isPublished()) {
            if ($recorded !== null && $recorded->isWaiting()) {
                $this->publications->endWait($source, $target->identifier);
            }
            $this->settle($entry, EntryState::Sent, $report);

            return null;
        }

        return [$entry, [new SourcedEntry($source, BatchEntry::removePage($recorded->fortletId))], true];
    }

    /**
     * The items the page's publication on the target refers to, as recorded before it is sent.
     *
     * @param array<string, RecordReference> $referred
     */
    private function collectReferred(Target $target, JobEntry $entry, array &$referred): void
    {
        $recorded = $this->publications->find(new RecordReference('pages', $entry->page), $target->identifier);
        if ($recorded === null || !$recorded->isPublished()) {
            return;
        }
        foreach ($this->publications->itemsReferencedBy($target->identifier, [$recorded->uid]) as $item) {
            $referred[$item->table . ':' . $item->uid] = $item;
        }
    }

    /**
     * The batch entry for a record of the job, or null if the entry is settled without a request.
     *
     * @return array{JobEntry, non-empty-list<SourcedEntry>, bool}|null
     */
    private function recordUnit(Target $target, JobEntry $entry, RunReport $report): ?array
    {
        if ($entry->action === QueueAction::Publish) {
            try {
                $item = $this->itemMapper->map($entry->sourceTable, $entry->sourceUid, $target);
            } catch (NotPublishable $e) {
                $this->settle($entry, EntryState::Failed, $report, $e->getMessage());

                return null;
            }

            return [$entry, [ReferencedItems::entry($item)], true];
        }
        $source = new RecordReference($entry->sourceTable, $entry->sourceUid);
        $recorded = $this->publications->find($source, $target->identifier);
        if ($recorded === null || !$recorded->isPublished()) {
            $this->settle($entry, EntryState::Sent, $report);

            return null;
        }

        return [$entry, [new SourcedEntry($source, BatchEntry::removeItem($recorded->fortletId))], true];
    }

    /**
     * An entry with its page counts as sent if the page succeeded; an entry with items only if
     * all of them did.
     *
     * @param non-empty-list<array{JobEntry, non-empty-list<SourcedEntry>, bool}> $batch
     * @param array<string, bool> $planned
     * @return bool false if the request failed as a whole
     */
    private function sendBatch(Target $target, array $batch, RunReport $report, array &$planned): bool
    {
        // A job cancelled during the run stops with the next batch.
        $queued = $this->queue->stillQueued(array_map(static fn(array $unit): int => $unit[0]->uid, $batch));
        $kept = [];
        foreach ($batch as $unit) {
            if (in_array($unit[0]->uid, $queued, true)) {
                $kept[] = $unit;
                continue;
            }
            foreach ($unit[1] as $sourced) {
                unset($planned[$sourced->entry->id]);
            }
        }
        if ($kept === []) {
            return true;
        }
        $result = $this->publisher->batch($target, array_merge(...array_map(static fn(array $unit): array => $unit[1], $kept)));
        if ($result->requestFailure !== null) {
            $report->requestFailed = true;

            return false;
        }
        $sent = [];
        $index = 0;
        foreach ($kept as [$entry, $sourced, $withPage]) {
            $outcomes = [];
            foreach ($sourced as $ignored) {
                $outcomes[] = $result->outcomes[$index++] ?? null;
            }
            if ($withPage) {
                // a failed item does not fail the page sent with it, but it is reported
                foreach (array_slice($outcomes, 0, -1) as $position => $outcome) {
                    if ($outcome !== null && !$outcome->isSuccess()) {
                        $report->fail('item ' . $sourced[$position]->entry->id, $outcome->reason());
                    }
                }
            }
            $decisive = $withPage ? [$outcomes[array_key_last($outcomes)]] : $outcomes;
            $failure = null;
            foreach ($decisive as $outcome) {
                if ($outcome === null || !$outcome->isSuccess()) {
                    $failure = $outcome;
                    break;
                }
            }
            if ($failure === null && !in_array(null, $decisive, true)) {
                $sent[] = $entry->uid;
                $report->queueSent++;
                continue;
            }
            $this->settle($entry, EntryState::Failed, $report, $failure !== null ? $failure->reason() : 'no result', true);
        }
        $this->queue->mark($sent, EntryState::Sent, $this->now(), '', true);

        return true;
    }

    /**
     * @param bool $sent whether a request was sent for the entry; its result counts even if the job was cancelled meanwhile
     */
    private function settle(JobEntry $entry, EntryState $state, RunReport $report, string $reason = '', bool $sent = false): void
    {
        $this->queue->mark([$entry->uid], $state, $this->now(), $reason, $sent);
        $report->queueSent++;
        if ($state === EntryState::Failed) {
            $report->queueFailed++;
            $report->fail($entry->isRecord() ? $this->recordTitle($entry->sourceTable, $entry->sourceUid) : $this->title($entry->page), $reason);
        }
    }

    private function wait(Target $target, RecordReference $source, int $startsAt): void
    {
        $namespace = $this->targetRegistry->forSiteIdentifier($target->siteIdentifier)->idNamespace;
        if ($namespace === null) {
            return;
        }
        $this->publications->recordWait(
            $source,
            $target,
            $this->idGenerator->forUid($namespace, 'pages', $source->uid),
            PublicationKind::Page,
            (new \DateTimeImmutable())->setTimestamp($startsAt),
        );
    }

    private function title(int $uid): string
    {
        $page = BackendUtility::getRecord('pages', $uid, 'title', '', false);
        $title = is_array($page) && is_scalar($page['title'] ?? null) ? (string)$page['title'] : '';

        return sprintf('"%s" (%d)', $title, $uid);
    }

    private function recordTitle(string $table, int $uid): string
    {
        $record = BackendUtility::getRecord($table, $uid, '*', '', false);
        $title = is_array($record) ? BackendUtility::getRecordTitle($table, $record) : '';

        return sprintf('"%s" (%s:%d)', $title, $table, $uid);
    }

    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
