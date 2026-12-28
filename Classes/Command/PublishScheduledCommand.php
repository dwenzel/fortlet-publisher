<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Command;

use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Scheduling\RunReport;
use Dwenzel\FortletPublisher\Scheduling\ScheduledRun;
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
 * Acts on the start and end times reached since the previous run and sends queued entries;
 * meant to run every few minutes from the scheduler or cron.
 */
#[AsCommand(name: 'fortlet:publish:scheduled', description: 'Publish and remove the pages whose start or end times were reached since the previous run, and send queued jobs')]
final class PublishScheduledCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly TargetRegistry $targetRegistry,
        private readonly ScheduledRun $run,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('site', InputArgument::OPTIONAL, 'Identifier of a site; all sites when left out')
            ->addArgument('target', InputArgument::OPTIONAL, 'Identifier of a target of the site; all targets when left out');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteIdentifier = $input->getArgument('site');
        $targetIdentifier = $input->getArgument('target');
        $siteIdentifier = is_string($siteIdentifier) ? $siteIdentifier : '';
        $targetIdentifier = is_string($targetIdentifier) ? $targetIdentifier : '';

        if ($siteIdentifier !== '') {
            try {
                $sites = [$this->siteFinder->getSiteByIdentifier($siteIdentifier)];
            } catch (SiteNotFoundException) {
                $io->error(sprintf('There is no site "%s".', $siteIdentifier));

                return Command::FAILURE;
            }
        } else {
            $sites = array_values($this->siteFinder->getAllSites());
        }

        $reports = [];
        foreach ($sites as $site) {
            $siteTargets = $this->targetRegistry->forSite($site);
            if ($targetIdentifier !== '') {
                $target = $siteTargets->get($targetIdentifier);
                if ($target === null) {
                    $io->error(sprintf('Site "%s" has no usable target "%s".', $site->getIdentifier(), $targetIdentifier));

                    return Command::FAILURE;
                }
                $targets = [$target];
            } else {
                $targets = $siteTargets->targets;
            }
            foreach ($targets as $target) {
                $reports[] = [$site, $this->run->run($site, $target)];
            }
        }
        if ($reports === []) {
            $io->note('No site has a usable target.');

            return Command::SUCCESS;
        }

        return $this->report($io, $reports);
    }

    /**
     * @param list<array{Site, RunReport}> $reports
     */
    private function report(SymfonyStyle $io, array $reports): int
    {
        $rows = [];
        $failures = [];
        $skipped = [];
        foreach ($reports as [$site, $report]) {
            $where = $site->getIdentifier() . ' / ' . $report->target->label;
            if ($report->skipped) {
                $skipped[] = sprintf('%s: another run is in progress, skipped.', $where);
                continue;
            }
            $rows[] = [$site->getIdentifier(), $report->target->label, $report->published, $report->removed, $report->republished, $report->removedItems, $report->queueSent, $report->queueFailed, count($report->failures)];
            foreach ($report->failures as [$page, $reason]) {
                $failures[] = sprintf('%s: %s: %s', $where, $page, $reason);
            }
            if ($report->requestFailed) {
                $failures[] = sprintf('%s: a batch request failed; the next run sends its entries again.', $where);
            }
            if ($report->itemsNotRecorded) {
                $skipped[] = sprintf('%s: the references of the published pages need to be rebuilt (fortlet:usage:rebuild); until then, unused items are not removed.', $where);
            }
        }
        if ($rows !== []) {
            $io->table(['Site', 'Target', 'Published', 'Removed', 'Republished', 'Removed items', 'Queue sent', 'Queue failed', 'Failed'], $rows);
        }
        if ($skipped !== []) {
            $io->note($skipped);
        }
        if ($failures !== []) {
            $io->error($failures);

            return Command::FAILURE;
        }
        $io->success('Scheduled publishing done.');

        return Command::SUCCESS;
    }
}
