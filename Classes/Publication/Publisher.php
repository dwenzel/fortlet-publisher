<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Publication;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Client\BatchResult;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use Dwenzel\FortletPublisher\Mapping\FileUsage;
use Dwenzel\FortletPublisher\Upload\FileUploader;
use TYPO3\CMS\Core\Context\Context;

/**
 * Sends a page or item to a target through the client and records the
 * outcome for the source record.
 *
 * The checksum is computed from exactly the data handed to the client.
 * Permissions are not checked here; callers do that. For a target that receives uploaded
 * files, the files the data names are uploaded first; data whose files could not all be
 * uploaded is not sent and its publication is recorded as failed.
 */
final readonly class Publisher
{
    public function __construct(
        private TargetClient $client,
        private PublicationRepository $repository,
        private CanonicalJson $json,
        private Context $context,
        private FileUploader $uploader,
    ) {}

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $page
     * @param FileUsage $files the files and file reference fields the page's data used
     * @param ?list<RecordReference> $items the independent items the page's data refers to
     */
    public function publishPage(Target $target, RecordReference $source, string $fortletId, array|\stdClass|\JsonSerializable $page, FileUsage $files = new FileUsage(), ?array $items = null): Outcome
    {
        return $this->publish($target, $source, $fortletId, PublicationKind::Page, $page, $files, $items);
    }

    /**
     * Records that the target holds the page's data as it is now, without sending it.
     *
     * @param ?list<RecordReference> $items the independent items the page's data refers to
     */
    public function confirmPage(Target $target, RecordReference $source, FileUsage $files, ?array $items = null): void
    {
        $this->repository->recordConfirmation($source, $target, $files, $this->now(), $items);
    }

    /**
     * Records a publication of the page that stopped before anything was sent, for example at
     * the check of the target's types; keeps the time and checksum of the last success.
     */
    public function recordPageFailure(Target $target, RecordReference $source, string $fortletId, Outcome $failure): void
    {
        $this->repository->recordFailure($source, $target, $fortletId, PublicationKind::Page, $failure, $this->now());
    }

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $item
     * @param FileUsage $files the files and file reference fields the item's data used
     */
    public function publishItem(Target $target, RecordReference $source, string $fortletId, array|\stdClass|\JsonSerializable $item, FileUsage $files = new FileUsage()): Outcome
    {
        return $this->publish($target, $source, $fortletId, PublicationKind::Item, $item, $files);
    }

    public function removePage(Target $target, RecordReference $source, string $fortletId): Outcome
    {
        return $this->remove($target, $source, $fortletId, PublicationKind::Page);
    }

    public function removeItem(Target $target, RecordReference $source, string $fortletId): Outcome
    {
        return $this->remove($target, $source, $fortletId, PublicationKind::Item);
    }

    /**
     * Sends the entries in one batch request and records each result as the single request's
     * result would be recorded.
     *
     * @param list<SourcedEntry> $entries
     */
    public function batch(Target $target, array $entries): BatchResult
    {
        $uploaded = $this->uploader->upload($target, ...array_map(static fn(SourcedEntry $entry): FileUsage => $entry->files, array_filter($entries, static fn(SourcedEntry $entry): bool => !$entry->entry->isRemoval())));
        $refused = [];
        $sent = [];
        foreach ($entries as $index => $sourced) {
            $failure = $sourced->entry->isRemoval() ? null : $uploaded->outcomeFor($sourced->files);
            if ($failure !== null) {
                $refused[$index] = $failure;
            } else {
                $sent[$index] = $sourced;
            }
        }
        $result = $this->merge(
            count($entries),
            $refused,
            array_keys($sent),
            $sent === [] ? new BatchResult([]) : $this->client->batch($target, array_values(array_map(static fn(SourcedEntry $entry): BatchEntry => $entry->entry, $sent))),
        );
        foreach ($entries as $index => $sourced) {
            $outcome = $result->outcomes[$index] ?? $result->requestFailure ?? Outcome::failed(null, 'No result for this entry');
            $entry = $sourced->entry;
            if (!$outcome->isSuccess()) {
                $this->repository->recordFailure($sourced->source, $target, $entry->id, $sourced->kind(), $outcome, $this->now());
            } elseif ($entry->isRemoval()) {
                $this->repository->recordRemoval($sourced->source, $target);
            } elseif ($entry->data !== null) {
                $this->repository->recordSuccess($sourced->source, $target, $entry->id, $sourced->kind(), $this->json->checksum($entry->data), $this->now(), $sourced->files, $sourced->items);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $data
     * @param ?list<RecordReference> $items
     */
    private function publish(Target $target, RecordReference $source, string $fortletId, PublicationKind $kind, array|\stdClass|\JsonSerializable $data, FileUsage $files = new FileUsage(), ?array $items = null): Outcome
    {
        $failure = $this->uploader->upload($target, $files)->outcomeFor($files);
        if ($failure !== null) {
            $this->repository->recordFailure($source, $target, $fortletId, $kind, $failure, $this->now());

            return $failure;
        }
        $outcome = $kind === PublicationKind::Page
            ? $this->client->publishPage($target, $fortletId, $data)
            : $this->client->publishItem($target, $fortletId, $data);

        if ($outcome->isSuccess()) {
            $this->repository->recordSuccess($source, $target, $fortletId, $kind, $this->json->checksum($data), $this->now(), $files, $items);
        } else {
            $this->repository->recordFailure($source, $target, $fortletId, $kind, $outcome, $this->now());
        }

        return $outcome;
    }

    /**
     * The result of all entries, in their order: the refused ones with their upload failure,
     * the others with the outcome of the batch that sent them.
     *
     * @param array<int, Outcome> $refused by index of the entry
     * @param list<int> $sentIndexes indexes of the entries sent, in the order of the batch
     */
    private function merge(int $count, array $refused, array $sentIndexes, BatchResult $sent): BatchResult
    {
        if ($refused === []) {
            return $sent;
        }
        $outcomes = [];
        $position = array_flip($sentIndexes);
        for ($index = 0; $index < $count; $index++) {
            $outcomes[] = $refused[$index]
                ?? $sent->outcomes[$position[$index] ?? -1]
                ?? $sent->requestFailure
                ?? Outcome::failed(null, 'No result for this entry');
        }

        return new BatchResult($outcomes, $sent->requestFailure);
    }

    private function remove(Target $target, RecordReference $source, string $fortletId, PublicationKind $kind): Outcome
    {
        $outcome = $kind === PublicationKind::Page
            ? $this->client->removePage($target, $fortletId)
            : $this->client->removeItem($target, $fortletId);

        if ($outcome->isSuccess()) {
            $this->repository->recordRemoval($source, $target);
        } else {
            $this->repository->recordFailure($source, $target, $fortletId, $kind, $outcome, $this->now());
        }

        return $outcome;
    }

    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
