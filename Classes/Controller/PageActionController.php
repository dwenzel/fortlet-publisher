<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Client\BatchEntry;
use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Client\TypeList;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\ItemDocument;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageDocument;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\PageTranslations;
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
    use AnswersActions;

    private const ACTIONS = ['publish', 'publishWithTranslations', 'remove', 'shared'];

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
        private PageTranslations $pageTranslations,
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
            'publishWithTranslations' => $this->publishWithTranslations($language, $pageUid, $title, $target),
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
                $this->publisher->recordPageFailure($target, $document->source, $document->fortletId, $types);

                return $this->outcome($language, 'publish', $types, $title, $target);
            }
            $missing = $this->missingTypes($language, $document, $types, $target);
            if ($missing !== null) {
                $this->publisher->recordPageFailure($target, $document->source, $document->fortletId, $missing);

                return $this->answer(
                    false,
                    $this->label($language, 'action.publish.failure.title'),
                    $this->label($language, 'action.publish.failure', [$title, $target->label]) . ' ' . $missing->message,
                );
            }
        }
        $due = $this->referencedItems->due($target, $document);
        if ($due->entries === []) {
            $outcome = $this->publisher->publishPage($target, $document->source, $document->fortletId, $document->document, $document->files, $document->itemSources());

            return $this->outcome($language, 'publish', $outcome, $title, $target, $this->leftOut($language, $document->leftOut));
        }
        // the items first, in one request with the page; the target applies them before the page
        $result = $this->publisher->batch($target, [
            ...$due->entries,
            new SourcedEntry($document->source, BatchEntry::publishPage($document->fortletId, $document->document), $document->files, $document->itemSources()),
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

    /**
     * A page of the default language and its translations in the languages of the target, in
     * one request; translations that cannot be published are named in the answer.
     */
    private function publishWithTranslations(LanguageService $language, int $pageUid, string $title, Target $target): ResponseInterface
    {
        $documents = [];
        $notes = [];
        foreach ([$pageUid, ...$this->translations($pageUid, $target->languages)] as $uid) {
            try {
                $documents[] = $this->pageMapper->map($uid, $target);
            } catch (NotPublishable $e) {
                if ($uid === $pageUid) {
                    return $this->publish($language, $pageUid, $title, $target);
                }
                $notes[] = $this->title($uid) . ': ' . $this->label($language, $e->labelKey(), $e->arguments, false);
            }
        }
        $types = null;
        foreach ($documents as $document) {
            if (!isset($document->document['type'])) {
                continue;
            }
            $types ??= $this->client->types($target);
            if ($types instanceof Outcome) {
                $this->recordPageFailures($target, $documents, $types);

                return $this->outcome($language, 'publish', $types, $title, $target);
            }
            $missing = $this->missingTypes($language, $document, $types, $target);
            if ($missing !== null) {
                // nothing of the request is sent: every page of it failed for this reason
                $this->recordPageFailures($target, $documents, $missing);

                return $this->answer(
                    false,
                    $this->label($language, 'action.publish.failure.title'),
                    $this->label($language, 'action.publish.failure', [$this->title($document->source->uid), $target->label]) . ' ' . $missing->message,
                );
            }
        }
        $entries = [];
        $planned = [];
        foreach ($documents as $document) {
            $due = $this->referencedItems->due($target, $document, $planned);
            $planned = [...$planned, ...$due->planned];
            array_push($entries, ...$due->entries);
        }
        $pages = [];
        foreach ($documents as $document) {
            $pages[count($entries)] = $document->source->uid;
            $entries[] = new SourcedEntry($document->source, BatchEntry::publishPage($document->fortletId, $document->document), $document->files, $document->itemSources());
        }
        $result = $this->publisher->batch($target, $entries);
        $failed = [];
        foreach ($pages as $index => $uid) {
            $outcome = $result->requestFailure ?? $result->outcomes[$index] ?? Outcome::failed(null, 'No result for the page');
            if (!$outcome->isSuccess()) {
                $failed[] = $this->title($uid) . ': ' . $outcome->message;
            }
        }
        $note = $notes === [] ? '' : "\n" . $this->label($language, 'action.publishWithTranslations.leftOut', [implode('; ', $notes)]);
        if ($failed === []) {
            return $this->answer(
                true,
                $this->label($language, 'action.publish.success.title'),
                $this->label($language, 'action.publishWithTranslations.success', [$title, $target->label, (string)(count($documents) - 1)]) . $note,
            );
        }

        return $this->answer(
            false,
            $this->label($language, 'action.publish.failure.title'),
            $this->label($language, 'action.publishWithTranslations.failure', [$title, $target->label]) . "\n" . implode("\n", $failed) . $note,
        );
    }

    /**
     * The failure of the check of the document's types against the target's, or null if the
     * target defines all of them.
     */
    private function missingTypes(LanguageService $language, PageDocument $document, TypeList $types, Target $target): ?Outcome
    {
        $problems = $this->typeCheck->problems(
            $document->document,
            $types,
            array_map(static fn(ItemDocument $item): array => $item->document, $document->items),
            array_merge($document->selectionTypes, ...array_map(static fn(ItemDocument $item): array => $item->selectionTypes, $document->items)),
        );

        return $problems === []
            ? null
            : Outcome::failed(null, $this->label($language, 'check.missing', [$target->label, $this->missing($language, $problems)]));
    }

    /**
     * @param list<PageDocument> $documents
     */
    private function recordPageFailures(Target $target, array $documents, Outcome $failure): void
    {
        foreach ($documents as $document) {
            $this->publisher->recordPageFailure($target, $document->source, $document->fortletId, $failure);
        }
    }

    /**
     * Live translations of a page, in the given languages or all.
     *
     * @param list<int>|null $languages
     * @return list<int>
     */
    private function translations(int $pageUid, ?array $languages = null): array
    {
        return array_values($this->pageTranslations->of($pageUid, $languages));
    }

    private function title(int $uid): string
    {
        $page = BackendUtility::getRecord('pages', $uid, 'title', '', false);

        return is_array($page) && is_scalar($page['title'] ?? null) ? (string)$page['title'] : '#' . $uid;
    }

    private function source(int $pageUid): RecordReference
    {
        $page = BackendUtility::getRecord('pages', $pageUid, 'sys_language_uid', '', false);

        return new RecordReference('pages', $pageUid, is_array($page) && is_numeric($page['sys_language_uid'] ?? null) ? max(0, (int)$page['sys_language_uid']) : 0);
    }

    private function itemName(SourcedEntry $entry): string
    {
        $data = $entry->entry->data;
        $name = is_array($data) ? ($data['name'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : $entry->entry->id;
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
            $this->source($pageUid),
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
        $source = $this->source($pageUid);
        $record = $this->publications->find($source, $target->identifier);
        if ($record !== null && $record->isWaiting() && !$record->isPublished()) {
            $this->publications->endWait($source, $target->identifier);

            return $this->answer(
                true,
                $this->label($language, 'action.remove.waitEnded.title'),
                $this->label($language, 'action.remove.waitEnded', [$title, $target->label]),
            );
        }
        // a page of the default language takes its translations on the target with it
        $translations = [];
        if ($source->language === 0) {
            foreach ($this->publications->findForSources('pages', $this->translations($pageUid)) as $publication) {
                if ($publication->target === $target->identifier && $publication->isPublished()) {
                    $translations[] = new SourcedEntry($publication->source, BatchEntry::removePage($publication->fortletId));
                }
            }
        }
        if ($translations === []) {
            $outcome = $this->publisher->removePage($target, $source, $this->idGenerator->forUid($namespace, 'pages', $pageUid));

            return $this->outcome($language, 'remove', $outcome, $title, $target);
        }
        $result = $this->publisher->batch($target, [
            ...$translations,
            new SourcedEntry($source, BatchEntry::removePage($this->idGenerator->forUid($namespace, 'pages', $pageUid))),
        ]);
        $outcome = $result->requestFailure ?? $result->outcomes[count($translations)] ?? Outcome::failed(null, 'No result for the page');
        $failed = [];
        foreach ($translations as $index => $entry) {
            $translationOutcome = $result->outcomes[$index] ?? null;
            if ($result->requestFailure === null && $translationOutcome !== null && !$translationOutcome->isSuccess()) {
                $failed[] = $this->title($entry->source->uid) . ': ' . $translationOutcome->message;
            }
        }
        $note = $this->label($language, 'action.remove.translations', [(string)(count($translations) - count($failed))])
            . ($failed === [] ? '' : ' ' . $this->label($language, 'action.remove.translationsFailed', [implode('; ', $failed)]));

        return $this->outcome($language, 'remove', $outcome, $title, $target, $note, $failed === [] ? '' : $note);
    }

    private function target(int $pageUid, string $identifier): ?Target
    {
        $page = BackendUtility::getRecord('pages', $pageUid, 'l10n_parent,sys_language_uid', '', false);
        $defaultUid = is_array($page) && is_numeric($page['l10n_parent'] ?? null) && (int)$page['l10n_parent'] > 0 ? (int)$page['l10n_parent'] : $pageUid;
        try {
            $site = $this->siteFinder->getSiteByPageId($defaultUid);
        } catch (SiteNotFoundException) {
            return null;
        }

        return $this->targetRegistry->forSite($site)->get($identifier);
    }
}
