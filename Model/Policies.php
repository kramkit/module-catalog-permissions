<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Model\ScopeInterface;

class Policies implements ResetAfterRequestInterface
{
    private array $policies = [];
    private array $active = [];
    private ?Policy $empty = null;

    public function __construct(
        private readonly RuleRepository $rules,
        private readonly Catalog $catalog,
        private readonly CacheInvalidator $cache,
        private readonly ScopeConfigInterface $config,
        private readonly ?RuntimeRules $runtime = null
    ) {
    }

    public function enabled(int $store): bool
    {
        return $store > 0 && $this->config->isSetFlag(
            'catalog/kramkit_catalogpermissions/enabled', ScopeInterface::SCOPE_STORE, $store
        );
    }

    public function hasActiveRules(int $store): bool
    {
        $key = $this->rules->generation() . '-' . $this->cache->generation() . '-' . $store;
        if (!isset($this->active[$key])) {
            $active = false;
            $enabled = $this->enabled($store);
            if ($enabled && $this->runtime) {
                $active = $this->runtime->active($store);
            } elseif ($enabled) {
                foreach ($this->rules->all() as $rule) {
                    if ($rule['status'] === 'active'
                        && (!$rule['store_ids'] || in_array($store, $rule['store_ids'], true))
                    ) {
                        $active = true;
                        break;
                    }
                }
            }
            $this->active[$key] = $active;
        }
        return $this->active[$key];
    }

    public function get(int $store, int $group, int $customerId = 0): Policy
    {
        $scope = $this->rules->generation() . '-' . $this->cache->generation() . '-' . $store;
        $key = $scope . '-' . $group . '-' . $customerId . '-' . intdiv(time(), 60);
        if (isset($this->policies[$key])) {
            return $this->policies[$key];
        }
        // The storefront already established eligibility. Other callers check the store once per policy.
        if (!($this->active[$scope] ?? $this->enabled($store))) {
            return $this->empty();
        }
        return $this->policies[$key] = new Policy(
            $this->runtime?->candidates($store, $group) ?? $this->rules->all(),
            $store, $group, $this->catalog, null, $customerId, defer: true
        );
    }

    public function empty(): Policy
    {
        return $this->empty ??= new Policy([], 0, 0, $this->catalog);
    }

    public function _resetState(): void
    {
        $this->policies = $this->active = [];
    }
}
