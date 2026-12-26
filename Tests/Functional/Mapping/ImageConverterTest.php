<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ImageConverterTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Extensions/fortlet_test',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/Files/images/' => 'fileadmin/images/',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');
        // processed files of earlier tests would hide whether a size is produced
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/_processed_', true);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    private function preview(): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('images')->get('preview');
        self::assertNotNull($target);

        return $target;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function array(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    /**
     * Asserts that the address is a processed file on the file host of the target that exists with the given dimensions.
     */
    private function assertProcessed(mixed $url, int $width, int $height): void
    {
        self::assertIsString($url);
        self::assertStringStartsWith('https://cms.example.org/fileadmin/_processed_/', $url);
        $path = $this->instancePath . parse_url($url, PHP_URL_PATH);
        self::assertFileExists($path);
        $dimensions = getimagesize($path);
        self::assertIsArray($dimensions);
        self::assertSame([$width, $height], [$dimensions[0], $dimensions[1]]);
    }

    /**
     * @return array<string, array<array-key, mixed>> the data of each element by its name
     */
    private function elements(?Target $target = null): array
    {
        $slots = $this->get(PageMapper::class)->map(280, $target)->document['slots'] ?? [];
        self::assertIsArray($slots);
        $items = $slots['main'] ?? [];
        self::assertIsArray($items);
        $elements = [];
        foreach ($items as $item) {
            self::assertIsArray($item);
            self::assertIsString($item['name'] ?? null);
            $data = $item['data'] ?? [];
            self::assertIsArray($data);
            $elements[$item['name']] = $data;
        }

        return $elements;
    }

    #[Test]
    public function oneImageWithTheAlternativeTextFromTheMetadata(): void
    {
        self::assertSame(
            ['picture' => ['file' => 'team.jpg', 'alt' => 'Our team', 'img' => ['alt' => 'Our team']]],
            $this->elements()['One'],
        );
    }

    #[Test]
    public function severalImagesInTheOrderOfTheReferences(): void
    {
        self::assertSame(
            ['pictures' => [['file' => 'hall.jpg'], ['file' => 'crew.jpg'], ['file' => 'team.jpg']]],
            $this->elements()['Gallery'],
        );
    }

    #[Test]
    public function hiddenReferenceIsLeftOutAndTheReferencesAlternativeTextWins(): void
    {
        self::assertSame(
            ['picture' => ['file' => 'crew.jpg', 'alt' => 'The crew', 'img' => ['alt' => 'The crew']]],
            $this->elements()['Hidden first'],
        );
    }

    #[Test]
    public function elementWithoutReferenceHasNoImage(): void
    {
        self::assertSame([], $this->elements()['None']);
    }

    #[Test]
    public function missingFileAndDeletedReferenceAreLeftOut(): void
    {
        $picture = $this->elements()['Missing']['picture'] ?? null;
        self::assertIsArray($picture);
        self::assertSame('hall.jpg', $picture['file'] ?? null);
    }

    #[Test]
    public function sizesAreScaledFromTheImageOncePerSize(): void
    {
        $picture = self::array($this->elements($this->preview())['Sized']['picture'] ?? null);
        $sources = self::array($picture['sources'] ?? null);
        $img = self::array($picture['img'] ?? null);

        $this->assertProcessed($sources['small'] ?? null, 320, 180);
        $this->assertProcessed($sources['medium'] ?? null, 640, 360);
        self::assertSame(['src' => $sources['medium'], 'width' => 640, 'height' => 360], $img, 'the same size gives the same file');
        self::assertSame(
            ['src' => 'https://cms.example.org/fileadmin/images/team.jpg', 'width' => 2400, 'height' => 1350],
            $picture['full'] ?? null,
            'a size without dimensions and without crop is the original',
        );
    }

    #[Test]
    public function sizesAreCutFromTheCropVariant(): void
    {
        $mobile = self::array($this->elements($this->preview())['Sized']['mobile'] ?? null);

        $this->assertProcessed($mobile['src'] ?? null, 640, 720);
        self::assertSame([640, 720], [$mobile['width'] ?? null, $mobile['height'] ?? null]);
    }

    #[Test]
    public function oneSizeIsCutFromItsOwnCropVariant(): void
    {
        $perSize = self::array($this->elements($this->preview())['Sized']['perSize'] ?? null);

        self::assertSame(360, $perSize['m'] ?? null, 'the size m is cut from the default crop');
        $this->assertProcessed($perSize['portrait'] ?? null, 640, 720);
        self::assertSame(720, $perSize['portraitHeight'] ?? null);
    }

    #[Test]
    public function svgIsPublishedAsTheOriginalWithTheDimensionsOfEachSize(): void
    {
        $picture = self::array($this->elements($this->preview())['Logo']['picture'] ?? null);

        self::assertSame(
            ['small' => 'https://cms.example.org/fileadmin/images/logo.svg', 'medium' => 'https://cms.example.org/fileadmin/images/logo.svg'],
            $picture['sources'] ?? null,
        );
        self::assertSame(['src' => 'https://cms.example.org/fileadmin/images/logo.svg', 'width' => 200, 'height' => 50], $picture['img'] ?? null, 'not scaled up');
        self::assertSame(['width' => 80, 'height' => 20], $picture['box'] ?? null, 'scaled to fit the size, as TYPO3 does');
    }

    #[Test]
    public function fileThatIsNoImageHasItsAddressAndNoDimensions(): void
    {
        $picture = self::array($this->elements($this->preview())['Report']['picture'] ?? null);

        self::assertSame(['src' => 'https://cms.example.org/fileadmin/images/report.pdf'], $picture['img'] ?? null);
    }

    #[Test]
    public function withoutTargetAddressesUseTheSiteHost(): void
    {
        $picture = self::array($this->elements()['Logo']['picture'] ?? null);

        self::assertSame('https://images.example.org/fileadmin/images/logo.svg', self::array($picture['img'] ?? null)['src'] ?? null);
    }

    #[Test]
    public function sizesExistAfterMappingInABackendRequestOfAnEditorWhoMayNotReadFiles(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/be_users_no_files.csv');
        $this->setUpBackendUser(5);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://images.example.org/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $picture = self::array($this->elements($this->preview())['Sized']['picture'] ?? null);

        $this->assertProcessed(self::array($picture['img'] ?? null)['src'] ?? null, 640, 360);
    }

    #[Test]
    public function imagesOfTheRootPageInAConverterThatMapsItsData(): void
    {
        $document = $this->get(PageMapper::class)->map(281, $this->preview())->document;
        $logo = self::array(self::array(self::array($document['data'] ?? null)['header'] ?? null)['logo'] ?? null);

        $this->assertProcessed($logo['src'] ?? null, 300, 225);
        self::assertSame(300, $logo['width'] ?? null);
    }

    #[Test]
    public function fileTypesLimitThePublishedReferences(): void
    {
        $mixed = $this->elements()['Mixed'];

        self::assertSame(['file' => 'crew.jpg'], $mixed['onlyImages'] ?? null, 'the video and the PDF before the image are left out');
        self::assertSame([['file' => 'report.pdf']], $mixed['documents'] ?? null);
        $img = self::array(self::array($mixed['picture'] ?? null)['img'] ?? null);
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $img['src'] ?? null, 'without fileTypes, the first file is used, with the address of the video');
    }

    #[Test]
    public function listOfDocumentsWithTheFieldsOfTheFiles(): void
    {
        self::assertSame(
            [
                ['url' => 'https://cms.example.org/fileadmin/images/report.pdf', 'name' => 'report.pdf', 'size' => 193, 'sizeText' => '193 B', 'extension' => 'pdf'],
                ['url' => 'https://cms.example.org/fileadmin/images/team.jpg', 'name' => 'team.jpg', 'size' => 20918, 'sizeText' => '20.43 KB', 'extension' => 'jpg', 'title' => 'Team photo'],
            ],
            $this->elements($this->preview())['Files']['files'] ?? null,
            'the alternative text of the reference over the metadata; name, size (raw and formatted) and extension of the file',
        );
    }

    #[Test]
    public function originalOfAnImageWithoutASize(): void
    {
        self::assertSame(
            ['download' => 'https://cms.example.org/fileadmin/images/team.jpg'],
            $this->elements($this->preview())['Files']['original'] ?? null,
        );
    }
}
