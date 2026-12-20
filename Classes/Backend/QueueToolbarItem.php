<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Backend;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Queue\JobList;
use TYPO3\CMS\Backend\Toolbar\ToolbarItemInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;

/**
 * The toolbar item with the publishing jobs the user sees and their progress. The list
 * itself is drawn by a JavaScript module from the queue route; it refreshes while a job
 * has queued entries. The badge counts the pending jobs.
 */
final readonly class QueueToolbarItem implements ToolbarItemInterface
{
    public const JAVASCRIPT_MODULE = '@dwenzel/fortlet-publisher/queue-toolbar.js';

    public function __construct(
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private JobList $jobList,
        private IconFactory $iconFactory,
        private LanguageServiceFactory $languageServiceFactory,
        private PageRenderer $pageRenderer,
    ) {}

    /**
     * Shown to users who may publish to at least one target.
     */
    public function checkAccess(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }
        foreach ($this->targetRegistry->all() as $siteTargets) {
            foreach ($siteTargets->targets as $target) {
                if ($this->permission->mayPublish($user, $target)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getItem(): string
    {
        $this->pageRenderer->loadJavaScriptModule(self::JAVASCRIPT_MODULE);
        $user = $this->user();
        $pending = $user === null ? 0 : count(array_filter(
            $this->jobList->forUser($user, $this->language()),
            static fn(array $job): bool => $job['pending'],
        ));
        $title = htmlspecialchars($this->label('queue.toolbar.title'));

        return '<span class="toolbar-item-icon" title="' . $title . '">'
            . $this->iconFactory->getIcon('actions-upload', IconSize::SMALL)->render('inline')
            . '</span>'
            . '<span class="toolbar-item-title">' . $title . '</span>'
            . '<span class="toolbar-item-badge badge rounded-pill text-bg-info' . ($pending === 0 ? ' hidden' : '') . '"'
            . ' id="fortlet-queue-badge">' . $pending . '</span>';
    }

    public function hasDropDown(): bool
    {
        return true;
    }

    public function getDropDown(): string
    {
        $attribute = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES);

        return '<p class="h3 dropdown-headline">' . htmlspecialchars($this->label('queue.toolbar.title')) . '</p>'
            . '<hr class="dropdown-divider" aria-hidden="true">'
            . '<div id="fortlet-queue-jobs"'
            . ' data-label-none="' . $attribute($this->label('queue.none')) . '"'
            . ' data-label-cancel="' . $attribute($this->label('queue.cancel')) . '">'
            . '<p class="dropdown-text px-3">' . htmlspecialchars($this->label('queue.none')) . '</p>'
            . '</div>';
    }

    /**
     * @return array<string, string>
     */
    public function getAdditionalAttributes(): array
    {
        return [];
    }

    public function getIndex(): int
    {
        return 35;
    }

    private function user(): ?BackendUserAuthentication
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $user instanceof BackendUserAuthentication && is_array($user->user) ? $user : null;
    }

    private function language(): LanguageService
    {
        $language = $GLOBALS['LANG'] ?? null;
        if ($language instanceof LanguageService) {
            return $language;
        }
        $user = $this->user();

        return $user === null
            ? $this->languageServiceFactory->create('en')
            : $this->languageServiceFactory->createFromUserPreferences($user);
    }

    private function label(string $key): string
    {
        return $this->language()->sL(JobList::LANGUAGE_FILE . ':' . $key);
    }
}
