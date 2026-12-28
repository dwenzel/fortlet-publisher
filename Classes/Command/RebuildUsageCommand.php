<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Command;

use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\PageMapper;
use Dwenzel\FortletPublisher\Publication\PublicationKind;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Records the independent items that the pages published on a target refer to, by mapping
 * each page as it would be sent now, without sending anything. Needed once per target for
 * pages published before the items were recorded; until then, no item is removed there
 * because no page refers to it.
 *
 * A page that cannot be mapped any more keeps the items recorded for it, if any, and is named.
 */
#[AsCommand(name: 'fortlet:usage:rebuild', description: 'Record which independent items the published pages refer to, without sending anything')]
final class RebuildUsageCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly TargetRegistry $targetRegistry,
        private readonly PageMapper $mapper,
        private readonly PublicationRepository $publications,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('site', InputArgument::OPTIONAL, 'Identifier of the site; all sites when left out')
            ->addArgument('target', InputArgument::OPTIONAL, 'Identifier of a target of the site; all targets when left out');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteIdentifier = $input->getArgument('site');
        $targetIdentifier = $input->getArgument('target');
        $targetIdentifier = is_string($targetIdentifier) ? $targetIdentifier : '';
        if (is_string($siteIdentifier) && $siteIdentifier !== '') {
            try {
                $sites = [$this->siteFinder->getSiteByIdentifier($siteIdentifier)];
            } catch (SiteNotFoundException) {
                $io->error(sprintf('There is no site "%s".', $siteIdentifier));

                return Command::FAILURE;
            }
        } elseif ($targetIdentifier !== '') {
            $io->error('A target needs a site.');

            return Command::FAILURE;
        } else {
            $sites = array_values($this->siteFinder->getAllSites());
        }

        $rows = [];
        $unmapped = [];
        foreach ($sites as $site) {
            $targets = $this->targets($site, $targetIdentifier);
            if ($targets === null) {
                $io->error(sprintf('Site "%s" has no usable target "%s".', $site->getIdentifier(), $targetIdentifier));

                return Command::FAILURE;
            }
            foreach ($targets as $target) {
                [$pages, $references, $failed] = $this->rebuild($site, $target);
                $rows[] = [$site->getIdentifier(), $target->label, $pages, $references];
                foreach ($failed as $uid => $reason) {
                    $unmapped[] = sprintf('%s, %s: page %d: %s', $site->getIdentifier(), $target->label, $uid, $reason);
                }
            }
        }
        $io->table(['Site', 'Target', 'Pages read', 'References recorded'], $rows);
        if ($unmapped !== []) {
            $io->warning([
                'These published pages could not be mapped; they keep the items recorded for them, if any. Publish or remove them:',
                ...$unmapped,
            ]);
        }
        $io->success('The references of the published pages are recorded. Nothing was sent.');

        return Command::SUCCESS;
    }

    /**
     * @return ?list<Target> null if the site has no usable target of that identifier
     */
    private function targets(Site $site, string $identifier): ?array
    {
        $targets = $this->targetRegistry->forSite($site);
        if ($identifier === '') {
            return $targets->targets;
        }
        $target = $targets->get($identifier);

        return $target === null ? null : [$target];
    }

    /**
     * @return array{int, int, array<int, string>} pages read, references recorded, and the reasons of pages not mapped
     */
    private function rebuild(Site $site, Target $target): array
    {
        $pages = 0;
        $references = 0;
        $failed = [];
        foreach ($this->publications->findByTarget($site->getIdentifier(), $target->identifier) as $publication) {
            if ($publication->kind !== PublicationKind::Page || !$publication->isPublished()) {
                continue;
            }
            $pages++;
            try {
                $items = $this->mapper->map($publication->source->uid, $target)->itemSources();
            } catch (NotPublishable $e) {
                $failed[$publication->source->uid] = $e->getMessage();
                $items = $this->publications->itemsReferencedBy($target->identifier, [$publication->uid]);
            }
            $this->publications->recordItems($publication->source, $target->identifier, $items);
            $references += count(array_unique(array_map(static fn($item): string => $item->table . ':' . $item->uid, $items)));
        }

        return [$pages, $references, $failed];
    }
}
