<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping;

use Dwenzel\FortletPublisher\Mapping\Converter\BooleanConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ContentAnchorConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FirstTextConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\HtmlTextConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\JoinedListConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\DateConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\EmbedUrlConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FileConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FileSizeConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FileUrlConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FilesConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FlagsConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FlexFormConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\IdConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\IdsConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ImageConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ImageHeightConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ImageUrlConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ImageWidthConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ImagesConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\IntegerConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\LinesConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\MapConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\MediaIdConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\MediaPlatformConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\NumberConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ObjectConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\OnlineMediaConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\PresentConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\SelectionConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\SiteSettingConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\TextConverter;

/**
 * The converters that need no services, for unit tests.
 */
final class BuiltInConverters
{
    public static function registry(): ConverterRegistry
    {
        return new ConverterRegistry([
            new TextConverter(),
            new IntegerConverter(),
            new NumberConverter(),
            new BooleanConverter(),
            new DateConverter(),
            new FileSizeConverter(),
            new FlagsConverter(),
            new LinesConverter(),
            new FlexFormConverter(),
            new ObjectConverter(),
            new MapConverter(),
            new PresentConverter(),
            new SelectionConverter(),
            new SiteSettingConverter(),
            new FirstTextConverter(),
            new ContentAnchorConverter(),
            new JoinedListConverter(),
            new HtmlTextConverter(),
            ...array_map(
                // the converters with services need none to check a mapping
                static fn(string $class): object => (new \ReflectionClass($class))->newInstanceWithoutConstructor(),
                [IdConverter::class, IdsConverter::class, ImageConverter::class, ImagesConverter::class, FileConverter::class, FilesConverter::class, FileUrlConverter::class, ImageUrlConverter::class, ImageWidthConverter::class, ImageHeightConverter::class, OnlineMediaConverter::class, EmbedUrlConverter::class, MediaIdConverter::class, MediaPlatformConverter::class],
            ),
        ]);
    }
}
