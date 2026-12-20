<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Permission;

use Dwenzel\FortletPublisher\Permission\PublishPermission;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RegisterPublishPermissionsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/permissions/sites' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/permissions/be_users.csv');
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function items(): array
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'];
        self::assertIsArray($configuration);
        self::assertIsArray($configuration['BE']);
        self::assertIsArray($configuration['BE']['customPermOptions']);
        $options = $configuration['BE']['customPermOptions'][PublishPermission::CATEGORY] ?? null;
        self::assertIsArray($options);
        self::assertIsArray($options['items']);

        return $options['items'];
    }

    private static function itemField(string $identifier, int $field): string
    {
        $item = self::items()[$identifier] ?? null;
        self::assertIsArray($item);
        $value = $item[$field] ?? null;
        self::assertIsString($value);

        return $value;
    }

    #[Test]
    public function oneOptionIsOfferedPerUsableTargetIdentifier(): void
    {
        $identifiers = array_keys(self::items());
        sort($identifiers);

        self::assertSame(['preview', 'production'], $identifiers);
    }

    #[Test]
    public function optionIsLabelledWithTheTargetLabel(): void
    {
        self::assertSame('Preview (preview)', self::itemField('preview', 0));
        self::assertSame('Production (production)', self::itemField('production', 0));
        self::assertStringContainsString('site-a, site-b', self::itemField('preview', 2));
    }

    #[Test]
    public function editorInAGroupWithTheOptionMayPublish(): void
    {
        $user = $this->setUpBackendUser(2);
        $permission = $this->get(PublishPermission::class);

        self::assertTrue($permission->mayPublish($user, 'preview'));
        self::assertFalse($permission->mayPublish($user, 'production'));
    }

    #[Test]
    public function editorWithoutGroupMayNotPublish(): void
    {
        $user = $this->setUpBackendUser(3);

        self::assertFalse($this->get(PublishPermission::class)->mayPublish($user, 'preview'));
    }

    #[Test]
    public function adminMayPublishToEveryTarget(): void
    {
        $user = $this->setUpBackendUser(1);
        $permission = $this->get(PublishPermission::class);

        self::assertTrue($permission->mayPublish($user, 'preview'));
        self::assertTrue($permission->mayPublish($user, 'production'));
    }
}
