<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Mapping;

use Dwenzel\FortletPublisher\Mapping\LinkResolver;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LinkResolverTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['dwenzel/fortlet-publisher'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/fortlet_publisher/Tests/Functional/Fixtures/mapping/sites' => 'typo3conf/sites',
    ];

    #[Test]
    public function emailAddressesBecomePlainMailtoLinks(): void
    {
        $resolver = $this->get(LinkResolver::class);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('main');

        self::assertSame('mailto:ada@example.org', $resolver->resolve('ada@example.org', $site));
        self::assertSame('mailto:ada@example.org', $resolver->resolve('mailto:ada@example.org', $site));
        self::assertSame('MAILTO:ada@example.org?subject=Hi', $resolver->resolve('MAILTO:ada@example.org?subject=Hi', $site));
    }
}
