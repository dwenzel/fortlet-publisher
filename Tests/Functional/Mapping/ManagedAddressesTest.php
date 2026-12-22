<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\FileUpload;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ManagedAddressesTest extends FunctionalTestCase
{
    private const MANAGED = '#^/files/([0-9a-f]{64})/([A-Za-z0-9._-]+)$#';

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
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/_processed_', true);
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
    private function map(string $target): array
    {
        $mapped = $this->get(PageMapper::class)->map(280, $this->target($target));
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
     * Asserts a managed address whose digest is that of the file at the path below the instance.
     */
    private function assertManaged(mixed $address, string $path, string $name): void
    {
        [$digest, $actualName] = self::parts($address);
        self::assertSame(hash_file('sha256', $this->instancePath . '/' . $path), $digest);
        self::assertSame($name, $actualName);
    }

    /**
     * @return array{string, string} digest and name of a managed address
     */
    private static function parts(mixed $address): array
    {
        self::assertIsString($address);
        if (preg_match(self::MANAGED, $address, $matches) !== 1) {
            self::fail('Not a managed address: ' . $address);
        }

        return [$matches[1], $matches[2]];
    }

    private function processedPath(string $digest): string
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->instancePath . '/fileadmin/_processed_', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $file = $file->getPathname();
            if (hash_file('sha256', $file) === $digest) {
                return substr($file, strlen($this->instancePath) + 1);
            }
        }
        self::fail('No processed file with the digest ' . $digest);
    }

    #[Test]
    public function sizesAreNamedByTheDigestOfTheScaledFile(): void
    {
        [$elements, $uploads] = $this->map('uploads');
        $picture = $elements['Sized']['picture'] ?? null;
        self::assertIsArray($picture);
        $img = $picture['img'] ?? null;
        self::assertIsArray($img);
        $src = $img['src'] ?? null;
        [$digest] = self::parts($src);

        $this->assertManaged($src, $this->processedPath($digest), 'team.jpg');
        self::assertArrayHasKey($digest, $uploads);
        self::assertSame('image/jpeg', $uploads[$digest]->mediaType);
        self::assertSame(filesize($this->instancePath . '/' . $this->processedPath($digest)), $uploads[$digest]->size);
    }

    #[Test]
    public function svgAndDocumentsAreNamedByTheDigestOfTheOriginal(): void
    {
        [$elements, $uploads] = $this->map('uploads');
        $logo = $elements['Logo']['picture'] ?? null;
        self::assertIsArray($logo);
        self::assertIsArray($logo['img'] ?? null);
        $this->assertManaged($logo['img']['src'] ?? null, 'fileadmin/images/logo.svg', 'logo.svg');
        $files = $elements['Files']['files'] ?? null;
        self::assertIsArray($files);
        self::assertIsArray($files[0] ?? null);
        $this->assertManaged($files[0]['url'] ?? null, 'fileadmin/images/report.pdf', 'report.pdf');
        self::assertIsArray($elements['Files']['original'] ?? null);
        $this->assertManaged($elements['Files']['original']['download'] ?? null, 'fileadmin/images/team.jpg', 'team.jpg');

        self::assertArrayHasKey(hash_file('sha256', $this->instancePath . '/fileadmin/images/logo.svg'), $uploads);
        self::assertArrayHasKey(hash_file('sha256', $this->instancePath . '/fileadmin/images/report.pdf'), $uploads);
    }

    #[Test]
    public function linksToFilesInTextsAreManagedAddresses(): void
    {
        [$elements] = $this->map('uploads');
        $digest = hash_file('sha256', $this->instancePath . '/fileadmin/images/report.pdf');

        self::assertSame('<p>See <a href="/files/' . $digest . '/report.pdf">the report</a>.</p>', $elements['Link']['body'] ?? null);
    }

    #[Test]
    public function onlineMediaKeepTheirAddress(): void
    {
        [$elements] = $this->map('uploads');
        $picture = $elements['Mixed']['picture'] ?? null;
        self::assertIsArray($picture);
        self::assertIsArray($picture['img'] ?? null);

        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $picture['img']['src'] ?? null);
    }

    #[Test]
    public function targetsWithExternalFilesGetNoUploads(): void
    {
        [$elements, $uploads] = $this->map('preview');

        self::assertSame([], $uploads);
        $logo = $elements['Logo']['picture'] ?? null;
        self::assertIsArray($logo);
        self::assertIsArray($logo['img'] ?? null);
        self::assertSame('https://cms.example.org/fileadmin/images/logo.svg', $logo['img']['src'] ?? null);
    }

    #[Test]
    public function digestsAreReadFromTheCacheWhileTheFileIsUnchanged(): void
    {
        $this->map('uploads');
        $cache = $this->get(CacheManager::class)->getCache('fortlet_publisher_digests');
        $real = hash_file('sha256', $this->instancePath . '/fileadmin/images/logo.svg');
        $kept = str_repeat('a', 64);
        $replaced = 0;
        $connection = $this->getConnectionPool()->getConnectionForTable('cache_fortlet_publisher_digests');
        foreach ($connection->select(['identifier', 'content'], 'cache_fortlet_publisher_digests')->fetchAllAssociative() as $row) {
            self::assertIsString($row['identifier']);
            if ($cache->get($row['identifier']) === $real) {
                $cache->set($row['identifier'], $kept);
                $replaced++;
            }
        }
        self::assertSame(1, $replaced);

        [$elements] = $this->map('uploads');
        $logo = $elements['Logo']['picture'] ?? null;
        self::assertIsArray($logo);
        self::assertIsArray($logo['img'] ?? null);

        self::assertSame('/files/' . $kept . '/logo.svg', $logo['img']['src'] ?? null);
    }
}
