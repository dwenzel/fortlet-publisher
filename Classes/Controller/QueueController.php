<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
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
 * a job, cancel a job, and list the jobs the user sees. Nothing is sent to a target here.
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
            'above' => $above === [] ? null : [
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
            ],
        ]);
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

    private function target(int $pageUid, string $identifier): ?Target
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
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
