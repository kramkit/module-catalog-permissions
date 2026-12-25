<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use KramKit\CatalogPermissions\Model\Policy;
use Magento\Framework\App\ResourceConnection;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteRepository\LoadHandler;

/** Refresh a saved cart before Magento copies its items and addresses into the public API response. */
class ActiveCart
{
    public function __construct(
        private readonly Access $access,
        private readonly ResourceConnection $resource,
        private readonly ?CartAddresses $addresses = null
    ) {
    }

    public function beforeLoad(LoadHandler $subject, Quote $quote): void
    {
        if (!$quote->getIsActive()) {
            return;
        }
        $policy = $this->access->current();
        if (!$policy->hasRules()) {
            return;
        }
        $visible = $quote->getAllVisibleItems();
        $blocked = $this->blockedParents($quote, $visible, $policy);
        // Magento may already have dropped a missing or inaccessible product during item hydration.
        $removed = (int)$quote->getItemsCount() > count($visible);
        foreach ($quote->getItemsCollection() as $item) {
            if (isset($blocked[(int)$item->getId()])
                || in_array($policy->action((int)$item->getProductId()), ['hide', 'price'], true)
            ) {
                $parent = $item->getParentItem() ?: $item;
                $parent->isDeleted(true);
                foreach ($parent->getChildren() ?: [] as $child) {
                    $child->isDeleted(true);
                }
                $item->isDeleted(true);
                $removed = true;
            }
        }
        if ($removed) {
            $quote->setData('kramkit_catalog_changed', true);
            $quote->setTotalsCollectedFlag(false);
            if ($this->addresses) {
                $this->addresses->collect($quote);
            } else {
                $quote->collectTotals();
            }
        }
    }

    /** The product existence check can discard a restricted child before Magento links it to its parent. */
    private function blockedParents(Quote $quote, array $visible, Policy $policy): array
    {
        $parents = [];
        foreach ($visible as $item) {
            if ($item->getId() && $item->getProductType() !== 'simple') {
                $parents[] = (int)$item->getId();
            }
        }
        if (!$parents || !$quote->getId()) {
            return [];
        }
        $db = $this->resource->getConnection();
        $children = $db->fetchAll($db->select()
            ->from($this->resource->getTableName('quote_item'), ['parent_item_id', 'product_id'])
            ->where('quote_id = ?', (int)$quote->getId())
            ->where('parent_item_id IN (?)', $parents));
        $blocked = [];
        foreach ($children as $child) {
            if (in_array($policy->action((int)$child['product_id']), ['hide', 'price'], true)) {
                $blocked[(int)$child['parent_item_id']] = true;
            }
        }
        return $blocked;
    }
}
