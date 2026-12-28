<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Module\ListQuery;
use Dwenzel\FortletPublisher\Module\PublishList;
use Dwenzel\FortletPublisher\Module\RecordList;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Queue\EntryState;
use Dwenzel\FortletPublisher\Queue\JobList;
use Dwenzel\FortletPublisher\Queue\PagesAbove;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use Dwenzel\FortletPublisher\Queue\Subtree;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * The AJAX route for publishing jobs: count the pages a job would cover per depth, enqueue
 * a job, count and enqueue the pages or the records the publishing module lists, cancel a job,
 * and list the jobs the user sees. Nothing is sent to a target here.
 */
final readonly class QueueController
{
    private const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';
    private const LEFT_OUT_LABELS = [
        'hidden', 'hiddenAncestor', 'pageType', 'ancestorType', 'ended', 'ancestorEnded',
        'ancestorStartsLater', 'notLive', SubtreeSelector::NO_ACCESS,
    ];

    public function __construct(
        private SiteFinder $siteFinder,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private SubtreeSelector $selector,
        private PagesAbove $pagesAbove,
        private QueueRepository $queue,
        private JobList $jobList,
        private LanguageServiceFactory $languageServiceFactory,
        private Context $context,
        private PublishList $publishList,
        private RecordList $recordList,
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

        return match ($body['action'] ?? null) {
            'jobs' => new JsonResponse(['success' => true, 'jobs' => $jobs = $this->jobList->forUser($user, $language), 'pending' => $this->pending($jobs)]),
            'cancel' => $this->cancel($user, $language, $body),
            'count', 'enqueue' => $this->forPage($user, $language, $body),
            'countListed', 'enqueueListed' => $this->forListed($user, $language, $body),
            'countRecords', 'enqueueRecords' => $this->forRecords($user, $language, $body),
            default => $this->refuse($language, 'badRequest', 400),
        };
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function forPage(BackendUserAuthentication $user, LanguageService $language, array $body): ResponseInterface
    {
        $pageUid = filter_var($body['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $targetIdentifier = $body['target'] ?? null;
        $action = QueueAction::tryFrom(is_string($body['kind'] ?? null) ? $body['kind'] : '');
        if (!is_int($pageUid) || !is_string($targetIdentifier) || $action === null) {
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

        if (($body['action'] ?? null) === 'count') {
            $title = is_scalar($page['title'] ?? null) ? (string)$page['title'] : '#' . $pageUid;

            $above = $action === QueueAction::Publish ? $this->pagesAbove->notOnTarget($pageUid, $target->identifier) : [];

            return $this->count($language, $this->selector->select($pageUid, $action, $target->identifier, $user), $action, $title, $target, $above);
        }
        $depth = filter_var($body['depth'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4]]);
        if (!is_int($depth)) {
            return $this->refuse($language, 'badRequest', 400);
        }
        $pages = $this->selector->select($pageUid, $action, $target->identifier, $user, $depth)->pages($depth);
        if ($pages === []) {
            return $this->refuse($language, 'nothingToQueue', 400);
        }
        if ($action === QueueAction::Publish && filter_var($body['above'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $above = $this->pagesAbove->notOnTarget($pageUid, $target->identifier);
            if (!self::includable($above)) {
                return $this->refuse($language, 'pagesAbove', 400);
            }
            // sent before the page, the farthest first
            foreach ($above as $index => $page) {
                $pages[$page['uid']] = -1 - $index;
            }
        }
        $this->queue->enqueue($target->siteIdentifier, $target->identifier, $pageUid, $depth, $action, self::userUid($user), $pages, $this->now());

        return $this->answer(
            true,
            $this->label($language, 'queue.enqueued.title'),
            $this->label($language, 'queue.enqueued.' . $action->value, [count($pages), $target->label]),
        );
    }

    /**
     * The pages the publishing module lists with a filter on one target: counted for the dialog,
     * or enqueued as one publication job of exactly these pages. They are read again from the
     * filter, so the job covers the pages in the chosen states at the time of the request.
     *
     * @param array<array-key, mixed> $body
     */
    private function forListed(BackendUserAuthentication $user, LanguageService $language, array $body): ResponseInterface
    {
        $pageUid = filter_var($body['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $targetIdentifier = $body['target'] ?? null;
        if (!is_int($pageUid) || !is_string($targetIdentifier)) {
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
        $query = ListQuery::fromParameters($pageUid, $body);
        if (!$query->isFiltered()) {
            return $this->refuse($language, 'badRequest', 400);
        }
        $listed = $this->publishList->listed($query, $user, $language);
        $subtree = $this->selector->offerable($listed);
        $aboveUid = $this->pageInLanguage($pageUid, $query->language);
        $title = is_scalar($page['title'] ?? null) ? (string)$page['title'] : '#' . $pageUid;

        if (($body['action'] ?? null) === 'countListed') {
            $above = $aboveUid === null ? [] : $this->pagesAbove->notOnTarget($aboveUid, $target->identifier);

            return $this->countListed($language, $subtree, count($listed), $query->depth, $title, $target, $above);
        }
        $pages = $subtree->pages(0);
        if ($pages === []) {
            return $this->refuse($language, 'nothingListed', 400);
        }
        if ($aboveUid !== null && filter_var($body['above'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $above = $this->pagesAbove->notOnTarget($aboveUid, $target->identifier);
            if (!self::includable($above)) {
                return $this->refuse($language, 'pagesAbove', 400);
            }
            foreach ($above as $index => $abovePage) {
                $pages[$abovePage['uid']] = -1 - $index;
            }
        }
        $this->queue->enqueue($target->siteIdentifier, $target->identifier, $pageUid, $query->depth, QueueAction::Publish, self::userUid($user), $pages, $this->now(), '', true);

        return $this->answer(
            true,
            $this->label($language, 'queue.enqueued.title'),
            $this->label($language, 'queue.enqueued.publish', [count($pages), $target->label]),
        );
    }

    /**
     * The records of `own` entries that the publishing module lists for the page or folder with
     * the filter: counted for the dialog, with those that cannot be published by reason, or
     * enqueued as one job of the others. They are read again from the filter, so the job covers
     * the records in the chosen states at the time of the request.
     *
     * @param array<array-key, mixed> $body
     */
    private function forRecords(BackendUserAuthentication $user, LanguageService $language, array $body): ResponseInterface
    {
        $pageUid = filter_var($body['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $targetIdentifier = $body['target'] ?? null;
        if (!is_int($pageUid) || !is_string($targetIdentifier)) {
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
        $listed = $this->recordList->listedOwn(ListQuery::fromParameters($pageUid, ['language' => 0] + $body), $user, $language);
        $records = [];
        $leftOut = [];
        foreach ($listed as [$table, $row]) {
            if ($row['refusal'] === null) {
                $records[] = new RecordReference($table, $row['uid']);
            } else {
                $leftOut[$row['refusal']->reason] = ($leftOut[$row['refusal']->reason] ?? 0) + 1;
            }
        }
        $title = is_scalar($page['title'] ?? null) ? (string)$page['title'] : '#' . $pageUid;

        if (($body['action'] ?? null) === 'countRecords') {
            return new JsonResponse([
                'success' => true,
                'labels' => [
                    'title' => $this->label($language, 'queue.dialog.title.records', [$title, $target->label]),
                    'depth' => $this->label($language, 'queue.dialog.records', [count($listed)]),
                    'leftOut' => $this->label($language, 'queue.dialog.leftOut'),
                    'queue' => $this->label($language, 'queue.dialog.queue'),
                    'cancel' => $this->label($language, 'queue.dialog.cancel'),
                ],
                'depths' => [[
                    'depth' => 0,
                    'label' => $this->label($language, 'queue.dialog.records.queued'),
                    'pages' => count($records),
                    'summary' => $this->label($language, 'queue.dialog.records.count', [count($records)]),
                    'leftOut' => array_map(
                        fn(string $reason, int $number): array => ['label' => $this->label($language, 'queue.leftOut.' . $reason), 'count' => $number],
                        array_keys($leftOut),
                        array_values($leftOut),
                    ),
                ]],
                'above' => null,
            ]);
        }
        if ($records === []) {
            return $this->refuse($language, 'nothingListedRecords', 400);
        }
        $this->queue->enqueueRecords($target->siteIdentifier, $target->identifier, $pageUid, QueueAction::Publish, self::userUid($user), $records, $this->now());

        return $this->answer(
            true,
            $this->label($language, 'queue.enqueued.title'),
            $this->label($language, 'queue.enqueued.records', [count($records), $target->label]),
        );
    }

    /**
     * @param list<array{uid: int, title: string, refusal: ?NotPublishable}> $above
     */
    private function countListed(LanguageService $language, Subtree $subtree, int $listed, int $depth, string $title, Target $target, array $above): ResponseInterface
    {
        $leftOut = [];
        foreach ($subtree->leftOut(0) as $reason => $number) {
            $key = in_array($reason, self::LEFT_OUT_LABELS, true) ? $reason : 'other';
            $leftOut[$key] = ($leftOut[$key] ?? 0) + $number;
        }
        $pages = count($subtree->pages(0));

        return new JsonResponse([
            'success' => true,
            'labels' => [
                'title' => $this->label($language, 'queue.dialog.title.listed', [$title, $target->label]),
                'depth' => $this->label($language, 'queue.dialog.listed', [$listed]),
                'leftOut' => $this->label($language, 'queue.dialog.leftOut'),
                'queue' => $this->label($language, 'queue.dialog.queue'),
                'cancel' => $this->label($language, 'queue.dialog.cancel'),
            ],
            'depths' => [[
                'depth' => $depth,
                'label' => $this->label($language, 'queue.dialog.listed.queued'),
                'pages' => $pages,
                'summary' => $this->label($language, 'queue.dialog.pages', [$pages]),
                'leftOut' => array_map(
                    fn(string $reason, int $number): array => ['label' => $this->label($language, 'queue.leftOut.' . $reason), 'count' => $number],
                    array_keys($leftOut),
                    array_values($leftOut),
                ),
            ]],
            'above' => $this->aboveForDialog($language, $target, $above),
        ]);
    }

    /**
     * The page in a language: the page itself in the default language, else its translation.
     */
    private function pageInLanguage(int $pageUid, int $language): ?int
    {
        if ($language === 0) {
            return $pageUid;
        }
        $translations = BackendUtility::getRecordLocalization('pages', $pageUid, $language);
        $first = is_array($translations) ? ($translations[0] ?? null) : null;
        $uid = is_array($first) ? ($first['uid'] ?? null) : null;

        return is_numeric($uid) ? (int)$uid : null;
    }

    /**
     * @param list<array{uid: int, title: string, refusal: ?NotPublishable}> $above
     */
    private function count(LanguageService $language, Subtree $subtree, QueueAction $action, string $title, Target $target, array $above = []): ResponseInterface
    {
        $depths = [];
        foreach (Subtree::DEPTHS as $depth) {
            $leftOut = [];
            foreach ($subtree->leftOut($depth) as $reason => $number) {
                $key = in_array($reason, self::LEFT_OUT_LABELS, true) ? $reason : 'other';
                $leftOut[$key] = ($leftOut[$key] ?? 0) + $number;
            }
            $depths[] = [
                'depth' => $depth,
                'label' => $depth === 0 ? $this->label($language, 'queue.depth.all') : $this->label($language, 'queue.depth.levels', [$depth]),
                'pages' => count($subtree->pages($depth)),
                'summary' => $this->label($language, 'queue.dialog.pages', [count($subtree->pages($depth))]),
                'leftOut' => array_map(
                    fn(string $reason, int $number): array => ['label' => $this->label($language, 'queue.leftOut.' . $reason), 'count' => $number],
                    array_keys($leftOut),
                    array_values($leftOut),
                ),
            ];
        }

        return new JsonResponse([
            'success' => true,
            'labels' => [
                'title' => $this->label($language, 'queue.dialog.title.' . $action->value, [$title, $target->label]),
                'depth' => $this->label($language, 'queue.dialog.depth'),
                'leftOut' => $this->label($language, 'queue.dialog.leftOut'),
                'queue' => $this->label($language, 'queue.dialog.queue'),
                'cancel' => $this->label($language, 'queue.dialog.cancel'),
            ],
            'depths' => $depths,
            'above' => $this->aboveForDialog($language, $target, $above),
        ]);
    }

    /**
     * @param list<array{uid: int, title: string, refusal: ?NotPublishable}> $above
     * @return array{note: string, pages: list<array{title: string, reason: string}>, include: string, blocked: string}|null
     */
    private function aboveForDialog(LanguageService $language, Target $target, array $above): ?array
    {
        return $above === [] ? null : [
            'note' => $this->label($language, 'queue.dialog.above', [$target->label]),
            'pages' => array_map(
                fn(array $page): array => [
                    'title' => $page['title'],
                    'reason' => $page['refusal'] === null ? '' : vsprintf($language->sL($page['refusal']->labelKey()), $page['refusal']->arguments),
                ],
                $above,
            ),
            'include' => self::includable($above) ? $this->label($language, 'queue.dialog.above.include', [count($above)]) : '',
            'blocked' => self::includable($above) ? '' : $this->label($language, 'queue.dialog.above.blocked'),
        ];
    }

    /**
     * Whether the pages above can be included in the job: there are some, and all can be published.
     *
     * @param list<array{uid: int, title: string, refusal: ?NotPublishable}> $above
     */
    private static function includable(array $above): bool
    {
        return $above !== [] && array_filter($above, static fn(array $page): bool => $page['refusal'] !== null) === [];
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function cancel(BackendUserAuthentication $user, LanguageService $language, array $body): ResponseInterface
    {
        $jobUid = filter_var($body['job'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $job = is_int($jobUid) ? $this->queue->find($jobUid) : null;
        if ($job === null) {
            return $this->refuse($language, 'unknownJob', 404);
        }
        if (!$user->isAdmin() && $job->user !== self::userUid($user)) {
            return $this->refuse($language, 'notYourJob', 403);
        }
        $this->queue->cancel($job->uid, $this->now());

        return $this->answer(
            true,
            $this->label($language, 'queue.cancelled.title'),
            $this->label($language, 'queue.cancelled', [$job->count(EntryState::Queued)]),
        );
    }

    /**
     * @param list<array{pending: bool}> $jobs
     */
    private function pending(array $jobs): int
    {
        return count(array_filter($jobs, static fn(array $job): bool => $job['pending']));
    }

    /**
     * The target of the page's site. A translation is looked up through its default page: the
     * translation of the root page lies outside the root line of its site.
     */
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

    private static function userUid(BackendUserAuthentication $user): int
    {
        return is_array($user->user) && is_numeric($user->user['uid'] ?? null) ? (int)$user->user['uid'] : 0;
    }

    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }

    /**
     * @param list<int|string> $arguments
     */
    private function refuse(LanguageService $language, string $reason, int $status, array $arguments = []): ResponseInterface
    {
        return $this->answer(false, $this->label($language, 'refused.title'), $this->label($language, 'refused.' . $reason, $arguments), $status);
    }

    private function answer(bool $success, string $title, string $message, int $status = 200): ResponseInterface
    {
        return new JsonResponse(['success' => $success, 'title' => $title, 'message' => $message], $status);
    }

    /**
     * @param list<int|string> $arguments
     */
    private function label(LanguageService $language, string $key, array $arguments = []): string
    {
        $text = $language->sL(self::LANGUAGE_FILE . ':' . $key);

        return $arguments === [] ? $text : vsprintf($text, $arguments);
    }
}
