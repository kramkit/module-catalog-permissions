<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Model\StoreManagerInterface;

class Access implements ResetAfterRequestInterface, \KramKit\CatalogPermissions\Api\BuyerContextInterface
{
    private ?int $group = null;
    private int $customer = 0;
    private array $variations = [];
    private array $filters = [];

    public function __construct(
        private readonly Policies $policies,
        private readonly Catalog $catalog,
        private readonly StoreManagerInterface $stores,
        private readonly Session $session,
        private readonly UserContextInterface $user,
        private readonly TargetIndex $index,
        private readonly bool $api = false
    ) {
    }

    public function hasStoreRules(int $store): bool
    {
        return $this->policies->hasActiveRules($store);
    }

    public function storeId(): int
    {
        return (int)$this->stores->getStore()->getId();
    }

    public function current(): Policy
    {
        return $this->forStore($this->storeId());
    }

    public function forStore(int $store): Policy
    {
        if (!$this->policies->hasActiveRules($store)) {
            return $this->policies->empty();
        }
        return $this->activePolicy($store);
    }

    private function activePolicy(int $store): Policy
    {
        if ($this->api && in_array((int)$this->user->getUserType(), [
            UserContextInterface::USER_TYPE_ADMIN, UserContextInterface::USER_TYPE_INTEGRATION
        ], true)) {
            return $this->policies->empty();
        }
        return $this->policies->get($store, $this->group(), $this->customer);
    }

    public function group(): int
    {
        if ($this->group === null) {
            // Resolve before Magento depersonalizes cacheable layouts. Never trust shopper-supplied group IDs.
            $id = $this->api
                ? ((int)$this->user->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER
                    ? (int)$this->user->getUserId() : 0)
                : (int)$this->session->getCustomerId();
            $this->customer = $id;
            $this->group = $id ? $this->catalog->buyerGroup($this->storeId(), $id) : 0;
        }
        return $this->group;
    }

    public function cacheVariation(): string
    {
        $store = $this->storeId();
        if (!$this->policies->hasActiveRules($store)) {
            return '';
        }
        $policy = $this->activePolicy($store);
        $key = $store . '-' . spl_object_id($policy);
        if (!isset($this->variations[$key])) {
            $membership = $policy->membership();
            $this->variations[$key] = 'kkcp_' . $store . '_' . $this->group() . '_' .
                $this->index->epoch(0) . '_' . $this->index->epoch($store) . '_' .
                hash('sha256', $policy->fingerprint() . json_encode($membership, JSON_THROW_ON_ERROR));
        }
        return $this->variations[$key];
    }

    public function forProduct(int $productId): array
    {
        $this->group();
        $store = $this->storeId();
        $policy = $this->forStore($store);
        $membership = $policy->hasRules() ? $policy->membership() : $this->catalog->membership($store, $this->customer);
        $action = $policy->action($productId);
        return [
            'store_id' => $store, 'customer_id' => $this->customer,
            'company' => $membership['company'] ?? '', 'role' => $membership['role'] ?? '',
            'action' => $action, 'price_visible' => in_array($action, ['allow', 'cart'], true),
            'can_buy' => $action === 'allow',
        ];
    }

    public function action(int $productId): string
    {
        return $this->current()->action($productId);
    }

    public function hasHiddenPrices(): bool
    {
        return $this->current()->hasHiddenPrices();
    }

    public function hasRules(): bool
    {
        return $this->current()->hasRules();
    }

    public function visible(int $id): bool
    {
        $decision = $this->action($id);
        return $decision !== 'hide' && (!$this->api || $decision !== 'price');
    }

    public function filter(bool $categories): array
    {
        $policy = $this->current();
        $key = spl_object_id($policy) . '-' . (int)$categories;
        return $this->filters[$key] ??= $policy->filter($categories, $this->api);
    }

    public function _resetState(): void
    {
        $this->group = null;
        $this->customer = 0;
        $this->variations = $this->filters = [];
    }
}
