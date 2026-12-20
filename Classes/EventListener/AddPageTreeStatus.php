<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\EventListener;

use Dwenzel\FortletPublisher\PageTree\PageTreeStatus;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Controller\Event\AfterPageTreeItemsPreparedEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Shows the publication status per target in the page tree.
 */
#[AsEventListener(identifier: 'fortlet-publisher/page-tree-status')]
final readonly class AddPageTreeStatus
{
    public function __construct(
        private PageTreeStatus $status,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(AfterPageTreeItemsPreparedEvent $event): void
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication) {
            return;
        }
        try {
            $event->setItems($this->status->addTo($event->getItems(), $user));
        } catch (\Throwable $e) {
            // The page tree must load even if the status cannot be determined.
            $this->logger->error('Fortlet status for the page tree failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
