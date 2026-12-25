<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item\CartItemPersister;

class CartUpdate
{
    public function __construct(private readonly PurchaseGuard $guard)
    {
    }

    public function beforeSave(CartItemPersister $subject, Quote $quote, CartItemInterface $item): void
    {
        if ($item->getItemId() && ($current = $quote->getItemById($item->getItemId()))) {
            $this->guard->beforeAddItem($quote, $current);
        }
    }
}
