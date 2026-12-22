<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Client;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Sends one page or item per request to the backend endpoints of the
 * Fortlet API 1.0.0.
 *
 * - Page: PUT /api/v1/backend/pages/{id}; if the target answers 404 the page
 *   is new and is created with POST /api/v1/backend/pages.
 * - Item: POST /api/v1/backend/items creates or replaces.
 * - Removal: DELETE; 404 counts as success.
 * - Shared document: PUT /api/v1/backend/shared/{name}[?locale=…] creates or replaces.
 * - Files: POST /api/v1/backend/files/missing asks which files the target lacks;
 *   PUT /api/v1/backend/files/{digest} uploads the content.
 *
 * Requests use TYPO3's HTTP settings (proxy, TLS) and time out after
 * TIMEOUT seconds, uploads after UPLOAD_TIMEOUT seconds. The API key is sent in the X-Api-Key header and is never
 * part of an outcome message or a log entry.
 */
final readonly class HttpTargetClient implements TargetClient
{
    public const TIMEOUT = 10.0;
    public const UPLOAD_TIMEOUT = 60.0;
    /** Digests per request asking for missing files. */
    public const MISSING_CHUNK = 500;
    public const MAX_MESSAGE_LENGTH = 500;

    private const PAGES = '/api/v1/backend/pages';
    private const ITEMS = '/api/v1/backend/items';
    private const TYPES = '/api/v1/types';
    private const SHARED = '/api/v1/backend/shared';
    private const BATCH = '/api/v1/backend/batch';
    private const FILES = '/api/v1/backend/files';
    private const BATCH_STATUS = ['created' => 201, 'replaced' => 200, 'removed' => 204];

    public function __construct(
        private RequestFactory $requestFactory,
        private CanonicalJson $json,
        private LoggerInterface $logger,
    ) {}

    public function publishPage(Target $target, string $id, array|\stdClass|\JsonSerializable $page): Outcome
    {
        $body = $this->encode($target, $page);
        if ($body instanceof Outcome) {
            return $body;
        }

        $response = $this->send($target, 'PUT', self::PAGES . '/' . rawurlencode($id), $body);
        if ($response instanceof ResponseInterface && $response->getStatusCode() === 404) {
            $response = $this->send($target, 'POST', self::PAGES, $body);
        }

        return $this->report($target, 'publish page ' . $id, $this->outcome($response));
    }

    public function publishItem(Target $target, string $id, array|\stdClass|\JsonSerializable $item): Outcome
    {
        $body = $this->encode($target, $item);
        if ($body instanceof Outcome) {
            return $body;
        }

        return $this->report($target, 'publish item ' . $id, $this->outcome($this->send($target, 'POST', self::ITEMS, $body)));
    }

    public function removePage(Target $target, string $id): Outcome
    {
        return $this->report($target, 'remove page ' . $id, $this->removal($this->send($target, 'DELETE', self::PAGES . '/' . rawurlencode($id))));
    }

    public function removeItem(Target $target, string $id): Outcome
    {
        return $this->report($target, 'remove item ' . $id, $this->removal($this->send($target, 'DELETE', self::ITEMS . '/' . rawurlencode($id))));
    }

    public function publishShared(Target $target, string $name, ?string $locale, array $document): Outcome
    {
        $body = $this->encode($target, $document === [] ? new \stdClass() : $document);
        if ($body instanceof Outcome) {
            return $body;
        }
        $path = self::SHARED . '/' . rawurlencode($name) . ($locale !== null ? '?locale=' . rawurlencode($locale) : '');

        return $this->report(
            $target,
            'publish shared ' . $name . ($locale !== null ? ' (' . $locale . ')' : ''),
            $this->outcome($this->send($target, 'PUT', $path, $body)),
        );
    }

    public function batch(Target $target, array $entries): BatchResult
    {
        if ($entries === []) {
            return new BatchResult([]);
        }
        $body = $this->encode($target, ['entries' => array_map(static fn(BatchEntry $entry): array => $entry->toArray(), $entries)]);
        if ($body instanceof Outcome) {
            return BatchResult::failed(count($entries), $body);
        }
        $action = sprintf('batch of %d entries', count($entries));
        $response = $this->send($target, 'POST', self::BATCH, $body);
        if (!$response instanceof ResponseInterface || $response->getStatusCode() !== 200) {
            return BatchResult::failed(count($entries), $this->report($target, $action, $this->outcome($response)));
        }
        try {
            $data = json_decode((string)$response->getBody(), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        $results = is_array($data) && is_array($data['results'] ?? null) ? $data['results'] : null;
        if ($results === null) {
            return BatchResult::failed(count($entries), $this->report($target, $action, Outcome::failed(200, 'The batch answer is not a list of results')));
        }
        $byIndex = [];
        foreach ($results as $result) {
            if (is_array($result) && is_int($result['index'] ?? null)) {
                $byIndex[$result['index']] = $result;
            }
        }
        $outcomes = [];
        foreach ($entries as $index => $entry) {
            $result = $byIndex[$index] ?? null;
            $outcome = $result === null
                ? Outcome::failed(200, 'The batch answer has no result for this entry')
                : $this->batchOutcome($entry, $result);
            $outcomes[] = $this->report($target, $entry->action . ' ' . $entry->kind . ' ' . $entry->id . ' (batch)', $outcome);
        }

        return new BatchResult($outcomes);
    }

    /**
     * The outcome of one entry, as the single request's answer would give it.
     *
     * @param array<array-key, mixed> $result
     */
    private function batchOutcome(BatchEntry $entry, array $result): Outcome
    {
        $status = $result['status'] ?? null;
        if (is_string($status) && isset(self::BATCH_STATUS[$status])) {
            return Outcome::success(self::BATCH_STATUS[$status]);
        }
        $code = is_int($result['statusCode'] ?? null) ? $result['statusCode'] : 400;
        if ($entry->isRemoval() && $code === 404) {
            return Outcome::success(404);
        }
        $message = is_string($result['error'] ?? null) ? $result['error'] : 'Rejected in the batch';
        $violations = [];
        foreach (is_array($result['violations'] ?? null) ? $result['violations'] : [] as $violation) {
            if (is_array($violation) && is_string($violation['location'] ?? null) && is_string($violation['message'] ?? null)) {
                $violations[] = new Violation($violation['location'], $violation['message']);
            }
        }

        return match (true) {
            $code === 400 => Outcome::rejected($code, $message, $violations),
            $code === 401, $code === 403 => Outcome::notAuthorised($code, $message),
            $code === 409 => Outcome::conflict($code, $message),
            default => Outcome::failed($code, $message),
        };
    }

    public function missingFiles(Target $target, array $digests): array|Outcome
    {
        $missing = [];
        foreach (array_chunk(array_values(array_unique($digests)), self::MISSING_CHUNK) as $chunk) {
            $body = $this->encode($target, ['digests' => $chunk]);
            if ($body instanceof Outcome) {
                return $body;
            }
            $action = sprintf('ask for %d files', count($chunk));
            $response = $this->send($target, 'POST', self::FILES . '/missing', $body);
            if (!$response instanceof ResponseInterface || $response->getStatusCode() !== 200) {
                return $this->report($target, $action, $this->outcome($response));
            }
            try {
                $data = json_decode((string)$response->getBody(), true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $data = null;
            }
            $answer = is_array($data) && is_array($data['missing'] ?? null) ? $data['missing'] : null;
            if ($answer === null) {
                return $this->report($target, $action, Outcome::failed(200, 'The answer is not a list of missing files'));
            }
            foreach ($answer as $digest) {
                if (is_string($digest) && in_array($digest, $chunk, true)) {
                    $missing[] = $digest;
                }
            }
        }

        return array_values(array_unique($missing));
    }

    public function uploadFile(Target $target, string $digest, string $mediaType, string $path): Outcome
    {
        $action = 'upload file ' . $digest;
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            return $this->report($target, $action, Outcome::failed(null, 'The file could not be read'));
        }
        try {
            $response = $this->send($target, 'PUT', self::FILES . '/' . rawurlencode($digest), $stream, $mediaType, self::UPLOAD_TIMEOUT);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if ($response instanceof ResponseInterface && in_array($response->getStatusCode(), [413, 415], true)) {
            return $this->report($target, $action, Outcome::failed($response->getStatusCode(), $this->answer($response)['message']));
        }

        return $this->report($target, $action, $this->outcome($response));
    }

    public function types(Target $target): TypeList|Outcome
    {
        $response = $this->send($target, 'GET', self::TYPES);
        if (!$response instanceof ResponseInterface || $response->getStatusCode() !== 200) {
            return $this->report($target, 'read types', $this->outcome($response));
        }
        try {
            return TypeList::fromSummaries(json_decode((string)$response->getBody(), true, 64, JSON_THROW_ON_ERROR));
        } catch (\JsonException $exception) {
            return $this->report($target, 'read types', Outcome::failed(200, 'The type list is not valid JSON: ' . $exception->getMessage()));
        }
    }

    /**
     * @param array<string, mixed>|\stdClass|\JsonSerializable $data
     */
    private function encode(Target $target, array|\stdClass|\JsonSerializable $data): string|Outcome
    {
        try {
            return $this->json->encode($data);
        } catch (\JsonException $exception) {
            return Outcome::failed(null, $this->clean($target, 'The data could not be encoded as JSON: ' . $exception->getMessage()));
        }
    }

    /**
     * @param string|resource|null $body
     * @return ResponseInterface|Outcome the answer, or a failed outcome if there was none
     */
    private function send(Target $target, string $method, string $path, mixed $body = null, string $contentType = 'application/json', float $timeout = self::TIMEOUT): ResponseInterface|Outcome
    {
        $options = [
            'headers' => [
                'X-Api-Key' => $target->apiKey(),
                'Accept' => 'application/json',
            ],
            'http_errors' => false,
            'timeout' => $timeout,
            'connect_timeout' => self::TIMEOUT,
        ];
        if ($body !== null) {
            $options['headers']['Content-Type'] = $contentType;
            $options['body'] = $body;
        }

        try {
            return $this->requestFactory->request($target->url($path), $method, $options);
        } catch (GuzzleException $exception) {
            return Outcome::failed(null, $this->clean(
                $target,
                sprintf('Target "%s" (%s) could not be reached: %s', $target->identifier, $target->baseUrl, $exception->getMessage()),
            ));
        }
    }

    private function outcome(ResponseInterface|Outcome $response): Outcome
    {
        if ($response instanceof Outcome) {
            return $response;
        }
        $status = $response->getStatusCode();
        $answer = $this->answer($response);

        return match (true) {
            $status >= 200 && $status < 300 => Outcome::success($status),
            $status === 400 => Outcome::rejected($status, $answer['message'], $answer['violations']),
            $status === 401, $status === 403 => Outcome::notAuthorised($status, $answer['message']),
            $status === 409 => Outcome::conflict($status, $answer['message']),
            default => Outcome::failed($status, $answer['message']),
        };
    }

    private function removal(ResponseInterface|Outcome $response): Outcome
    {
        if ($response instanceof ResponseInterface && $response->getStatusCode() === 404) {
            return Outcome::success(404);
        }

        return $this->outcome($response);
    }

    /**
     * Message and violations of an error answer ({error, violations: [{location, message}]}).
     * Not shortened here: the API key is removed first, see clean().
     *
     * @return array{message: string, violations: list<Violation>}
     */
    private function answer(ResponseInterface $response): array
    {
        $body = (string)$response->getBody();
        $fallback = trim($body) !== '' ? $body : $response->getReasonPhrase();
        try {
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['message' => $fallback, 'violations' => []];
        }
        if (!is_array($data)) {
            return ['message' => $fallback, 'violations' => []];
        }

        $message = $data['error'] ?? $data['message'] ?? $fallback;
        $violations = [];
        foreach (is_array($data['violations'] ?? null) ? $data['violations'] : [] as $violation) {
            if (is_array($violation) && is_string($violation['location'] ?? null) && is_string($violation['message'] ?? null)) {
                $violations[] = new Violation($violation['location'], $violation['message']);
            }
        }

        return ['message' => is_string($message) ? $message : $fallback, 'violations' => $violations];
    }

    private function report(Target $target, string $action, Outcome $outcome): Outcome
    {
        $outcome = $this->withoutKey($target, $outcome);
        $context = [
            'site' => $target->siteIdentifier,
            'target' => $target->identifier,
            'action' => $action,
            'outcome' => $outcome->kind->value,
            'status' => $outcome->statusCode,
            'message' => $outcome->message,
        ];
        if ($outcome->isSuccess()) {
            $this->logger->info('Fortlet {action} on target {target}: {outcome}', $context);
        } else {
            $this->logger->warning('Fortlet {action} on target {target}: {outcome} ({status}) {message}', $context);
        }

        return $outcome;
    }

    private function withoutKey(Target $target, Outcome $outcome): Outcome
    {
        $message = $this->clean($target, $outcome->message);
        $violations = array_map(
            fn(Violation $violation): Violation => new Violation($this->clean($target, $violation->location), $this->clean($target, $violation->message)),
            $outcome->violations,
        );

        return match ($outcome->kind) {
            OutcomeKind::Success => $outcome,
            OutcomeKind::Rejected => Outcome::rejected((int)$outcome->statusCode, $message, $violations),
            OutcomeKind::NotAuthorised => Outcome::notAuthorised((int)$outcome->statusCode, $message),
            OutcomeKind::Conflict => Outcome::conflict((int)$outcome->statusCode, $message),
            OutcomeKind::Failed => Outcome::failed($outcome->statusCode, $message),
        };
    }

    /**
     * Removes the API key from a text and shortens it.
     */
    private function clean(Target $target, string $text): string
    {
        $key = $target->apiKey();

        return $this->shorten($key === '' ? $text : str_replace($key, '***', $text));
    }

    private function shorten(string $text): string
    {
        $text = trim($text);

        return mb_strlen($text) > self::MAX_MESSAGE_LENGTH
            ? mb_substr($text, 0, self::MAX_MESSAGE_LENGTH - 1) . '…'
            : $text;
    }
}
