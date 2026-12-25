<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Api;

use KramKit\CatalogPermissions\Api\Data\RuleInterface;
use KramKit\CatalogPermissions\Api\Data\RuleInterfaceFactory;
use KramKit\CatalogPermissions\Api\RuleManagementInterface;
use KramKit\CatalogPermissions\Model\RuleRepository;
use KramKit\CatalogPermissions\Model\Transfer;
use Magento\Framework\Exception\InputException;

class RuleManagement implements RuleManagementInterface
{
    private const MAX_PAGE_SIZE = 500;
    private const MAX_BATCH_SIZE = 500;

    public function __construct(
        private readonly RuleRepository $rules,
        private readonly RuleInterfaceFactory $factory,
        private readonly Transfer $transfer
    ) {
    }

    public function get(int $ruleId): RuleInterface
    {
        return $this->dto($this->rules->get($ruleId));
    }

    public function getList(int $page = 1, int $pageSize = 100): array
    {
        if ($page < 1 || $pageSize < 1 || $pageSize > self::MAX_PAGE_SIZE) {
            throw new InputException(__('Enter a positive page and a page size up to %1.', self::MAX_PAGE_SIZE));
        }
        $rules = $this->rules->all();
        if ($page > ceil(count($rules) / $pageSize)) {
            return [];
        }
        return array_map($this->dto(...), array_slice($rules, ($page - 1) * $pageSize, $pageSize));
    }

    public function save(RuleInterface $rule): RuleInterface
    {
        return $this->dto($this->rules->save($this->data($rule)));
    }

    public function delete(int $ruleId, int $version): bool
    {
        $this->rules->delete($ruleId, $version);
        return true;
    }

    public function synchronize(array $rules): array
    {
        if (count($rules) < 1 || count($rules) > self::MAX_BATCH_SIZE) {
            throw new InputException(__('Submit 1 to %1 rules per synchronization.', self::MAX_BATCH_SIZE));
        }
        $batch = [];
        foreach ($rules as $rule) {
            if (!$rule instanceof RuleInterface || trim($rule->getExternalId()) === ''
                || $rule->getRuleId() !== 0 || $rule->getVersion() !== 0
            ) {
                throw new InputException(__('Synchronization requires each rule to provide only an external ID as its identity.'));
            }
            $batch[] = $this->data($rule);
        }
        return array_map($this->dto(...), $this->rules->saveMany($batch));
    }

    public function exportCsv(): string
    {
        return $this->transfer->export();
    }

    public function importCsv(string $csv): int
    {
        return $this->transfer->import($csv);
    }

    private function dto(array $rule): RuleInterface
    {
        foreach (['conditions', 'customer_conditions'] as $field) {
            if (is_array($rule[$field] ?? null)) {
                $rule[$field] = $rule[$field] ? json_encode($rule[$field], JSON_THROW_ON_ERROR) : '';
            }
        }
        return $this->factory->create(['data' => $rule]);
    }

    private function data(RuleInterface $rule): array
    {
        return [
            'rule_id' => $rule->getRuleId(),
            'version' => $rule->getVersion(),
            'external_id' => $rule->getExternalId(),
            'name' => $rule->getName(),
            'priority' => $rule->getPriority(),
            'status' => $rule->getStatus(),
            'store_ids' => $rule->getStoreIds(),
            'group_ids' => $rule->getGroupIds(),
            'customer_ids' => $rule->getCustomerIds(),
            'companies' => $rule->getCompanies(),
            'roles' => $rule->getRoles(),
            'target' => $rule->getTarget(),
            'category_ids' => $rule->getCategoryIds(),
            'skus' => $rule->getSkus(),
            'variants' => $rule->getVariants(),
            'conditions' => $rule->getConditions(),
            'customer_conditions' => $rule->getCustomerConditions(),
            'starts_at' => $rule->getStartsAt(),
            'ends_at' => $rule->getEndsAt(),
            'action' => $rule->getAction(),
            'message' => $rule->getMessage(),
            'cta' => $rule->getCta(),
            'path' => $rule->getPath(),
        ];
    }
}
