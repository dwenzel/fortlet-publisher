<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\FileUpload;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Tests\Functional\Fixtures\OnlineMedia\OfflineVimeoHelper;
use Dwenzel\FortletPublisher\Tests\Functional\Fixtures\OnlineMedia\OfflineYouTubeHelper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Videos on platforms with their preview images and players. The platforms are not asked:
 * the YouTube video has a preview in typo3temp, the Vimeo videos have none.
 */
final class OnlineMediaTest extends FunctionalTestCase
{
    private const YOUTUBE_ID = 'dQw4w9WgXcQ';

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

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'fal' => [
                'onlineMediaHelpers' => [
                    'youtube' => OfflineYouTubeHelper::class,
                    'vimeo' => OfflineVimeoHelper::class,
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/images.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/mapping/online-media.csv');
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/_processed_', true);
        // the preview TYPO3 would have fetched from YouTube: an image of 1200×900
        $previews = $this->instancePath . '/typo3temp/assets/online_media/';
        GeneralUtility::rmdir($previews, true);
        GeneralUtility::mkdir_deep($previews);
        copy($this->instancePath . '/fileadmin/images/hall.jpg', $previews . 'youtube_' . md5(self::YOUTUBE_ID) . '.jpg');
    }

    private function target(string $identifier): Target
    {
        $target = $this->get(TargetRegistry::class)->forSiteIdentifier('images')->get($identifier);
        self::assertNotNull($target);

        return $target;
    }

    /**
     * @return array{array<string, array<array-key, mixed>>, array<string, FileUpload>}
     */
    private function map(string $target = 'preview'): array
    {
        $mapped = $this->get(PageMapper::class)->map(283, $this->target($target));
        $slots = $mapped->document['slots'] ?? [];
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

        return [$elements, $mapped->files->uploads];
    }

    /**
     * @param array<string, array<array-key, mixed>> $elements
     * @return array<array-key, mixed>
     */
    private static function media(array $elements, string $name): array
    {
        $media = $elements[$name]['media'] ?? null;
        self::assertIsArray($media, $name);

        return $media;
    }

    /**
     * Asserts a JPEG file in the storage's processing folder with the given dimensions.
     */
    private function assertPreview(mixed $url, int $width, int $height): void
    {
        self::assertIsString($url);
        self::assertMatchesRegularExpression('#^https://cms\.example\.org/fileadmin/_processed_/.+\.jpg$#', $url);
        $path = $this->instancePath . parse_url($url, PHP_URL_PATH);
        self::assertFileExists($path);
        $dimensions = getimagesize($path);
        self::assertIsArray($dimensions);
        self::assertSame([$width, $height, IMAGETYPE_JPEG], [$dimensions[0], $dimensions[1], $dimensions[2]]);
    }

    #[Test]
    public function youTubeVideoAfterAnImageWithIdPlatformPlayerAndPreview(): void
    {
        $media = self::media($this->map()[0], 'YouTube');

        self::assertSame('The clip', $media['title'] ?? null);
        self::assertSame(self::YOUTUBE_ID, $media['id'] ?? null);
        self::assertSame('youtube', $media['platform'] ?? null);
        self::assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0&loop=1&playlist=dQw4w9WgXcQ', $media['src'] ?? null);
        self::assertSame('https://www.youtube.com/embed/dQw4w9WgXcQ', $media['plain'] ?? null);
        $preview = $media['preview'] ?? null;
        self::assertIsArray($preview);
        $this->assertPreview($preview['src'] ?? null, 320, 240);
        self::assertSame([320, 240], [$preview['width'] ?? null, $preview['height'] ?? null]);
        $this->assertPreview($preview['large'] ?? null, 1200, 900);
        self::assertSame(1200, $preview['largeWidth'] ?? null, 'a preview smaller than the size keeps its own size');
    }

    #[Test]
    public function previewIsUploadedForTargetsThatReceiveFiles(): void
    {
        [$elements, $uploads] = $this->map('uploads');
        $preview = self::media($elements, 'YouTube')['preview'] ?? null;
        self::assertIsArray($preview);
        self::assertIsString($preview['src'] ?? null);
        self::assertMatchesRegularExpression('#^/files/([0-9a-f]{64})/clip\.jpg$#', $preview['src']);
        $digest = explode('/', $preview['src'])[2];
        self::assertArrayHasKey($digest, $uploads);
        self::assertSame('image/jpeg', $uploads[$digest]->mediaType);
        self::assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0&loop=1&playlist=dQw4w9WgXcQ', self::media($elements, 'YouTube')['src'] ?? null);
    }

    #[Test]
    public function ownPreviewImageReplacesThePlatformsPreview(): void
    {
        $media = self::media($this->map()[0], 'Own preview');

        self::assertSame('The clip', $media['title'] ?? null, 'the other properties come from the video');
        $preview = $media['preview'] ?? null;
        self::assertIsArray($preview);
        self::assertIsString($preview['src'] ?? null);
        self::assertStringContainsString('/csm_hall_', $preview['src']);
        self::assertSame([320, 240], [$preview['width'] ?? null, $preview['height'] ?? null]);
    }

    #[Test]
    public function vimeoWithoutPreviewHasNoSizesAndAutoplaysMuted(): void
    {
        $media = self::media($this->map()[0], 'Vimeo');

        self::assertSame('vimeo', $media['platform'] ?? null);
        self::assertSame('https://player.vimeo.com/video/123456789?dnt=1&title=0&autoplay=1&muted=1', $media['src'] ?? null);
        self::assertSame('https://player.vimeo.com/video/123456789?autoplay=1&muted=1', $media['plain'] ?? null);
        self::assertArrayNotHasKey('preview', $media, 'without a preview there is no size, and not the address of the video');
    }

    #[Test]
    public function unlistedVimeoVideoHasItsHash(): void
    {
        $media = self::media($this->map()[0], 'Unlisted');

        self::assertSame('987654321/abc123', $media['id'] ?? null);
        self::assertSame('https://player.vimeo.com/video/987654321?h=abc123&dnt=1&title=0', $media['src'] ?? null);
    }

    #[Test]
    public function referencesWithoutOnlineMediaOrOfOtherPlatformsAreLeftOut(): void
    {
        $elements = $this->map()[0];

        self::assertArrayNotHasKey('media', $elements['Images only'] ?? []);
        self::assertArrayNotHasKey('media', $elements['Vimeo for YouTube'] ?? []);
    }
}
