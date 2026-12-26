<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\LinkConverter;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Mapping\LinkResolver;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Site\Entity\Site;

final class LinkPartsTest extends TestCase
{
    private static function converter(): LinkConverter
    {
        $events = new class implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                return $event;
            }
        };
        // the address is not resolved for these parts
        $links = (new \ReflectionClass(LinkResolver::class))->newInstanceWithoutConstructor();

        return new LinkConverter($links, new TypoLinkCodecService($events));
    }

    /**
     * @return array<string, array{string, string, ?string}>
     */
    public static function parts(): array
    {
        return [
            'target' => ['t3://page?uid=5 _blank', 'target', '_blank'],
            'no target' => ['t3://page?uid=5', 'target', null],
            'empty target' => ['t3://page?uid=5 - link-class', 'target', null],
            'email address' => ['mailto:info@example.org?subject=Hello', 'email', 'info@example.org'],
            'email address without mailto' => ['info@example.org', 'email', 'info@example.org'],
            'mailto' => ['mailto:info@example.org?subject=Hello', 'mailto', 'mailto:info@example.org'],
            'not an email link' => ['t3://page?uid=5', 'email', null],
            'not an email link for mailto' => ['https://example.org', 'mailto', null],
        ];
    }

    #[Test]
    #[DataProvider('parts')]
    public function partOfALinkField(string $field, string $part, ?string $expected): void
    {
        $property = new PropertyMapping('value', 'link', 'link', ['part' => $part]);
        $context = new ConversionContext('tt_content', ['link' => $field], new Site('main', 1, []), new DataMapper(BuiltInConverters::registry()));

        self::assertSame($expected, self::converter()->convert($field, $property, $context));
    }

    #[Test]
    public function unknownPartIsAProblem(): void
    {
        self::assertSame([], self::converter()->validate(new PropertyMapping('value', 'link', 'link', ['part' => 'mailto']), BuiltInConverters::registry()));
        self::assertNotSame([], self::converter()->validate(new PropertyMapping('value', 'link', 'link', ['part' => 'class']), BuiltInConverters::registry()));
    }
}
