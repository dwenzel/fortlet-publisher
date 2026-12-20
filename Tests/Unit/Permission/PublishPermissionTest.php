<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Permission;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PublishPermissionTest extends UnitTestCase
{
    /**
     * @param list<string> $customOptions
     */
    private function user(bool $admin, array $customOptions = []): BackendUserAuthentication
    {
        $user = $this->createMock(BackendUserAuthentication::class);
        $user->method('isAdmin')->willReturn($admin);
        $user->method('check')->willReturnCallback(
            static fn(string $type, string $value): bool => $type === 'custom_options' && in_array($value, $customOptions, true),
        );

        return $user;
    }

    #[Test]
    public function adminMayPublishToEveryTarget(): void
    {
        $subject = new PublishPermission();

        self::assertTrue($subject->mayPublish($this->user(true), 'preview'));
        self::assertTrue($subject->mayPublish($this->user(true), 'production'));
    }

    #[Test]
    public function editorWithThePermissionMayPublish(): void
    {
        $subject = new PublishPermission();
        $target = new Target('any-site', 'preview', 'Preview', 'https://preview.example.org', 'key');

        self::assertTrue($subject->mayPublish($this->user(false, ['tx_fortletpublisher:preview']), $target));
    }

    #[Test]
    public function editorWithoutThePermissionMayNotPublish(): void
    {
        $subject = new PublishPermission();

        self::assertFalse($subject->mayPublish($this->user(false, ['tx_fortletpublisher:preview']), 'production'));
        self::assertFalse($subject->mayPublish($this->user(false), 'preview'));
    }

    #[Test]
    public function optionKeyCombinesCategoryAndIdentifier(): void
    {
        self::assertSame('tx_fortletpublisher:preview', PublishPermission::optionKey('preview'));
    }
}
