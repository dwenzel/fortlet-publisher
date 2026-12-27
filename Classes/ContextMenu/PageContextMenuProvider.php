<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\ContextMenu;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Mapping\PageTranslations;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\SubtreeSelector;
use Dwenzel\FortletPublisher\Shared\SharedOffer;
use TYPO3\CMS\Backend\ContextMenu\ItemProviders\AbstractProvider;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Adds a "Fortlet" submenu to the context menu of a page with
 * "Publish to <target>" and "Remove from <target>" for every usable target
 * of the page's site the user may publish to, for a page with subpages also the
 * entries with subpages, which open the depth dialog; on the site's root page also
 * "Publish shared documents to <target>".
 */
final class PageContextMenuProvider extends AbstractProvider
{
    public const MODULE = '@dwenzel/fortlet-publisher/context-menu-actions';
    private const LANGUAGE_FILE = 'LLL:EXT:fortlet_publisher/Resources/Private/Language/locallang.xlf';
    private const PUBLISH = 'fortletPublish_';
    private const REMOVE = 'fortletRemove_';
    private const SHARED = 'fortletShared_';
    private const PUBLISH_TREE = 'fortletPublishTree_';
    private const REMOVE_TREE = 'fortletRemoveTree_';
    private const PUBLISH_TRANSLATIONS = 'fortletPublishTranslations_';

    /** @var list<Target>|null */
    private ?array $targets = null;

    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly TargetRegistry $targetRegistry,
        private readonly PublishPermission $permission,
        private readonly PageMapper $pageMapper,
        private readonly SharedOffer $sharedOffer,
        private readonly SubtreeSelector $subtrees,
        private readonly PageTranslations $translations,
    ) {
        parent::__construct();
    }

    public function getPriority(): int
    {
        return 45;
    }

    public function canHandle(): bool
    {
        return $this->table === 'pages' && $this->permittedTargets() !== [];
    }

    /**
     * @param array<string, mixed> $items
     * @return array<string, mixed>
     */
    public function addItems(array $items): array
    {
        $this->initDisabledItems();
        $publishable = $this->pageMapper->isPublishable($this->pageUid());
        $shared = $this->sharedOffer->forPage($this->pageUid()) !== null;
        $hasSubpages = $this->subtrees->hasSubpages($this->pageUid());
        $translated = array_keys($this->translations->of($this->pageUid()));
        $children = [];
        foreach ($this->permittedTargets() as $target) {
            if ($publishable) {
                $children[self::PUBLISH . $target->identifier] = [
                    'label' => $this->label('contextMenu.publish', $target->label),
                    'iconIdentifier' => 'actions-cloud-upload',
                    'callbackAction' => 'publishPage',
                ];
            }
            if ($publishable && $this->language() === 0 && array_intersect($translated, array_diff($target->languages, [0])) !== []) {
                $children[self::PUBLISH_TRANSLATIONS . $target->identifier] = [
                    'label' => $this->label('contextMenu.publishTranslations', $target->label),
                    'iconIdentifier' => 'actions-cloud-upload',
                    'callbackAction' => 'publishPage',
                ];
            }
            if ($publishable && $hasSubpages) {
                $children[self::PUBLISH_TREE . $target->identifier] = [
                    'label' => $this->label('contextMenu.publishTree', $target->label),
                    'iconIdentifier' => 'actions-cloud-upload',
                    'callbackAction' => 'publishTree',
                ];
            }
            $children[self::REMOVE . $target->identifier] = [
                'label' => $this->label('contextMenu.remove', $target->label),
                'iconIdentifier' => 'actions-cloud-slash',
                'callbackAction' => 'removePage',
            ];
            if ($hasSubpages && $this->subtrees->select($this->pageUid(), QueueAction::Remove, $target->identifier, $this->backendUser)->pages !== []) {
                $children[self::REMOVE_TREE . $target->identifier] = [
                    'label' => $this->label('contextMenu.removeTree', $target->label),
                    'iconIdentifier' => 'actions-cloud-slash',
                    'callbackAction' => 'removeTree',
                ];
            }
            if ($shared) {
                $children[self::SHARED . $target->identifier] = [
                    'label' => $this->label('contextMenu.shared', $target->label),
                    'iconIdentifier' => 'actions-globe',
                    'callbackAction' => 'publishShared',
                ];
            }
        }

        return $items + $this->prepareItems([
            'fortletDivider' => ['type' => 'divider'],
            'fortlet' => [
                'type' => 'submenu',
                'label' => self::LANGUAGE_FILE . ':contextMenu.submenu',
                'iconIdentifier' => 'actions-cloud-upload',
                'callbackAction' => 'openSubmenu',
                'childItems' => $children,
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function getAdditionalAttributes(string $itemName): array
    {
        $prefixes = [
            self::PUBLISH_TRANSLATIONS => 'publishWithTranslations',
            self::PUBLISH_TREE => 'publish',
            self::REMOVE_TREE => 'remove',
            self::PUBLISH => 'publish',
            self::REMOVE => 'remove',
            self::SHARED => 'shared',
        ];
        foreach ($prefixes as $prefix => $action) {
            if (str_starts_with($itemName, $prefix)) {
                return [
                    'data-callback-module' => self::MODULE,
                    'data-target' => substr($itemName, strlen($prefix)),
                    'data-action' => $action,
                ];
            }
        }

        return [];
    }

    protected function canRender(string $itemName, string $type): bool
    {
        return !in_array($itemName, $this->disabledItems, true);
    }

    private function language(): int
    {
        $page = BackendUtility::getRecord('pages', $this->pageUid(), 'sys_language_uid', '', false);

        return is_array($page) && is_numeric($page['sys_language_uid'] ?? null) ? max(0, (int)$page['sys_language_uid']) : 0;
    }

    /**
     * @return list<Target>
     */
    private function permittedTargets(): array
    {
        if ($this->targets !== null) {
            return $this->targets;
        }
        $this->targets = [];
        $uid = $this->pageUid();
        if ($uid <= 0) {
            return $this->targets;
        }
        $page = BackendUtility::getRecord('pages', $uid, 'l10n_parent,sys_language_uid', '', false);
        $defaultUid = is_array($page) && is_numeric($page['l10n_parent'] ?? null) && (int)$page['l10n_parent'] > 0 ? (int)$page['l10n_parent'] : $uid;
        try {
            $site = $this->siteFinder->getSiteByPageId($defaultUid);
        } catch (SiteNotFoundException) {
            return $this->targets;
        }
        foreach ($this->targetRegistry->forSite($site)->targets as $target) {
            if ($target->publishesLanguage($this->language()) && $this->permission->mayPublish($this->backendUser, $target)) {
                $this->targets[] = $target;
            }
        }

        return $this->targets;
    }

    private function pageUid(): int
    {
        return (int)$this->identifier;
    }

    private function label(string $key, string $target): string
    {
        return sprintf($this->languageService->sL(self::LANGUAGE_FILE . ':' . $key), $target);
    }
}
