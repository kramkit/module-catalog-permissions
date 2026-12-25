<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Console;

use KramKit\CatalogPermissions\Model\Checks;
use KramKit\CatalogPermissions\Model\CacheInvalidator;
use KramKit\CatalogPermissions\Model\Rebuild;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Maintain extends Command
{
    public function __construct(private readonly Rebuild $index, private readonly Checks $checks, private readonly CacheInvalidator $cache)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:catalog-permissions:verify')
            ->setDescription('Run the saved catalog permission checks. Optionally refresh rule targets first.')
            ->addOption('reindex', null, InputOption::VALUE_NONE, 'Refresh changed rules and scheduled boundaries.')
            ->addOption('full', null, InputOption::VALUE_NONE, 'Rebuild all targets and invalidate public output.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('full') || $input->getOption('reindex')) {
            $this->cache->pending();
            $count = $this->index->execute((bool)$input->getOption('full'));
            $output->writeln("Rebuilt $count rule and store combinations.");
        }
        $checks = $this->checks->run();
        foreach ($checks as $check) {
            $output->writeln(json_encode($check, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        }
        $output->writeln(count($checks) . ' saved checks.');
        return in_array(false, array_column($checks, 'passed'), true) ? self::FAILURE : self::SUCCESS;
    }
}
