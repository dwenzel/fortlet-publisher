<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\EventListener;

use Dwenzel\FortletPublisher\Backend\PublishButtons;
use Dwenzel\FortletPublisher\Backend\RecordPublishButtons;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;

/**
 * Adds the Publish and Unpublish buttons to the header bar of the edit form
 * of a page, the page module and the list module, and of the edit form of a
 * record of a table mapped to independent items.
 */
#[AsEventListener(identifier: 'fortlet-publisher/publish-buttons')]
final readonly class AddPublishButtons
{
    private const GROUP = 90;

    public function __construct(
        private PublishButtons $publishButtons,
        private RecordPublishButtons $recordPublishButtons,
        private PageRenderer $pageRenderer,
        private LanguageServiceFactory $languageServiceFactory,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(ModifyButtonBarEvent $event): void
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        $request = self::request($event);
        if (!$user instanceof BackendUserAuthentication || !$request instanceof ServerRequestInterface) {
            return;
        }
        try {
            $language = $this->languageServiceFactory->createFromUserPreferences($user);
            $pageUid = $this->publishButtons->pageUid($request);
            $record = $pageUid === null ? $this->recordPublishButtons->editedRecord($request) : null;
            if ($pageUid !== null) {
                $new = $this->publishButtons->buttons($pageUid, $user, $language);
            } elseif ($record !== null) {
                $new = $this->recordPublishButtons->buttons($record->table, $record->uid, $user, $language);
            } else {
                return;
            }
            if ($new === []) {
                return;
            }
            $this->pageRenderer->loadJavaScriptModule(PublishButtons::JAVASCRIPT_MODULE);
            $buttons = $event->getButtons();
            $left = $buttons[ButtonBar::BUTTON_POSITION_LEFT] ?? [];
            $left[self::GROUP] = $new;
            ksort($left);
            $buttons[ButtonBar::BUTTON_POSITION_LEFT] = $left;
            $event->setButtons($buttons);
        } catch (\Throwable $e) {
            // The view must work even if the buttons cannot be built.
            $this->logger->error('Fortlet publish buttons failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The event carries the request from TYPO3 14 on; TYPO3 13 has it only in the globals.
     */
    private static function request(object $event): mixed
    {
        return method_exists($event, 'getRequest') ? $event->getRequest() : ($GLOBALS['TYPO3_REQUEST'] ?? null);
    }
}
