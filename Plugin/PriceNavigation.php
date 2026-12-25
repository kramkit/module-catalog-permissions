<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Block\Product\ProductList\Toolbar;
use Magento\Catalog\Model\Layer\FilterList;

class PriceNavigation
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterGetAvailableOrders(Toolbar $subject, array $orders): array
    {
        if (isset($orders['price']) && $this->access->hasHiddenPrices()) {
            unset($orders['price']);
            return $orders ?: ['position' => __('Position')];
        }
        return $orders;
    }

    public function afterGetFilters(FilterList $subject, array $filters): array
    {
        if (!$this->access->hasHiddenPrices()) {
            return $filters;
        }
        return array_values(array_filter($filters, static fn ($filter) => $filter->getRequestVar() !== 'price'));
    }
}
