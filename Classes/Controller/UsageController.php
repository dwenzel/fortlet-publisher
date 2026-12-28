<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Status\TargetState;
use Dwenzel\FortletPublisher\Usage\RecordUsage;
use Dwenzel\FortletPublisher\Usage\UsagePage;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * The pages that use a record of a mapped table, paged: those published on the target first,
 * then by title, each with its path, its state on the target and the address of the Publish
 * module for it. Pages the user may not see are counted but not listed. Nothing is sent to a
 * target.
 *
 * Query parameters: table, uid, target (identifier), page (from 1).
 * Answers JSON {title, target, total, published, page, pageCount, pages, notShown}.
 */
final readonly class UsageController
{
    use AnswersActions;

    public const PER_PAGE = 20;

    public function __construct(
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private ItemMapper $itemMapper,
        private RecordUsage $usage,
        private PageStateResolver $states,
        private StateLabels $stateLabels,
        private UriBuilder $uriBuilder,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication || !is_array($user->user)) {
            return $this->refuse($this->languageServiceFactory->create('en'), 'noUser', 403);
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);
        $parameters = $request->getQueryParams();
        $table = $parameters['table'] ?? null;
        $uid = filter_var($parameters['uid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $targetIdentifier = $parameters['target'] ?? null;
        $page = filter_var($parameters['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_string($table) || !Tca::exists($table) || $table === 'pages' || !is_int($uid) || !is_string($targetIdentifier) || !is_int($page)) {
            return $this->refuse($language, 'badRequest', 400);
        }
        if (!$user->check('tables_select', $table)) {
            return $this->refuse($language, 'recordAccess', 403);
        }
        $record = BackendUtility::getRecord($table, $uid);
        $pid = is_array($record) ? Tca::int($record['pid'] ?? 0) : 0;
        if (!is_array($record) || $pid < 1 || !is_array(BackendUtility::readPageAccess($pid, $user->getPagePermsClause(Permission::PAGE_SHOW)))) {
            return $this->refuse($language, 'recordAccess', 403);
        }
        try {
            $site = $this->itemMapper->siteOf($table, $uid);
        } catch (NotPublishable) {
            return $this->refuse($language, 'recordOutsideSite', 400);
        }
        if (!$this->itemMapper->maps($site, $table)) {
            return $this->refuse($language, 'unmappedTable', 400, [$table]);
        }
        $target = $this->targetRegistry->forSite($site)->get($targetIdentifier);
        if ($target === null) {
            return $this->refuse($language, 'unknownTarget', 400, [$targetIdentifier]);
        }
        if (!$this->permission->mayPublish($user, $target)) {
            return $this->refuse($language, 'permission', 403, [$target->label]);
        }

        $usage = $this->usage->forRecord($table, $uid);
        $clause = $user->getPagePermsClause(Permission::PAGE_SHOW);
        $visible = array_values(array_filter(
            $usage->ordered($target->identifier),
            static fn(UsagePage $usagePage): bool => is_array(BackendUtility::readPageAccess($usagePage->defaultUid, $clause)),
        ));
        $pageCount = max(1, (int)ceil(count($visible) / self::PER_PAGE));
        $page = min($page, $pageCount);
        $shown = array_slice($visible, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        $states = $this->states->forPages(array_map(static fn(UsagePage $usagePage): int => $usagePage->uid, $shown));

        $pages = [];
        foreach ($shown as $usagePage) {
            $detail = null;
            foreach ($states[$usagePage->uid] ?? [] as $state) {
                if ($state->publication->target === $target->identifier) {
                    $detail = $state;
                }
            }
            $state = $detail->state ?? TargetState::NotPublished;
            $text = $this->stateLabels->state($language, $state, $detail);
            if ($usagePage->hidden) {
                $text .= ', ' . $language->sL(StateLabels::LANGUAGE_FILE . ':usage.hidden');
            }
            $pages[] = [
                'uid' => $usagePage->uid,
                'title' => $usagePage->title,
                'path' => BackendUtility::getRecordPath($usagePage->defaultUid, $clause, 0),
                'published' => $usagePage->isPublishedOn($target->identifier),
                'state' => $state->value,
                'stateText' => $text,
                'url' => (string)$this->uriBuilder->buildUriFromRoute(PublishModuleController::MODULE, ['id' => $usagePage->defaultUid]),
            ];
        }
        $title = BackendUtility::getRecordTitle($table, $record);

        return new JsonResponse([
            'title' => $title !== '' ? $title : $table . ':' . $uid,
            'target' => $target->label,
            'total' => $usage->count(),
            'published' => $usage->publishedOn($target->identifier),
            'page' => $page,
            'pageCount' => $pageCount,
            'pages' => $pages,
            'notShown' => $usage->count() - count($visible),
        ]);
    }
}
