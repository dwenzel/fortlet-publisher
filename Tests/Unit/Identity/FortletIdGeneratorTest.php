<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Identity;

use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FortletIdGeneratorTest extends UnitTestCase
{
    private const NAMESPACE = '3f1c0d2a-6b7e-4c55-9a41-0d6f2b8e7c10';
    private const OTHER_NAMESPACE = '8d1e2f3a-4b5c-4d6e-8f70-1a2b3c4d5e6f';

    private FortletIdGenerator $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new FortletIdGenerator();
    }

    #[Test]
    public function matchesTheTestVectorOfRfc9562(): void
    {
        // RFC 9562, appendix A.4: namespace DNS, name "www.example.com"
        self::assertSame(
            '2ed6657d-e927-568b-95e1-2665a8aea6a2',
            $this->subject->uuid5('6ba7b810-9dad-11d1-80b4-00c04fd430c8', 'www.example.com'),
        );
    }

    #[Test]
    public function derivesTheKnownValueForAPage(): void
    {
        // Reference value computed independently (Python uuid.uuid5)
        self::assertSame('86f7183b-4975-5ded-a6a6-b48ea842aa2a', $this->subject->forUid(self::NAMESPACE, 'pages', 42));
    }

    #[Test]
    public function sameRecordGivesTheSameId(): void
    {
        self::assertSame(
            $this->subject->forUid(self::NAMESPACE, 'pages', 42),
            $this->subject->forRecord(self::NAMESPACE, 'pages', ['uid' => 42, 'title' => 'Home']),
        );
    }

    #[Test]
    public function differentTablesGiveDifferentIds(): void
    {
        self::assertSame('306f7506-91f6-5db7-a10a-486b4fd31f87', $this->subject->forUid(self::NAMESPACE, 'tt_content', 42));
        self::assertNotSame(
            $this->subject->forUid(self::NAMESPACE, 'pages', 42),
            $this->subject->forUid(self::NAMESPACE, 'tt_content', 42),
        );
    }

    #[Test]
    public function differentNamespacesGiveDifferentIds(): void
    {
        self::assertSame('f25eabd1-e695-5484-825a-86d64377d7cb', $this->subject->forUid(self::OTHER_NAMESPACE, 'pages', 42));
        self::assertNotSame(
            $this->subject->forUid(self::NAMESPACE, 'pages', 42),
            $this->subject->forUid(self::OTHER_NAMESPACE, 'pages', 42),
        );
    }

    #[Test]
    public function namespaceIsCaseInsensitive(): void
    {
        self::assertSame(
            $this->subject->forUid(self::NAMESPACE, 'pages', 42),
            $this->subject->forUid(strtoupper(self::NAMESPACE), 'pages', 42),
        );
    }

    #[Test]
    public function translationGetsTheIdOfItsOwnUid(): void
    {
        $page = $this->subject->forRecord(self::NAMESPACE, 'pages', ['uid' => 42, 'sys_language_uid' => 0]);
        $translation = $this->subject->forRecord(self::NAMESPACE, 'pages', ['uid' => 43, 'sys_language_uid' => 1, 'l10n_parent' => 42]);

        self::assertNotSame($page, $translation);
        self::assertSame('6594661b-ecf5-5dfe-824c-19ceef44129c', $translation);
    }

    #[Test]
    public function workspaceVersionGetsTheIdOfItsLiveRecord(): void
    {
        self::assertSame(
            $this->subject->forUid(self::NAMESPACE, 'pages', 42),
            $this->subject->forRecord(self::NAMESPACE, 'pages', ['uid' => 1001, 't3ver_oid' => 42, 't3ver_wsid' => 1]),
        );
    }

    #[Test]
    public function liveRecordWithEmptyVersionFieldUsesItsUid(): void
    {
        self::assertSame(
            $this->subject->forUid(self::NAMESPACE, 'pages', 42),
            $this->subject->forRecord(self::NAMESPACE, 'pages', ['uid' => 42, 't3ver_oid' => 0]),
        );
    }

    #[Test]
    public function idIsAVersion5Uuid(): void
    {
        $id = $this->subject->forUid(self::NAMESPACE, 'pages', 7);

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
    }

    #[Test]
    public function recordWithoutUidIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797762001);

        $this->subject->forRecord(self::NAMESPACE, 'pages', ['title' => 'New']);
    }

    #[Test]
    public function invalidNamespaceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797762003);

        $this->subject->forUid('preview', 'pages', 42);
    }
}
