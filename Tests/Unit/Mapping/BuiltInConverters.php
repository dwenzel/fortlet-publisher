<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping;

use Dwenzel\FortletPublisher\Mapping\Converter\BooleanConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\DateConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\FlexFormConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\IntegerConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\LinesConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\MapConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\NumberConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\ObjectConverter;
use Dwenzel\FortletPublisher\Mapping\Converter\PresentConverter;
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
            new LinesConverter(),
            new FlexFormConverter(),
            new ObjectConverter(),
            new MapConverter(),
            new PresentConverter(),
            new SiteSettingConverter(),
        ]);
    }
}
