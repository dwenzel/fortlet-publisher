<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Support;

use Dwenzel\FortletPublisher\Client\BatchResult;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Configuration\Target;

/**
 * Records the requests it is asked to send and answers with queued outcomes
 * (success when the queue is empty).
 */
final class FakeTargetClient implements TargetClient
{
    /** @var list<array{string, string, string, mixed}> operation, target, id, data */
    public array $requests = [];

    /** @var list<Outcome> */
    private array $outcomes = [];

    /** The answer to types(); an empty list unless a test sets it. */
    public TypeList|Outcome|null $types = null;

    /** Number of times the types were read. */
    public int $typeRequests = 0;

    public function types(Target $target): TypeList|Outcome
    {
        $this->typeRequests++;

        return $this->types ?? new TypeList([]);
    }

    /** @var list<string> digests of the files the target holds */
    public array $heldFiles = [];

    /** @var array<string, Outcome> answers to uploads by digest; success otherwise */
    public array $uploadAnswers = [];

    /** @var list<array{string, string, string, string}> target, digest, media type, content */
    public array $uploads = [];

    /** @var list<list<string>> the digests of each question for missing files */
    public array $missingRequests = [];

    /** The answer to every question for missing files, instead of the files not held. */
    public ?Outcome $missingAnswer = null;

    public function missingFiles(Target $target, array $digests): array|Outcome
    {
        $this->missingRequests[] = $digests;
        if ($this->missingAnswer !== null) {
            return $this->missingAnswer;
        }

        return array_values(array_diff(array_unique($digests), $this->heldFiles));
    }

    public function uploadFile(Target $target, string $digest, string $mediaType, string $path): Outcome
    {
        $this->uploads[] = [$target->identifier, $digest, $mediaType, (string)file_get_contents($path)];
        $outcome = $this->uploadAnswers[$digest] ?? Outcome::success(201);
        if ($outcome->isSuccess()) {
            $this->heldFiles[] = $digest;
        }

        return $outcome;
    }

    public function willAnswer(Outcome ...$outcomes): void
    {
        $this->outcomes = array_values([...$this->outcomes, ...$outcomes]);
    }

    public function publishPage(Target $target, string $id, array|\stdClass|\JsonSerializable $page): Outcome
    {
        return $this->answer('publishPage', $target, $id, $page);
    }

    public function publishItem(Target $target, string $id, array|\stdClass|\JsonSerializable $item): Outcome
    {
        return $this->answer('publishItem', $target, $id, $item);
    }

    /**
     * Recorded with the id "name" or "name@locale".
     */
    public function publishShared(Target $target, string $name, ?string $locale, array $document): Outcome
    {
        return $this->answer('publishShared', $target, $name . ($locale !== null ? '@' . $locale : ''), $document);
    }

    public function removePage(Target $target, string $id): Outcome
    {
        return $this->answer('removePage', $target, $id, null);
    }

    public function removeItem(Target $target, string $id): Outcome
    {
        return $this->answer('removeItem', $target, $id, null);
    }

    /**
     * Recorded as one request per entry ("batch:publishPage", "batch:removePage", ...), answered
     * from the queued outcomes in turn; a queued batch failure answers every entry.
     */
    public function batch(Target $target, array $entries): BatchResult
    {
        $this->batches++;
        $failure = $this->batchFailures === [] ? null : array_shift($this->batchFailures);
        $outcomes = [];
        foreach ($entries as $entry) {
            $operation = 'batch:' . $entry->action . ucfirst($entry->kind);
            if ($failure !== null) {
                $this->requests[] = [$operation, $target->identifier, $entry->id, $entry->data];
                $outcomes[] = $failure;
                continue;
            }
            $outcomes[] = $this->answer($operation, $target, $entry->id, $entry->data);
        }

        if ($this->afterBatch !== null) {
            ($this->afterBatch)();
        }

        return new BatchResult($outcomes, $failure);
    }

    /** Called after each batch request, for example to change the state the sender meets next. */
    public ?\Closure $afterBatch = null;

    /** Number of batch requests. */
    public int $batches = 0;

    /** @var list<Outcome> failures of whole batch requests, one per request in turn */
    public array $batchFailures = [];

    private function answer(string $operation, Target $target, string $id, mixed $data): Outcome
    {
        $this->requests[] = [$operation, $target->identifier, $id, $data];

        return array_shift($this->outcomes) ?? Outcome::success(200);
    }
}
