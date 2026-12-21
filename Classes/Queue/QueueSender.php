<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Queue;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\SourcedEntry;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;

/**
 * Sends the queued entries of a site and target, job by job: a publication job with the pages
 * above first, a removal job with the pages below first. Pages are mapped when they are sent,
 * batch by batch. A batch request that fails as a whole leaves its entries and all later ones
 * queued for the next run.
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
        foreach ($byJob as $entries) {
            if ($entries[0]->action === QueueAction::Remove) {
                // pages below before the pages above them
                usort($entries, static fn(JobEntry $a, JobEntry $b): int => $b->level <=> $a->level);
            }
            if (!$this->sendJob($target, $entries, $report, $batchSize)) {
                break;
            }
        }
        $this->queue->finish($target->siteIdentifier, $target->identifier, $this->now());
        $this->queue->deleteFinishedBefore($this->now()->modify('-' . self::KEEP_FINISHED . ' seconds'));
    }

    /**
     * @param list<JobEntry> $entries in the order to send
     * @param positive-int $batchSize
     * @return bool false if a batch request failed as a whole
     */
    private function sendJob(Target $target, array $entries, RunReport $report, int $batchSize): bool
    {
        /** @var list<array{JobEntry, SourcedEntry}> $batch */
        $batch = [];
        foreach ($entries as $entry) {
            $planned = $entry->action === QueueAction::Publish ? $this->publication($target, $entry, $report) : $this->removal($target, $entry, $report);
            if ($planned === null) {
                continue;
            }
            $batch[] = [$entry, $planned];
            if (count($batch) >= $batchSize) {
                if (!$this->sendBatch($target, $batch, $report)) {
                    return false;
                }
                $batch = [];
            }
        }

        return $batch === [] || $this->sendBatch($target, $batch, $report);
    }

    /**
     * The batch entry publishing the page, or null if the entry is settled without a request.
     */
    private function publication(Target $target, JobEntry $entry, RunReport $report): ?SourcedEntry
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
        $recorded = $this->publications->find($source, $target->identifier);
        if ($recorded !== null && $recorded->isPublished() && !$recorded->hasFailure()
            && $recorded->checksum === $this->json->checksum($document->document)) {
            $this->publisher->confirmPage($target, $document->source, $document->files);
            $this->settle($entry, EntryState::Sent, $report);

            return null;
        }

        return new SourcedEntry($document->source, BatchEntry::publishPage($document->fortletId, $document->document), $document->files);
    }

    /**
     * The batch entry removing the page, or null if the entry is settled without a request.
     */
    private function removal(Target $target, JobEntry $entry, RunReport $report): ?SourcedEntry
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

        return new SourcedEntry($source, BatchEntry::removePage($recorded->fortletId));
    }

    /**
     * @param non-empty-list<array{JobEntry, SourcedEntry}> $batch
     * @return bool false if the request failed as a whole
     */
    private function sendBatch(Target $target, array $batch, RunReport $report): bool
    {
        // A job cancelled during the run stops with the next batch.
        $queued = $this->queue->stillQueued(array_map(static fn(array $planned): int => $planned[0]->uid, $batch));
        $batch = array_values(array_filter($batch, static fn(array $planned): bool => in_array($planned[0]->uid, $queued, true)));
        if ($batch === []) {
            return true;
        }
        $result = $this->publisher->batch($target, array_map(static fn(array $planned): SourcedEntry => $planned[1], $batch));
        if ($result->requestFailure !== null) {
            $report->requestFailed = true;

            return false;
        }
        $sent = [];
        foreach ($batch as $index => [$entry]) {
            $outcome = $result->outcomes[$index] ?? null;
            if ($outcome !== null && $outcome->isSuccess()) {
                $sent[] = $entry->uid;
                $report->queueSent++;
                continue;
            }
            $this->settle($entry, EntryState::Failed, $report, $outcome !== null ? $outcome->kind->value . ': ' . $outcome->message : 'no result', true);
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
            $report->fail($this->title($entry->page), $reason);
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

    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
