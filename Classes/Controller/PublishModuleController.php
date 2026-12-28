<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Module\ListQuery;
use Dwenzel\FortletPublisher\Module\ListResult;
use Dwenzel\FortletPublisher\Module\ListState;
use Dwenzel\FortletPublisher\Module\PublishList;
use Dwenzel\FortletPublisher\Module\RecordList;
use Dwenzel\FortletPublisher\Module\RowKind;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\Subtree;
use Dwenzel\FortletPublisher\Status\PageStatus;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Status\TargetState;
use Dwenzel\FortletPublisher\Usage\Usage;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * The publishing module "Publish": the page selected in the page tree with its subpages and
 * their state on each target the user may publish to, counts per state, a filter, and the
 * actions that enqueue jobs. Reading the list sends nothing to a target.
 */
final readonly class PublishModuleController
{
    public const MODULE = 'web_fortletpublisher';
    private const LANGUAGE_FILE = StateLabels::LANGUAGE_FILE;

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private LanguageServiceFactory $languageServiceFactory,
        private PublishList $publishList,
        private SiteFinder $siteFinder,
        private UriBuilder $uriBuilder,
        private PageRenderer $pageRenderer,
        private IconFactory $iconFactory,
        private StateLabels $stateLabels,
        private Typo3Version $typo3Version,
        private RecordList $recordList,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        $view = $this->moduleTemplateFactory->create($request);
        if (!$user instanceof BackendUserAuthentication) {
            return $this->message($view, $this->languageServiceFactory->create('en'), 'module.noPage');
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);
        $view->setTitle($this->label($language, 'module.title'));

        $id = $request->getQueryParams()['id'] ?? null;
        $page = is_numeric($id) && (int)$id > 0
            ? BackendUtility::readPageAccess((int)$id, $user->getPagePermsClause(Permission::PAGE_SHOW))
            : false;
        if (!is_array($page) || !is_numeric($page['uid'] ?? null)) {
            return $this->message($view, $language, 'module.noPage');
        }
        $docHeader = $view->getDocHeaderComponent();
        // TYPO3 14 shows the page as a breadcrumb; TYPO3 13 as meta information
        if ($this->typo3Version->getMajorVersion() >= 14) {
            $docHeader->setPageBreadcrumb($page);
        } else {
            $docHeader->setMetaInformation($page);
        }
        $pageUid = (int)$page['uid'];
        $defaultUid = is_numeric($page['l10n_parent'] ?? null) && (int)$page['l10n_parent'] > 0 ? (int)$page['l10n_parent'] : $pageUid;

        $parameters = $this->parameters($request, $user);
        $languages = $this->languages($defaultUid, $user);
        if (!isset($languages[(int)$parameters['language']])) {
            $parameters['language'] = 0;
        }
        $query = ListQuery::fromParameters($defaultUid, $parameters + ['recordPage' => $request->getQueryParams()['recordPage'] ?? []]);
        $targets = $this->publishList->targets($defaultUid, $query->language, $user);
        if ($targets === []) {
            return $this->message($view, $language, 'module.noTarget');
        }
        if (!in_array($query->target, array_map(static fn(Target $target): string => $target->identifier, $targets), true)) {
            // the filter always has a target: the first the user may publish to, unless chosen
            $query = new ListQuery($defaultUid, $query->depth, $query->language, $targets[0]->identifier, $query->states, $query->recordPages);
        }
        $result = $this->publishList->list($query, $user, $language);
        $sections = $this->recordList->sections($query, $user, $language);
        $recordSections = $this->recordSections($sections, $result, $query, $user, $language);
        // what "Publish the listed records" covers: the records of `own` entries the filter lists
        $listedRecords = array_sum(array_map(static fn(array $section): int => $section['followsPages'] ? 0 : $section['total'], $sections));

        $this->pageRenderer->loadJavaScriptModule('@dwenzel/fortlet-publisher/publish-module.js');
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/context-menu.js');
        $this->pageRenderer->addInlineLanguageLabelFile('EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf', 'module.');
        $view->assignMultiple([
            'page' => [
                'uid' => $defaultUid,
                'title' => BackendUtility::getRecordTitle('pages', $page),
                'actionUid' => $this->inLanguage($defaultUid, $query->language),
            ],
            'query' => [
                'depth' => $query->depth,
                'language' => $query->language,
                'target' => $query->target,
                'states' => $query->stateValues(),
                'filtered' => $query->isFiltered(),
            ],
            'depths' => array_map(
                fn(int $depth): array => [
                    'value' => $depth,
                    'label' => $depth === 0 ? $this->label($language, 'queue.depth.all') : $this->label($language, 'queue.depth.levels', [$depth]),
                ],
                Subtree::DEPTHS,
            ),
            'languages' => $languages,
            'states' => array_map(
                fn(ListState $state): array => [
                    'value' => $state->value,
                    'label' => $this->label($language, 'module.state.' . $state->value),
                    'checked' => $query->states === [] || in_array($state, $query->states, true),
                ],
                ListState::cases(),
            ),
            'targets' => array_map(
                fn(Target $target): array => [
                    'identifier' => $target->identifier,
                    'label' => $target->label,
                    'counts' => array_map(
                        fn(ListState $state): array => [
                            'state' => $state->value,
                            'label' => $this->label($language, 'module.state.' . $state->value),
                            'count' => $result->counts[$target->identifier][$state->value] ?? 0,
                        ],
                        ListState::cases(),
                    ),
                ],
                $targets,
            ),
            'rows' => $this->rows($result, $query, $user, $language),
            'total' => $result->total,
            'listed' => $result->listed,
            'listedLabel' => $this->label($language, 'module.action.listed', [$this->number($result->listed, $language)]),
            'cut' => $result->isCut() ? $this->label($language, 'module.limit', [$this->number(count($result->rows), $language), $this->number($result->total, $language)]) : '',
            'actionTarget' => $this->targetLabel($result, $query->target),
            ...$this->form(),
            'recordSections' => $recordSections,
            'listedRecords' => $listedRecords,
            'listedRecordsLabel' => $this->label($language, 'module.records.publishListed', [$this->number($listedRecords, $language)]),
            'queued' => array_sum(array_map(static fn(array $counts): int => $counts[ListState::Queued->value] ?? 0, $result->counts)),
        ]);

        return $view->renderResponse('PublishModule/Index');
    }

    /**
     * Depth, language, target and states from the request, else as last chosen by the user;
     * stored for the next request, so the filter stays while other pages are selected.
     *
     * @return array{depth: int|string, language: int|string, target: string, states: string}
     */
    private function parameters(ServerRequestInterface $request, BackendUserAuthentication $user): array
    {
        $query = $request->getQueryParams();
        $moduleData = $request->getAttribute('moduleData');
        $stored = $moduleData instanceof ModuleData ? $moduleData->toArray() : [];
        $parameters = [];
        foreach (['depth', 'language', 'target'] as $name) {
            $value = $query[$name] ?? $stored[$name] ?? '';
            $parameters[$name] = is_scalar($value) ? (string)$value : '';
        }
        if (isset($query['filter'])) {
            $states = $query['states'] ?? [];
            $parameters['states'] = is_array($states) ? implode(',', array_filter($states, 'is_string')) : '';
        } else {
            $states = $stored['states'] ?? '';
            $parameters['states'] = is_string($states) ? $states : '';
        }
        if ($moduleData instanceof ModuleData) {
            foreach ($parameters as $name => $value) {
                $moduleData->set($name, $value);
            }
            $user->pushModuleData(self::MODULE, $moduleData->toArray());
        }

        return $parameters;
    }

    /**
     * The page in a language: the page itself in the default language, else its translation;
     * 0 when it has none.
     */
    private function inLanguage(int $pageUid, int $language): int
    {
        if ($language === 0) {
            return $pageUid;
        }
        $translations = BackendUtility::getRecordLocalization('pages', $pageUid, $language);
        $first = is_array($translations) ? ($translations[0] ?? null) : null;
        $uid = is_array($first) ? ($first['uid'] ?? null) : null;

        return is_numeric($uid) ? (int)$uid : 0;
    }

    /**
     * The site's languages the user may see, by id.
     *
     * @return array<int, string>
     */
    private function languages(int $pageUid, BackendUserAuthentication $user): array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            return [0 => ''];
        }
        $languages = [];
        foreach ($site->getAvailableLanguages($user, false, $pageUid) as $siteLanguage) {
            $languages[$siteLanguage->getLanguageId()] = $siteLanguage->getTitle();
        }

        return $languages === [] ? [0 => ''] : $languages;
    }

    /**
     * The rows for the template: the core page icon with its descriptive text, which opens the
     * context menu as in the backend's page tree overview, the tree lines, and, for the filter's
     * target, the state as icons, the time of the last publication and the actions for the page
     * alone.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(ListResult $result, ListQuery $query, BackendUserAuthentication $user, LanguageService $language): array
    {
        $rows = [];
        $actionTarget = $this->targetLabel($result, $query->target);
        foreach ($result->rows as $row) {
            $status = $row['statuses'][$query->target] ?? null;
            $publishedAt = $row['kind'] === RowKind::Structure ? null : $status?->publishedAt();
            $page = $row['kind'] === RowKind::Page;
            $iconText = BackendUtility::getRecordIconAltText($row['record'], 'pages', false);
            $icon = '<span title="' . htmlspecialchars($iconText) . '" aria-label="' . htmlspecialchars($iconText) . '" role="img">'
                . $this->iconFactory->getIconForRecord('pages', $row['record'], IconSize::SMALL)->render() . '</span>';
            if ($this->mayEdit($user, $row['record'])) {
                $icon = BackendUtility::wrapClickMenuOnIcon($icon, 'pages', $row['uid']);
            }
            $refusal = $row['refusal'];
            $rows[] = [
                'uid' => $row['uid'],
                'title' => $row['title'],
                'kind' => $row['kind']->value,
                'dimmed' => $row['kind']->isDimmed(),
                'icon' => $icon,
                'lines' => array_map(static fn(bool $line): string => $line ? 'line' : 'clear', $row['lines']),
                'join' => $row['level'] === 0 ? '' : ($row['last'] ? 'joinbottom' : 'join'),
                'states' => $row['kind'] === RowKind::Structure ? [] : $this->stateIcons($status, $language),
                'publishedAt' => $publishedAt === null ? '' : BackendUtility::datetime($publishedAt->getTimestamp()),
                'publish' => $page && $status?->state() !== TargetState::Published,
                'refusal' => $refusal === null ? '' : vsprintf($language->sL($refusal->labelKey()), $refusal->arguments),
                'remove' => $page && $status?->detail?->canBeRemoved() === true,
                'confirm' => $this->confirmation($row, $actionTarget, $language),
            ];
        }

        return $rows;
    }

    /**
     * The record sections for the template: per table its title, publishing mode, rows and
     * paging; per row the record icon with its context menu, the state on the filter's target,
     * the usage and the actions of its mode.
     *
     * @param list<array{table: string, title: string, followsPages: bool, rows: list<array{uid: int, title: string, record: array<string, mixed>, statuses: array<string, ?PageStatus>, refusal: ?NotPublishable}>, usage: array<int, Usage>, total: int, page: int, pageCount: int}> $sections
     * @return list<array<string, mixed>>
     */
    private function recordSections(array $sections, ListResult $result, ListQuery $query, BackendUserAuthentication $user, LanguageService $language): array
    {
        $actionTarget = $this->targetLabel($result, $query->target);
        $shown = [];
        foreach ($sections as $section) {
            $table = $section['table'];
            $rows = [];
            foreach ($section['rows'] as $row) {
                $status = $row['statuses'][$query->target] ?? null;
                $state = $status?->state() ?? TargetState::NotPublished;
                $publishedAt = $status?->publishedAt();
                $usage = $section['usage'][$row['uid']] ?? new Usage();
                $count = $usage->count();
                $iconText = BackendUtility::getRecordIconAltText($row['record'], $table, false);
                $icon = '<span title="' . htmlspecialchars($iconText) . '" aria-label="' . htmlspecialchars($iconText) . '" role="img">'
                    . $this->iconFactory->getIconForRecord($table, $row['record'], IconSize::SMALL)->render() . '</span>';
                if ($user->check('tables_modify', $table)) {
                    $icon = BackendUtility::wrapClickMenuOnIcon($icon, $table, $row['uid']);
                }
                $refusal = $row['refusal'];
                $own = !$section['followsPages'];
                $rows[] = [
                    'uid' => $row['uid'],
                    'title' => $row['title'] !== '' ? $row['title'] : '[' . $row['uid'] . ']',
                    'icon' => $icon,
                    'states' => $this->stateIcons($status, $language),
                    'publishedAt' => $publishedAt === null ? '' : BackendUtility::datetime($publishedAt->getTimestamp()),
                    'usage' => $count === 0
                        ? $this->label($language, 'module.records.unused')
                        : $this->label($language, 'module.records.usage', [$count, $usage->publishedOn($query->target)]),
                    'used' => $count > 0,
                    'publish' => $own && $state !== TargetState::Published,
                    'refusal' => $refusal === null ? '' : vsprintf($language->sL($refusal->labelKey()), $refusal->arguments),
                    'remove' => $own && $status?->detail?->canBeRemoved() === true,
                    'update' => !$own && $state === TargetState::Edited,
                    'confirm' => [
                        'title' => $this->label($language, 'module.records.remove.title', [$row['title'], $actionTarget]),
                        'text' => $this->label($language, 'module.records.remove.text', [$actionTarget]),
                        'ok' => $this->label($language, 'module.unpublish.confirm'),
                        'cancel' => $this->label($language, 'module.unpublish.cancel'),
                    ],
                ];
            }
            $pageUri = fn(int $number): string => (string)$this->uriBuilder->buildUriFromRoute(self::MODULE, [
                'id' => $query->page,
                'recordPage' => [$table => $number] + $query->recordPages,
            ]);
            $shown[] = [
                'table' => $table,
                'title' => $section['title'],
                'own' => !$section['followsPages'],
                'mode' => $this->label($language, 'module.records.mode.' . ($section['followsPages'] ? 'withPages' : 'own')),
                'rows' => $rows,
                'total' => $section['total'],
                'paging' => $section['pageCount'] > 1 ? [
                    'text' => $this->label($language, 'module.records.paging', [$section['page'], $section['pageCount'], $this->number($section['total'], $language)]),
                    'previous' => $section['page'] > 1 ? $pageUri($section['page'] - 1) : '',
                    'next' => $section['page'] < $section['pageCount'] ? $pageUri($section['page'] + 1) : '',
                ] : null,
            ];
        }

        return $shown;
    }

    /**
     * Whether the user may edit the page, as the backend's page tree overview checks it before
     * the page icon opens the context menu.
     *
     * @param array<string, mixed> $record
     */
    private function mayEdit(BackendUserAuthentication $user, array $record): bool
    {
        // TYPO3 14 deprecates recordEditAccessInternals() for checkRecordEditAccess()
        if ($this->typo3Version->getMajorVersion() >= 14) {
            return $user->checkRecordEditAccess('pages', $record)->isAllowed;
        }

        return $user->recordEditAccessInternals('pages', $record);
    }

    /**
     * The state of a page on a target as core icons, each with its text: the state, and in
     * addition queued or waiting for the start time.
     *
     * @return list<array{icon: string, tone: string, text: string}>
     */
    private function stateIcons(?PageStatus $status, LanguageService $language): array
    {
        $state = $status?->state() ?? TargetState::NotPublished;
        [$icon, $tone] = match ($state) {
            TargetState::NotPublished => ['actions-circle', 'text-body-secondary'],
            TargetState::Published => ['actions-check-circle', 'text-success'],
            TargetState::Edited => ['actions-document-edit', 'text-warning'],
            TargetState::Failed => ['actions-exclamation-circle', 'text-danger'],
        };
        $text = $state === TargetState::Failed && $status !== null
            ? $this->stateLabels->state($language, TargetState::Failed, $status->detail)
            : $this->label($language, 'state.' . $state->value);
        $icons = [['icon' => $icon, 'tone' => $tone, 'text' => $text]];
        if ($status?->queued !== null) {
            $icons[] = [
                'icon' => $status->queued === QueueAction::Remove ? 'actions-arrow-down-alt' : 'actions-arrow-up-alt',
                'tone' => 'text-info',
                'text' => $this->label($language, 'state.queued.' . $status->queued->value),
            ];
        }
        $waitsUntil = $status?->detail?->publication->waitsUntil;
        if ($waitsUntil !== null) {
            $icons[] = [
                'icon' => 'actions-clock',
                'tone' => 'text-info',
                'text' => $this->label($language, 'state.waiting', [BackendUtility::datetime($waitsUntil->getTimestamp())]),
            ];
        }

        return $icons;
    }

    /**
     * The texts of the confirmation before a page is removed alone.
     *
     * @param array{uid: int, default: int, title: string, publishedBelow: bool} $row
     * @return array{title: string, text: string, blocked: string, ok: string, cancel: string}
     */
    private function confirmation(array $row, string $target, LanguageService $language): array
    {
        $text = $this->label($language, 'module.unpublish.text', [$target]);
        if ($row['uid'] === $row['default']) {
            $text .= ' ' . $this->label($language, 'module.unpublish.translations', [$target]);
        }

        return [
            'title' => $this->label($language, 'module.unpublish.title', [$row['title'], $target]),
            'text' => $text,
            'blocked' => $row['publishedBelow'] ? $this->label($language, 'module.unpublish.below', [$target]) : '',
            'ok' => $this->label($language, 'module.unpublish.confirm'),
            'cancel' => $this->label($language, 'module.unpublish.cancel'),
        ];
    }

    private function number(int $number, LanguageService $language): string
    {
        return number_format($number, 0, '', $this->label($language, 'module.thousands'));
    }

    private function targetLabel(ListResult $result, string $identifier): string
    {
        foreach ($result->targets as $target) {
            if ($target->identifier === $identifier) {
                return $target->label;
            }
        }

        return '';
    }

    /**
     * The filter form is sent with GET, and a browser drops the query of a GET form's action.
     * The query of the module's URI, with its route token, goes into hidden fields: without the
     * token TYPO3 sends the request to the login, which loads the whole backend into the module.
     *
     * @return array{formAction: string, formFields: array<array-key, mixed>}
     */
    private function form(): array
    {
        $uri = $this->uriBuilder->buildUriFromRoute(self::MODULE);
        parse_str($uri->getQuery(), $fields);

        return ['formAction' => (string)$uri->withQuery(''), 'formFields' => $fields];
    }

    private function message(ModuleTemplate $view, LanguageService $language, string $key): ResponseInterface
    {
        $view->assign('message', $this->label($language, $key));

        return $view->renderResponse('PublishModule/Index');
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
