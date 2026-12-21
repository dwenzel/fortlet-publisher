<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Client\Violation;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\ItemDocument;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Publication\ReferencedItems;
use Dwenzel\FortletPublisher\Publication\SourcedEntry;
use Dwenzel\FortletPublisher\Shared\SharedOffer;
use Dwenzel\FortletPublisher\Shared\SharedPublisher;
use Dwenzel\FortletPublisher\Shared\SharedResult;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Publishes one page to one target, or removes it there, for the page tree; on a site's
 * root page also publishes the site's shared documents.
 *
 * POST fields: page (uid), target (identifier), action (publish|remove|shared).
 * Answers JSON {success, title, message, violations}. Refused requests
 * (400/403) never reach the target.
 */
final readonly class PageActionController
{
    private const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';
    private const ACTIONS = ['publish', 'remove', 'shared'];

    public function __construct(
        private SiteFinder $siteFinder,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private PageMapper $pageMapper,
        private Publisher $publisher,
        private FortletIdGenerator $idGenerator,
        private LanguageServiceFactory $languageServiceFactory,
        private TargetClient $client,
        private TypeCheck $typeCheck,
        private SharedOffer $sharedOffer,
        private SharedPublisher $sharedPublisher,
        private PublicationRepository $publications,
        private ReferencedItems $referencedItems,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication || !is_array($user->user)) {
            return $this->refuse($this->languageServiceFactory->create('en'), 'noUser', 403);
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);

        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $pageUid = filter_var($body['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $targetIdentifier = $body['target'] ?? null;
        $action = $body['action'] ?? null;
        if (!is_int($pageUid) || !is_string($targetIdentifier) || !in_array($action, self::ACTIONS, true)) {
            return $this->refuse($language, 'badRequest', 400);
        }

        $page = BackendUtility::readPageAccess($pageUid, $user->getPagePermsClause(Permission::PAGE_SHOW));
        if (!is_array($page)) {
            return $this->refuse($language, 'pageAccess', 403);
        }
        $target = $this->target($pageUid, $targetIdentifier);
        if ($target === null) {
            return $this->refuse($language, 'unknownTarget', 400, [$targetIdentifier]);
        }
        if (!$this->permission->mayPublish($user, $target)) {
            return $this->refuse($language, 'permission', 403, [$target->label]);
        }

        $title = is_scalar($page['title'] ?? null) ? (string)$page['title'] : '#' . $pageUid;

        return match ($action) {
            'publish' => $this->publish($language, $pageUid, $title, $target),
            'shared' => $this->shared($language, $pageUid, $target),
            default => $this->remove($language, $pageUid, $title, $target),
        };
    }

    private function shared(LanguageService $language, int $pageUid, Target $target): ResponseInterface
    {
        $offer = $this->sharedOffer->forPage($pageUid);
        if ($offer === null) {
            return $this->refuse($language, 'noShared', 400);
        }
        [$site, $mapping] = $offer;
        $results = $this->sharedPublisher->publish($site, $mapping, $target);
        $failed = array_values(array_filter($results, static fn(SharedResult $result): bool => !$result->outcome->isSuccess()));
        $warnings = [];
        foreach ($results as $result) {
            foreach ($result->warnings as $warning) {
                $warnings[$result->label() . ': ' . $warning] = true;
            }
        }
        $notes = $warnings === [] ? '' : "\n" . implode("\n", array_keys($warnings));
        if ($failed === []) {
            return $this->answer(
                true,
                $this->label($language, 'action.shared.success.title'),
                $this->label($language, 'action.shared.success', [(string)count($results), $target->label]) . $notes,
            );
        }

        return $this->answer(
            false,
            $this->label($language, 'action.shared.failure.title'),
            $this->label($language, 'action.shared.failure', [(string)count($failed), (string)count($results), $target->label])
                . "\n" . implode("\n", array_map(
                    static fn(SharedResult $result): string => $result->label() . ': ' . $result->outcome->message,
                    $failed,
                )) . $notes,
        );
    }

    private function publish(LanguageService $language, int $pageUid, string $title, Target $target): ResponseInterface
    {
        try {
            $document = $this->pageMapper->map($pageUid, $target);
        } catch (NotPublishable $e) {
            if ($e->reason === 'startsLater' && $this->pageMapper->isPublishable($pageUid)) {
                return $this->wait($language, $pageUid, $title, $target, $e->time);
            }

            return $this->answer(
                false,
                $this->label($language, 'action.publish.failure.title'),
                $this->label($language, 'action.publish.failure', [$title, $target->label])
                    . ' ' . $this->label($language, $e->labelKey(), $e->arguments, false),
            );
        }
        if (isset($document->document['type'])) {
            $types = $this->client->types($target);
            if ($types instanceof Outcome) {
                return $this->outcome($language, 'publish', $types, $title, $target);
            }
            $problems = $this->typeCheck->problems($document->document, $types, array_map(static fn(ItemDocument $item): array => $item->document, $document->items));
            if ($problems !== []) {
                return $this->answer(
                    false,
                    $this->label($language, 'action.publish.failure.title'),
                    $this->label($language, 'action.publish.failure', [$title, $target->label])
                        . ' ' . $this->label($language, 'check.missing', [$target->label, $this->missing($language, $problems)]),
                );
            }
        }
        $due = $this->referencedItems->due($target, $document);
        if ($due->entries === []) {
            $outcome = $this->publisher->publishPage($target, $document->source, $document->fortletId, $document->document, $document->files);

            return $this->outcome($language, 'publish', $outcome, $title, $target, $this->leftOut($language, $document->leftOut));
        }
        // the items first, in one request with the page; the target applies them before the page
        $result = $this->publisher->batch($target, [
            ...$due->entries,
            new SourcedEntry($document->source, BatchEntry::publishPage($document->fortletId, $document->document), $document->files),
        ]);
        $outcome = $result->requestFailure ?? $result->outcomes[count($due->entries)] ?? Outcome::failed(null, 'No result for the page');
        $failed = [];
        foreach ($due->entries as $index => $entry) {
            $itemOutcome = $result->outcomes[$index] ?? null;
            if ($result->requestFailure === null && $itemOutcome !== null && !$itemOutcome->isSuccess()) {
                $failed[] = $this->itemName($entry) . ': ' . $itemOutcome->message;
            }
        }
        $itemsNote = $failed === [] ? '' : $this->label($language, 'itemsFailed', [(string)count($failed), implode('; ', $failed)]);

        return $this->outcome($language, 'publish', $outcome, $title, $target, trim($this->leftOut($language, $document->leftOut) . ' ' . $itemsNote), $itemsNote);
    }

    private function itemName(SourcedEntry $entry): string
    {
        $data = $entry->entry->data;
        $name = is_array($data) ? ($data['name'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : $entry->entry->id;
    }

    /**
     * @param list<array{string, string, ?string}> $problems
     */
    private function missing(LanguageService $language, array $problems): string
    {
        return implode(', ', array_map(
            fn(array $problem): string => $this->label(
                $language,
                'check.' . $problem[0],
                $problem[2] === null ? [$problem[1]] : [$problem[1], $problem[2]],
            ),
            $problems,
        ));
    }

    /**
     * @param array<string, int> $leftOut
     */
    private function leftOut(LanguageService $language, array $leftOut): string
    {
        if ($leftOut === []) {
            return '';
        }
        $parts = [];
        foreach ($leftOut as $reason => $count) {
            $parts[] = $this->label($language, 'leftOut.' . $reason, [(string)$count]);
        }

        return $this->label($language, 'leftOut', [(string)array_sum($leftOut), implode(', ', $parts)]);
    }

    /**
     * A page that is publishable except that its start time lies ahead waits for it on the target.
     */
    private function wait(LanguageService $language, int $pageUid, string $title, Target $target, int $startsAt): ResponseInterface
    {
        $namespace = $this->targetRegistry->forSiteIdentifier($target->siteIdentifier)->idNamespace;
        if ($namespace === null) {
            return $this->refuse($language, 'unknownTarget', 400, [$target->identifier]);
        }
        $this->publications->recordWait(
            new RecordReference('pages', $pageUid),
            $target,
            $this->idGenerator->forUid($namespace, 'pages', $pageUid),
            PublicationKind::Page,
            (new \DateTimeImmutable())->setTimestamp($startsAt),
        );

        return $this->answer(
            true,
            $this->label($language, 'action.publish.waiting.title'),
            $this->label($language, 'action.publish.waiting', [$title, $target->label, BackendUtility::datetime($startsAt)]),
        );
    }

    private function remove(LanguageService $language, int $pageUid, string $title, Target $target): ResponseInterface
    {
        $namespace = $this->targetRegistry->forSiteIdentifier($target->siteIdentifier)->idNamespace;
        if ($namespace === null) {
            return $this->refuse($language, 'unknownTarget', 400, [$target->identifier]);
        }
        $source = new RecordReference('pages', $pageUid);
        $record = $this->publications->find($source, $target->identifier);
        if ($record !== null && $record->isWaiting() && !$record->isPublished()) {
            $this->publications->endWait($source, $target->identifier);

            return $this->answer(
                true,
                $this->label($language, 'action.remove.waitEnded.title'),
                $this->label($language, 'action.remove.waitEnded', [$title, $target->label]),
            );
        }
        $outcome = $this->publisher->removePage(
            $target,
            new RecordReference('pages', $pageUid),
            $this->idGenerator->forUid($namespace, 'pages', $pageUid),
        );

        return $this->outcome($language, 'remove', $outcome, $title, $target);
    }

    /**
     * @param string $note added to the message of a success
     * @param string $failureNote added to the message of a failure
     */
    private function outcome(LanguageService $language, string $action, Outcome $outcome, string $title, Target $target, string $note = '', string $failureNote = ''): ResponseInterface
    {
        if ($outcome->isSuccess()) {
            return $this->answer(
                true,
                $this->label($language, 'action.' . $action . '.success.title'),
                trim($this->label($language, 'action.' . $action . '.success', [$title, $target->label]) . ' ' . $note),
            );
        }
        $reason = match ($outcome->kind) {
            OutcomeKind::Rejected => 'rejected',
            OutcomeKind::NotAuthorised => 'notAuthorised',
            OutcomeKind::Conflict => 'conflict',
            default => $outcome->statusCode === null ? 'unreachable' : 'failed',
        };
        $message = $this->label($language, 'action.' . $action . '.failure', [$title, $target->label])
            . ' ' . $this->label($language, 'outcome.' . $reason, [$target->label]);
        if ($outcome->message !== '' && $reason !== 'unreachable') {
            $message .= ' ' . $outcome->message;
        }
        if ($failureNote !== '') {
            $message .= ' ' . $failureNote;
        }

        return $this->answer(
            false,
            $this->label($language, 'action.' . $action . '.failure.title'),
            $message,
            $outcome->violations,
        );
    }

    /**
     * @param list<string> $arguments
     */
    private function refuse(LanguageService $language, string $reason, int $status, array $arguments = []): ResponseInterface
    {
        return $this->answer(
            false,
            $this->label($language, 'refused.title'),
            $this->label($language, 'refused.' . $reason, $arguments),
            [],
            $status,
        );
    }

    /**
     * @param list<Violation> $violations
     */
    private function answer(bool $success, string $title, string $message, array $violations = [], int $status = 200): ResponseInterface
    {
        return new JsonResponse([
            'success' => $success,
            'title' => $title,
            'message' => $message,
            'violations' => array_map(
                static fn(Violation $violation): array => ['location' => $violation->location, 'message' => $violation->message],
                $violations,
            ),
        ], $status);
    }

    private function target(int $pageUid, string $identifier): ?Target
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            return null;
        }

        return $this->targetRegistry->forSite($site)->get($identifier);
    }

    /**
     * @param list<string> $arguments
     */
    private function label(LanguageService $language, string $key, array $arguments = [], bool $local = true): string
    {
        $text = $language->sL($local ? self::LANGUAGE_FILE . ':' . $key : $key);

        return $arguments === [] ? $text : vsprintf($text, $arguments);
    }
}
