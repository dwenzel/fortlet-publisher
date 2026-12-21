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
use TYPO3\CMS\Core\Context\Context;

/**
 * Sends a page or item to a target through the client and records the
 * outcome for the source record.
 *
 * The checksum is computed from exactly the data handed to the client.
 * Permissions are not checked here; callers do that.
 */
final readonly class Publisher
{
    public function __construct(
        private TargetClient $client,
        private PublicationRepository $repository,
        private CanonicalJson $json,
        private Context $context,
    ) {}

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $page
     * @param FileUsage $files the files and file reference fields the page's data used
     */
    public function publishPage(Target $target, RecordReference $source, string $fortletId, array|\stdClass|\JsonSerializable $page, FileUsage $files = new FileUsage()): Outcome
    {
        return $this->publish($target, $source, $fortletId, PublicationKind::Page, $page, $files);
    }

    /**
     * Records that the target holds the page's data as it is now, without sending it.
     */
    public function confirmPage(Target $target, RecordReference $source, FileUsage $files): void
    {
        $this->repository->recordConfirmation($source, $target, $files, $this->now());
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
        $result = $this->client->batch($target, array_map(static fn(SourcedEntry $entry): BatchEntry => $entry->entry, $entries));
        foreach ($entries as $index => $sourced) {
            $outcome = $result->outcomes[$index] ?? $result->requestFailure ?? Outcome::failed(null, 'No result for this entry');
            $entry = $sourced->entry;
            if (!$outcome->isSuccess()) {
                $this->repository->recordFailure($sourced->source, $target, $entry->id, $sourced->kind(), $outcome, $this->now());
            } elseif ($entry->isRemoval()) {
                $this->repository->recordRemoval($sourced->source, $target);
            } elseif ($entry->data !== null) {
                $this->repository->recordSuccess($sourced->source, $target, $entry->id, $sourced->kind(), $this->json->checksum($entry->data), $this->now(), $sourced->files);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $data
     */
    private function publish(Target $target, RecordReference $source, string $fortletId, PublicationKind $kind, array|\stdClass|\JsonSerializable $data, FileUsage $files = new FileUsage()): Outcome
    {
        $outcome = $kind === PublicationKind::Page
            ? $this->client->publishPage($target, $fortletId, $data)
            : $this->client->publishItem($target, $fortletId, $data);

        if ($outcome->isSuccess()) {
            $this->repository->recordSuccess($source, $target, $fortletId, $kind, $this->json->checksum($data), $this->now(), $files);
        } else {
            $this->repository->recordFailure($source, $target, $fortletId, $kind, $outcome, $this->now());
        }

        return $outcome;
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
