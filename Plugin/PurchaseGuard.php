<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policies;
use KramKit\CatalogPermissions\Model\Policy;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\QuoteManagement;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderManagementInterface;

class PurchaseGuard
{
    public function __construct(private readonly Policies $policies, private readonly Catalog $catalog)
    {
    }

    public function beforeAddProduct(Quote $subject, Product $product): void
    {
        $this->check($this->buyer($subject), (int)$product->getId());
    }

    public function beforeAddItem(Quote $subject, Item $item): void
    {
        $this->check($this->buyer($subject), (int)$item->getProductId());
    }

    public function beforeSubmit(QuoteManagement $subject, Quote $quote): void
    {
        $this->checkQuote($quote);
    }

    public function checkQuote(Quote $quote): void
    {
        if ($quote->getData('kramkit_catalog_changed')) {
            throw new LocalizedException(__('Some items are no longer available. Update your cart before checkout.'));
        }
        $policy = $this->buyer($quote);
        if ($policy->hasRules()) {
            foreach ($quote->getAllItems() as $item) {
                $this->check($policy, (int)$item->getProductId());
            }
        }
    }

    public function beforePlace(OrderManagementInterface $subject, OrderInterface $order): void
    {
        $policy = $this->buyer($order);
        if ($policy->hasRules()) {
            foreach ($order->getItems() as $item) {
                $this->check($policy, (int)$item->getProductId());
            }
        }
    }

    private function buyer(Quote|OrderInterface $entity): Policy
    {
        $store = (int)$entity->getStoreId();
        if (!$this->policies->hasActiveRules($store)) {
            return $this->policies->empty();
        }
        $group = $this->catalog->groupForCustomer((int)$entity->getCustomerId());
        return $this->policies->get($store, $group, (int)$entity->getCustomerId());
    }

    private function check(Policy $policy, int $id): void
    {
        if ($id > 0 && $policy->action($id) !== 'allow') {
            throw new LocalizedException(__('This product is unavailable for purchase with your account.'));
        }
    }
}
