<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Backend;

use Dwenzel\FortletPublisher\Backend\QueueToolbarItem;
use Dwenzel\FortletPublisher\Queue\QueueAction;
use Dwenzel\FortletPublisher\Queue\QueueRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class QueueToolbarItemTest extends FunctionalTestCase
{
    private const NOW = 1797000000;
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const EDITOR_WITHOUT_PERMISSION = 3;

    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/subtree.csv');
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
    }

    private function item(int $user): QueueToolbarItem
    {
        $backendUser = $this->setUpBackendUser($user);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        return $this->get(QueueToolbarItem::class);
    }

    #[Test]
    public function shownToUsersWhoMayPublishToATarget(): void
    {
        self::assertTrue($this->item(self::ADMIN)->checkAccess());
        self::assertTrue($this->item(self::EDITOR)->checkAccess());
        self::assertFalse($this->item(self::EDITOR_WITHOUT_PERMISSION)->checkAccess());
    }

    #[Test]
    public function badgeCountsThePendingJobsTheUserSees(): void
    {
        $queue = $this->get(QueueRepository::class);
        $at = new \DateTimeImmutable('@' . self::NOW);
        $queue->enqueue('main', 'preview', 500, 1, QueueAction::Publish, self::EDITOR, [500 => 0, 501 => 1], $at);
        $queue->enqueue('main', 'preview', 2, 0, QueueAction::Remove, self::ADMIN, [2 => 0], $at);

        self::assertStringContainsString('id="fortlet-queue-badge">1</span>', $this->item(self::EDITOR)->getItem());
        self::assertStringContainsString('id="fortlet-queue-badge">2</span>', $this->item(self::ADMIN)->getItem());
    }

    #[Test]
    public function badgeIsHiddenWithoutPendingJobs(): void
    {
        $item = $this->item(self::EDITOR)->getItem();

        self::assertStringContainsString('Fortlet publishing jobs', $item);
        self::assertMatchesRegularExpression('/class="[^"]* hidden" id="fortlet-queue-badge">0</', $item);
    }

    #[Test]
    public function dropDownCarriesTheListContainerAndItsLabels(): void
    {
        $dropDown = $this->item(self::EDITOR)->getDropDown();

        self::assertTrue($this->item(self::EDITOR)->hasDropDown());
        self::assertStringContainsString('id="fortlet-queue-jobs"', $dropDown);
        self::assertStringContainsString('data-label-none="No publishing jobs"', $dropDown);
        self::assertStringContainsString('data-label-cancel="Cancel"', $dropDown);
    }
}
