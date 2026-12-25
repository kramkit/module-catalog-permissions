<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

class Simulator
{
    public function __construct(
        private readonly RuleRepository $rules,
        private readonly RuleValidator $validator,
        private readonly Policies $policies,
        private readonly Catalog $catalog
    ) {
    }

    public function run(int $storeId, int $groupId, string $sku, ?array $draft = null, int $customerId = 0): array
    {
        $this->validator->assertScope($storeId, $groupId);
        if ($customerId && $this->catalog->groupForCustomer($customerId) !== $groupId) {
            throw new \Magento\Framework\Exception\LocalizedException(__('Choose the customer’s actual group.'));
        }
        $sku = trim($sku);
        $productId = $this->catalog->productId($sku);
        $rules = $this->rules->all();
        if ($draft !== null) {
            $rule = $this->validator->normalize($draft);
            $rule['_preview'] = true;
            $rule['status'] = 'active';
            $rule['rule_id'] = $rule['rule_id'] ?: PHP_INT_MAX;
            $rules[$rule['rule_id']] = $rule;
        }
        $policy = new Policy($rules, $storeId, $groupId, $this->catalog, $productId, $customerId);
        return [
            'sku' => $sku,
            'enabled' => $this->policies->enabled($storeId),
            'action' => $policy->action($productId),
            'matches' => $policy->matches(),
        ];
    }
}
