<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use Magento\Quote\Model\Quote;

class HyvaCheckout
{
    public function __construct(private readonly PurchaseGuard $guard)
    {
    }

    public function beforePlaceOrder(object $subject, Quote $quote): void
    {
        $this->guard->checkQuote($quote);
    }
}
