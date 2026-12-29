<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Mapping\Configuration;

use Dwenzel\FortletPublisher\Mapping\Configuration\InvalidMappingFile;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingConfiguration;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingParser;
use Dwenzel\FortletPublisher\Mapping\Configuration\MappingProblem;
use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\RecordPublishing;
use Dwenzel\FortletPublisher\Mapping\Converter\SelectionConverter;
use Dwenzel\FortletPublisher\Mapping\Selection\SelectionMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\SharedDocumentMapping;
use Dwenzel\FortletPublisher\Mapping\Configuration\MenuListMapping;
use Dwenzel\FortletPublisher\Menu\FolderSource;
use Dwenzel\FortletPublisher\Menu\MenuEntries;
use Dwenzel\FortletPublisher\Menu\MenuListSourceRegistry;
use Dwenzel\FortletPublisher\Menu\PagesSource;
use Dwenzel\FortletPublisher\Shared\LabelReader;
use Dwenzel\FortletPublisher\Shared\LabelsSource;
use Dwenzel\FortletPublisher\Shared\SharedSourceRegistry;
use Dwenzel\FortletPublisher\Tests\Unit\Mapping\BuiltInConverters;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class MappingParserTest extends TestCase
{
    private const VALID = <<<'YAML'
        pages:
          default:
            type: page
            slots:
              main: { column: 0 }
          types:
            120:
              type: event
              data:
                start: { field: starttime, as: date, format: date }
              slots:
                main: { column: 0 }
        content:
          types:
            text:
              type: text
              data:
                headline: header
                body: { field: bodytext }
                kind: { value: plain }
            two_columns:
              type: columns
              slots:
                left: { parentField: tx_parent, column: 201 }
                right: { parentField: tx_parent, column: 202 }
            accordion:
              type: accordion
              slots:
                panels:
                  relation: panels
                  type: panel
                  data: { title: title }
            shortcut:
              include: records
        YAML;

    private static function parse(string $yaml): MappingConfiguration
    {
        $sources = new SharedSourceRegistry([new LabelsSource((new \ReflectionClass(LabelReader::class))->newInstanceWithoutConstructor())]);
        $entries = (new \ReflectionClass(MenuEntries::class))->newInstanceWithoutConstructor();
        $menuSources = new MenuListSourceRegistry([new FolderSource($entries), new PagesSource($entries)]);

        return (new MappingParser(BuiltInConverters::registry(), $sources, $menuSources))->parse('mapping.yaml', Yaml::parse($yaml));
    }

    /**
     * @return list<string>
     */
    private static function problems(string $yaml): array
    {
        try {
            self::parse($yaml);
        } catch (InvalidMappingFile $e) {
            self::assertSame('mapping.yaml', $e->mappingFile);

            return array_map(static fn(MappingProblem $problem): string => (string)$problem, $e->problems);
        }
        self::fail('The mapping is expected to be invalid');
    }

    #[Test]
    public function readsAValidMapping(): void
    {
        $mapping = self::parse(self::VALID);

        self::assertSame('event', $mapping->forPageType(120)?->type);
        self::assertSame('page', $mapping->forPageType(1)?->type, 'default for other page types');
        self::assertSame(0, $mapping->forPageType(1)->slots['main']->column);

        $start = $mapping->forPageType('120')?->data['start'];
        self::assertNotNull($start);
        self::assertSame(['starttime', 'date', ['format' => 'date']], [$start->field, $start->converter, $start->options]);

        $text = $mapping->forContentType('text');
        self::assertNotNull($text);
        self::assertSame(['header', 'text'], [$text->data['headline']->field, $text->data['headline']->converter]);
        self::assertTrue($text->data['kind']->fixed);
        self::assertSame('plain', $text->data['kind']->value);

        $columns = $mapping->forContentType('two_columns');
        self::assertSame(['tx_parent', 202], [$columns?->slots['right']->parentField, $columns?->slots['right']->column]);

        $panels = $mapping->forContentType('accordion')?->slots['panels'];
        self::assertSame(['panels', 'panel'], [$panels?->relation, $panels?->itemType]);
        self::assertSame('title', $panels?->data['title']->field);

        self::assertSame('records', $mapping->forContentType('shortcut')?->include);
        self::assertNull($mapping->forContentType('form'));
        self::assertSame(['tx_parent'], $mapping->parentFields());
    }

    #[Test]
    public function emptyFileIsAMappingWithoutTypes(): void
    {
        $mapping = self::parse('');

        self::assertNull($mapping->forPageType(1));
        self::assertNull($mapping->navigation);
    }

    #[Test]
    public function readsTheNavigation(): void
    {
        $mapping = self::parse(<<<'YAML'
            pages:
              navigation:
                title: nav_title
                hidden: { field: nav_hide, as: boolean }
                position: { field: sorting, as: integer }
                section: { value: false }
            YAML);

        self::assertNotNull($mapping->navigation);
        self::assertSame(['title', 'hidden', 'position', 'section'], array_keys($mapping->navigation));
        self::assertEquals(new PropertyMapping('pages.navigation.title', 'nav_title', 'text'), $mapping->navigation['title']);
        self::assertEquals(new PropertyMapping('pages.navigation.hidden', 'nav_hide', 'boolean'), $mapping->navigation['hidden']);
        self::assertSame('integer', $mapping->navigation['position']->converter);
        self::assertTrue($mapping->navigation['section']->fixed);
    }

    #[Test]
    public function navigationKnowsFourPropertiesAndNeedsFields(): void
    {
        self::assertSame([
            'pages.navigation.order: unknown key; allowed: title, hidden, position, section, menus',
            'pages.navigation.hidden.field: a field name is required',
        ], self::problems(<<<'YAML'
            pages:
              navigation:
                order: sorting
                hidden: { as: boolean }
            YAML));
    }

    #[Test]
    public function readsImagesWithSizesAndProperties(): void
    {
        $mapping = self::parse(<<<'YAML'
            content:
              types:
                textmedia:
                  type: media
                  data:
                    picture:
                      field: assets
                      as: image
                      cropVariant: mobile
                      sizes: { s: { maxWidth: 320 }, m: { width: 640, height: 360 }, full: {}, 1280: { maxWidth: 1280 } }
                      data:
                        sources: { as: object, data: { small: { as: imageUrl, size: s }, wide: { as: imageUrl, size: 1280 } } }
                        img: { as: object, data: { src: { as: imageUrl, size: m }, width: { as: imageWidth, size: m }, height: { as: imageHeight, size: full } } }
                        alt: alternative
                    gallery: { field: image, as: images, fileTypes: [image], data: { src: { as: imageUrl, size: s } }, sizes: { s: { maxHeight: 200 } } }
            YAML);

        $picture = $mapping->forContentType('textmedia')?->data['picture'] ?? null;
        self::assertNotNull($picture);
        self::assertSame(['assets', 'image', 'mobile'], [$picture->field, $picture->converter, $picture->option('cropVariant')]);
    }

    #[Test]
    public function parsesOnlineMediaWithPreviewSizesAndPlayer(): void
    {
        $mapping = self::parse(<<<'YAML'
            content:
              types:
                textmedia:
                  type: text-media
                  data:
                    media:
                      field: assets
                      as: onlineMedia
                      platforms: [youtube, vimeo]
                      previewField: video_image
                      sizes: { s: { maxWidth: 320 } }
                      data:
                        src: { as: embedUrl, noCookie: true, parameters: { youtube: { rel: 0, playlist: '{id}' } } }
                        player: { as: object, data: { id: { as: mediaId }, platform: { as: mediaPlatform } } }
                        preview: { as: imageUrl, size: s }
            YAML);

        $media = $mapping->forContentType('textmedia')?->data['media'] ?? null;
        self::assertNotNull($media);
        self::assertSame(['assets', 'onlineMedia', 'video_image'], [$media->field, $media->converter, $media->option('previewField')]);
    }

    #[Test]
    public function reportsProblemsOfOnlineMedia(): void
    {
        self::assertSame([
            'content.types.textmedia.data.media.data.src: the option "noCookie" is true or false',
            'content.types.textmedia.data.media.data.query: the option "parameters" maps platforms to query parameters, for example { youtube: { rel: 0 } }',
            'content.types.textmedia.data.media: the option "platforms" lists names of online media platforms, for example [youtube, vimeo]',
            'content.types.textmedia.data.media: the option "previewField" names a file reference field of the record',
            'content.types.textmedia.data.video: the converter "onlineMedia" has no option "fileTypes"; options: data, sizes, cropVariant, platforms, previewField',
            'content.types.textmedia.data.direct: the converter "embedUrl" is only used in the data of onlineMedia',
            'content.types.textmedia.data.picture.data.id: the converter "mediaId" is only used in the data of onlineMedia',
            'content.types.textmedia.data.box.data.platform: the converter "mediaPlatform" is only used in the data of onlineMedia',
        ], self::problems(<<<'YAML'
            content:
              types:
                textmedia:
                  type: text-media
                  data:
                    media:
                      field: assets
                      as: onlineMedia
                      platforms: youtube
                      previewField: ''
                      data:
                        src: { as: embedUrl, noCookie: 'yes' }
                        query: { as: embedUrl, parameters: { youtube: [rel] } }
                    video: { field: assets, as: onlineMedia, fileTypes: [video], data: { title: title } }
                    direct: { as: embedUrl }
                    picture: { field: image, as: image, data: { id: { as: mediaId } } }
                    box: { as: object, data: { platform: { as: mediaPlatform } } }
            YAML));
    }

    #[Test]
    public function reportsProblemsOfImagesWithTheirLocation(): void
    {
        self::assertSame([
            'content.types.textmedia.data.nothing: the option "data" lists the properties of the image',
            'content.types.textmedia.data.picture.data.img.data.src: the image has no size "xl"; sizes: s, m',
            'content.types.textmedia.data.picture.data.img.data.width: the option "size" names a size of the image',
            'content.types.textmedia.data.picture: the option "cropVariant" names a crop variant of the file reference',
            'content.types.textmedia.data.picture: the size "s" has no dimension "maxwidth"; dimensions: width, height, maxWidth, maxHeight',
            'content.types.textmedia.data.picture: the dimension "width" of the size "m" is a positive whole number of pixels',
            'content.types.textmedia.data.plain.data.src: the image defines no sizes; the size "s" is unknown',
            'content.types.textmedia.data.typed: the option "fileTypes" lists file types: text, image, audio, video, application',
            'content.types.textmedia.data.list: the option "sizes" maps names to sizes, for example { m: { maxWidth: 640 } }',
            'content.types.textmedia.data.direct: the converter "imageUrl" is only used in the data of an image',
            'content.types.textmedia.data.box.data.height: the converter "imageHeight" is only used in the data of an image',
        ], self::problems(<<<'YAML'
            content:
              types:
                textmedia:
                  type: media
                  data:
                    nothing: { field: assets, as: image }
                    picture:
                      field: assets
                      as: image
                      cropVariant: ''
                      sizes: { s: { maxwidth: 320 }, m: { width: -1 } }
                      data:
                        img: { as: object, data: { src: { as: imageUrl, size: xl }, width: { as: imageWidth } } }
                    plain: { field: assets, as: image, data: { src: { as: imageUrl, size: s } } }
                    typed: { field: assets, as: image, fileTypes: [image, movie], data: { alt: alternative } }
                    list: { field: assets, as: image, sizes: [320, 640], data: { alt: alternative } }
                    direct: { as: imageUrl, size: s }
                    box: { as: object, data: { height: { as: imageHeight, size: s } } }
            YAML));
    }

    #[Test]
    public function reportsEveryProblemWithItsLocation(): void
    {
        self::assertSame([
            'colours: unknown key; allowed: pages, content, records, shared',
            'pages.default.type: a type name of lowercase letters, digits and "-" is required',
            'content.types.text.data.intro.as: there is no converter "markdown"; available: boolean, contentAnchor, date, embedUrl, file, fileSize, fileUrl, files, firstText, flags, flexform, htmlText, id, ids, image, imageHeight, imageUrl, imageWidth, images, integer, joinedList, lines, map, mediaId, mediaPlatform, number, object, onlineMedia, present, selection, siteSetting, text',
            'content.types.text.data.limit: the option "path" names the FlexForm field',
            'content.types.text.data.day: the converter "date" has no option "style"; options: format, time, fallback, pattern',
            'content.types.box.slots.inner: a slot of a content element is fed from a parent field or a relation',
            'content.types.ref: an element that includes others has no type, data or slots of its own',
        ], self::problems(<<<'YAML'
            colours: red
            pages:
              default: { type: Page }
            content:
              types:
                text:
                  type: text
                  data:
                    intro: { field: bodytext, as: markdown }
                    limit: { field: pi_flexform, as: flexform }
                    day: { field: date, as: date, style: long }
                box:
                  type: box
                  slots:
                    inner: { column: 1 }
                ref: { include: records, type: ref }
            YAML));
    }

    #[Test]
    public function pageSlotsNeedAColumn(): void
    {
        self::assertSame(
            ['pages.default.slots.main.column: a column number is required'],
            self::problems("pages:\n  default:\n    type: page\n    slots:\n      main: { column: main }\n"),
        );
    }

    #[Test]
    public function slotsOfRelatedRecordsNeedARelation(): void
    {
        self::assertSame(
            ['content.types.list.slots.entries.slots.sub: a slot of related records is fed from a relation'],
            self::problems(<<<'YAML'
                content:
                  types:
                    list:
                      type: list
                      slots:
                        entries:
                          relation: entries
                          type: entry
                          slots:
                            sub: { parentField: parent }
                YAML),
        );
    }

    #[Test]
    public function rootMustBeAMap(): void
    {
        self::assertSame(['a map of keys and values is expected'], self::problems("- pages\n- content\n"));
    }

    #[Test]
    public function objectsReadNoFieldAndOtherConvertersNeedOne(): void
    {
        $mapping = self::parse(<<<'YAML'
            pages:
              default:
                type: page
                data:
                  pageTitle:
                    as: object
                    data:
                      headlineH1: { as: object, data: { headline: title } }
            YAML);
        $pageTitle = $mapping->defaultPage?->data['pageTitle'] ?? null;

        self::assertInstanceOf(PropertyMapping::class, $pageTitle);
        self::assertNull($pageTitle->field);
        self::assertSame('object', $pageTitle->converter);
        $nested = $pageTitle->option('data');
        self::assertIsArray($nested);
        self::assertInstanceOf(PropertyMapping::class, $nested['headlineH1'] ?? null);
    }

    #[Test]
    public function flexformValuesAreConvertedByAMappingWithOptions(): void
    {
        $mapping = self::parse(<<<'YAML'
            content:
              types:
                list:
                  type: list
                  data:
                    variant: { field: pi_flexform, as: flexform, path: settings.variant, convert: { as: map, values: { 1: wide } } }
                    limit: { field: pi_flexform, as: flexform, path: settings.limit, convert: integer }
            YAML);
        $data = $mapping->contentTypes['list']->data;
        $convert = $data['variant']->option('convert');

        self::assertInstanceOf(PropertyMapping::class, $convert);
        self::assertSame(
            ['content.types.list.data.variant.convert', null, 'map', ['values' => [1 => 'wide']]],
            [$convert->location, $convert->field, $convert->converter, $convert->options],
        );
        self::assertSame('integer', $data['limit']->option('convert'));
    }

    #[Test]
    public function problemsOfAConvertMappingAreReportedAtItsLocation(): void
    {
        self::assertSame([
            'content.types.list.data.a.convert: the converter "integer" has no option "values"',
            'content.types.list.data.b.convert.as: there is no converter "markdown"; available: boolean, contentAnchor, date, embedUrl, file, fileSize, fileUrl, files, firstText, flags, flexform, htmlText, id, ids, image, imageHeight, imageUrl, imageWidth, images, integer, joinedList, lines, map, mediaId, mediaPlatform, number, object, onlineMedia, present, selection, siteSetting, text',
            'content.types.list.data.c.convert.field: the value is given; no field is read here',
            'content.types.list.data.d.convert: a converter is expected, not a fixed value',
            'content.types.list.data.e: the option "convert" names a converter other than "flexform"',
        ], self::problems(<<<'YAML'
            content:
              types:
                list:
                  type: list
                  data:
                    a: { field: pi_flexform, as: flexform, path: x, convert: { as: integer, values: { 1: wide } } }
                    b: { field: pi_flexform, as: flexform, path: x, convert: { as: markdown } }
                    c: { field: pi_flexform, as: flexform, path: x, convert: { field: header, as: text } }
                    d: { field: pi_flexform, as: flexform, path: x, convert: { value: wide } }
                    e: { field: pi_flexform, as: flexform, path: x, convert: { as: flexform, path: y } }
            YAML));
    }

    #[Test]
    public function selectionsAreParsedIntoParts(): void
    {
        $mapping = self::parse(<<<'YAML'
            content:
              types:
                teasers:
                  type: teaser-list
                  data:
                    entries:
                      as: selection
                      pick: pages
                      types:
                        field: pi_flexform
                        as: flexform
                        path: settings.pageTypes
                        convert: { as: map, list: true, values: { 300: news, 302: event } }
                        otherwise: [news, event]
                      filter:
                        - property: categories
                          in: { field: pi_flexform, as: flexform, path: settings.categories }
                        - { property: kind, equals: { value: report } }
                      order:
                        - { property: sortDate, direction: desc }
                        - { property: title }
                      limit: { field: pi_flexform, as: flexform, path: settings.maxItems, convert: integer, otherwise: 6 }
                      offset: 2
            YAML);
        $entries = $mapping->contentTypes['teasers']->data['entries'];
        $selection = $entries->option(SelectionConverter::OPTION);

        self::assertSame(['selection', null], [$entries->converter, $entries->field]);
        self::assertInstanceOf(SelectionMapping::class, $selection);
        self::assertSame('pages', $selection->pick);
        $types = $selection->types;
        self::assertNotNull($types);
        self::assertSame(['flexform', 'pi_flexform', ['news', 'event']], [$types->mapping->converter, $types->mapping->field, $types->otherwise]);
        self::assertSame(['path', 'convert'], array_keys($types->mapping->options), '"otherwise" is not an option of the converter');
        self::assertSame(
            [['categories', 'in', 'flexform'], ['kind', 'equals', 'text']],
            array_map(static fn($filter): array => [$filter->property, $filter->operator, $filter->value->mapping->converter], $selection->filters),
        );
        self::assertSame('report', $selection->filters[1]->value->mapping->value);
        self::assertSame([['property' => 'sortDate', 'direction' => 'desc'], ['property' => 'title']], $selection->order);
        self::assertSame(['integer', 6], [$selection->limit?->mapping->option('convert'), $selection->limit?->otherwise]);
        self::assertSame([true, 2], [$selection->offset?->mapping->fixed, $selection->offset?->mapping->value]);
        self::assertNull($selection->below);
    }

    #[Test]
    public function invalidSelectionsAreReportedWithTheirLocation(): void
    {
        self::assertSame([
            'content.types.teasers.data.a.pick: pages or items is expected',
            'content.types.teasers.data.a.types: the types to pick are required',
            'content.types.teasers.data.b.sort: unknown key; allowed: pick, types, ids, filter, order, limit, offset, below',
            'content.types.teasers.data.b.filter.0.property: the property of the picked content is required',
            'content.types.teasers.data.b.filter.1: exactly one of equals, in, from, to is expected',
            'content.types.teasers.data.b.order.0.direction: asc or desc is expected',
            'content.types.teasers.data.b.limit.as: there is no converter "count"; available: boolean, contentAnchor, date, embedUrl, file, fileSize, fileUrl, files, firstText, flags, flexform, htmlText, id, ids, image, imageHeight, imageUrl, imageWidth, images, integer, joinedList, lines, map, mediaId, mediaPlatform, number, object, onlineMedia, present, selection, siteSetting, text',
            'content.types.teasers.data.c.field: the converter "selection" reads no field',
            'content.types.teasers.data.c.filter: a list is expected',
            'content.types.teasers.data.c.types.otherwise: a text, number, boolean or a list of them is expected',
        ], self::problems(<<<'YAML'
            content:
              types:
                teasers:
                  type: teaser-list
                  data:
                    a: { as: selection, pick: records }
                    b:
                      as: selection
                      pick: items
                      types: [news]
                      sort: date
                      filter:
                        - { in: [1] }
                        - { property: kind, equals: a, in: [b] }
                      order:
                        - { property: date, direction: down }
                      limit: { field: x, as: count }
                    c:
                      as: selection
                      field: pi_flexform
                      pick: pages
                      types: { value: news, otherwise: { a: b } }
                      filter: { property: kind }
            YAML));
    }

    #[Test]
    public function selectionsOfPickedEntriesNeedNoTypes(): void
    {
        $mapping = self::parse(<<<'YAML'
            content:
              types:
                teasers:
                  type: teaser-list
                  data:
                    entries:
                      as: selection
                      pick: pages
                      ids: { field: selected_pages, as: ids }
                      limit: 1
            YAML);

        $selection = $mapping->contentTypes['teasers']->data['entries']->option(SelectionConverter::OPTION);
        self::assertInstanceOf(SelectionMapping::class, $selection);
        self::assertNull($selection->types);
        self::assertSame(['ids', 'selected_pages'], [$selection->ids?->mapping->converter, $selection->ids?->mapping->field]);
        self::assertSame(1, $selection->limit?->mapping->value);
    }

    #[Test]
    public function pickedEntriesKeepTheirOrder(): void
    {
        self::assertSame([
            'content.types.teasers.data.a.filter: not allowed with ids: picked entries keep their order',
            'content.types.teasers.data.a.order: not allowed with ids: picked entries keep their order',
            'content.types.teasers.data.a.below: not allowed with ids: picked entries keep their order',
        ], self::problems(<<<'YAML'
            content:
              types:
                teasers:
                  type: teaser-list
                  data:
                    a:
                      as: selection
                      pick: pages
                      ids: { field: selected_pages, as: ids }
                      filter:
                        - { property: categories, in: [1] }
                      order:
                        - { property: sortDate, direction: desc }
                      below: { field: pages, as: id }
            YAML));
    }

    #[Test]
    public function fileAddressesAreCheckedWhereTheyAreUsed(): void
    {
        self::assertSame([
            'content.types.downloads.data.url: the converter "fileUrl" is only used in the data of an image or file',
            'content.types.downloads.data.files.data.sized: the converter "fileUrl" has no option "size"',
        ], self::problems(<<<'YAML'
            content:
              types:
                downloads:
                  type: downloads
                  data:
                    url: { as: fileUrl }
                    files:
                      field: media
                      as: files
                      data:
                        url: { as: fileUrl }
                        sized: { as: fileUrl, size: s }
                        nested: { as: object, data: { url: { as: fileUrl } } }
            YAML));
    }

    #[Test]
    public function cropVariantsOfSizesAreChecked(): void
    {
        self::assertSame([
            'content.types.media.data.picture: the crop variant of the size "m" names a crop variant of the file reference',
            'content.types.media.data.teaser: the option "stripTags" is true or false',
        ], self::problems(<<<'YAML'
            content:
              types:
                media:
                  type: media
                  data:
                    picture:
                      field: assets
                      as: image
                      sizes: { s: { maxWidth: 320, cropVariant: mobile }, m: { maxWidth: 640, cropVariant: 3 } }
                      data: { src: { as: imageUrl, size: s } }
                    teaser: { field: teaser_text, as: text, stripTags: yes please }
            YAML));
    }

    #[Test]
    public function optionsThatNameFieldsAreChecked(): void
    {
        self::assertSame([
            'content.types.text.data.none: the option "values" maps field names to entries',
            'content.types.text.data.read.field: the converter "flags" reads no field',
            'content.types.text.data.list: the option "values" maps field names to entries',
            'content.types.text.data.nested: the option "values" maps field names to texts, numbers, booleans or lists of them',
            'content.types.text.data.day: the option "time" needs the format "datetime"',
            'content.types.text.data.span: the option "time" names a field',
            'content.types.text.data.span: the option "fallback" names a field',
        ], self::problems(<<<'YAML'
            content:
              types:
                text:
                  type: text
                  data:
                    none: { as: flags }
                    read: { field: hide_image, as: flags, values: { hide_image: picture } }
                    list: { as: flags, values: [picture, text] }
                    nested: { as: flags, values: { hide_image: { a: b } } }
                    fine: { as: flags, values: { hide_image: [picture, eventDate], hide_text: text } }
                    day: { field: start_date, as: date, format: date, time: start_time }
                    span: { field: end_date, as: date, time: [a, b], fallback: '' }
                    end: { field: end_date, as: date, time: end_time, fallback: start_date }
            YAML));
    }

    #[Test]
    public function missingOptionsAndFieldsAreReported(): void
    {
        self::assertSame([
            'content.types.text.data.modifier: the option "values" maps field values to results',
            'content.types.text.data.box: the option "data" lists the properties of the object',
            'content.types.text.data.wrapped.field: the converter "object" reads no field',
            'content.types.text.data.plain.field: a field name is required',
            'content.types.text.data.nested.data.inner: the converter "map" has no option "entries"; options: values, default, list',
            'content.types.text.data.nested.data.inner: the option "values" maps field values to results',
        ], self::problems(<<<'YAML'
            content:
              types:
                text:
                  type: text
                  data:
                    modifier: { field: imageorient, as: map }
                    box: { as: object }
                    wrapped: { field: header, as: object, data: { title: header } }
                    plain: { as: text }
                    nested: { as: object, data: { inner: { field: layout, as: map, entries: { 1: wide } } } }
            YAML));
    }

    #[Test]
    public function readsSharedDocuments(): void
    {
        $mapping = self::parse(<<<'YAML'
            shared:
              lang:
                as: labels
                files: ['EXT:components/locallang.xlf', 'EXT:site/locallang.xlf']
              site_settings: { as: labels, perLanguage: false, files: ['EXT:site/settings.xlf'] }
            YAML);

        self::assertEquals([
            'lang' => new SharedDocumentMapping('shared.lang', 'lang', 'labels', true, ['files' => ['EXT:components/locallang.xlf', 'EXT:site/locallang.xlf']]),
            'site_settings' => new SharedDocumentMapping('shared.site_settings', 'site_settings', 'labels', false, ['files' => ['EXT:site/settings.xlf']]),
        ], $mapping->shared);
        self::assertSame([], self::parse('')->shared);
    }

    #[Test]
    public function sharedDocumentProblemsAreReported(): void
    {
        self::assertSame([
            'shared.lang.as: there is no source of shared documents "dictionary"; available: labels',
            'shared.my lang: a shared document name of letters, digits, "-" and "_" is required',
            'shared.labels.perLanguage: true or false is expected',
            'shared.labels: the source "labels" has no option "file"; options: files',
            'shared.labels: the option "files" lists one or more translation files',
        ], self::problems(<<<'YAML'
            shared:
              lang: { as: dictionary }
              my lang: { as: labels, files: ['EXT:site/locallang.xlf'] }
              labels: { as: labels, perLanguage: 'no', file: 'EXT:site/locallang.xlf' }
            YAML));
    }

    #[Test]
    public function readsMenuLists(): void
    {
        $mapping = self::parse(<<<'YAML'
            pages:
              navigation:
                title: nav_title
                menus:
                  footer:
                    as: folder
                    folder: { as: siteSetting, setting: footer.folder }
                    whenEmpty: inherit
                  accessibility:
                    as: pages
                    entries:
                      - { page: { as: siteSetting, setting: signLanguage }, values: { isSignLanguage: true } }
                      - page: { field: plain_language_page, as: integer }
            YAML);

        self::assertSame(['footer', 'accessibility'], array_keys($mapping->menus));
        self::assertSame(['title'], array_keys($mapping->navigation ?? []));
        $footer = $mapping->menus['footer'];
        self::assertInstanceOf(MenuListMapping::class, $footer);
        self::assertSame(['folder', 'inherit'], [$footer->source, $footer->options['whenEmpty']]);
        self::assertEquals(
            new PropertyMapping('pages.navigation.menus.footer.folder', null, 'siteSetting', ['setting' => 'footer.folder']),
            $footer->options['folder'],
        );
        $entries = $mapping->menus['accessibility']->options['entries'];
        self::assertIsArray($entries);
        self::assertCount(2, $entries);
        self::assertSame([['isSignLanguage' => true], []], array_column($entries, 'values'));
    }

    #[Test]
    public function menuListProblemsAreReported(): void
    {
        self::assertSame([
            'pages.navigation.menus.sitemap.as: there is no source of menu lists "tree"; available: folder, pages',
            'pages.navigation.menus.footer.size: the source "folder" has no option "size"; options: folder, whenEmpty',
            'pages.navigation.menus.footer: the option "folder" computes the id of the folder',
            'pages.navigation.menus.footer.whenEmpty: empty or inherit is expected',
            'pages.navigation.menus.accessibility.entries.0.values.title: the target uses this name itself; reserved: title, path, active, current, external',
            'pages.navigation.menus.accessibility.entries.1: an entry with a "page" is expected',
            'pages.navigation.menus.links.entries: a list of entries with a "page" is expected',
        ], self::problems(<<<'YAML'
            pages:
              navigation:
                menus:
                  sitemap: { as: tree }
                  footer: { as: folder, size: 3, whenEmpty: never }
                  accessibility:
                    as: pages
                    entries:
                      - { page: { as: siteSetting, setting: a }, values: { title: Sign language } }
                      - { values: { isPlainLanguage: true } }
                  links: { as: pages }
            YAML));
    }

    #[Test]
    public function readsRecordsAndIndependentSlots(): void
    {
        $mapping = self::parse(<<<'YAML'
            content:
              types:
                contacts:
                  type: contact-list
                  slots:
                    people: { relation: tx_people, independent: true }
                    notes: { relation: tx_notes, independent: false, type: note }
            records:
              tx_person:
                type: person
                data: { name: name }
                slots:
                  phones: { relation: phones, type: phone, data: { number: number } }
            YAML);

        $people = $mapping->forContentType('contacts')?->slots['people'];
        self::assertNotNull($people);
        self::assertSame(['tx_people', true, null], [$people->relation, $people->independent, $people->itemType]);
        self::assertFalse($mapping->forContentType('contacts')?->slots['notes']->independent);
        $person = $mapping->forTable('tx_person');
        self::assertNotNull($person);
        self::assertSame(['person', 'records.tx_person'], [$person->type, $person->location]);
        self::assertSame('name', $person->data['name']->field);
        self::assertSame('phone', $person->slots['phones']->itemType);
        self::assertNull($mapping->forTable('tx_other'));
    }

    #[Test]
    public function readsThePublishingModeOfRecords(): void
    {
        $mapping = self::parse(<<<'YAML'
            records:
              tx_person: { type: person, publish: withPages }
              tx_event: { type: event, publish: own }
              tx_place: { type: place }
            YAML);

        $person = $mapping->forTable('tx_person');
        $event = $mapping->forTable('tx_event');
        $place = $mapping->forTable('tx_place');
        self::assertNotNull($person);
        self::assertNotNull($event);
        self::assertNotNull($place);
        self::assertSame([RecordPublishing::WithPages, true], [$person->publish, $person->followsPages()]);
        self::assertSame([RecordPublishing::Own, false], [$event->publish, $event->followsPages()]);
        self::assertNull($place->publish);
        self::assertSame([RecordPublishing::Own, false], [$place->publishing(), $place->followsPages()]);
    }

    #[Test]
    public function recordsProblemsAreReported(): void
    {
        self::assertSame([
            'content.types.contacts.slots.people.type: unknown key; allowed: relation, independent',
            'content.types.contacts.slots.boss.independent: only a slot fed from a relation can refer to independent items',
            'content.types.contacts.slots.other.independent: true or false is expected',
            'records.tx_person.color: unknown key; allowed: type, publish, data, slots',
            'records.tx_person.publish: withPages or own is expected',
            'records.tx_person.slots.friends.independent: the slots of independent items cannot refer to independent items',
            'records.tx_person.slots.phones.slots.owner.independent: the slots of independent items cannot refer to independent items',
            'records.tx_person.slots.notes: a slot of related records is fed from a relation',
            'records.tx-bad: a table name of letters, digits and "_" is required',
            'records.tx-bad.type: a type name of lowercase letters, digits and "-" is required',
        ], self::problems(<<<'YAML'
            content:
              types:
                contacts:
                  type: contact-list
                  slots:
                    people: { relation: tx_people, independent: true, type: person }
                    boss: { parentField: parent, independent: true }
                    other: { relation: tx_other, independent: yes please, type: other }
            records:
              tx_person:
                type: person
                color: red
                publish: always
                slots:
                  friends: { relation: friends, independent: true }
                  phones:
                    relation: phones
                    type: phone
                    slots:
                      owner: { relation: owner, independent: true }
                  notes: { parentField: parent }
              tx-bad: {}
            YAML));
    }

    #[Test]
    public function readsEntriesForSinglePagesInTheOrderOfTheFile(): void
    {
        $mapping = self::parse(<<<'YAML'
            pages:
              single:
                search:
                  setting: search.pageId
                  type: search-results
                  data: { heading: title }
                  slots:
                    results: { column: 0 }
                contact:
                  page: 14
                  type: contact
            YAML);

        self::assertSame(['search', 'contact'], array_keys($mapping->singlePages));
        $search = $mapping->singlePages['search'];
        self::assertSame(['search', 'search.pageId', null], [$search->name, $search->setting, $search->page]);
        self::assertSame('pages.single.search', $search->mapping->location);
        self::assertSame('search-results', $search->mapping->type);
        self::assertSame('title', $search->mapping->data['heading']->field);
        self::assertSame(0, $search->mapping->slots['results']->column);
        $contact = $mapping->singlePages['contact'];
        self::assertSame([null, 14, 'contact'], [$contact->setting, $contact->page, $contact->mapping->type]);
        self::assertNull($mapping->forPageType(1), 'entries for single pages are no default');
    }

    #[Test]
    public function entriesForSinglePagesNameTheirPageInOneWay(): void
    {
        self::assertSame([
            'pages.single.both: exactly one of setting and page is required',
            'pages.single.neither: exactly one of setting and page is required',
            'pages.single.emptySetting.setting: a site setting holding a page id is required, such as search.pageId',
            'pages.single.textPage.page: a page id is required',
            'pages.single.zero.page: a page id is required',
            'pages.single.unknown.include: unknown key; allowed: type, data, slots, cache',
        ], self::problems(<<<'YAML'
            pages:
              single:
                both: { setting: search.pageId, page: 14, type: search }
                neither: { type: search }
                emptySetting: { setting: '', type: search }
                textPage: { page: '14', type: search }
                zero: { page: 0, type: search }
                unknown: { page: 14, type: search, include: records }
            YAML));
    }

    #[Test]
    public function namesOfPropertiesSlotsAndMenuListsAreNoWholeNumbers(): void
    {
        $message = 'a name that is not a whole number is required, such as "col1"';
        self::assertSame([
            'pages.default.data.0: ' . $message,
            'pages.default.data.1: ' . $message,
            'pages.default.data.teaser.data.2024: ' . $message,
            'pages.default.slots.0: ' . $message,
            'pages.navigation.menus.-1: ' . $message,
            'content.types.text.data.7: ' . $message,
        ], self::problems(<<<'YAML'
            pages:
              default:
                type: page
                data:
                  0: title
                  '1': subtitle
                  teaser: { as: object, data: { 2024: title, '2024a': title } }
                slots:
                  0: { column: 0 }
                  main1: { column: 1 }
              navigation:
                menus:
                  -1: { as: folder, folder: { value: 5 } }
            content:
              types:
                text: { type: text, data: { 7: header, '07': header } }
            YAML));
    }

    #[Test]
    public function pageEntriesCanSetALifetime(): void
    {
        $mapping = self::parse(<<<'YAML'
            pages:
              default: { type: default, cache: { maxAge: 86400 } }
              types:
                '3': { type: link }
                '254': { type: folder, cache: { maxAge: 0 } }
              single:
                overview: { page: 14, type: overview, cache: { maxAge: 31536000 } }
            YAML);

        self::assertSame(86400, $mapping->defaultPage?->maxAge);
        self::assertNull($mapping->forPageType(3)?->maxAge);
        self::assertSame(0, $mapping->forPageType(254)?->maxAge);
        self::assertSame(31536000, $mapping->singlePages['overview']->mapping->maxAge);
    }

    #[Test]
    public function invalidLifetimesAreReported(): void
    {
        self::assertSame([
            'pages.default.cache: a map of keys and values is expected',
            'pages.default.cache.maxAge: a whole number of seconds from 0 to 31536000 is expected',
            'pages.types.1.cache.maxAge: a whole number of seconds from 0 to 31536000 is expected',
            'pages.types.2.cache.maxAge: a whole number of seconds from 0 to 31536000 is expected',
            'pages.types.3.cache.sMaxAge: unknown key; allowed: maxAge',
            'pages.types.3.cache.maxAge: a whole number of seconds from 0 to 31536000 is expected',
            'content.types.text.cache: unknown key; allowed: type, data, slots, include',
        ], self::problems(<<<'YAML'
            pages:
              default: { type: default, cache: 3600 }
              types:
                '1': { type: a, cache: { maxAge: 31536001 } }
                '2': { type: b, cache: { maxAge: '60' } }
                '3': { type: c, cache: { sMaxAge: 60 } }
            content:
              types:
                text: { type: text, cache: { maxAge: 60 } }
            YAML));
    }
}
