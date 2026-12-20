<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\EventListener;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Core\Event\BootCompletedEvent;

/**
 * Offers one permission per target identifier in the access options of
 * backend user groups.
 *
 * Target identifiers come from the site configurations, which are not
 * available yet when ext_localconf.php is loaded, so the options are added
 * once booting has completed. Only usable targets are offered.
 */
#[AsEventListener(identifier: 'fortlet-publisher/register-publish-permissions')]
final readonly class RegisterPublishPermissions
{
    public function __construct(
        private TargetRegistry $targetRegistry,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(BootCompletedEvent $event): void
    {
        try {
            $items = $this->items();
        } catch (\Throwable $exception) {
            $this->logger->warning('Publish permissions could not be registered: {message}', ['message' => $exception->getMessage()]);
            return;
        }
        if ($items === []) {
            return;
        }

        $configuration = is_array($GLOBALS['TYPO3_CONF_VARS'] ?? null) ? $GLOBALS['TYPO3_CONF_VARS'] : [];
        $backend = is_array($configuration['BE'] ?? null) ? $configuration['BE'] : [];
        $options = is_array($backend['customPermOptions'] ?? null) ? $backend['customPermOptions'] : [];
        $options[PublishPermission::CATEGORY] = [
            'header' => 'Fortlet Publisher: publish to target',
            'items' => $items,
        ];
        $backend['customPermOptions'] = $options;
        $configuration['BE'] = $backend;
        $GLOBALS['TYPO3_CONF_VARS'] = $configuration;
    }

    /**
     * @return array<array-key, array{0: string, 1: string, 2: string}>
     */
    private function items(): array
    {
        $labels = [];
        $sites = [];
        foreach ($this->targetRegistry->all() as $siteTargets) {
            foreach ($siteTargets->targets as $target) {
                $labels[$target->identifier] ??= $target->label;
                $sites[$target->identifier][] = $target->siteIdentifier;
            }
        }

        $items = [];
        foreach ($labels as $identifier => $label) {
            $items[$identifier] = [
                $label . ' (' . $identifier . ')',
                '',
                'Publish to the target "' . $identifier . '" of the sites ' . implode(', ', $sites[$identifier]),
            ];
        }

        return $items;
    }
}
