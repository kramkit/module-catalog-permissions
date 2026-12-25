<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Api\CartSummary;
use Magento\Customer\Api\AccountManagementInterface;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Quote\Model\Quote;

/** Keep only negative address lookups for one buyer during one read-only totals pass. */
class CartAddresses
{
    private int $buyer = 0;
    private array $missing = [];

    public function __construct(
        private readonly Request $request,
        private readonly CartSummary $summary
    ) {
    }

    public function collect(Quote $quote): void
    {
        $buyer = (int)$quote->getCustomerId();
        if (!$buyer || $this->buyer || !$this->request->isGet() || $this->request->getPathInfo() !== '/V1/carts/mine') {
            $quote->collectTotals();
            return;
        }
        if ($this->summary->refresh($quote)) {
            return;
        }
        $this->buyer = $buyer;
        try {
            $quote->collectTotals();
        } finally {
            $this->buyer = 0;
            $this->missing = [];
        }
    }

    public function aroundGetDefaultBillingAddress(AccountManagementInterface $subject, callable $proceed, $customerId)
    {
        return $this->lookup('billing', $proceed, $customerId);
    }

    public function aroundGetDefaultShippingAddress(AccountManagementInterface $subject, callable $proceed, $customerId)
    {
        return $this->lookup('shipping', $proceed, $customerId);
    }

    private function lookup(string $type, callable $proceed, $customerId)
    {
        if (!$this->buyer || (string)$customerId !== (string)$this->buyer) {
            return $proceed($customerId);
        }
        if (isset($this->missing[$type])) {
            return null;
        }
        $address = $proceed($customerId);
        if ($address === null) {
            $this->missing[$type] = true;
        }
        return $address;
    }
}
