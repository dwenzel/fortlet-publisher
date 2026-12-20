<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes;

use Dwenzel\FortletPublisher\Menu\MenuListContext;
use Dwenzel\FortletPublisher\Menu\MenuListOptions;
use Dwenzel\FortletPublisher\Menu\MenuListSource;

/**
 * A source of the installation: a link to the partner site on the root page. With
 * `broken: true` it computes a link without a title, which the target would refuse.
 */
final class PartnersSource implements MenuListSource
{
    public function name(): string
    {
        return 'partners';
    }

    public function configure(MenuListOptions $options): array
    {
        $options->allow(['broken'], $this->name());

        return ['broken' => ($options->values['broken'] ?? false) === true];
    }

    public function list(MenuListContext $context, array $options): ?array
    {
        if ($context->pageUid !== $context->site->getRootPageId()) {
            return null;
        }

        return $options['broken'] === true
            ? [['url' => 'https://partner.example.org']]
            : [['url' => 'https://partner.example.org', 'title' => 'Partner', 'values' => ['isPartner' => true]]];
    }
}
