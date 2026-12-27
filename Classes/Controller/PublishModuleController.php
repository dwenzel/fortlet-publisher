<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Module\ListQuery;
use Dwenzel\FortletPublisher\Module\ListResult;
use Dwenzel\FortletPublisher\Module\ListState;
use Dwenzel\FortletPublisher\Module\PublishList;
use Dwenzel\FortletPublisher\Queue\Subtree;
use Dwenzel\FortletPublisher\Status\PageStatus;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;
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
        $view->getDocHeaderComponent()->setMetaInformation($page);
        $pageUid = (int)$page['uid'];
        $defaultUid = is_numeric($page['l10n_parent'] ?? null) && (int)$page['l10n_parent'] > 0 ? (int)$page['l10n_parent'] : $pageUid;

        $parameters = $this->parameters($request, $user);
        $languages = $this->languages($defaultUid, $user);
        if (!isset($languages[(int)$parameters['language']])) {
            $parameters['language'] = 0;
        }
        $query = ListQuery::fromParameters($defaultUid, $parameters);
        $targets = $this->publishList->targets($defaultUid, $query->language, $user);
        if ($targets === []) {
            return $this->message($view, $language, 'module.noTarget');
        }
        if (!in_array($query->target, array_map(static fn(Target $target): string => $target->identifier, $targets), true)) {
            // the filter always has a target: the first the user may publish to, unless chosen
            $query = new ListQuery($defaultUid, $query->depth, $query->language, $targets[0]->identifier, $query->states, $query->rowsPage);
        }
        $result = $this->publishList->list($query, $user, $language);

        $this->pageRenderer->loadJavaScriptModule('@dwenzel/fortlet-publisher/publish-module.js');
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
            'rows' => $this->rows($result, $language),
            'total' => $result->total,
            'paging' => $this->paging($result, $defaultUid, $query),
            ...$this->form(),
            'queued' => array_sum(array_map(static fn(array $counts): int => $counts[ListState::Queued->value] ?? 0, $result->counts)),
        ]);

        return $view->renderResponse('PublishModule/Index');
    }

    /**
     * Depth, language, target and states from the request, else as last chosen by the user;
     * stored for the next request, so the filter stays while other pages are selected.
     *
     * @return array{depth: int|string, language: int|string, target: string, states: string, rowsPage: int|string}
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
        $rowsPage = $query['rowsPage'] ?? 1;
        $parameters['rowsPage'] = is_numeric($rowsPage) ? (int)$rowsPage : 1;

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
     * @return list<array{uid: int, title: string, level: int, hidden: bool, editUrl: string, cells: list<array{target: string, text: string, badge: string, publishedAt: string, queued: bool}>}>
     */
    private function rows(ListResult $result, LanguageService $language): array
    {
        $rows = [];
        foreach ($result->rows as $row) {
            $cells = [];
            foreach ($result->targets as $target) {
                $status = $row['statuses'][$target->identifier] ?? null;
                $publishedAt = $status?->publishedAt();
                $cells[] = [
                    'target' => $target->label,
                    'text' => $status->text ?? $this->label($language, 'module.state.notPublished'),
                    'badge' => self::badge($status),
                    'publishedAt' => $publishedAt === null ? '' : BackendUtility::datetime($publishedAt->getTimestamp()),
                    'queued' => $status?->queued !== null,
                ];
            }
            $rows[] = [
                'uid' => $row['uid'],
                'title' => $row['title'],
                'level' => $row['level'],
                'hidden' => $row['hidden'],
                'editUrl' => (string)$this->uriBuilder->buildUriFromRoute('record_edit', ['edit' => ['pages' => [$row['uid'] => 'edit']]]),
                'cells' => $cells,
            ];
        }

        return $rows;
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

    /**
     * @return array{current: int, pages: int, previous: string, next: string}
     */
    private function paging(ListResult $result, int $pageUid, ListQuery $query): array
    {
        $uri = fn(int $rowsPage): string => (string)$this->uriBuilder->buildUriFromRoute(self::MODULE, ['id' => $pageUid, 'rowsPage' => $rowsPage]);

        return [
            'current' => $result->rowsPage,
            'pages' => $result->rowsPages(),
            'previous' => $result->rowsPage > 1 ? $uri($result->rowsPage - 1) : '',
            'next' => $result->rowsPage < $result->rowsPages() ? $uri($result->rowsPage + 1) : '',
        ];
    }

    private static function badge(?PageStatus $status): string
    {
        return match ($status?->rank) {
            PageStatus::FAILED => 'danger',
            PageStatus::EDITED => 'warning',
            PageStatus::QUEUED, PageStatus::WAITING => 'info',
            PageStatus::PUBLISHED => 'success',
            default => 'default',
        };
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
