<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Backend;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\PageTranslations;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use Dwenzel\FortletPublisher\Shared\SharedOffer;
use Dwenzel\FortletPublisher\Status\PageStateResolver;
use Dwenzel\FortletPublisher\Status\PageTargetState;
use Dwenzel\FortletPublisher\Status\StateLabels;
use Dwenzel\FortletPublisher\Status\TargetState;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownDivider;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownItem;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDownButton;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Builds the Publish and Unpublish buttons for the header bar of the edit
 * form of a page, the page module and the list module, and on a site's root
 * page the button for the site's shared documents.
 */
final readonly class PublishButtons
{
    /** Page module, and the list module in TYPO3 13 ("web_list") and 14 ("records"). */
    public const MODULES = ['web_layout', 'web_list', 'records'];
    public const JAVASCRIPT_MODULE = '@dwenzel/fortlet-publisher/publish-buttons.js';

    public function __construct(
        private SiteFinder $siteFinder,
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private PageMapper $pageMapper,
        private PageStateResolver $resolver,
        private StateLabels $labels,
        private IconFactory $iconFactory,
        private SharedOffer $sharedOffer,
        private SubtreeSelector $subtrees,
        private PageTranslations $translations,
    ) {}

    /**
     * The page the buttons act on, or null if the request is not one of the three views.
     */
    public function pageUid(ServerRequestInterface $request): ?int
    {
        $route = $request->getAttribute('route');
        if ($route instanceof Route && $route->getOption('_identifier') === 'record_edit') {
            return $this->editedPage($request);
        }
        $module = $request->getAttribute('module');
        if ($module instanceof ModuleInterface && in_array($module->getIdentifier(), self::MODULES, true)) {
            $body = $request->getParsedBody();
            $id = $request->getQueryParams()['id'] ?? (is_array($body) ? ($body['id'] ?? null) : null);
            $uid = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!is_int($uid) || !$this->isLiveDefaultLanguagePage($uid)) {
                return null;
            }
            $language = $module->getIdentifier() === 'web_layout' ? $this->selectedLanguage($request) : 0;

            return $language > 0 ? $this->translation($uid, $language) : $uid;
        }

        return null;
    }

    /**
     * @return list<DropDownButton>
     */
    public function buttons(int $pageUid, BackendUserAuthentication $user, LanguageService $language): array
    {
        $targets = $this->permittedTargets($pageUid, $user);
        if ($targets === []) {
            return [];
        }
        $states = [];
        foreach ($this->resolver->forPages([$pageUid])[$pageUid] ?? [] as $state) {
            $states[$state->publication->target] = $state;
        }

        $buttons = [];
        $hasSubpages = $this->subtrees->hasSubpages($pageUid);
        if ($this->pageMapper->isPublishable($pageUid)) {
            $publish = $this->button($language, 'publish', 'actions-cloud-upload');
            foreach ($targets as $target) {
                $state = $states[$target->identifier] ?? null;
                $text = $this->labels->state($language, $state->state ?? TargetState::NotPublished, $state);
                $publish->addItem($this->item($language, $pageUid, $target, 'publish', $target->label . ' (' . $text . ')'));
            }
            $withTranslations = $this->targetsWithTranslations($pageUid, $targets);
            if ($withTranslations !== []) {
                $publish->addItem(GeneralUtility::makeInstance(DropDownDivider::class));
                foreach ($withTranslations as $target) {
                    $publish->addItem($this->item(
                        $language,
                        $pageUid,
                        $target,
                        'publishWithTranslations',
                        sprintf($language->sL(StateLabels::LANGUAGE_FILE . ':button.withTranslations'), $target->label),
                    ));
                }
            }
            if ($hasSubpages) {
                $publish->addItem(GeneralUtility::makeInstance(DropDownDivider::class));
                foreach ($targets as $target) {
                    $publish->addItem($this->queueItem($language, $pageUid, $target, QueueAction::Publish));
                }
            }
            $buttons[] = $publish;
        }

        $published = array_filter(
            $targets,
            static fn(Target $target): bool => ($states[$target->identifier] ?? null)?->canBeRemoved() ?? false,
        );
        $withSubpages = $hasSubpages ? array_filter(
            $targets,
            fn(Target $target): bool => $this->subtrees->select($pageUid, QueueAction::Remove, $target->identifier, $user)->pages !== [],
        ) : [];
        if ($published !== [] || $withSubpages !== []) {
            $unpublish = $this->button($language, 'unpublish', 'actions-cloud-slash');
            foreach ($published as $target) {
                $unpublish->addItem($this->item($language, $pageUid, $target, 'remove', $target->label));
            }
            if ($published !== [] && $withSubpages !== []) {
                $unpublish->addItem(GeneralUtility::makeInstance(DropDownDivider::class));
            }
            foreach ($withSubpages as $target) {
                $unpublish->addItem($this->queueItem($language, $pageUid, $target, QueueAction::Remove));
            }
            $buttons[] = $unpublish;
        }

        if ($this->sharedOffer->forPage($pageUid) !== null) {
            $shared = $this->button($language, 'shared', 'actions-globe');
            foreach ($targets as $target) {
                $shared->addItem($this->item($language, $pageUid, $target, 'shared', $target->label));
            }
            $buttons[] = $shared;
        }

        return $buttons;
    }

    private function editedPage(ServerRequestInterface $request): ?int
    {
        $body = $request->getParsedBody();
        $edit = (is_array($body) ? ($body['edit'] ?? null) : null) ?? $request->getQueryParams()['edit'] ?? null;
        if (!is_array($edit) || array_keys($edit) !== ['pages'] || !is_array($edit['pages']) || count($edit['pages']) !== 1) {
            return null;
        }
        $uid = array_key_first($edit['pages']);
        if (!is_int($uid) || $uid <= 0 || $edit['pages'][$uid] !== 'edit') {
            return null;
        }

        $page = BackendUtility::getRecord('pages', $uid, 'uid,sys_language_uid,t3ver_oid');

        return is_array($page) && (int)self::scalar($page['sys_language_uid'] ?? -1) >= 0 && (int)self::scalar($page['t3ver_oid'] ?? 1) === 0
            ? $uid
            : null;
    }

    /**
     * The targets that publish a language the default-language page has a translation in.
     *
     * @param list<Target> $targets
     * @return list<Target>
     */
    private function targetsWithTranslations(int $pageUid, array $targets): array
    {
        $page = BackendUtility::getRecord('pages', $pageUid, 'sys_language_uid');
        if (!is_array($page) || (int)self::scalar($page['sys_language_uid'] ?? 0) !== 0) {
            return [];
        }
        $languages = array_keys($this->translations->of($pageUid));

        return array_values(array_filter(
            $targets,
            static fn(Target $target): bool => array_intersect($languages, array_diff($target->languages, [0])) !== [],
        ));
    }

    private function defaultUid(int $uid): int
    {
        $page = BackendUtility::getRecord('pages', $uid, 'l10n_parent,sys_language_uid');
        $parent = is_array($page) ? (int)self::scalar($page['l10n_parent'] ?? 0) : 0;

        return is_array($page) && (int)self::scalar($page['sys_language_uid'] ?? 0) > 0 && $parent > 0 ? $parent : $uid;
    }

    private function isLiveDefaultLanguagePage(int $uid): bool
    {
        $page = BackendUtility::getRecord('pages', $uid, 'uid,sys_language_uid,t3ver_oid');

        return is_array($page)
            && (int)self::scalar($page['sys_language_uid'] ?? 1) === 0
            && (int)self::scalar($page['t3ver_oid'] ?? 1) === 0;
    }

    /**
     * The language the page module shows; 0 for the default language and for all languages.
     */
    private function selectedLanguage(ServerRequestInterface $request): int
    {
        $moduleData = $request->getAttribute('moduleData');
        $language = $moduleData instanceof ModuleData ? $moduleData->get('language') : null;
        $language ??= $request->getQueryParams()['language'] ?? null;

        return is_numeric($language) ? max(0, (int)$language) : 0;
    }

    /**
     * The live translation of a page in a language, if there is one.
     */
    private function translation(int $defaultUid, int $language): ?int
    {
        return $this->translations->of($defaultUid, [$language])[$language] ?? null;
    }

    /**
     * @return list<Target>
     */
    private function permittedTargets(int $pageUid, BackendUserAuthentication $user): array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($this->defaultUid($pageUid));
        } catch (SiteNotFoundException) {
            return [];
        }

        $page = BackendUtility::getRecord('pages', $pageUid, 'sys_language_uid');
        $language = is_array($page) ? (int)self::scalar($page['sys_language_uid'] ?? 0) : 0;

        return array_values(array_filter(
            $this->targetRegistry->forSite($site)->targets,
            fn(Target $target): bool => $target->publishesLanguage($language) && $this->permission->mayPublish($user, $target),
        ));
    }

    private function button(LanguageService $language, string $name, string $icon): DropDownButton
    {
        $button = GeneralUtility::makeInstance(DropDownButton::class);
        $button
            ->setLabel($language->sL(StateLabels::LANGUAGE_FILE . ':button.' . $name))
            ->setTitle($language->sL(StateLabels::LANGUAGE_FILE . ':button.' . $name . '.title'))
            ->setIcon($this->iconFactory->getIcon($icon, IconSize::SMALL))
            ->setShowLabelText(true);

        return $button;
    }

    /**
     * An entry opening the dialog to queue the page with its subpages.
     */
    private function queueItem(LanguageService $language, int $pageUid, Target $target, QueueAction $action): DropDownItem
    {
        $item = GeneralUtility::makeInstance(DropDownItem::class);
        $item
            ->setTag('button')
            ->setLabel(sprintf($language->sL(StateLabels::LANGUAGE_FILE . ':button.withSubpages'), $target->label))
            ->setAttributes([
                'type' => 'button',
                'data-fortlet-queue' => $action->value,
                'data-fortlet-target' => $target->identifier,
                'data-fortlet-page' => (string)$pageUid,
                'data-fortlet-save-first-title' => $language->sL(StateLabels::LANGUAGE_FILE . ':button.saveFirst.title'),
                'data-fortlet-save-first' => $language->sL(StateLabels::LANGUAGE_FILE . ':button.saveFirst'),
            ]);

        return $item;
    }

    private function item(LanguageService $language, int $pageUid, Target $target, string $action, string $label): DropDownItem
    {
        $item = GeneralUtility::makeInstance(DropDownItem::class);
        $item
            ->setTag('button')
            ->setLabel($label)
            ->setAttributes([
                'type' => 'button',
                'data-fortlet-action' => $action,
                'data-fortlet-target' => $target->identifier,
                'data-fortlet-page' => (string)$pageUid,
                'data-fortlet-save-first-title' => $language->sL(StateLabels::LANGUAGE_FILE . ':button.saveFirst.title'),
                'data-fortlet-save-first' => $language->sL(StateLabels::LANGUAGE_FILE . ':button.saveFirst'),
            ]);

        return $item;
    }

    private static function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 1;
    }
}
