<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;

class PriceFlag
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterClear(Collection $subject, $result)
    {
        $subject->setFlag('kramkit_prices_checked', false);
        return $result;
    }

    public function afterLoad(Collection $subject, $result)
    {
        if ($subject->isLoaded() && !$subject->getFlag('kramkit_prices_checked') && $this->access->hasHiddenPrices()) {
            // getItems() calls load() again. Mark the collection before traversing it.
            $subject->setFlag('kramkit_prices_checked', true);
            $policy = $this->access->current();
            foreach ($subject->getItems() as $product) {
                if ($policy->action((int)$product->getId()) === 'price') {
                    $product->setData('can_show_price', false);
                }
            }
        }
        return $result;
    }

    public function afterGet(ProductRepositoryInterface $subject, $result)
    {
        if (in_array($this->access->action((int)$result->getId()), ['hide', 'price'], true)) {
            $result->setData('can_show_price', false);
        }
        return $result;
    }

    public function afterGetById(ProductRepositoryInterface $subject, $result)
    {
        return $this->afterGet($subject, $result);
    }
}
