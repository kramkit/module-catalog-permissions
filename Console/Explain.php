<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Console;

use KramKit\CatalogPermissions\Model\Simulator;
use Magento\Framework\Exception\LocalizedException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Explain extends Command
{
    public function __construct(private readonly Simulator $simulator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:catalog-permissions:explain')
            ->setDescription('Explain catalog access for a store view, customer group and SKU.')
            ->addArgument('store', InputArgument::REQUIRED, 'Store view ID')
            ->addArgument('group', InputArgument::REQUIRED, 'Customer group ID (0 for guests)')
            ->addArgument('sku', InputArgument::REQUIRED, 'Product SKU')
            ->addArgument('customer', InputArgument::OPTIONAL, 'Existing buyer ID', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = $input->getArgument('store');
        $group = $input->getArgument('group');
        $customer = $input->getArgument('customer');
        if (!ctype_digit($customer) || !ctype_digit($store) || !ctype_digit($group)) {
            $output->writeln('<error>Enter numeric store and group IDs.</error>');
            return Command::INVALID;
        }
        try {
            $result = $this->simulator->run((int)$store, (int)$group, $input->getArgument('sku'), null, (int)$customer);
            $result['effective_action'] = $result['enabled'] ? $result['action'] : 'allow';
            $result['matches'] = array_map(static fn (array $rule): array =>
                array_intersect_key($rule, array_flip(['rule_id', 'name', 'priority', 'action'])), $result['matches']);
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
            return Command::SUCCESS;
        } catch (LocalizedException $e) {
            $output->writeln($e->getMessage(), OutputInterface::OUTPUT_RAW);
            return Command::FAILURE;
        }
    }
}
