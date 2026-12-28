<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Usage;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Form\UsageNoticeProvider;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The edit form notice and the warning after hiding or deleting a used record.
 */
final class UsageNoticesTest extends FunctionalTestCase
{
    private const ADMIN = 1;

    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    private BackendUserAuthentication $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/follow.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/usage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/record-editors.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('follow')->get('preview');
        self::assertNotNull($target);
        foreach ([651, 652] as $page) {
            $this->get(PublicationRepository::class)->recordSuccess(new RecordReference('pages', $page), $target, 'id-' . $page, PublicationKind::Page, 'sent', new \DateTimeImmutable('+1 hour'));
        }
        $this->user = $this->setUpBackendUser(self::ADMIN);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);
    }

    /**
     * @return list<array{string, string, ContextualFeedbackSeverity}>
     */
    private function messages(): array
    {
        return array_values(array_map(
            static fn(FlashMessage $message): array => [$message->getTitle(), $message->getMessage(), $message->getSeverity()],
            $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessagesAndFlush(),
        ));
    }

    /**
     * @param array<string, mixed> $result
     */
    private function form(array $result): void
    {
        $this->get(UsageNoticeProvider::class)->addData($result + ['command' => 'edit', 'isInlineChild' => false]);
    }

    #[Test]
    public function theEditFormNamesThePublishedPagesThatUseTheRecord(): void
    {
        $this->form(['tableName' => 'tx_fortlettest_contact', 'vanillaUid' => 21]);

        $messages = $this->messages();
        self::assertCount(1, $messages);
        self::assertSame('Used on published pages', $messages[0][0]);
        self::assertStringStartsWith('Used on 2 published page(s) on Preview: "Contact", "Team".', $messages[0][1]);
        self::assertSame(ContextualFeedbackSeverity::INFO, $messages[0][2]);
    }

    #[Test]
    public function noNoticeForUnusedNewOrInlineRecords(): void
    {
        $this->form(['tableName' => 'tx_fortlettest_contact', 'vanillaUid' => 23]);
        $this->form(['tableName' => 'tx_fortlettest_contact', 'vanillaUid' => 21, 'command' => 'new']);
        $this->form(['tableName' => 'tx_fortlettest_contact', 'vanillaUid' => 21, 'isInlineChild' => true]);
        $this->form(['tableName' => 'tt_content', 'vanillaUid' => 6510]);

        self::assertSame([], $this->messages());
    }

    private function dataHandler(): DataHandler
    {
        return $this->get(DataHandler::class);
    }

    #[Test]
    public function hidingAUsedRecordWarns(): void
    {
        $dataHandler = $this->dataHandler();
        $dataHandler->start(['tx_fortlettest_contact' => [21 => ['hidden' => 1]]], [], $this->user);
        $dataHandler->process_datamap();

        $messages = $this->messages();
        self::assertCount(1, $messages);
        self::assertSame(ContextualFeedbackSeverity::WARNING, $messages[0][2]);
        self::assertSame(
            '"Ada" is used on published pages on Preview: "Contact", "Team". It will be removed from Preview at the next scheduled run, and these pages will be shown without it.',
            $messages[0][1],
        );
    }

    #[Test]
    public function deletingAUsedRecordWarnsAndAnUnusedOneDoesNot(): void
    {
        $dataHandler = $this->dataHandler();
        $dataHandler->start([], ['tx_fortlettest_contact' => [22 => ['delete' => 1], 24 => ['delete' => 1]]], $this->user);
        $dataHandler->process_cmdmap();

        $messages = $this->messages();
        self::assertCount(1, $messages);
        self::assertStringStartsWith('"Grace" is used on published pages on Preview: "Team".', $messages[0][1]);
    }

    #[Test]
    public function savingWithoutHidingDoesNotWarn(): void
    {
        $dataHandler = $this->dataHandler();
        $dataHandler->start(['tx_fortlettest_contact' => [21 => ['name' => 'Ada L.']]], [], $this->user);
        $dataHandler->process_datamap();

        self::assertSame([], $this->messages());
    }
}
