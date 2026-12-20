<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Json;

use Dwenzel\FortletPublisher\Json\CanonicalJson;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CanonicalJsonTest extends UnitTestCase
{
    private CanonicalJson $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new CanonicalJson();
    }

    #[Test]
    public function keyOrderDoesNotMatter(): void
    {
        self::assertSame($this->subject->checksum(['a' => 1, 'b' => 2]), $this->subject->checksum(['b' => 2, 'a' => 1]));
        self::assertSame('{"a":1,"b":2}', $this->subject->encode(['b' => 2, 'a' => 1]));
    }

    #[Test]
    public function nestedKeysAreSortedToo(): void
    {
        self::assertSame(
            '{"data":{"a":[{"x":1,"y":2}],"z":true},"id":"1"}',
            $this->subject->encode(['id' => '1', 'data' => ['z' => true, 'a' => [['y' => 2, 'x' => 1]]]]),
        );
    }

    #[Test]
    public function listOrderMatters(): void
    {
        $first = ['slots' => ['main' => [['id' => 'a'], ['id' => 'b']]]];
        $second = ['slots' => ['main' => [['id' => 'b'], ['id' => 'a']]]];

        self::assertNotSame($this->subject->checksum($first), $this->subject->checksum($second));
    }

    #[Test]
    public function changedValueOrKeySetChangesTheChecksum(): void
    {
        $base = $this->subject->checksum(['a' => 1, 'b' => 2]);

        self::assertNotSame($base, $this->subject->checksum(['a' => 1, 'b' => 3]));
        self::assertNotSame($base, $this->subject->checksum(['a' => 1, 'b' => 2, 'c' => null]));
        self::assertNotSame($base, $this->subject->checksum(['a' => 1]));
    }

    #[Test]
    public function emptyArrayIsAListAndEmptyStdClassAnObject(): void
    {
        self::assertSame('{"list":[],"object":{}}', $this->subject->encode(['object' => new \stdClass(), 'list' => []]));
        self::assertNotSame($this->subject->checksum(['x' => []]), $this->subject->checksum(['x' => new \stdClass()]));
    }

    #[Test]
    public function objectsAreEncodedWithSortedProperties(): void
    {
        $object = new \stdClass();
        $object->b = 'B';
        $object->a = 'A';

        self::assertSame('{"a":"A","b":"B"}', $this->subject->encode($object));
    }

    #[Test]
    public function jsonSerializableIsEncodedThroughItsData(): void
    {
        $value = new class () implements \JsonSerializable {
            public function jsonSerialize(): mixed
            {
                return ['b' => 1, 'a' => 2];
            }
        };

        self::assertSame('{"a":2,"b":1}', $this->subject->encode($value));
    }

    #[Test]
    public function unicodeSlashesAndFloatsAreEncodedStably(): void
    {
        self::assertSame('{"path":"/a/b","price":1.0,"title":"Grüße ✓"}', $this->subject->encode(['title' => 'Grüße ✓', 'path' => '/a/b', 'price' => 1.0]));
    }

    #[Test]
    public function numericKeysOfObjectsAreSortedAsStrings(): void
    {
        self::assertSame('{"10":"x","2":"y"}', $this->subject->encode([2 => 'y', 10 => 'x']));
    }

    #[Test]
    public function checksumIsSha256Hex(): void
    {
        self::assertSame(hash('sha256', '{"a":1}'), $this->subject->checksum(['a' => 1]));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->subject->checksum([]));
    }

    #[Test]
    public function invalidUtf8IsRejected(): void
    {
        $this->expectException(\JsonException::class);

        $this->subject->encode(["\xB1\x31"]);
    }
}
