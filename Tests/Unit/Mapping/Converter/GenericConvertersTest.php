<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\LabelConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\PagePathConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\SectionMenuConverter;
use Dwenzel\FortletPublisher\Mapping\DataMapper;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\Site;

final class GenericConvertersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TCA'] = ['tt_content' => ['ctrl' => ['languageField' => 'sys_language_uid', 'transOrigPointerField' => 'l18n_parent']]];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TCA']);
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    private static function value(string $table, array $record, string $converter, array $options = [], ?string $field = null): mixed
    {
        $property = new PropertyMapping('value', $field, $converter, $options);

        return (new DataMapper(BuiltInConverters::registry()))->map($table, $record, ['value' => $property], new Site('main', 1, []))['value'] ?? null;
    }

    /**
     * @param array<string, mixed> $options
     * @return list<string>
     */
    private static function problems(string $converter, array $options): array
    {
        return BuiltInConverters::registry()->get($converter)->validate(new PropertyMapping('value', null, $converter, $options), BuiltInConverters::registry());
    }

    #[Test]
    public function firstTextIsTheFirstFieldWithText(): void
    {
        $options = ['fields' => ['nav_title', 'title']];

        self::assertSame('Team', self::value('pages', ['nav_title' => ' ', 'title' => 'Team'], 'firstText', $options));
        self::assertSame('Us', self::value('pages', ['nav_title' => 'Us', 'title' => 'Team'], 'firstText', $options));
        self::assertNull(self::value('pages', ['nav_title' => '', 'title' => ''], 'firstText', $options));
        self::assertNotSame([], self::problems('firstText', ['fields' => ['title']]), 'one field is not enough');
        self::assertNotSame([], self::problems('firstText', []));
    }

    #[Test]
    public function contentAnchorIsThatOfTheDefaultElement(): void
    {
        self::assertSame('c640', self::value('tt_content', ['uid' => 640, 'l18n_parent' => 0], 'contentAnchor'));
        self::assertSame('c640', self::value('tt_content', ['uid' => 812, 'sys_language_uid' => 1, 'l18n_parent' => 640], 'contentAnchor'));
        self::assertNull(self::value('pages', ['uid' => 5], 'contentAnchor'), 'only content elements');
        self::assertNotSame([], self::problems('contentAnchor', ['prefix' => 'x']), 'no options');
    }

    #[Test]
    public function joinedListJoinsTheListsInTheirOrder(): void
    {
        $options = ['data' => [
            'first' => new PropertyMapping('first', 'a', 'lines'),
            'second' => new PropertyMapping('second', 'b', 'lines'),
        ]];

        self::assertSame(['A', 'B', 'C'], self::value('tt_content', ['a' => 'A', 'b' => "B\nC"], 'joinedList', $options));
        self::assertSame(['B'], self::value('tt_content', ['a' => '', 'b' => 'B'], 'joinedList', $options), 'a part without a list adds nothing');
        self::assertNull(self::value('tt_content', ['a' => '', 'b' => ''], 'joinedList', $options));
        self::assertNotSame([], self::problems('joinedList', ['data' => ['first' => $options['data']['first']]]));
    }

    #[Test]
    public function htmlTextEscapesAndKeepsEntities(): void
    {
        self::assertSame('Energie&shy;wende &amp; mehr', self::value('tt_content', ['header' => 'Energie--wende & mehr'], 'htmlText', ['softHyphen' => '--'], 'header'));
        self::assertSame('&lt;b&gt; &ndash; --', self::value('tt_content', ['header' => '<b> &ndash; --'], 'htmlText', [], 'header'));
        self::assertNull(self::value('tt_content', ['header' => ' '], 'htmlText', [], 'header'));
        self::assertNotSame([], self::problems('htmlText', ['softHyphen' => '']));
    }

    /**
     * @param class-string<LabelConverter|PagePathConverter|SectionMenuConverter> $class
     * @param array<string, mixed> $options
     * @return list<string>
     */
    private static function problemsOf(string $class, array $options): array
    {
        // the options are checked without the services
        $converter = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        return $converter->validate(new PropertyMapping('value', null, $converter->name(), $options), BuiltInConverters::registry());
    }

    #[Test]
    public function optionsOfLabel(): void
    {
        self::assertSame([], self::problemsOf(LabelConverter::class, ['key' => 'LLL:EXT:site/l.xlf:kind.%s', 'default' => 'LLL:EXT:site/l.xlf:more']));
        self::assertNotSame([], self::problemsOf(LabelConverter::class, []), 'key or default is needed');
        self::assertNotSame([], self::problemsOf(LabelConverter::class, ['key' => 'LLL:EXT:site/l.xlf:kind']), 'the key has %s');
        self::assertNotSame([], self::problemsOf(LabelConverter::class, ['default' => 'More']), 'the default is a reference');
    }

    #[Test]
    public function optionsOfPagePath(): void
    {
        self::assertSame([], self::problemsOf(PagePathConverter::class, []));
        self::assertSame([], self::problemsOf(PagePathConverter::class, ['page' => 'siteRoot']));
        self::assertSame([], self::problemsOf(PagePathConverter::class, ['setting' => 'search.pageId']));
        self::assertNotSame([], self::problemsOf(PagePathConverter::class, ['page' => 'parent']));
        self::assertNotSame([], self::problemsOf(PagePathConverter::class, ['page' => 'siteRoot', 'setting' => 'search.pageId']));
        self::assertNotSame([], self::problemsOf(PagePathConverter::class, ['constant' => 'search.pageId']), 'no TypoScript constants');
    }

    #[Test]
    public function optionsOfSectionMenu(): void
    {
        unset($GLOBALS['TCA']);
        self::assertSame([], self::problemsOf(SectionMenuConverter::class, ['titleFields' => ['subheader', 'header'], 'excludeField' => 'parent']), 'without TCA the fields are not checked');
        self::assertNotSame([], self::problemsOf(SectionMenuConverter::class, ['titleFields' => 'header']));
        self::assertNotSame([], self::problemsOf(SectionMenuConverter::class, ['excludeField' => '']));
    }
}
