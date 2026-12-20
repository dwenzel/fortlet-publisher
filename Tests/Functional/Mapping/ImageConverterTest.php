<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Mapping\PageMapper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ImageConverterTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'dwenzel/fortlet-publisher',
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
    }

    /**
     * @return array<string, array<array-key, mixed>> the data of each element by its name
     */
    private function elements(): array
    {
        $slots = $this->get(PageMapper::class)->map(280)->document['slots'] ?? [];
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
}
