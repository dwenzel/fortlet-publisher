<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Client;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Client\HttpTargetClient;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Json\CanonicalJson;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\AbstractLogger;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Answers are shaped as the Fortlet API 1.0.0 gives them.
 */
final class HttpTargetClientTest extends UnitTestCase
{
    private const KEY = 'top-secret-api-key-4711';
    private const PAGE_ID = '86f7183b-4975-5ded-a6a6-b48ea842aa2a';
    private const ITEM_ID = '306f7506-91f6-5db7-a10a-486b4fd31f87';

    /** @var list<array{method: string, uri: string, options: array<string, mixed>}> */
    private array $requests = [];

    /** @var list<ResponseInterface|\Throwable> */
    private array $answers = [];

    /** @var list<array{level: mixed, message: string, context: array<array-key, mixed>}> */
    private array $logs = [];

    private Target $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->target = new Target('main', 'preview', 'Preview', 'https://preview.example.org', self::KEY);
    }

    private function subject(): HttpTargetClient
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(
            function (string $uri, string $method = 'GET', array $options = []): ResponseInterface {
                /** @var array<string, mixed> $options */
                $this->requests[] = ['method' => $method, 'uri' => $uri, 'options' => $options];
                $answer = array_shift($this->answers);
                if ($answer instanceof \Throwable) {
                    throw $answer;
                }
                if ($answer === null) {
                    self::fail('Unexpected request ' . $method . ' ' . $uri);
                }

                return $answer;
            }
        );
        $test = $this;
        $logger = new class ($test) extends AbstractLogger {
            public function __construct(private readonly HttpTargetClientTest $test) {}

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->test->recordLog($level, (string)$message, $context);
            }
        };

        return new HttpTargetClient($requestFactory, new CanonicalJson(), $logger);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function recordLog(mixed $level, string $message, array $context): void
    {
        $this->logs[] = ['level' => $level, 'message' => $message, 'context' => $context];
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string)json_encode($body));
    }

    /**
     * @return array<string, mixed>
     */
    private static function page(): array
    {
        return ['id' => self::PAGE_ID, 'slug' => 'about', 'type' => 'default', 'data' => ['title' => 'About'], 'slots' => new \stdClass()];
    }

    /**
     * @return array<string, mixed>
     */
    private function options(int $request): array
    {
        return $this->requests[$request]['options'];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function headers(int $request): array
    {
        $headers = $this->options($request)['headers'] ?? null;
        self::assertIsArray($headers);

        return $headers;
    }

    #[Test]
    public function pageKnownToTheTargetIsReplacedWithPut(): void
    {
        $this->answers = [self::json(200, ['success' => true])];

        $outcome = $this->subject()->publishPage($this->target, self::PAGE_ID, self::page());

        self::assertTrue($outcome->isSuccess());
        self::assertCount(1, $this->requests);
        self::assertSame('PUT', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/backend/pages/' . self::PAGE_ID, $this->requests[0]['uri']);
        self::assertSame(self::KEY, $this->headers(0)['X-Api-Key']);
        self::assertSame('application/json', $this->headers(0)['Content-Type']);
        self::assertSame((new CanonicalJson())->encode(self::page()), $this->options(0)['body']);
    }

    #[Test]
    public function newPageIsCreatedWithPostAfterA404(): void
    {
        $this->answers = [self::json(404, ['error' => 'Page not found']), self::json(201, ['success' => true, 'id' => self::PAGE_ID])];

        $outcome = $this->subject()->publishPage($this->target, self::PAGE_ID, self::page());

        self::assertTrue($outcome->isSuccess());
        self::assertSame(201, $outcome->statusCode);
        self::assertSame(['PUT', 'POST'], array_column($this->requests, 'method'));
        self::assertSame('https://preview.example.org/api/v1/backend/pages', $this->requests[1]['uri']);
        self::assertSame($this->options(0)['body'], $this->options(1)['body']);
    }

    #[Test]
    public function itemIsCreatedOrReplacedWithPost(): void
    {
        $this->answers = [self::json(201, ['success' => true, 'id' => self::ITEM_ID])];

        $outcome = $this->subject()->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID, 'type' => 'news', 'data' => ['title' => 'News']]);

        self::assertTrue($outcome->isSuccess());
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/backend/items', $this->requests[0]['uri']);
    }

    #[Test]
    public function sharedDocumentIsPutPerLocale(): void
    {
        $this->answers = [self::json(201, ['name' => 'lang', 'locale' => 'de-DE'])];

        $outcome = $this->subject()->publishShared($this->target, 'lang', 'de-DE', ['label' => ['menu' => 'Menü']]);

        self::assertTrue($outcome->isSuccess());
        self::assertSame('PUT', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/backend/shared/lang?locale=de-DE', $this->requests[0]['uri']);
        self::assertSame('{"label":{"menu":"Menü"}}', $this->options(0)['body'] ?? null);
    }

    #[Test]
    public function globalSharedDocumentHasNoLocaleAndEmptyIsAnObject(): void
    {
        $this->answers = [self::json(200, ['name' => 'settings'])];

        $outcome = $this->subject()->publishShared($this->target, 'settings', null, []);

        self::assertTrue($outcome->isSuccess());
        self::assertSame('https://preview.example.org/api/v1/backend/shared/settings', $this->requests[0]['uri']);
        self::assertSame('{}', $this->options(0)['body'] ?? null);
    }

    #[Test]
    public function sharedNameTheSetDoesNotDeclareIsRejected(): void
    {
        $this->answers = [self::json(400, ['error' => 'The template set declares no shared data "lang"; declared: none'])];

        $outcome = $this->subject()->publishShared($this->target, 'lang', 'de-DE', ['a' => 'b']);

        self::assertSame(OutcomeKind::Rejected, $outcome->kind);
        self::assertStringContainsString('declares no shared data', $outcome->message);
    }

    #[Test]
    public function itemEmbeddedElsewhereIsAConflict(): void
    {
        $message = 'Item ' . self::ITEM_ID . ' is embedded in page ' . self::PAGE_ID . '; write or remove it with that page';
        $this->answers = [self::json(409, ['error' => $message, 'holder' => ['kind' => 'page', 'id' => self::PAGE_ID]])];

        $outcome = $this->subject()->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID]);

        self::assertSame(OutcomeKind::Conflict, $outcome->kind);
        self::assertSame(409, $outcome->statusCode);
        self::assertSame($message, $outcome->message);
    }

    #[Test]
    public function storedPageIsRemovedWithDelete(): void
    {
        $this->answers = [new Response(204)];

        $outcome = $this->subject()->removePage($this->target, self::PAGE_ID);

        self::assertTrue($outcome->isSuccess());
        self::assertSame('DELETE', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/backend/pages/' . self::PAGE_ID, $this->requests[0]['uri']);
        self::assertArrayNotHasKey('body', $this->options(0));
    }

    #[Test]
    public function removingAnUnknownItemIsASuccess(): void
    {
        $this->answers = [self::json(404, ['error' => 'Item not found'])];

        $outcome = $this->subject()->removeItem($this->target, self::ITEM_ID);

        self::assertTrue($outcome->isSuccess());
        self::assertSame('https://preview.example.org/api/v1/backend/items/' . self::ITEM_ID, $this->requests[0]['uri']);
    }

    #[Test]
    public function removingAPageWithChildPagesIsRejected(): void
    {
        $this->answers = [self::json(400, ['error' => 'Cannot delete a page that has child pages'])];

        $outcome = $this->subject()->removePage($this->target, self::PAGE_ID);

        self::assertSame(OutcomeKind::Rejected, $outcome->kind);
        self::assertSame('Cannot delete a page that has child pages', $outcome->message);
    }

    #[Test]
    public function removingAnEmbeddedItemIsAConflict(): void
    {
        $this->answers = [self::json(409, ['error' => 'embedded'])];

        self::assertSame(OutcomeKind::Conflict, $this->subject()->removeItem($this->target, self::ITEM_ID)->kind);
    }

    #[Test]
    public function validationErrorsAreReportedWithLocations(): void
    {
        $this->answers = [self::json(400, ['error' => 'Invalid page', 'violations' => [
            ['location' => '/data/title', 'message' => 'is required'],
            ['location' => '/slots/main/0/type', 'message' => 'is not defined'],
        ]])];

        $outcome = $this->subject()->publishPage($this->target, self::PAGE_ID, self::page());

        self::assertSame(OutcomeKind::Rejected, $outcome->kind);
        self::assertSame(400, $outcome->statusCode);
        self::assertSame('Invalid page', $outcome->message);
        self::assertCount(2, $outcome->violations);
        self::assertSame('/data/title', $outcome->violations[0]->location);
        self::assertSame('is required', $outcome->violations[0]->message);
        self::assertSame('/slots/main/0/type', $outcome->violations[1]->location);
        self::assertSame('is not defined', $outcome->violations[1]->message);
    }

    #[Test]
    public function wrongApiKeyIsNotAuthorised(): void
    {
        $this->answers = [self::json(401, ['error' => 'Unauthorized: Invalid or missing API key'])];

        $outcome = $this->subject()->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID]);

        self::assertSame(OutcomeKind::NotAuthorised, $outcome->kind);
        self::assertSame(401, $outcome->statusCode);
    }

    #[Test]
    public function unreachableTargetFailsWithoutStatusAndNamesTheTarget(): void
    {
        $this->answers = [new ConnectException('cURL error 7: Failed to connect to preview.example.org', new Request('PUT', 'https://preview.example.org'))];

        $outcome = $this->subject()->publishPage($this->target, self::PAGE_ID, self::page());

        self::assertSame(OutcomeKind::Failed, $outcome->kind);
        self::assertNull($outcome->statusCode);
        self::assertStringContainsString('"preview"', $outcome->message);
        self::assertStringContainsString('could not be reached', $outcome->message);
    }

    #[Test]
    public function serverErrorFailsWithItsStatus(): void
    {
        $this->answers = [new Response(500, [], 'Internal Server Error')];

        $outcome = $this->subject()->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID]);

        self::assertSame(OutcomeKind::Failed, $outcome->kind);
        self::assertSame(500, $outcome->statusCode);
        self::assertSame('Internal Server Error', $outcome->message);
    }

    #[Test]
    public function requestsAreBoundedInTimeAndDoNotThrowOnErrorAnswers(): void
    {
        $this->answers = [new Response(204)];

        $this->subject()->removeItem($this->target, self::ITEM_ID);

        self::assertSame(HttpTargetClient::TIMEOUT, $this->options(0)['timeout']);
        self::assertSame(10.0, HttpTargetClient::TIMEOUT);
        self::assertFalse($this->options(0)['http_errors']);
    }

    #[Test]
    public function dataThatCannotBeEncodedFailsWithoutARequest(): void
    {
        $outcome = $this->subject()->publishItem($this->target, self::ITEM_ID, ['title' => "\xB1\x31"]);

        self::assertSame(OutcomeKind::Failed, $outcome->kind);
        self::assertSame([], $this->requests);
    }

    #[Test]
    public function apiKeyNeverReachesMessagesOrLogs(): void
    {
        $this->answers = [
            self::json(400, ['error' => 'Bad key ' . self::KEY, 'violations' => [['location' => '/x', 'message' => 'echo ' . self::KEY]]]),
            new ConnectException('Failed with header X-Api-Key: ' . self::KEY, new Request('POST', 'https://preview.example.org')),
            new Response(500, [], 'Server says ' . self::KEY),
        ];
        $subject = $this->subject();

        $outcomes = [
            $subject->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID]),
            $subject->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID]),
            $subject->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID]),
        ];

        foreach ($outcomes as $outcome) {
            self::assertStringNotContainsString(self::KEY, $outcome->message);
            foreach ($outcome->violations as $violation) {
                self::assertStringNotContainsString(self::KEY, $violation->message);
            }
        }
        self::assertCount(3, $this->logs);
        foreach ($this->logs as $log) {
            self::assertStringNotContainsString(self::KEY, $log['message']);
            self::assertStringNotContainsString(self::KEY, (string)json_encode($log['context']));
        }
    }

    #[Test]
    public function longAnswersAreShortened(): void
    {
        $this->answers = [new Response(502, [], str_repeat('x', 5000) . self::KEY)];

        $outcome = $this->subject()->publishItem($this->target, self::ITEM_ID, ['id' => self::ITEM_ID]);

        self::assertSame(HttpTargetClient::MAX_MESSAGE_LENGTH, mb_strlen($outcome->message));
        self::assertStringNotContainsString(substr(self::KEY, 0, 6), $outcome->message);
    }

    #[Test]
    public function failuresAreLoggedAsWarningsAndSuccessesAsInfo(): void
    {
        $this->answers = [new Response(204), new Response(500)];
        $subject = $this->subject();

        $subject->removeItem($this->target, self::ITEM_ID);
        $subject->removeItem($this->target, self::ITEM_ID);

        self::assertSame(['info', 'warning'], array_column($this->logs, 'level'));
        self::assertSame('preview', $this->logs[1]['context']['target']);
        self::assertSame(500, $this->logs[1]['context']['status']);
    }

    #[Test]
    public function typesAreReadWithTheirSlots(): void
    {
        $this->answers = [new Response(200, ['Content-Type' => 'application/json'], (string)json_encode([
            ['name' => 'article', 'kind' => 'page', 'base' => null, 'slots' => ['main' => new \stdClass()], 'delivery' => 'template', 'template' => null],
            ['name' => 'text', 'kind' => 'item', 'base' => null, 'slots' => new \stdClass(), 'delivery' => 'template', 'template' => null],
        ]))];

        $types = $this->subject()->types($this->target);

        self::assertInstanceOf(TypeList::class, $types);
        self::assertSame('GET', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/types', $this->requests[0]['uri']);
        self::assertTrue($types->has('page', 'article'));
        self::assertTrue($types->hasSlot('page', 'article', 'main'));
        self::assertFalse($types->hasSlot('page', 'article', 'aside'));
        self::assertTrue($types->has('item', 'text'));
        self::assertFalse($types->has('page', 'text'), 'kinds are separate');
    }

    #[Test]
    public function typesOfAnUnreachableTarget(): void
    {
        $this->answers = [new ConnectException('Connection refused', new Request('GET', 'https://preview.example.org/api/v1/types'))];

        $types = $this->subject()->types($this->target);

        self::assertInstanceOf(Outcome::class, $types);
        self::assertNull($types->statusCode);
    }

    /**
     * @return list<BatchEntry>
     */
    private static function batchEntries(): array
    {
        return [
            BatchEntry::publishPage(self::PAGE_ID, ['id' => self::PAGE_ID, 'name' => 'Team', 'slug' => 'team']),
            BatchEntry::removePage('0b7c6e1d-2a4f-4e8b-9c3d-5f6a7b8c9d01'),
            BatchEntry::removeItem(self::ITEM_ID),
        ];
    }

    #[Test]
    public function batchSendsTheEntriesAndReportsEachResult(): void
    {
        $this->answers = [self::json(200, [
            'applied' => 2,
            'rejected' => 1,
            'results' => [
                ['index' => 1, 'action' => 'remove', 'kind' => 'page', 'status' => 'removed'],
                ['index' => 0, 'action' => 'publish', 'kind' => 'page', 'status' => 'rejected', 'statusCode' => 400, 'error' => 'Invalid page', 'violations' => [['location' => '/parent', 'message' => 'parent page is not stored']]],
                ['index' => 2, 'action' => 'remove', 'kind' => 'item', 'status' => 'rejected', 'statusCode' => 404, 'error' => 'Item not found'],
            ],
        ])];

        $result = $this->subject()->batch($this->target, self::batchEntries());
        $outcomes = $result->outcomes;

        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/backend/batch', $this->requests[0]['uri']);
        self::assertIsString($this->requests[0]['options']['body'] ?? null);
        self::assertSame([
            'entries' => [
                ['action' => 'publish', 'page' => ['id' => self::PAGE_ID, 'name' => 'Team', 'slug' => 'team']],
                ['action' => 'remove', 'page' => '0b7c6e1d-2a4f-4e8b-9c3d-5f6a7b8c9d01'],
                ['action' => 'remove', 'item' => self::ITEM_ID],
            ],
        ], json_decode($this->requests[0]['options']['body'], true));
        self::assertCount(3, $outcomes);
        self::assertSame(OutcomeKind::Rejected, $outcomes[0]->kind);
        self::assertSame('Invalid page', $outcomes[0]->message);
        self::assertSame('/parent', $outcomes[0]->violations[0]->location);
        self::assertTrue($outcomes[1]->isSuccess());
        self::assertTrue($outcomes[2]->isSuccess(), 'removing what the target does not store counts as success');
        self::assertNull($result->requestFailure);
    }

    #[Test]
    public function refusedApiKeyAppliesToEveryEntry(): void
    {
        $this->answers = [self::json(401, ['error' => 'Unauthorized'])];

        $result = $this->subject()->batch($this->target, self::batchEntries());
        $outcomes = $result->outcomes;

        self::assertCount(3, $outcomes);
        self::assertSame(OutcomeKind::NotAuthorised, $result->requestFailure?->kind);
        foreach ($outcomes as $outcome) {
            self::assertSame(OutcomeKind::NotAuthorised, $outcome->kind);
        }
    }

    #[Test]
    public function tooLargeBatchFailsForEveryEntry(): void
    {
        $this->answers = [self::json(413, ['error' => 'Payload too large'])];

        $result = $this->subject()->batch($this->target, self::batchEntries());
        $outcomes = $result->outcomes;

        self::assertSame([413, 413, 413], array_map(static fn(Outcome $outcome): ?int => $outcome->statusCode, $outcomes));
        self::assertSame(OutcomeKind::Failed, $outcomes[0]->kind);
    }

    #[Test]
    public function unreachableTargetFailsForEveryEntryWithoutTheKey(): void
    {
        $this->answers = [new ConnectException('Failed with header X-Api-Key: ' . self::KEY, new Request('POST', 'https://preview.example.org'))];

        $result = $this->subject()->batch($this->target, self::batchEntries());
        $outcomes = $result->outcomes;

        self::assertCount(3, $outcomes);
        self::assertNull($outcomes[2]->statusCode);
        self::assertStringNotContainsString(self::KEY, $outcomes[2]->message);
    }

    #[Test]
    public function missingResultIsAFailure(): void
    {
        $this->answers = [self::json(200, ['applied' => 1, 'rejected' => 0, 'results' => [['index' => 0, 'status' => 'created']]])];

        $result = $this->subject()->batch($this->target, self::batchEntries());
        $outcomes = $result->outcomes;

        self::assertTrue($outcomes[0]->isSuccess());
        self::assertSame(OutcomeKind::Failed, $outcomes[1]->kind);
    }

    #[Test]
    public function emptyBatchSendsNothing(): void
    {
        self::assertSame([], $this->subject()->batch($this->target, [])->outcomes);
        self::assertSame([], $this->requests);
    }

    #[Test]
    public function missingFilesAreAskedForInChunks(): void
    {
        $digests = array_map(static fn(int $n): string => hash('sha256', (string)$n), range(1, HttpTargetClient::MISSING_CHUNK + 1));
        $this->answers = [
            self::json(200, ['missing' => [$digests[0], 'not-asked']]),
            self::json(200, ['missing' => [$digests[HttpTargetClient::MISSING_CHUNK]]]),
        ];

        $missing = $this->subject()->missingFiles($this->target, $digests);

        self::assertSame([$digests[0], $digests[HttpTargetClient::MISSING_CHUNK]], $missing);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/backend/files/missing', $this->requests[0]['uri']);
        self::assertIsString($this->options(0)['body'] ?? null);
        $body = json_decode($this->options(0)['body'], true);
        self::assertIsArray($body);
        self::assertIsArray($body['digests'] ?? null);
        self::assertCount(HttpTargetClient::MISSING_CHUNK, $body['digests']);
        self::assertSame(self::KEY, $this->headers(0)['X-Api-Key'] ?? null);
    }

    #[Test]
    public function failedQuestionForMissingFilesGivesItsOutcome(): void
    {
        $this->answers = [new Response(500, [], 'Internal Server Error')];

        $outcome = $this->subject()->missingFiles($this->target, [hash('sha256', 'a')]);

        self::assertInstanceOf(Outcome::class, $outcome);
        self::assertSame(500, $outcome->statusCode);
    }

    #[Test]
    public function fileIsUploadedAsItsContentWithItsMediaType(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fortlet');
        self::assertIsString($path);
        file_put_contents($path, 'content of the file');
        $digest = hash('sha256', 'content of the file');
        $this->answers = [self::json(201, ['digest' => $digest, 'type' => 'application/pdf', 'size' => 19])];

        try {
            $outcome = $this->subject()->uploadFile($this->target, $digest, 'application/pdf', $path);
        } finally {
            unlink($path);
        }

        self::assertTrue($outcome->isSuccess());
        self::assertSame('PUT', $this->requests[0]['method']);
        self::assertSame('https://preview.example.org/api/v1/backend/files/' . $digest, $this->requests[0]['uri']);
        self::assertSame('application/pdf', $this->headers(0)['Content-Type'] ?? null);
        self::assertSame(HttpTargetClient::UPLOAD_TIMEOUT, $this->options(0)['timeout']);
        self::assertIsResource($this->options(0)['body'] ?? null, 'the content is streamed');
    }

    #[Test]
    public function refusedUploadsKeepTheirStatus(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fortlet');
        self::assertIsString($path);
        $this->answers = [
            self::json(413, ['error' => 'File too large']),
            self::json(415, ['error' => 'Type not allowed']),
            self::json(400, ['error' => 'Content does not match the digest']),
            self::json(200, ['digest' => 'x']),
        ];
        $subject = $this->subject();
        $target = $this->target;

        try {
            $outcomes = array_map(static fn(): Outcome => $subject->uploadFile($target, hash('sha256', ''), 'video/mp4', $path), range(1, 4));
        } finally {
            unlink($path);
        }

        self::assertSame([413, 415, 400, 200], array_map(static fn(Outcome $outcome): ?int => $outcome->statusCode, $outcomes));
        self::assertSame([OutcomeKind::Failed, OutcomeKind::Failed, OutcomeKind::Rejected, OutcomeKind::Success], array_map(static fn(Outcome $outcome): OutcomeKind => $outcome->kind, $outcomes));
        self::assertSame('File too large', $outcomes[0]->message);
    }

    #[Test]
    public function unreadableFileIsNotSent(): void
    {
        $outcome = $this->subject()->uploadFile($this->target, hash('sha256', ''), 'image/png', '/does/not/exist.png');

        self::assertSame(OutcomeKind::Failed, $outcome->kind);
        self::assertSame([], $this->requests);
    }
}
